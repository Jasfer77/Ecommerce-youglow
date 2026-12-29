(() => {
    const dialog = document.querySelector('#storyManager');
    const list = document.querySelector('#storyManagerList');
    const status = document.querySelector('#storyManagerStatus');
    const upload = document.querySelector('#storyUploadForm');
    const input = document.querySelector('#storyPhotos');
    const previews = document.querySelector('#storyPreviews');
    const dropzone = document.querySelector('#storyDropzone');
    const uploadButton = upload.querySelector('[type=submit]');
    const publishSelected = document.querySelector('#publishSelectedStories');
    const base = '/api/admin-success-stories';
    const pending = [];
    const replacementUrls = new Map();
    let busy = false;

    function imageError(file) {
        if (!/\.(jpe?g|png|webp)$/i.test(file.name)) return 'Choose a JPG, PNG, or WebP image.';
        if (file.size > 5 * 1024 * 1024) return 'Each image must be 5 MB or smaller.';
        return '';
    }

    async function uploadImage(file) {
        // macOS XAMPP does not include a WebP decoder in PHP GD.
        if (!/\.webp$/i.test(file.name)) return file;
        const bitmap = await createImageBitmap(file);
        try {
            const scale = Math.min(1, 2000 / bitmap.width, 2400 / bitmap.height);
            const canvas = document.createElement('canvas');
            canvas.width = Math.max(1, Math.round(bitmap.width * scale));
            canvas.height = Math.max(1, Math.round(bitmap.height * scale));
            const context = canvas.getContext('2d');
            context.fillStyle = '#ffffff';
            context.fillRect(0, 0, canvas.width, canvas.height);
            context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
            const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.9));
            if (!blob || blob.size > 5 * 1024 * 1024) throw new Error('This WebP image could not be prepared. Try a smaller image.');
            return new File([blob], file.name.replace(/\.webp$/i, '.jpg'), {type:'image/jpeg'});
        } finally {
            bitmap.close();
        }
    }

    function renderPreviews() {
        previews.innerHTML = pending.map(({file, url}, index) =>
            `<figure><img src="${url}" alt=""><button type="button" data-remove="${index}" aria-label="Remove ${escapeHtml(file.name)}">×</button></figure>`
        ).join('');
        uploadButton.disabled = busy || pending.length === 0;
    }

    function addPhotos(files) {
        if (busy || !files.length) return;
        const error = files.map(imageError).find(Boolean);
        if (error || pending.length + files.length > 10) {
            status.textContent = error || 'Select up to 10 images at a time.';
            return;
        }
        pending.push(...files.map(file => ({file, url: URL.createObjectURL(file)})));
        status.textContent = '';
        renderPreviews();
    }

    function removePhoto(index) {
        const [removed] = pending.splice(index, 1);
        if (removed) URL.revokeObjectURL(removed.url);
        renderPreviews();
    }

    function json(method, body) {
        return {method, body: JSON.stringify(body)};
    }

    async function loadStories() {
        const stories = await YG_api(base);
        replacementUrls.forEach(url => URL.revokeObjectURL(url));
        replacementUrls.clear();
        list.innerHTML = stories.map((story, index) => `
            <article class="story-admin-item" data-story="${story.id}">
                <img class="story-admin-image" src="${escapeHtml(story.imageUrl)}" alt="${escapeHtml(story.altText || '')}" loading="lazy">
                <div class="story-admin-summary">
                    <strong>${escapeHtml(story.title || 'Untitled image')}</strong>
                    <small>${story.published ? 'Published' : 'Unpublished'}</small>
                    ${story.published ? '' : '<label><input type="checkbox" data-story-select> Select for publishing</label>'}
                    <div class="story-admin-actions">
                        <button type="button" data-action="up" aria-label="Move image up" ${index === 0 ? 'disabled' : ''}>↑</button>
                        <button type="button" data-action="down" aria-label="Move image down" ${index === stories.length - 1 ? 'disabled' : ''}>↓</button>
                        <button type="button" data-action="${story.published ? 'unpublish' : 'publish'}">${story.published ? 'Unpublish' : 'Publish'}</button>
                        <button type="button" data-action="delete">Delete</button>
                    </div>
                </div>
                <details><summary>Optional image details</summary>
                    <form class="review-form" data-story-form="edit">
                        <label>Title <input name="title" maxlength="120" required value="${escapeHtml(story.title || '')}"></label>
                        <label>Alt text <input name="alt_text" maxlength="250" required value="${escapeHtml(story.altText || '')}"></label>
                        ${story.published ? '<small>Saving changes will unpublish this image for review.</small>' : ''}
                        <button type="submit">Save details</button>
                    </form>
                    <form class="review-form" data-story-form="replace">
                        <label>Replacement photo <input type="file" name="image" accept="image/jpeg,image/png,image/webp" required></label>
                        <img class="story-replacement-preview" alt="Replacement preview" hidden>
                        <button type="submit">Replace and unpublish</button>
                    </form>
                </details>
            </article>`).join('') || '<p>No success stories uploaded yet.</p>';
    }

    async function run(action, message) {
        if (busy) return;
        busy = true;
        uploadButton.disabled = true;
        publishSelected.disabled = true;
        status.textContent = 'Working…';
        try {
            await action();
            await loadStories();
            status.textContent = message;
        } catch (error) {
            status.textContent = error.message;
        } finally {
            busy = false;
            renderPreviews();
            syncSelection();
        }
    }

    function syncSelection() {
        publishSelected.disabled = busy || !list.querySelector('[data-story-select]:checked');
    }

    publishSelected.onclick = () => {
        const ids = [...list.querySelectorAll('[data-story-select]:checked')]
            .map(input => Number(input.closest('[data-story]').dataset.story));
        if (!ids.length || busy) return;
        run(() => YG_api(`${base}/publish-selected`, json('PATCH', {ids})), 'Selected photos published.');
    };

    document.querySelector('#openStoryManager').onclick = () => {
        dialog.showModal();
        run(async () => {}, 'Success stories loaded.');
    };
    document.querySelector('#closeStoryManager').onclick = () => {
        if (!busy) dialog.close();
    };
    dialog.addEventListener('cancel', event => {
        if (busy) event.preventDefault();
    });
    dialog.addEventListener('close', () => {
        while (pending.length) removePhoto(0);
        replacementUrls.forEach(url => URL.revokeObjectURL(url));
        replacementUrls.clear();
        list.replaceChildren();
        syncSelection();
        status.textContent = '';
    });
    document.querySelector('#chooseStoryPhotos').onclick = () => input.click();
    input.onchange = () => {
        addPhotos([...input.files]);
        input.value = '';
    };
    dropzone.ondragover = event => {
        event.preventDefault();
        dropzone.classList.add('is-dragging');
    };
    dropzone.ondragleave = event => {
        if (!dropzone.contains(event.relatedTarget)) dropzone.classList.remove('is-dragging');
    };
    dropzone.ondrop = event => {
        event.preventDefault();
        dropzone.classList.remove('is-dragging');
        addPhotos([...event.dataTransfer.files]);
    };
    previews.onclick = event => {
        const control = event.target.closest('[data-remove]');
        if (!busy && control) {
            removePhoto(Number(control.dataset.remove));
            document.querySelector('#chooseStoryPhotos').focus();
        }
    };
    upload.onsubmit = event => {
        event.preventDefault();
        if (!pending.length) return;
        run(async () => {
            // Send one image at a time to stay below PHP's total request limit.
            while (pending.length) {
                const body = new FormData();
                body.append('images[]', await uploadImage(pending[0].file));
                await YG_api(base, {method: 'POST', body});
                removePhoto(0);
            }
        }, 'Images saved as unpublished.');
    };
    list.onchange = event => {
        if (event.target.matches('[data-story-select]')) {
            syncSelection();
            return;
        }
        if (event.target.name !== 'image') return;
        const field = event.target;
        const preview = field.closest('form').querySelector('img');
        if (replacementUrls.has(field)) URL.revokeObjectURL(replacementUrls.get(field));
        replacementUrls.delete(field);
        const file = field.files[0];
        const error = file ? imageError(file) : '';
        field.setCustomValidity(error);
        preview.hidden = !file || Boolean(error);
        if (preview.hidden) preview.removeAttribute('src');
        else {
            const url = URL.createObjectURL(file);
            replacementUrls.set(field, url);
            preview.src = url;
        }
        status.textContent = error;
    };
    list.onsubmit = event => {
        event.preventDefault();
        const form = event.target;
        const path = `${base}/${form.closest('[data-story]').dataset.story}`;
        const body = new FormData(form);
        if (form.dataset.storyForm === 'edit') {
            run(() => YG_api(path, json('PATCH', Object.fromEntries(body))), 'Image details saved.');
        } else if (form.dataset.storyForm === 'replace') {
            run(async () => {
                body.set('image', await uploadImage(body.get('image')));
                await YG_api(`${path}/image`, {method:'POST', body});
            }, 'Image replaced and unpublished.');
        }
    };
    list.onclick = event => {
        const button = event.target.closest('[data-action]');
        if (!button || busy) return;
        const path = `${base}/${button.closest('[data-story]').dataset.story}`;
        switch (button.dataset.action) {
            case 'delete':
                if (window.confirm('Permanently delete this success story and its image?')) {
                    run(() => YG_api(path, {method:'DELETE'}), 'Image deleted.');
                }
                break;
            case 'publish':
            case 'unpublish': {
                const published = button.dataset.action === 'publish';
                run(() => YG_api(`${path}/publish`, json('PATCH', {published})),
                    published ? 'Success story published.' : 'Success story unpublished.');
                break;
            }
            default:
                run(() => YG_api(`${path}/move`, json('PATCH', {direction:button.dataset.action})), 'Image order updated.');
        }
    };
})();
