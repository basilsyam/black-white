document.querySelectorAll('[data-phone-field]').forEach((field) => {
    const region = field.querySelector('[data-phone-region]');
    const code = field.querySelector('[data-phone-code]');
    if (!region || !code) return;

    const sync = () => {
        code.value = region.selectedOptions[0]?.dataset.code || '';
    };

    region.addEventListener('change', sync);
    sync();
});

document.querySelectorAll('[data-copy-phone]').forEach((button) => {
    button.addEventListener('click', async () => {
        const text = button.dataset.copyPhone || '';
        let ok = false;
        if (navigator.clipboard && window.isSecureContext) {
            try { await navigator.clipboard.writeText(text); ok = true; } catch {}
        }
        if (!ok) {
            const ta = document.createElement('textarea');
            ta.value = text;
            ta.setAttribute('readonly', '');
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            try { ok = document.execCommand('copy'); } catch {}
            ta.remove();
        }
        if (ok) {
            const orig = button.textContent;
            button.textContent = '✓';
            setTimeout(() => { button.textContent = orig; }, 1500);
        }
    });
});
