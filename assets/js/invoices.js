$(function () {
    function notify(type, msg, duration = 3800) {
        if (typeof showAjaxNotification === 'function') {
            showAjaxNotification(type, msg, duration);
        } else {
            alert(msg);
        }
    }

    function closeModalById(id) {
        const $modal = $('#' + id);
        if ($modal.length) {
            $modal.attr('hidden', true);
            $('body').css('overflow', '');
        }
    }

    // -------------------------------------------------------------------------
    // 1. Invoice List Page: Client-side Status & Search Filters
    // -------------------------------------------------------------------------
    const $rows = $('.js-inv-row');
    if ($rows.length || $('#invoiceStatusFilter').length) {
        let activeStatus = 'all';

        function applyInvoiceFilters() {
            const q = ($('#invoiceSearchInput').val() || '').trim().toLowerCase();
            let visible = 0;

            $rows.each(function () {
                const $tr     = $(this);
                const status  = String($tr.attr('data-status') || '');
                const hay     = String($tr.attr('data-search') || '');
                const okStat  = activeStatus === 'all' || status === activeStatus;
                const okQuery = q === '' || hay.indexOf(q) !== -1;

                if (okStat && okQuery) {
                    $tr.show();
                    visible++;
                } else {
                    $tr.hide();
                }
            });

            $('#invVisibleCount').text(visible);
        }

        $('#invoiceStatusFilter').on('click', '[data-inv-filter]', function () {
            $('#invoiceStatusFilter [data-inv-filter]').removeClass('active');
            $(this).addClass('active');
            activeStatus = $(this).attr('data-inv-filter') || 'all';
            applyInvoiceFilters();
        });

        $('#invoiceSearchInput').on('input', applyInvoiceFilters);
    }

    // -------------------------------------------------------------------------
    // 2. Invoice List Page: Manual "+ Generate Invoice" Modal
    // -------------------------------------------------------------------------
    $('#generateInvoiceForm').on('submit', function (e) {
        e.preventDefault();
        const $form = $(this);
        const $btn  = $form.find('button[type="submit"]');

        if (!$('#genInvWoSelect').val()) {
            notify('error', 'Please select an unbilled work order.');
            return;
        }

        if (typeof setButtonLoading === 'function') {
            setButtonLoading($btn, true, 'Generating...');
        }

        $.ajax({
            url: '/api/invoices/generate.php',
            method: 'POST',
            data: $form.serialize(),
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).done(res => {
            if (res && res.status === 'success' && res.invoice_id) {
                closeModalById('generateInvoiceModal');
                notify('success', res.message || 'Invoice generated.');
                setTimeout(() => {
                    window.location.href = '/pages/invoices/detail.php?id=' + encodeURIComponent(res.invoice_id);
                }, 450);
            } else {
                if (typeof handleAjaxResponseError === 'function') {
                    handleAjaxResponseError(res, $form, 'Could not generate invoice.');
                } else {
                    notify('error', (res && res.message) || 'Could not generate invoice.');
                }
                if (typeof setButtonLoading === 'function') {
                    setButtonLoading($btn, false);
                }
            }
        }).fail(xhr => {
            if (typeof handleAjaxNetworkFail === 'function') {
                handleAjaxNetworkFail(xhr, 'Network error while generating invoice.');
            }
            if (typeof setButtonLoading === 'function') {
                setButtonLoading($btn, false);
            }
        });
    });

    // -------------------------------------------------------------------------
    // 3. Invoice Detail Page: Draft Line Actions, Payment Settlement & PDF Email
    // -------------------------------------------------------------------------
    const $detailPage = $('#invoiceDetailPage');
    if (!$detailPage.length) return;

    const invoiceId = String($detailPage.attr('data-invoice-id') || '');

    // Add Draft Line Item (Fee / Discount / Labor)
    $('#addInvoiceLineForm').on('submit', function (e) {
        e.preventDefault();
        const $form = $(this);
        const $btn  = $form.find('button[type="submit"]');

        if (typeof setButtonLoading === 'function') {
            setButtonLoading($btn, true, 'Adding...');
        }

        $.ajax({
            url: '/api/invoices/line_item_action.php',
            method: 'POST',
            data: $form.serialize(),
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).done(res => {
            if (res && res.status === 'success') {
                notify('success', res.message || 'Line item added.');
                setTimeout(() => window.location.reload(), 500);
            } else {
                if (typeof handleAjaxResponseError === 'function') {
                    handleAjaxResponseError(res, $form, 'Could not add line item.');
                } else {
                    notify('error', (res && res.message) || 'Could not add line item.');
                }
                if (typeof setButtonLoading === 'function') {
                    setButtonLoading($btn, false);
                }
            }
        }).fail(xhr => {
            if (typeof handleAjaxNetworkFail === 'function') {
                handleAjaxNetworkFail(xhr, 'Network error.');
            }
            if (typeof setButtonLoading === 'function') {
                setButtonLoading($btn, false);
            }
        });
    });

    // Void individual Draft line item
    $(document).on('click', '.js-void-line', function () {
        const $btn   = $(this);
        const lineId = $btn.attr('data-line-id');
        if (!confirm('Void this draft line item and recalculate invoice totals?')) return;

        if (typeof setButtonLoading === 'function') {
            setButtonLoading($btn, true, 'Voiding...');
        }

        $.ajax({
            url: '/api/invoices/line_item_action.php',
            method: 'POST',
            data: {
                action: 'void_line',
                invoice_id: invoiceId,
                line_item_id: lineId
            },
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).done(res => {
            if (res && res.status === 'success') {
                notify('success', res.message || 'Line item voided.');
                setTimeout(() => window.location.reload(), 500);
            } else {
                notify('error', (res && res.message) || 'Failed to void line item.');
                if (typeof setButtonLoading === 'function') {
                    setButtonLoading($btn, false);
                }
            }
        }).fail(xhr => {
            if (typeof handleAjaxNetworkFail === 'function') {
                handleAjaxNetworkFail(xhr, 'Network error.');
            }
            if (typeof setButtonLoading === 'function') {
                setButtonLoading($btn, false);
            }
        });
    });

    // Issue Draft Invoice to Customer (Draft -> Unpaid)
    $('#issueInvoiceBtn').on('click', function () {
        const $btn = $(this);
        if (!confirm(`Issue Invoice ${invoiceId} as Unpaid? Draft editing will be locked and the customer will be notified to pay.`)) {
            return;
        }

        if (typeof setButtonLoading === 'function') {
            setButtonLoading($btn, true, 'Issuing...');
        }

        $.ajax({
            url: '/api/invoices/line_item_action.php',
            method: 'POST',
            data: {
                action: 'issue_invoice',
                invoice_id: invoiceId
            },
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).done(res => {
            if (res && res.status === 'success') {
                notify('success', res.message || 'Invoice issued.');
                setTimeout(() => window.location.reload(), 650);
            } else {
                notify('error', (res && res.message) || 'Failed to issue invoice.');
                if (typeof setButtonLoading === 'function') {
                    setButtonLoading($btn, false);
                }
            }
        }).fail(xhr => {
            if (typeof handleAjaxNetworkFail === 'function') {
                handleAjaxNetworkFail(xhr, 'Network error.');
            }
            if (typeof setButtonLoading === 'function') {
                setButtonLoading($btn, false);
            }
        });
    });

    // Settle Payment -> Generates PDF Receipt & Automatically Emails Copy to Customer
    $('#settlePaymentForm').on('submit', function (e) {
        e.preventDefault();
        const $form = $(this);
        const $btn  = $('#confirmSettleBtn');

        if (typeof setButtonLoading === 'function') {
            setButtonLoading($btn, true, 'Processing Payment & PDF...');
        }

        $.ajax({
            url: '/api/invoices/settle.php',
            method: 'POST',
            data: $form.serialize(),
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).done(res => {
            if (res && res.status === 'success') {
                closeModalById('settlePaymentModal');
                notify('success', res.message || 'Payment settled! PDF receipt ready.', 4500);
                setTimeout(() => window.location.reload(), 1000);
            } else {
                if (typeof handleAjaxResponseError === 'function') {
                    handleAjaxResponseError(res, $form, 'Payment settlement failed.');
                } else {
                    notify('error', (res && res.message) || 'Payment settlement failed.');
                }
                if (typeof setButtonLoading === 'function') {
                    setButtonLoading($btn, false);
                }
            }
        }).fail(xhr => {
            if (typeof handleAjaxNetworkFail === 'function') {
                handleAjaxNetworkFail(xhr, 'Network error during payment settlement.');
            }
            if (typeof setButtonLoading === 'function') {
                setButtonLoading($btn, false);
            }
        });
    });

    // Manually Re-send PDF Receipt Copy to Customer Email
    $('#emailReceiptBtn').on('click', function () {
        const $btn = $(this);

        if (typeof setButtonLoading === 'function') {
            setButtonLoading($btn, true, 'Sending PDF Email...');
        }

        $.ajax({
            url: '/api/invoices/email_receipt.php',
            method: 'POST',
            data: { invoice_id: invoiceId },
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).done(res => {
            if (res && res.status === 'success') {
                notify('success', res.message || 'PDF receipt emailed!', 4500);
            } else {
                notify('error', (res && res.message) || 'Could not email PDF receipt.', 4500);
            }
        }).fail(xhr => {
            if (typeof handleAjaxNetworkFail === 'function') {
                handleAjaxNetworkFail(xhr, 'Network error while emailing receipt.');
            }
        }).always(() => {
            if (typeof setButtonLoading === 'function') {
                setButtonLoading($btn, false);
            }
        });
    });
});
