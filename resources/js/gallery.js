document.querySelectorAll('[data-gallery]').forEach((gallery) => {
    const mainImg = gallery.querySelector('[data-gallery-main]');
    const thumbs = Array.from(gallery.querySelectorAll('[data-gallery-thumb]'));
    const prevBtn = gallery.querySelector('[data-gallery-prev]');
    const nextBtn = gallery.querySelector('[data-gallery-next]');
    const zoomBtn = gallery.querySelector('[data-gallery-zoom]');
    const dialog = gallery.querySelector('[data-gallery-dialog]');
    const dialogImg = gallery.querySelector('[data-gallery-dialog-img]');
    const closeBtn = gallery.querySelector('[data-gallery-close]');

    if (!mainImg || thumbs.length === 0) return;

    let current = 0;
    let touchStartX = 0;

    const show = (index) => {
        current = (index + thumbs.length) % thumbs.length;
        const thumb = thumbs[current];
        mainImg.src = thumb.dataset.detailSrc || mainImg.src;
        if (thumb.dataset.srcset) mainImg.srcset = thumb.dataset.srcset;
        mainImg.alt = thumb.dataset.alt || mainImg.alt;
        if (dialogImg) dialogImg.src = thumb.dataset.gallerySrc || mainImg.src;
        thumbs.forEach((btn, i) => btn.setAttribute('aria-current', i === current ? 'true' : 'false'));
    };

    thumbs.forEach((btn, i) => btn.addEventListener('click', () => show(i)));
    prevBtn?.addEventListener('click', () => show(current - 1));
    nextBtn?.addEventListener('click', () => show(current + 1));

    mainImg.addEventListener('error', () => {
        if (mainImg.dataset.fallback && mainImg.src !== mainImg.dataset.fallback) {
            mainImg.src = mainImg.dataset.fallback;
            mainImg.removeAttribute('srcset');
        }
    });

    gallery.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowLeft') show(current - 1);
        if (e.key === 'ArrowRight') show(current + 1);
        if (e.key === 'Escape' && dialog?.open) dialog.close();
    });

    mainImg.addEventListener('touchstart', (e) => {
        touchStartX = e.changedTouches[0]?.clientX ?? 0;
    }, { passive: true });

    mainImg.addEventListener('touchend', (e) => {
        const dx = (e.changedTouches[0]?.clientX ?? 0) - touchStartX;
        if (Math.abs(dx) > 40) show(dx > 0 ? current - 1 : current + 1);
    }, { passive: true });

    zoomBtn?.addEventListener('click', () => {
        if (dialog && dialogImg) {
            dialogImg.src = thumbs[current]?.dataset.gallerySrc || mainImg.src;
            dialog.showModal();
        }
    });

    closeBtn?.addEventListener('click', () => dialog?.close());
});
