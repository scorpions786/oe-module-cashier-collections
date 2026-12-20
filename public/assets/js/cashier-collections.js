(function () {
    'use strict';

    const root = document.getElementById('cashier-collections-app');
    if (!root) {
        return;
    }

    const printBtn = document.getElementById('btn-print');
    if (printBtn) {
        printBtn.addEventListener('click', function () {
            window.print();
        });
    }

    const csrfToken = root.dataset.csrfToken || '';
    const today = root.dataset.today || '';
    const ajaxUrl = root.dataset.ajaxUrl || 'ajax.php';
    const msgSaveFailed = root.dataset.msgSaveFailed || 'Save failed.';
    const msgNetworkError = root.dataset.msgNetworkError || 'Network error while saving.';
    const msgLoadFailed = root.dataset.msgLoadFailed || 'Unable to load record.';
    const msgDeleteConfirm = root.dataset.msgDeleteConfirm || 'Delete this collection record?';
    const msgDeleteFailed = root.dataset.msgDeleteFailed || 'Delete failed.';

    const form = document.getElementById('collection-form');
    const feedback = document.getElementById('form-feedback');
    if (!form || !feedback) {
        return;
    }

    function showFeedback(message, isError) {
        feedback.textContent = message;
        feedback.className = 'alert ' + (isError ? 'alert-danger' : 'alert-success');
    }

    function recalcCash() {
        let total = 0;
        document.querySelectorAll('.denom-input').forEach(function (input) {
            const qty = Math.max(0, parseFloat(input.value) || 0);
            const val = parseFloat(input.dataset.value) || 0;
            total += qty * val;
        });
        const totalEl = document.getElementById('col-total-cash');
        if (totalEl) {
            totalEl.value = total.toFixed(2);
        }
    }

    function resetForm() {
        form.reset();
        document.getElementById('col-id').value = '0';
        document.getElementById('col-date').value = today;
        recalcCash();
        feedback.className = 'alert d-none';
    }

    document.querySelectorAll('.denom-input').forEach(function (input) {
        input.addEventListener('input', recalcCash);
    });

    const newBtn = document.getElementById('btn-new');
    if (newBtn) {
        newBtn.addEventListener('click', resetForm);
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        const data = new FormData(form);
        data.set('action', 'save');
        data.set('csrf_token_form', csrfToken);

        fetch(ajaxUrl, { method: 'POST', body: data })
            .then(function (resp) { return resp.json(); })
            .then(function (payload) {
                if (!payload.ok) {
                    showFeedback(payload.error || msgSaveFailed, true);
                    return;
                }
                window.location.reload();
            })
            .catch(function () {
                showFeedback(msgNetworkError, true);
            });
    });

    document.querySelectorAll('.btn-edit').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const data = new FormData();
            data.set('action', 'get');
            data.set('id', btn.dataset.id || '0');
            data.set('csrf_token_form', csrfToken);

            fetch(ajaxUrl, { method: 'POST', body: data })
                .then(function (resp) { return resp.json(); })
                .then(function (payload) {
                    if (!payload.ok || !payload.data) {
                        showFeedback(payload.error || msgLoadFailed, true);
                        return;
                    }
                    const rec = payload.data;
                    document.getElementById('col-id').value = rec.id;
                    document.getElementById('col-date').value = rec.collected_date;
                    document.getElementById('col-cashier').value = rec.cashier_id;
                    document.getElementById('col-facility').value = rec.facility_id;
                    document.getElementById('col-total-card').value = rec.total_card;
                    document.getElementById('col-total-other').value = rec.total_other;
                    document.getElementById('col-remarks').value = rec.remarks || '';
                    document.querySelectorAll('.denom-input').forEach(function (input) {
                        const key = input.dataset.key;
                        input.value = (rec.denominations && rec.denominations[key] !== undefined)
                            ? rec.denominations[key]
                            : 0;
                    });
                    recalcCash();
                })
                .catch(function () {
                    showFeedback(msgNetworkError, true);
                });
        });
    });

    document.querySelectorAll('.btn-delete').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!window.confirm(msgDeleteConfirm)) {
                return;
            }
            const data = new FormData();
            data.set('action', 'delete');
            data.set('id', btn.dataset.id || '0');
            data.set('csrf_token_form', csrfToken);

            fetch(ajaxUrl, { method: 'POST', body: data })
                .then(function (resp) { return resp.json(); })
                .then(function (payload) {
                    if (!payload.ok) {
                        showFeedback(payload.error || msgDeleteFailed, true);
                        return;
                    }
                    window.location.reload();
                })
                .catch(function () {
                    showFeedback(msgNetworkError, true);
                });
        });
    });
})();
