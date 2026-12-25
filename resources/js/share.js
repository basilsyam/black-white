document.querySelectorAll('[data-share]').forEach((button) => {
    button.addEventListener('click', async () => {
        const url = button.dataset.shareUrl;
        if (navigator.share) {
            await navigator.share({ title: document.title, url });
            return;
        }
        await navigator.clipboard.writeText(url);
        button.textContent = '✓';
    });
});
