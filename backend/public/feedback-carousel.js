(() => {
    const viewport = document.querySelector("#customerFeedback");
    if (!viewport) return;

    const controls = document.querySelector("#feedbackCarouselControls");
    const play = document.querySelector("#feedbackPlay");
    const position = document.querySelector("#feedbackPosition");
    const lightbox = document.querySelector("#feedbackLightbox");
    const fullPhoto = document.querySelector("#feedbackFullPhoto");
    const photoPosition = document.querySelector("#feedbackPhotoPosition");
    const photoPrevious = document.querySelector("#feedbackPhotoPrevious");
    const photoNext = document.querySelector("#feedbackPhotoNext");
    const allDialog = document.querySelector("#reviewsDialog");
    const allList = document.querySelector("#allCustomerReviews");
    const motionPreference = matchMedia("(prefers-reduced-motion: reduce)");
    const wrap = (number, length) => ((number % length) + length) % length;
    const photoPath = /^\/api\/feedback\/\d+\/photos\/[0-2]$/;

    function element(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }

    function button(text, label, action) {
        const node = element("button", "", text);
        node.type = "button";
        node.setAttribute("aria-label", label);
        node.onclick = action;
        return node;
    }

    function photoAlt(name, index) {
        return `Review photo ${index + 1} from ${name}`;
    }

    let openedGallery = null;
    let lightboxTrigger = null;
    let swipeStart = null;

    function updateLightbox() {
        const {photos, name, selected} = openedGallery;
        fullPhoto.src = photos[selected];
        fullPhoto.alt = photoAlt(name, selected);
        photoPosition.textContent = `${selected + 1}/${photos.length}`;
        photoPrevious.hidden = photoNext.hidden = photos.length < 2;
    }

    function openPhoto(gallery, trigger) {
        openedGallery = gallery;
        lightboxTrigger = trigger;
        updateLightbox();
        lightbox.showModal();
        document.documentElement.classList.add("feedback-photo-open");
    }

    function stepPhoto(direction) {
        if (!openedGallery || openedGallery.photos.length < 2) return;
        openedGallery.select(openedGallery.selected + direction);
        updateLightbox();
    }

    photoPrevious.onclick = () => stepPhoto(-1);
    photoNext.onclick = () => stepPhoto(1);
    lightbox.addEventListener("keydown", event => {
        if (event.key !== "ArrowLeft" && event.key !== "ArrowRight") return;
        event.preventDefault();
        stepPhoto(event.key === "ArrowLeft" ? -1 : 1);
    });
    fullPhoto.addEventListener("touchstart", event => {
        swipeStart = event.touches.length === 1 ? event.touches[0].clientX : null;
    }, {passive: true});
    fullPhoto.addEventListener("touchend", event => {
        if (swipeStart === null) return;
        const delta = event.changedTouches[0].clientX - swipeStart;
        if (Math.abs(delta) > 48) stepPhoto(delta < 0 ? 1 : -1);
        swipeStart = null;
    }, {passive: true});
    fullPhoto.addEventListener("touchcancel", () => { swipeStart = null; });
    lightbox.addEventListener("close", () => {
        document.documentElement.classList.remove("feedback-photo-open");
        fullPhoto.removeAttribute("src");
        openedGallery = null;
        swipeStart = null;
        lightboxTrigger?.focus({preventScroll: true});
        lightboxTrigger = null;
    });

    function buildGallery(photos, name) {
        const gallery = element("div", "feedback-card-gallery");
        const primaryImage = element("img");
        primaryImage.loading = "lazy";
        const open = button("", "Enlarge review photo", () => openPhoto(state, open));
        open.className = "feedback-photo-preview";
        open.append(primaryImage);
        gallery.append(open);
        const count = element("span");
        const thumbnails = photos.length > 1 ? photos.map((url, index) => {
            const thumb = button("", `Show photo ${index + 1}`, () => state.select(index));
            const image = element("img");
            image.src = url;
            image.alt = "";
            image.loading = "lazy";
            thumb.append(image);
            return thumb;
        }) : [];
        const state = {
            photos,
            name,
            selected: 0,
            select(index) {
                this.selected = wrap(index, photos.length);
                primaryImage.src = photos[this.selected];
                primaryImage.alt = photoAlt(name, this.selected);
                open.setAttribute("aria-label", `Enlarge photo ${this.selected + 1} of ${photos.length} from ${name}`);
                count.textContent = `${this.selected + 1}/${photos.length}`;
                thumbnails.forEach((thumb, position) => thumb.setAttribute("aria-pressed", String(position === this.selected)));
            },
        };
        if (thumbnails.length) {
            const actions = element("div", "feedback-photo-controls");
            count.setAttribute("aria-live", "polite");
            actions.append(button("‹", "Previous image", () => state.select(state.selected - 1)),
                count, button("›", "Next image", () => state.select(state.selected + 1)));
            const thumbs = element("div", "feedback-thumbnails");
            thumbs.append(...thumbnails);
            gallery.append(thumbs, actions);
        }
        state.select(0);
        return gallery;
    }

    function buildCard(review) {
        const name = review.customer || "Customer";
        const comment = String(review.comment || "").trim();
        const photos = (review.photos || []).filter(url => typeof url === "string" && photoPath.test(url)).slice(0, 3);
        const card = element("article", "feedback-card");
        if (photos.length) {
            card.classList.add(comment ? "feedback-card-with-photo" : "feedback-card-image-only");
            card.append(buildGallery(photos, name));
        }
        const copy = element("div", "feedback-card-copy");
        if (comment) {
            const quote = element("span", "feedback-quote", "“");
            quote.setAttribute("aria-hidden", "true");
            copy.append(quote);
            if (comment.length > 165) {
                const disclosure = element("details", "feedback-read-more");
                const summary = element("summary", "", "Read more");
                const preview = element("blockquote", "feedback-text-preview", `${comment.slice(0, 165).replace(/\s+\S*$/, "")}…`);
                disclosure.append(summary, element("blockquote", "", comment));
                copy.append(preview, disclosure);
            } else {
                copy.append(element("blockquote", "", comment));
            }
        }
        const attribution = element("div", "feedback-attribution");
        attribution.append(element("strong", "", name));
        if (review.date) attribution.append(element("small", "", review.date));
        copy.append(attribution);
        card.append(copy);
        return card;
    }

    const track = element("div", "feedback-track");
    const speed = 35;
    let cards = [];
    let stride = 0;
    let offset = 0;
    let frame = 0;
    let lastTime = null;
    let looping = false;
    let paused = motionPreference.matches;
    let touching = false;
    let hover = false;
    let visible = true;
    const intersection = new IntersectionObserver(([entry]) => {
        visible = entry.isIntersecting;
        reconcile();
    });
    intersection.observe(viewport);

    function renderPosition() {
        const length = stride * cards.length;
        cards.forEach((card, index) => {
            const x = wrap(index * stride - offset + stride, length) - stride;
            card.style.transform = `translate3d(${x}px,0,0)`;
        });
    }

    function canAnimate() {
        return looping && !paused && !touching && !hover && visible && !document.hidden &&
            !viewport.contains(document.activeElement) && !controls.contains(document.activeElement) &&
            !lightbox.open && !allDialog.open;
    }

    function animate(time) {
        frame = 0;
        if (!canAnimate()) {
            lastTime = null;
            return;
        }
        if (lastTime !== null) {
            offset = wrap(offset + Math.min(time - lastTime, 50) * speed / 1000, stride * cards.length);
            renderPosition();
        }
        lastTime = time;
        frame = requestAnimationFrame(animate);
    }

    function reconcile() {
        play.textContent = paused ? "Play" : "Pause";
        if (canAnimate() && !frame) frame = requestAnimationFrame(animate);
        else if (!canAnimate() && frame) {
            cancelAnimationFrame(frame);
            frame = 0;
            lastTime = null;
        }
    }

    function measure() {
        if (!cards.length || viewport.clientWidth === 0) return;
        const previousStride = stride;
        stride = cards[0].offsetWidth + parseFloat(getComputedStyle(track).columnGap);
        looping = (cards.length - 1) * stride >= viewport.clientWidth;
        track.classList.toggle("is-looping", looping);
        controls.hidden = !looping;
        if (looping) {
            if (previousStride) offset *= stride / previousStride;
            renderPosition();
        } else {
            offset = 0;
            cards.forEach(card => card.style.removeProperty("transform"));
        }
        reconcile();
    }

    function navigate(direction) {
        if (!looping) return;
        const index = wrap(Math.round(offset / stride) + direction, cards.length);
        offset = index * stride;
        renderPosition();
        position.textContent = `Review ${index + 1} of ${cards.length}`;
    }

    document.querySelector("#feedbackPrevious").onclick = () => navigate(-1);
    document.querySelector("#feedbackNext").onclick = () => navigate(1);
    play.onclick = () => { paused = !paused; reconcile(); };
    const resize = new ResizeObserver(measure);
    resize.observe(viewport);
    viewport.addEventListener("pointerenter", event => { if (event.pointerType === "mouse") hover = true; reconcile(); });
    viewport.addEventListener("pointerleave", () => { hover = false; reconcile(); });
    viewport.addEventListener("pointerdown", event => { if (event.pointerType !== "mouse") touching = true; reconcile(); });
    function endTouch() { touching = false; reconcile(); }
    window.addEventListener("pointerup", endTouch);
    window.addEventListener("pointercancel", endTouch);
    viewport.addEventListener("focusin", event => {
        const index = cards.indexOf(event.target.closest(".feedback-card"));
        if (looping && index >= 0) {
            const cardBounds = cards[index].getBoundingClientRect();
            const bounds = viewport.getBoundingClientRect();
            if (cardBounds.left < bounds.left || cardBounds.right > bounds.right) {
                offset = index * stride;
                renderPosition();
            }
        }
        reconcile();
    });
    viewport.addEventListener("focusout", () => queueMicrotask(reconcile));
    controls.addEventListener("focusin", reconcile);
    controls.addEventListener("focusout", () => queueMicrotask(reconcile));
    lightbox.addEventListener("close", reconcile);
    allDialog.addEventListener("close", reconcile);
    document.addEventListener("visibilitychange", reconcile);
    motionPreference.addEventListener("change", event => { paused = event.matches; reconcile(); });
    window.addEventListener("pagehide", () => {
        if (frame) cancelAnimationFrame(frame);
        frame = 0;
        lastTime = null;
    });
    window.addEventListener("pageshow", reconcile);

    async function reviews(path) {
        const response = await fetch(path, {cache: "no-store"});
        if (!response.ok) throw new Error("Reviews are temporarily unavailable.");
        return response.json();
    }

    let carouselSignature;
    let listSignature;
    let refreshing = false;

    async function refreshList() {
        try {
            const data = await reviews("/api/feedback?all=1");
            const signature = JSON.stringify(data);
            if (!allDialog.open || signature === listSignature) return;
            if (lightbox.open && allList.contains(lightboxTrigger)) lightbox.close();
            listSignature = signature;
            allList.replaceChildren(...(data.length ? data.map(buildCard) :
                [element("p", "feedback-placeholder", "No published reviews yet.")]));
        } catch {
            if (!listSignature) allList.replaceChildren(element("p", "feedback-placeholder", "Reviews are temporarily unavailable."));
        }
    }

    async function refreshFeedback() {
        if (refreshing || document.hidden) return;
        refreshing = true;
        try {
            const data = await reviews("/api/feedback");
            const signature = JSON.stringify(data);
            if (signature !== carouselSignature) {
                if (lightbox.open && viewport.contains(lightboxTrigger)) lightbox.close();
                carouselSignature = signature;
                cards = data.map(buildCard);
                track.replaceChildren(...cards);
                offset = 0;
                if (cards.length) {
                    viewport.replaceChildren(track);
                    measure();
                } else {
                    looping = false;
                    controls.hidden = true;
                    viewport.replaceChildren(element("p", "feedback-placeholder", "No published reviews yet."));
                    reconcile();
                }
            }
        } catch {
            if (!carouselSignature) viewport.replaceChildren(element("p", "feedback-placeholder", "Reviews are temporarily unavailable."));
        } finally {
            if (allDialog.open) await refreshList();
            refreshing = false;
        }
    }

    document.querySelector("#viewAllReviews").onclick = () => {
        allDialog.showModal();
        reconcile();
        listSignature = undefined;
        allList.replaceChildren(element("p", "feedback-placeholder", "Loading reviews…"));
        refreshList();
    };
    document.querySelector("#closeReviewsDialog").onclick = () => allDialog.close();
    setInterval(() => { if (visible || allDialog.open) refreshFeedback(); }, 30000);
    document.addEventListener("visibilitychange", refreshFeedback);
    refreshFeedback();
})();
