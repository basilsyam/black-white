const initAlerts = () => {
    document.addEventListener('click', (event) => {
        const dismissBtn = event.target.closest('[data-bw-alert-dismiss]');
        if (!dismissBtn) {
            return;
        }
        const alertBox = dismissBtn.closest('[data-bw-alert]');
        if (alertBox) {
            alertBox.remove();
        }
    });

    const dialog = document.querySelector('[data-bw-confirm-dialog]');
    const messageEl = dialog ? dialog.querySelector('[data-bw-confirm-message]') : null;
    const okBtn = dialog ? dialog.querySelector('[data-bw-confirm-ok]') : null;
    const cancelBtn = dialog ? dialog.querySelector('[data-bw-confirm-cancel]') : null;
    const toastRegion = document.querySelector('[data-bw-toast-region]');

    const toast = (type, message) => {
        if (!message) {
            return;
        }
        const normalized = ['success', 'error', 'warning', 'info'].includes(type) ? type : 'info';
        if (!toastRegion) {
            return;
        }
        // Deduplicate identical active toast messages
        const duplicate = Array.from(toastRegion.querySelectorAll('.bw-toast')).find(
            (item) => item.dataset.bwToastMsg === message && item.dataset.bwToastType === normalized
        );
        if (duplicate) {
            return;
        }

        const el = document.createElement('div');
        el.className = `bw-alert bw-alert--${normalized} bw-toast`;
        el.dataset.bwToastMsg = message;
        el.dataset.bwToastType = normalized;
        el.setAttribute('role', normalized === 'error' || normalized === 'warning' ? 'alert' : 'status');

        const textSpan = document.createElement('span');
        textSpan.className = 'bw-toast__text';
        textSpan.textContent = message;

        const closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'bw-close-clean bw-toast__close';
        closeBtn.setAttribute('aria-label', document.body?.dataset?.f19Dismiss || 'Close');
        closeBtn.innerHTML = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6L6 18M6 6l12 12"/></svg>';

        el.appendChild(textSpan);
        el.appendChild(closeBtn);
        toastRegion.appendChild(el);

        const duration = normalized === 'error' ? 8000 : 4500;
        const timer = window.setTimeout(() => el.remove(), duration);
        closeBtn.addEventListener('click', () => {
            window.clearTimeout(timer);
            el.remove();
        });
    };

    const confirmAction = (message, triggerEl = null) => {
        if (!dialog || !messageEl || !okBtn || !cancelBtn) {
            return Promise.resolve(window.confirm(message));
        }

        const previousFocus = triggerEl && typeof triggerEl.focus === 'function'
            ? triggerEl
            : document.activeElement;

        messageEl.textContent = message;

        return new Promise((resolve) => {
            let settled = false;
            const cleanup = (result) => {
                if (settled) {
                    return;
                }
                settled = true;
                okBtn.removeEventListener('click', onOk);
                cancelBtn.removeEventListener('click', onCancel);
                dialog.removeEventListener('cancel', onDialogCancel);
                if (typeof dialog.close === 'function' && dialog.open) {
                    dialog.close();
                } else {
                    dialog.removeAttribute('open');
                }
                if (previousFocus && typeof previousFocus.focus === 'function') {
                    window.requestAnimationFrame(() => previousFocus.focus());
                }
                resolve(result);
            };

            const onOk = () => cleanup(true);
            const onCancel = () => cleanup(false);
            const onDialogCancel = (e) => {
                e.preventDefault();
                cleanup(false);
            };

            okBtn.addEventListener('click', onOk);
            cancelBtn.addEventListener('click', onCancel);
            dialog.addEventListener('cancel', onDialogCancel);

            if (typeof dialog.showModal === 'function') {
                dialog.showModal();
            } else {
                dialog.setAttribute('open', '');
            }
            cancelBtn.focus();
        });
    };

    window.bwAlerts = { toast, confirm: confirmAction };

    document.addEventListener('submit', async (event) => {
        const form = event.target.closest('form[data-confirm], form[data-confirm-message]');
        if (!form || form.dataset.bwConfirmed === '1') {
            return;
        }
        const msg = form.dataset.confirm || form.dataset.confirmMessage;
        if (!msg) {
            return;
        }
        event.preventDefault();
        event.stopImmediatePropagation();
        const ok = await confirmAction(msg, event.submitter || form);
        if (ok) {
            form.dataset.bwConfirmed = '1';
            form.submit();
        }
    }, true);
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAlerts);
} else {
    initAlerts();
}
