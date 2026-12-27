document.querySelectorAll('[data-brand-ajax]').forEach((form) => {
    const status = document.querySelector('[data-brand-save-status]');
    const button = form.querySelector('button[type="submit"]');
    let saving = false;

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (saving || !form.reportValidity()) return;
        saving = true;
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        status.hidden = true;
        status.className = '';
        form.querySelectorAll('[aria-invalid="true"]').forEach((input) => input.removeAttribute('aria-invalid'));

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': form.querySelector('[name="_token"]').value },
                credentials: 'same-origin',
                cache: 'no-store',
            });
            const payload = response.status === 204 ? null : await response.json().catch(() => null);
            if (!response.ok) {
                const errors = payload?.errors || {};
                const [name, messages] = Object.entries(errors)[0] || [];
                const input = name ? form.elements.namedItem(name) : null;
                if (input instanceof HTMLElement) { input.setAttribute('aria-invalid', 'true'); input.focus(); }
                status.textContent = messages?.[0] || payload?.message || form.dataset.errorText;
                status.className = 'admin-alert admin-alert-error';
                status.hidden = false;
                if (!input) status.focus();
                return;
            }
            if (form.dataset.brandCreate === '1') {
                form.reset();
                form.querySelector('[name="name_en"]')?.focus();
            }
            status.textContent = form.dataset.successText;
            status.className = 'admin-alert admin-alert-success';
            status.hidden = false;
        } catch {
            status.textContent = form.dataset.networkText;
            status.className = 'admin-alert admin-alert-error';
            status.hidden = false;
            status.focus();
        } finally {
            saving = false;
            button.disabled = false;
            button.removeAttribute('aria-busy');
        }
    });
});
