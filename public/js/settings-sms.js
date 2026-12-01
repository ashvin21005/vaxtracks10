(function () {
    // Asks for confirmation (via the shared confirmation dialog) only when the live SMS gateway
    // is being switched from OFF to ON, because that starts spending SMS credits.
    const form = document.querySelector('[data-sms-settings-form]');
    const apiSwitch = form?.querySelector('[data-sms-api-switch]');
    if (!form || !apiSwitch) return;

    const initiallyOn = form.dataset.apiInitiallyOn === 'true';

    function syncConfirmation() {
        if (apiSwitch.checked && !initiallyOn) {
            const limit = form.querySelector('[name="daily_sms_limit"]')?.value || '0';
            form.dataset.confirmMessage = `Turn ON the live SMS API? Real reminders will be sent to guardians and SMS credits will be used (up to ${limit} messages per day).`;
            form.dataset.confirmLabel = 'Turn on live SMS';
        } else {
            delete form.dataset.confirmMessage;
            delete form.dataset.confirmLabel;
        }
    }

    apiSwitch.addEventListener('change', syncConfirmation);
    form.querySelector('[name="daily_sms_limit"]')?.addEventListener('input', syncConfirmation);
    syncConfirmation();
})();
