<div class="bw-toast-region" data-bw-toast-region aria-live="polite" aria-atomic="true"></div>
<dialog
    id="bw-confirm-dialog"
    class="bw-confirm-dialog"
    role="alertdialog"
    aria-modal="true"
    aria-labelledby="bw-confirm-title"
    aria-describedby="bw-confirm-message"
    data-bw-confirm-dialog
>
    <div class="bw-confirm-dialog__box">
        <h2 id="bw-confirm-title" class="bw-confirm-dialog__title">{{ __('ui.alerts.confirm_title') }}</h2>
        <p id="bw-confirm-message" class="bw-confirm-dialog__message" data-bw-confirm-message></p>
        <div class="bw-confirm-dialog__actions">
            <button type="button" class="bw-btn bw-btn--secondary" data-bw-confirm-cancel>{{ __('ui.alerts.confirm_cancel') }}</button>
            <button type="button" class="bw-btn bw-btn--primary" data-bw-confirm-ok>{{ __('ui.alerts.confirm_ok') }}</button>
        </div>
    </div>
</dialog>
