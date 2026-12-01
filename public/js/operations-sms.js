(function () {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const STATUS_LABELS = { SENT: 'Sent', PENDING: 'Scheduled', FAILED: 'Undelivered', MISSING: 'Not created' };
    const STATUS_CLASSES = { SENT: 'status-good', PENDING: 'status-warning', FAILED: 'status-danger', MISSING: 'status-neutral' };
    const ALL_STATUS_CLASSES = Object.values(STATUS_CLASSES);
    const feedback = document.querySelector('[data-sms-feedback]');
    const bulkForm = document.querySelector('[data-sms-bulk-send-form]');
    const bulkButton = bulkForm?.querySelector('[data-sms-bulk-send-button]');
    const dialog = document.querySelector('[data-sms-manage-dialog]');
    const stageCards = dialog?.querySelector('[data-sms-stage-cards]');
    const stageTemplate = document.querySelector('[data-sms-stage-template]');
    const modalFeedback = dialog?.querySelector('[data-sms-modal-feedback]');
    const recordAllButton = dialog?.querySelector('[data-sms-record-all]');
    let activeManageButton = null;
    let modalBusy = false;

    function announce(message) {
        if (feedback) feedback.textContent = message;
    }

    function formatDateTime(value) {
        if (!value) return '';
        const date = new Date(value);
        if (Number.isNaN(date.getTime())) return '';
        return date.toLocaleString('en-PH', {
            month: 'short', day: '2-digit', year: 'numeric', hour: 'numeric', minute: '2-digit',
        });
    }

    function updateSummaryCount(previousStatus, nextStatus) {
        if (previousStatus === nextStatus) return;

        [previousStatus, nextStatus].forEach((status, index) => {
            if (!['SENT', 'PENDING', 'FAILED'].includes(status)) return;
            const count = document.querySelector(`[data-sms-count="${status.toLowerCase()}"]`);
            if (!count) return;

            const value = Number.parseInt(count.textContent, 10) || 0;
            count.textContent = String(Math.max(0, value + (index === 0 ? -1 : 1)));
        });
    }

    function updateNextAction(row) {
        const nextNotification = Array.from(row.querySelectorAll('[data-status-pill][data-notification-id]'))
            .filter((pill) => pill.dataset.notificationId && ['PENDING', 'FAILED'].includes(pill.dataset.status))
            .sort((first, second) => Number(second.dataset.reminderDays) - Number(first.dataset.reminderDays))[0];
        const checkbox = row.querySelector('[data-sms-bulk-checkbox]');
        const nextForm = row.querySelector('[data-sms-next-form]');
        const nextButton = nextForm?.querySelector('button[type="submit"]');

        if (nextButton) {
            nextButton.disabled = !nextNotification;
            nextButton.textContent = nextNotification?.dataset.status === 'FAILED'
                ? 'Retry Next SMS'
                : 'Send Next SMS';
        }
        if (nextForm && nextNotification) {
            nextForm.action = nextNotification.dataset.status === 'FAILED'
                ? nextNotification.dataset.resendUrl
                : nextNotification.dataset.sendUrl;
        }
        if (checkbox) {
            checkbox.checked = false;
            checkbox.disabled = !nextNotification;
            checkbox.value = nextNotification?.dataset.notificationId || '';
        }
    }

    function readGroup(button) {
        try {
            return JSON.parse(button.dataset.smsGroup || '{}');
        } catch {
            return null;
        }
    }

    // Keeps the row's "Manage Reminders" data in step with any change made from the table or the modal.
    function updateGroupData(row, notification) {
        const manageButton = row?.querySelector('[data-sms-manage]');
        const group = manageButton ? readGroup(manageButton) : null;
        const stage = group?.stages?.find((item) => String(item.id) === String(notification.id));
        if (!stage) return;

        stage.status = notification.status;
        stage.failure_reason = notification.failure_reason ?? null;
        if (notification.status === 'SENT') {
            stage.sent_at = notification.sent_at || stage.sent_at || new Date().toISOString();
        } else {
            stage.sent_at = null;
        }
        manageButton.dataset.smsGroup = JSON.stringify(group);
        if (manageButton === activeManageButton) renderModal();
    }

    function updateNotification(notification) {
        const id = String(notification.id);
        const badge = Array.from(document.querySelectorAll('[data-status-pill]'))
            .find((item) => item.dataset.notificationId === id);
        if (!badge) return;

        const previousStatus = badge.dataset.status;
        badge.dataset.status = notification.status;
        badge.classList.remove(...ALL_STATUS_CLASSES);
        badge.classList.add(STATUS_CLASSES[notification.status] || 'status-neutral');
        badge.textContent = `${notification.reminder_days}d: ${STATUS_LABELS[notification.status] || notification.status}`;
        badge.title = badge.dataset.stageLabel + (notification.failure_reason ? `: ${notification.failure_reason}` : '');
        updateSummaryCount(previousStatus, notification.status);

        const row = badge.closest('[data-sms-row]');
        if (row) {
            updateNextAction(row);
            updateGroupData(row, notification);
        }
        updateBulkButton();
    }

    async function requestJson(url, method, payload) {
        const options = {
            method,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
        };
        if (payload) {
            options.headers['Content-Type'] = 'application/json';
            options.body = JSON.stringify(payload);
        }

        const response = await fetch(url, options);
        const result = await response.json().catch(() => null);
        if (!response.ok || !result) {
            const validationMessage = result?.errors
                ? Object.values(result.errors).flat()[0]
                : null;
            throw new Error(validationMessage || result?.message || 'The SMS request failed. Please try again.');
        }

        return result;
    }

    function updateBulkButton() {
        if (!bulkButton) return;
        const selected = Array.from(document.querySelectorAll('[data-sms-bulk-checkbox]'))
            .filter((checkbox) => checkbox.checked && !checkbox.disabled).length;
        bulkButton.disabled = selected === 0;
        bulkButton.textContent = selected > 0 ? `Send Next Reminder (${selected})` : 'Send Next Reminder';
    }

    // ----- Manage Reminders modal -----

    function setContext(group) {
        dialog.querySelectorAll('[data-sms-ctx]').forEach((element) => {
            element.textContent = group[element.dataset.smsCtx] ?? '—';
        });
    }

    function stageMeta(stage) {
        if (stage.status === 'MISSING') return 'No reminder was created for this stage.';
        if (stage.status === 'SENT') {
            const sentAt = formatDateTime(stage.sent_at);
            return sentAt ? `Sent ${sentAt}` : 'Sent';
        }
        if (stage.status === 'FAILED') {
            return stage.failure_reason ? `Undelivered: ${stage.failure_reason}` : 'Undelivered';
        }
        return `Scheduled for ${stage.reminder_date}`;
    }

    function renderModal() {
        if (!dialog || !stageCards || !stageTemplate || !activeManageButton) return;
        const group = readGroup(activeManageButton);
        if (!group) return;

        setContext(group);
        stageCards.replaceChildren();
        group.stages.forEach((stage) => {
            const card = stageTemplate.content.firstElementChild.cloneNode(true);
            const badge = card.querySelector('[data-stage-badge]');
            const exists = Boolean(stage.id);

            card.dataset.stageDays = String(stage.days);
            card.querySelector('[data-stage-title]').textContent = stage.label;
            card.querySelector('[data-stage-date]').textContent = `Reminder date: ${stage.reminder_date}`;
            badge.textContent = STATUS_LABELS[stage.status] || stage.status;
            badge.classList.add(STATUS_CLASSES[stage.status] || 'status-neutral');
            card.querySelector('[data-stage-meta]').textContent = stageMeta(stage);

            const disabled = {
                send: !exists || stage.status === 'SENT',
                record: !exists || stage.status === 'SENT',
                failed: !exists || stage.status === 'FAILED',
                reset: !exists || stage.status === 'PENDING',
            };
            card.querySelectorAll('[data-stage-action]').forEach((button) => {
                button.disabled = modalBusy || disabled[button.dataset.stageAction];
                if (button.dataset.stageAction === 'send') {
                    button.textContent = stage.status === 'FAILED' ? 'Resend SMS Now' : 'Send SMS Now';
                }
            });
            stageCards.append(card);
        });

        if (recordAllButton) {
            recordAllButton.disabled = modalBusy || !group.stages.some((stage) => stage.id && stage.status !== 'SENT');
        }
    }

    async function runStageAction(stage, action) {
        if (action === 'send') {
            return requestJson(stage.status === 'FAILED' ? stage.resend_url : stage.send_url, 'POST');
        }
        const status = { record: 'SENT', failed: 'FAILED', reset: 'PENDING' }[action];
        return requestJson(stage.update_url, 'PATCH', { status });
    }

    async function withModalBusy(work) {
        modalBusy = true;
        dialog.setAttribute('aria-busy', 'true');
        renderModal();
        try {
            await work();
        } catch (error) {
            if (modalFeedback) modalFeedback.textContent = error.message;
        } finally {
            modalBusy = false;
            dialog.removeAttribute('aria-busy');
            renderModal();
        }
    }

    document.addEventListener('click', (event) => {
        const manageButton = event.target.closest('[data-sms-manage]');
        if (manageButton && dialog) {
            activeManageButton = manageButton;
            if (modalFeedback) modalFeedback.textContent = '';
            renderModal();
            dialog.showModal();
            return;
        }

        const actionButton = event.target.closest('[data-stage-action]');
        if (actionButton && dialog?.contains(actionButton) && activeManageButton) {
            const days = Number(actionButton.closest('[data-stage-days]')?.dataset.stageDays);
            const stage = readGroup(activeManageButton)?.stages?.find((item) => item.days === days);
            if (!stage?.id) return;

            withModalBusy(async () => {
                const result = await runStageAction(stage, actionButton.dataset.stageAction);
                updateNotification(result.notification);
                if (modalFeedback) modalFeedback.textContent = result.message;
                announce(result.message);
            });
        }
    });

    recordAllButton?.addEventListener('click', () => {
        if (!activeManageButton) return;
        const remaining = (readGroup(activeManageButton)?.stages || []).filter((stage) => stage.id && stage.status !== 'SENT');
        if (remaining.length === 0) return;

        withModalBusy(async () => {
            for (const stage of remaining) {
                const result = await runStageAction(stage, 'record');
                updateNotification(result.notification);
            }
            const message = `${remaining.length} reminder stage(s) recorded without sending SMS.`;
            if (modalFeedback) modalFeedback.textContent = message;
            announce(message);
        });
    });

    dialog?.addEventListener('close', () => {
        activeManageButton = null;
    });

    // ----- Table actions -----

    // Delegated listeners, so rows replaced by the live search keep working.
    document.addEventListener('change', (event) => {
        if (event.target.matches?.('[data-sms-bulk-checkbox]')) updateBulkButton();
    });

    document.addEventListener('submit', async (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.matches('form[data-sms-send-form]')) return;
        event.preventDefault();
        const submitter = event.submitter;
        if (submitter) submitter.disabled = true;
        form.setAttribute('aria-busy', 'true');

        try {
            const result = await requestJson(form.action, 'POST');
            updateNotification(result.notification);
            announce(result.message);
        } catch (error) {
            announce(error.message);
        } finally {
            form.removeAttribute('aria-busy');
            const row = form.closest('[data-sms-row]');
            if (row) updateNextAction(row);
            updateBulkButton();
        }
    });

    document.addEventListener('sms:results-updated', () => {
        if (dialog?.open) dialog.close();
        updateBulkButton();
    });

    bulkForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const notificationIds = new FormData(bulkForm).getAll('notification_ids[]');
        if (notificationIds.length === 0) {
            announce('Select at least one vaccination visit with an unsent reminder.');
            return;
        }

        if (bulkButton) bulkButton.disabled = true;
        bulkForm.setAttribute('aria-busy', 'true');
        try {
            const result = await requestJson(bulkForm.action, 'POST', { notification_ids: notificationIds });
            result.notifications.forEach(updateNotification);
            announce(result.message);
        } catch (error) {
            announce(error.message);
        } finally {
            bulkForm.removeAttribute('aria-busy');
            updateBulkButton();
        }
    });

    updateBulkButton();
})();
