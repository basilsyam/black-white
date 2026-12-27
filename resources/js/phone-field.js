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
        try { await navigator.clipboard.writeText(button.dataset.copyPhone); }
        catch { /* The visible number and call link remain available. */ }
    });
});
