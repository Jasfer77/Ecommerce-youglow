(() => {
    const carousel = document.querySelector('#storyCarousel');
    if (!carousel) return;

    const section = carousel.closest('.success-stories');
    const track = document.querySelector('#storyTrack');
    const status = document.querySelector('#storyCarouselStatus');
    const pause = document.querySelector('#storyPause');
    const lightbox = document.querySelector('#storyLightbox');
    const fullImage = document.querySelector('#storyLightboxImage');
    const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
    const speed = 35;
    const sequence = document.createElement('div');
    sequence.className = 'story-sequence';
    track.append(sequence);

    let duplicate = null;
    let signature = null;
    let stories = [];
    let paused = false;
    let touching = false;
    let refreshing = false;
    let trigger = null;
    let activeImageUrl = null;

    function syncPause() {
        section.classList.toggle('is-paused', paused || touching || lightbox.open || document.hidden);
        pause.textContent = paused ? 'Resume scrolling' : 'Pause scrolling';
    }

    function measure() {
        const distance = sequence.getBoundingClientRect().width;
        const looping = !reducedMotion.matches && stories.length > 1 && distance >= carousel.clientWidth;
        if (looping && !duplicate) {
            duplicate = sequence.cloneNode(true);
            duplicate.setAttribute('aria-hidden', 'true');
            duplicate.querySelectorAll('button').forEach(button => { button.tabIndex = -1; });
            track.append(duplicate);
        } else if (!looping && duplicate) {
            duplicate.remove();
            duplicate = null;
        }
        carousel.classList.toggle('is-looping', looping);
        if (looping) track.style.setProperty('--story-duration', `${distance / speed}s`);
        pause.hidden = !looping;
        syncPause();
    }

    function createPhoto(story, index) {
        const button = document.createElement('button');
        button.className = 'story-photo';
        button.type = 'button';
        button.dataset.storyIndex = String(index);
        button.setAttribute('aria-label', `Enlarge ${story.altText || story.title || 'success story photo'}`);
        const image = document.createElement('img');
        image.alt = story.altText || story.title || 'Success story photo';
        image.loading = 'lazy';
        image.decoding = 'async';
        image.src = story.imageUrl;
        button.append(image);
        return button;
    }

    async function refreshStories() {
        if (refreshing || document.hidden) return;
        refreshing = true;
        try {
            const response = await fetch('/api/success-stories', {cache: 'no-store'});
            if (!response.ok) throw new Error('Success stories unavailable');
            const results = await response.json();
            const current = results.filter(story => typeof story.imageUrl === 'string' &&
                /^\/api\/success-stories\/\d+\/image(?:\?|$)/.test(story.imageUrl));
            const nextSignature = JSON.stringify(current);
            if (nextSignature === signature) return;
            signature = nextSignature;

            if (lightbox.open && !current.some(story => story.imageUrl === activeImageUrl)) lightbox.close();
            const focused = sequence.contains(document.activeElement);
            const focusedIndex = focused ? Number(document.activeElement.dataset.storyIndex) : -1;
            const focusedUrl = stories[focusedIndex]?.imageUrl;
            stories = current;

            if (duplicate) duplicate.remove();
            duplicate = null;
            carousel.classList.remove('is-looping');
            sequence.replaceChildren(...stories.map(createPhoto));
            carousel.hidden = !stories.length;
            status.hidden = Boolean(stories.length);
            status.textContent = 'No success stories have been published yet.';
            measure();
            if (focused) {
                const match = stories.findIndex(story => story.imageUrl === focusedUrl);
                (sequence.children[match] || (stories.length ? carousel : section.querySelector('h2')))?.focus();
            }
        } catch {
            if (signature === null) status.textContent = 'Success stories are temporarily unavailable.';
        } finally {
            refreshing = false;
        }
    }

    pause.onclick = () => {
        paused = !paused;
        syncPause();
    };
    track.addEventListener('pointerdown', event => {
        if (event.target.closest('[aria-hidden="true"]')) event.preventDefault();
        if (event.pointerType !== 'mouse') {
            touching = true;
            syncPause();
        }
    });
    function endTouch() {
        touching = false;
        syncPause();
    }
    window.addEventListener('pointerup', endTouch);
    window.addEventListener('pointercancel', endTouch);

    track.addEventListener('focusin', event => {
        const photo = event.target.closest('.story-photo');
        if (!photo || !carousel.classList.contains('is-looping')) return;
        const bounds = carousel.getBoundingClientRect();
        const photoBounds = photo.getBoundingClientRect();
        if (photoBounds.left < bounds.left || photoBounds.right > bounds.right) {
            const animation = track.getAnimations().find(item => item.animationName === 'story-scroll');
            if (animation) animation.currentTime = Math.max(0, photo.offsetLeft - 12) / speed * 1000;
        }
    });

    track.addEventListener('click', event => {
        const photo = event.target.closest('.story-photo');
        if (!photo) return;
        const story = stories[Number(photo.dataset.storyIndex)];
        if (!story) return;
        trigger = photo.closest('[aria-hidden="true"]') ? null : photo;
        activeImageUrl = story.imageUrl;
        fullImage.src = story.imageUrl;
        fullImage.alt = story.altText || story.title || 'Success story photo';
        lightbox.showModal();
        syncPause();
    });
    lightbox.addEventListener('close', () => {
        fullImage.removeAttribute('src');
        activeImageUrl = null;
        if (trigger?.isConnected) trigger.focus({preventScroll: true});
        else if (carousel.hidden === false) carousel.focus({preventScroll: true});
        trigger = null;
        syncPause();
    });

    new ResizeObserver(measure).observe(carousel);
    reducedMotion.addEventListener('change', measure);
    document.addEventListener('visibilitychange', () => {
        syncPause();
        refreshStories();
    });
    setInterval(refreshStories, 30000);
    refreshStories();
})();
