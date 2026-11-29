(function () {
    const page = document.querySelector('[data-inventory-page]');
    const thresholds = page ? JSON.parse(page.dataset.thresholds || '{}') : {};
    const existingBatches = page ? JSON.parse(page.dataset.existingBatches || '{}') : {};
    const allocationForm = document.querySelector('[data-allocation-form]');
    const vaccineSelect = document.querySelector('[data-inventory-vaccine]');
    const stationSelect = document.querySelector('[data-inventory-station]');
    const thresholdInput = document.querySelector('[data-inventory-threshold]');
    const batchInput = document.querySelector('[data-inventory-batch]');
    const receiptForm = document.querySelector('[data-inventory-receipt-form]');

    function pairKey(stationId, vaccineId) {
        return `${stationId}:${vaccineId}`;
    }

    function normalizedCode(value) {
        return String(value || 'VACCINE').trim().replace(/[^a-z0-9]+/gi, '_').replace(/^_+|_+$/g, '').toUpperCase();
    }

    function batchSuggestion(code, stationId) {
        if (!code || !stationId) return '';
        const now = new Date();
        const quarter = Math.floor(now.getMonth() / 3) + 1;
        const base = `CHO-TAC-${now.getFullYear()}Q${quarter}-${normalizedCode(code)}-${stationId}`;
        const existing = existingBatches[pairKey(stationId, vaccineSelect?.selectedOptions[0]?.dataset.vaccineId || '')] || [];
        let candidate = base;
        let suffix = 2;
        while (existing.includes(candidate)) {
            candidate = `${base}-${suffix}`;
            suffix += 1;
        }
        return candidate;
    }

    function syncReceiptFields() {
        const stationId = stationSelect?.value;
        const vaccineOption = vaccineSelect?.selectedOptions[0];
        const vaccineId = vaccineOption?.dataset.vaccineId;
        const vaccineCode = vaccineOption?.dataset.vaccineCode;
        const pair = pairKey(stationId, vaccineId);

        if (thresholdInput && thresholds[pair]) {
            thresholdInput.value = String(thresholds[pair].threshold);
        }

        if (batchInput && !batchInput.dataset.manuallyEdited) {
            batchInput.value = batchSuggestion(vaccineCode, stationId);
        }
    }

    vaccineSelect?.addEventListener('change', syncReceiptFields);
    stationSelect?.addEventListener('change', syncReceiptFields);

    batchInput?.addEventListener('input', () => {
        batchInput.dataset.manuallyEdited = 'true';
    });

    receiptForm?.addEventListener('submit', (event) => {
        if (!batchInput?.value.trim()) {
            event.preventDefault();
            batchInput.focus();
            batchInput.setCustomValidity('Enter a batch number.');
            batchInput.reportValidity();
        } else {
            batchInput.setCustomValidity('');
        }
    });

    document.querySelectorAll('[data-inventory-quick-add]').forEach((form) => {
        const batchInput = form.querySelector('[data-batch-number]');
        const code = batchInput?.dataset.vaccineCode;
        const stationId = batchInput?.dataset.stationId;
        const pair = pairKey(stationId, batchInput?.dataset.vaccineId || '');
        const existing = existingBatches[pair] || [];
        if (batchInput && code && stationId) {
            const now = new Date();
            const quarter = Math.floor(now.getMonth() / 3) + 1;
            const base = `CHO-TAC-${now.getFullYear()}Q${quarter}-${normalizedCode(code)}-${stationId}`;
            let candidate = base;
            let suffix = 2;
            while (existing.includes(candidate)) {
                candidate = `${base}-${suffix}`;
                suffix += 1;
            }
            batchInput.value = candidate;
        }

        form.querySelector('[data-fill-quantity]')?.addEventListener('click', (event) => {
            const quantity = form.querySelector('[data-quick-quantity]');
            quantity.value = event.currentTarget.dataset.fillQuantity;
            quantity.focus();
        });
    });

    document.querySelector('[data-dismiss-prefill]')?.addEventListener('click', () => {
        document.querySelector('[data-prefill-banner]')?.remove();
    });

    if (allocationForm?.classList.contains('inventory-prefill-highlight')) {
        window.addEventListener('load', () => {
            allocationForm.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }, { once: true });
    }

    syncReceiptFields();
})();
