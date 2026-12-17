document.querySelectorAll('[data-banner-slider]').forEach((slider) => {
    const slides = Array.from(slider.querySelectorAll('[data-banner-slide]'));
    if (slides.length <= 1) return;

    const prevBtn = slider.querySelector('[data-banner-prev]');
    const nextBtn = slider.querySelector('[data-banner-next]');
    const dots = Array.from(slider.querySelectorAll('[data-banner-dot]'));
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const intervalMs = Number(slider.dataset.interval || 3000);

    let index = 0;
    let timer = null;
    let touchStartX = 0;

    const go = (nextIndex) => {
        index = (nextIndex + slides.length) % slides.length;
        slides.forEach((slide, i) => {
            slide.hidden = i !== index;
        });
        dots.forEach((dot, i) => dot.setAttribute('aria-current', i === index ? 'true' : 'false'));
    };

    const stop = () => {
        if (timer !== null) {
            clearInterval(timer);
            timer = null;
        }
    };

    const start = () => {
        if (reducedMotion || document.hidden || timer !== null) return;
        timer = setInterval(() => go(index + 1), intervalMs);
    };

    prevBtn?.addEventListener('click', () => { stop(); go(index - 1); });
    nextBtn?.addEventListener('click', () => { stop(); go(index + 1); });
    dots.forEach((dot, i) => dot.addEventListener('click', () => { stop(); go(i); }));

    slider.addEventListener('mouseenter', stop);
    slider.addEventListener('mouseleave', start);
    slider.addEventListener('focusin', stop);
    slider.addEventListener('focusout', start);

    slider.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowLeft') { stop(); go(index - 1); }
        if (e.key === 'ArrowRight') { stop(); go(index + 1); }
    });

    slider.addEventListener('touchstart', (e) => {
        touchStartX = e.changedTouches[0]?.clientX ?? 0;
        stop();
    }, { passive: true });

    slider.addEventListener('touchend', (e) => {
        const dx = (e.changedTouches[0]?.clientX ?? 0) - touchStartX;
        if (Math.abs(dx) > 40) go(dx > 0 ? index - 1 : index + 1);
    }, { passive: true });

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) stop();
        else start();
    });

    start();
});
