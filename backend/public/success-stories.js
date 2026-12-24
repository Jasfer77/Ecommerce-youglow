(() => {
    const carousel = document.querySelector('#storyCarousel');
    const status = document.querySelector('#storyCarouselStatus');
    const image = document.querySelector('#storyImage');
    const caption = document.querySelector('#storyCaption');
    const lightbox = document.querySelector('#storyLightbox');
    const previous = document.querySelector('#storyPrevious');
    const next = document.querySelector('#storyNext');
    const pause = document.querySelector('#storyPause');
    const enlarge = document.querySelector('#storyEnlarge');
    let stories = [];
    let index = 0;
    let paused = matchMedia('(prefers-reduced-motion: reduce)').matches;

    function showStory(position) {
        if (!stories.length) return;
        index = (position + stories.length) % stories.length;
        const story = stories[index];
        image.src = story.imageUrl;
        image.alt = story.altText;
        caption.textContent = story.title;
        enlarge.setAttribute('aria-label', `Enlarge ${story.title}`);
    }

    async function refreshStories() {
        try {
            const response = await fetch('/api/success-stories', {cache: 'no-store'});
            if (!response.ok) throw new Error();
            const current = await response.json();
            const changed = JSON.stringify(current) !== JSON.stringify(stories);
            const activeUrl = stories[index]?.imageUrl;
            stories = current;
            carousel.hidden = !stories.length;
            status.hidden = Boolean(stories.length);
            status.textContent = 'No success stories have been published yet.';
            previous.hidden = next.hidden = pause.hidden = stories.length < 2;
            if (changed && lightbox.open) lightbox.close();
            if (changed && stories.length) {
                showStory(Math.max(0, stories.findIndex(story => story.imageUrl === activeUrl)));
            }
        } catch {
            if (!stories.length) status.textContent = 'Success stories are temporarily unavailable.';
        }
    }

    previous.onclick = () => showStory(index - 1);
    next.onclick = () => showStory(index + 1);
    pause.textContent = paused ? 'Play' : 'Pause';
    pause.onclick = () => {
        paused = !paused;
        pause.textContent = paused ? 'Play' : 'Pause';
    };
    enlarge.onclick = () => {
        const fullImage = document.querySelector('#storyLightboxImage');
        fullImage.src = image.src;
        fullImage.alt = image.alt;
        lightbox.showModal();
    };
    lightbox.addEventListener('close', () => document.querySelector('#storyLightboxImage').removeAttribute('src'));
    setInterval(() => {
        if (stories.length > 1 && !paused && !lightbox.open && !document.hidden &&
            !carousel.matches(':hover') && !carousel.contains(document.activeElement)) showStory(index + 1);
    }, 6000);
    setInterval(() => { if (!document.hidden) refreshStories(); }, 30000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refreshStories(); });
    refreshStories();
})();
