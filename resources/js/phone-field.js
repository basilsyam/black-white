document.querySelectorAll('[data-phone-field]').forEach((field) => {
    const search = field.querySelector('[data-phone-search]');
    const region = field.querySelector('[data-phone-region]');
    const code = field.querySelector('[data-phone-code]');
    const options = [...region.options];
    const sync = () => { code.value = region.selectedOptions[0]?.dataset.code || ''; };

    search.addEventListener('input', () => {
        const query = search.value.trim().toLocaleLowerCase();
        for (const option of options) {
            option.hidden = Boolean(query) && !option.textContent.toLocaleLowerCase().includes(query) && !option.value.toLocaleLowerCase().includes(query);
        }
        region.size = query ? Math.min(7, options.filter(option => !option.hidden).length || 1) : 1;
    });
    region.addEventListener('change', () => { sync(); region.size = 1; search.value = ''; options.forEach(option => { option.hidden = false; }); });
    sync();
});

document.querySelectorAll('[data-copy-phone]').forEach((button) => {
    button.addEventListener('click', async () => {
        try { await navigator.clipboard.writeText(button.dataset.copyPhone); }
        catch { /* The visible number and call link remain available. */ }
    });
});
