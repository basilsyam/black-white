const hero = document.querySelector('[data-f01-hero]');
if (hero) {
    const video = hero.querySelector('video');
    const media = JSON.parse(video.dataset.media || '{}');
    const sourceSize = () => (matchMedia('(orientation: portrait)').matches
        ? (innerWidth <= 599 ? 'mobile' : 'tablet')
        : (innerWidth / innerHeight >= 2 ? 'ultrawide' : 'desktop'));

    let size = sourceSize();
    let source = media[size];
    let fallbackUsed = false;

    const motionAllowed = () => document.documentElement.dataset.reduceMotion !== '1';

    video.defaultMuted = true;
    video.muted = true;
    video.loop = true;
    video.playsInline = true;
    video.setAttribute('muted', '');
    video.setAttribute('playsinline', '');
    video.setAttribute('loop', '');

    const markPlaying = () => {
        if (motionAllowed() && !video.paused) {
            video.classList.add('is-playing');
        }
    };

    const play = () => {
        if (!motionAllowed()) {
            video.pause();
            video.classList.remove('is-playing');
            return;
        }
        const attempt = video.play();
        if (attempt && typeof attempt.then === 'function') {
            attempt.then(markPlaying).catch(() => {
                video.classList.remove('is-playing');
            });
        }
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
        video.addEventListener('playing', markPlaying);
        video.addEventListener('canplay', () => {
            if (motionAllowed() && video.paused) {
                play();
            }
        });
        video.addEventListener('timeupdate', () => {
            if (!video.classList.contains('is-playing') && !video.paused && video.readyState >= 2) {
                markPlaying();
            }
        });
        video.addEventListener('ended', () => {
            if (motionAllowed()) {
                video.currentTime = 0;
                play();
            }
        });

        video.addEventListener('error', () => {
            video.classList.remove('is-playing');
            if (!fallbackUsed && source.mp4 && video.src !== source.mp4) {
                fallbackUsed = true;
                video.src = source.mp4;
                video.load();
                if (motionAllowed() && !document.hidden) play();
            }
        });

        document.addEventListener('visibilitychange', () => {
            if (!document.hidden && motionAllowed()) {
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
            } else if (!document.hidden && motionAllowed()) {
                attach();
                play();
            }
        });

        const resumeOnInteract = () => {
            if (motionAllowed() && video.paused) {
                attach();
                play();
            }
        };
        window.addEventListener('pointerdown', resumeOnInteract, { once: true, passive: true });
        window.addEventListener('keydown', resumeOnInteract, { once: true, passive: true });

        if (motionAllowed()) {
            attach();
            play();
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
                if (motionAllowed() && !document.hidden) {
                    attach();
                    play();
                }
            }, 250);
        }, { passive: true });
    }
}
