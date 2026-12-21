const hero = document.querySelector('[data-f01-hero]');
if (hero) {
    const video = hero.querySelector('video');
    const control = hero.querySelector('[data-f01-video-toggle]');
    const media = JSON.parse(video.dataset.media);
    const sourceSize = () => matchMedia('(orientation: portrait)').matches
        ? (innerWidth <= 599 ? 'mobile' : 'tablet')
        : (innerWidth / innerHeight >= 2 ? 'ultrawide' : 'desktop');
    let size = sourceSize();
    let source = media[size];
    const motion = matchMedia('(prefers-reduced-motion: reduce)');
    let userPaused = false;
    let visible = true;
    let fallbackUsed = false;
    const update = () => {
        const playing = !video.paused;
        control.setAttribute('aria-label', playing ? control.dataset.pause : control.dataset.play);
        control.firstElementChild.textContent = playing ? 'Ⅱ' : '▶';
    };
    const play = () => video.play().then(update).catch(() => { video.classList.remove('is-playing'); update(); });
    const attach = () => {
        if (video.getAttribute('src')) return;
        video.src = video.canPlayType('video/webm; codecs="vp9"') && source.webm ? source.webm : source.mp4;
        video.load();
    };
    if (source?.webm || source?.mp4) {
        control.hidden = false;
        control.addEventListener('click', () => {
            if (video.paused) { userPaused = false; attach(); play(); }
            else { userPaused = true; video.pause(); }
        });
        video.addEventListener('playing', () => { video.classList.add('is-playing'); update(); });
        video.addEventListener('pause', update);
        video.addEventListener('error', () => {
            video.classList.remove('is-playing');
            if (!fallbackUsed && source.mp4 && video.src !== source.mp4) {
                fallbackUsed = true;
                video.src = source.mp4;
                if (!userPaused && visible && !document.hidden) play();
            }
        });
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden && !userPaused && video.getAttribute('src') && video.paused && !motion.matches) play();
        });
        video.addEventListener('ended', () => { if (!userPaused && !motion.matches) play(); });
        if (!motion.matches && !navigator.connection?.saveData && navigator.onLine) {
            requestAnimationFrame(() => { attach(); play(); });
        }
        let resizeTimer;
        window.addEventListener('resize', () => {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(() => {
                const nextSize = sourceSize();
                if (nextSize === size || !media[nextSize] || (!media[nextSize].webm && !media[nextSize].mp4)) return;
                size = nextSize;
                source = media[size];
                fallbackUsed = false;
                video.classList.remove('is-playing');
                video.removeAttribute('src');
                if (!userPaused && !motion.matches && !navigator.connection?.saveData && navigator.onLine) {
                    attach();
                    if (visible && !document.hidden) play();
                }
            }, 400);
        }, { passive: true });
    }
}
