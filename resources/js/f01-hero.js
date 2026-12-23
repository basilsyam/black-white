const hero = document.querySelector('[data-f01-hero]');
if (hero) {
    const video = hero.querySelector('video');
    const media = JSON.parse(video.dataset.media || '{}');
    const sourceSize = () => (matchMedia('(orientation: portrait)').matches
        ? (innerWidth <= 599 ? 'mobile' : 'tablet')
        : (innerWidth / innerHeight >= 2 ? 'ultrawide' : 'desktop'));

    let size = sourceSize();
    let source = media[size];
    const osReducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
    let fallbackUsed = false;

    const motionAllowed = () => (
        document.documentElement.dataset.reduceMotion !== '1'
        && !osReducedMotion.matches
        && !navigator.connection?.saveData
    );

    // Ensure muted boolean properties are set before playback attempt for autoplay policy compliance.
    video.defaultMuted = true;
    video.muted = true;
    video.loop = true;
    video.playsInline = true;

    const play = () => {
        if (!motionAllowed()) {
            video.pause();
            video.classList.remove('is-playing');
            return;
        }
        video.play().catch(() => {
            // Keep approved poster visible when browser/OS blocks autoplay; no aggressive retry loop.
            video.classList.remove('is-playing');
        });
    };

    const attach = () => {
        if (!source || (!source.webm && !source.mp4)) return;
        if (video.getAttribute('src')) return;
        const preferred = video.canPlayType('video/webm; codecs="vp9"') && source.webm
            ? source.webm
            : (source.mp4 || source.webm);
        if (!preferred) return;
        video.src = preferred;
        video.load();
    };

    if (source?.webm || source?.mp4) {
        video.addEventListener('playing', () => {
            if (motionAllowed()) video.classList.add('is-playing');
        });

        video.addEventListener('error', () => {
            video.classList.remove('is-playing');
            if (!fallbackUsed && source.mp4 && video.src !== source.mp4) {
                fallbackUsed = true;
                video.src = source.mp4;
                if (motionAllowed() && !document.hidden && navigator.onLine) play();
            }
        });

        document.addEventListener('visibilitychange', () => {
            if (!document.hidden && motionAllowed() && navigator.onLine) {
                attach();
                if (video.paused) play();
            }
        });

        window.addEventListener('online', () => {
            if (!document.hidden && motionAllowed()) {
                attach();
                if (video.paused) play();
            }
        });

        window.addEventListener('bw-motion-changed', (event) => {
            if (event.detail?.reduced) {
                video.pause();
                video.classList.remove('is-playing');
            } else if (!document.hidden && motionAllowed() && navigator.onLine) {
                attach();
                play();
            }
        });

        osReducedMotion.addEventListener?.('change', () => {
            if (!motionAllowed()) {
                video.pause();
                video.classList.remove('is-playing');
            } else if (!document.hidden && navigator.onLine) {
                attach();
                play();
            }
        });

        if (motionAllowed() && navigator.onLine) {
            requestAnimationFrame(() => {
                attach();
                play();
            });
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
                if (motionAllowed() && !document.hidden && navigator.onLine) {
                    attach();
                    play();
                }
            }, 400);
        }, { passive: true });
    }
}
