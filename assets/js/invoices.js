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

    function formatClock(totalSeconds) {
        const sec = Math.max(0, Math.floor(totalSeconds));
        const m   = String(Math.floor(sec / 60)).padStart(2, '0');
        const s   = String(sec % 60).padStart(2, '0');
        return `${m}:${s}`;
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
    // 3. Invoice Detail Page: Draft Line Actions & Resend PDF Email
    // -------------------------------------------------------------------------
    const $detailPage = $('#invoiceDetailPage');
    if (!$detailPage.length) return;

    const invoiceId = String($detailPage.attr('data-invoice-id') || '');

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
            data: { action: 'void_line', invoice_id: invoiceId, line_item_id: lineId },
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

    $(document).on('click', '.js-zero-bill-btn', function () {
        notify('error', 'The bill amount cannot be RM 0.00. Please add billable parts, labor, or fees before sending or settling this invoice.', 4500);
    });

    $('#issueInvoiceBtn').on('click', function () {
        const $btn       = $(this);
        const grandTotal = parseFloat($detailPage.attr('data-grand-total')) || 0;

        if (grandTotal <= 0) {
            notify('error', 'The bill amount cannot be RM 0.00. Please add billable parts, labor, or fees before sending to the customer.', 4500);
            return;
        }

        if (!confirm(`Issue Invoice ${invoiceId} as Unpaid? Draft editing will be locked and the customer will be notified to pay.`)) {
            return;
        }

        if (typeof setButtonLoading === 'function') {
            setButtonLoading($btn, true, 'Issuing...');
        }

        $.ajax({
            url: '/api/invoices/line_item_action.php',
            method: 'POST',
            data: { action: 'issue_invoice', invoice_id: invoiceId },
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

    // -------------------------------------------------------------------------
    // 4. Real-World Multi-Method Payment Gateway Checkout Modal
    // -------------------------------------------------------------------------
    const $gwRoot = $('#paymentGatewayRoot');
    if (!$gwRoot.length) return;

    const invoiceAmount = parseFloat($gwRoot.attr('data-amount')) || 0;

    let tngTxId          = null;
    let tngTotalTtl      = 300;
    let tngRemaining     = 0;
    let tngClockInterval = null;
    let tngPollInterval  = null;
    let cardOtpInterval  = null;
    let fpxInterval      = null;

    function stopTngTimers() {
        if (tngClockInterval) { clearInterval(tngClockInterval); tngClockInterval = null; }
        if (tngPollInterval)  { clearInterval(tngPollInterval);  tngPollInterval  = null; }
    }

    function stopAllPaymentTimers() {
        stopTngTimers();
        if (cardOtpInterval) { clearInterval(cardOtpInterval); cardOtpInterval = null; }
        if (fpxInterval)     { clearInterval(fpxInterval);     fpxInterval     = null; }
    }

    // Stop timers if modal is closed
    $(document).on('click', '[data-close-modal="settlePaymentModal"]', stopAllPaymentTimers);
    $('#settlePaymentModal').on('click', function (e) {
        if (e.target === this && window._pistonModalMousedownTarget === this) stopAllPaymentTimers();
    });

    // Method Tab Switcher
    $('.pay-method-tab').on('click', function () {
        const target = $(this).attr('data-pay-tab');
        $('.pay-method-tab').removeClass('active');
        $(this).addClass('active');
        $('.pay-panel').attr('hidden', true);
        $('#payPanel_' + target).removeAttr('hidden');
    });

    /* =====================================================================
       A. Touch 'n Go eWallet (5-Min Dynamic QR + Live Countdown + Polling)
       ===================================================================== */
    function markTngExpired(msg) {
        stopTngTimers();
        $('#tngCountdownClock').text('00:00');
        $('#tngProgressBar').css({ width: '0%', backgroundColor: '#ff4444' });
        $('#tngQrCanvas').addClass('is-expired');
        $('#tngExpiredOverlay').removeAttr('hidden');
        $('#tngPollStatus').text(msg || 'QR Expired (5:00 elapsed)').css('color', '#ff4444');
        $('#tngSandboxActions').attr('hidden', true);
    }

    function renderTngQrCode(payloadText) {
        const container = document.getElementById('tngQrCanvas');
        if (!container) return;
        container.innerHTML = '';
        $('#tngQrCanvas').removeClass('is-expired');

        if (typeof QRCode === 'function') {
            new QRCode(container, {
                text: payloadText,
                width: 196,
                height: 196,
                colorDark: '#000000',
                colorLight: '#ffffff',
                correctLevel: QRCode.CorrectLevel.M
            });
        } else {
            container.innerHTML = `<div style="padding:16px;color:#111;font-size:0.75rem;word-break:break-all;">QR Payload Ready:<br>${payloadText}</div>`;
        }
    }

    function pollTngStatus() {
        if (!tngTxId) return;
        $.getJSON('/api/payments/status.php', { tx_id: tngTxId }, function (res) {
            if (!res || res.status !== 'success') return;

            if (typeof res.remaining_seconds === 'number') {
                tngRemaining = res.remaining_seconds;
            }

            if (res.tx_status === 'Succeeded' || res.invoice_status === 'Paid') {
                stopAllPaymentTimers();
                $('#tngPollStatus').text('Payment Received! Issuing Receipt...').css('color', '#4ade80');
                closeModalById('settlePaymentModal');
                notify('success', 'Touch \'n Go eWallet payment received! Generating PDF receipt...', 4500);
                setTimeout(() => window.location.reload(), 900);
            } else if (res.tx_status === 'Expired') {
                markTngExpired('Expired — generate a fresh QR');
            } else if (res.tx_status === 'Failed') {
                markTngExpired('Payment cancelled in TNG app');
            }
        });
    }

    function startTngQrSession($triggerBtn) {
        stopTngTimers();
        if (typeof setButtonLoading === 'function' && $triggerBtn) {
            setButtonLoading($triggerBtn, true, 'Generating QR...');
        }

        $.ajax({
            url: '/api/payments/create_intent.php',
            method: 'POST',
            data: { invoice_id: invoiceId, channel: 'tng_qr' },
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).done(res => {
            if (!res || res.status !== 'success') {
                notify('error', (res && res.message) || 'Failed to generate Touch \'n Go QR.');
                return;
            }

            tngTxId      = res.tx_id;
            tngTotalTtl  = Number(res.expires_in) || 300;
            tngRemaining = tngTotalTtl;

            $('#tngInitView').attr('hidden', true);
            $('#tngQrView').removeAttr('hidden');
            $('#tngExpiredOverlay').attr('hidden', true);
            $('#tngSandboxActions').removeAttr('hidden');
            $('#tngRefLabel').text(res.gateway_ref || res.tx_id);
            $('#tngPollStatus').text('Waiting for scan...').css('color', '#ffbc0d');
            $('#tngMobileOpenLink').attr('href', res.mobile_url || '#');

            renderTngQrCode(res.qr_payload || res.mobile_url || res.gateway_ref);

            function tickTng() {
                $('#tngCountdownClock').text(formatClock(tngRemaining));
                const pct = Math.max(0, Math.min(100, (tngRemaining / tngTotalTtl) * 100));
                const barColor = tngRemaining <= 30 ? '#ff4444' : (tngRemaining <= 60 ? '#fb923c' : '#3b82f6');
                $('#tngProgressBar').css({ width: pct + '%', backgroundColor: barColor });

                if (tngRemaining <= 0) {
                    markTngExpired('Expired (5:00 limit reached)');
                    pollTngStatus();
                    return;
                }
                tngRemaining--;
            }

            tickTng();
            tngClockInterval = setInterval(tickTng, 1000);
            tngPollInterval  = setInterval(pollTngStatus, 3000);
            notify('success', res.message || 'Touch \'n Go QR ready (valid for 5 minutes).');
        }).fail(xhr => {
            if (typeof handleAjaxNetworkFail === 'function') {
                handleAjaxNetworkFail(xhr, 'Network error generating QR.');
            }
        }).always(() => {
            if (typeof setButtonLoading === 'function' && $triggerBtn) {
                setButtonLoading($triggerBtn, false);
            }
        });
    }

    $('#generateTngQrBtn, #regenTngQrBtn').on('click', function () {
        startTngQrSession($(this));
    });

    $('#tngSimulateApproveBtn').on('click', function () {
        if (!tngTxId) return;
        const $btn = $(this);
        if (typeof setButtonLoading === 'function') {
            setButtonLoading($btn, true, 'Verifying TNG...');
        }

        $.ajax({
            url: '/api/payments/confirm.php',
            method: 'POST',
            data: { tx_id: tngTxId },
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).done(res => {
            if (res && res.status === 'success') {
                stopAllPaymentTimers();
                closeModalById('settlePaymentModal');
                notify('success', res.message || 'Touch \'n Go payment settled!', 4500);
                setTimeout(() => window.location.reload(), 900);
            } else {
                if (res && res.expired) {
                    markTngExpired('Expired — generate a fresh QR');
                }
                notify('error', (res && res.message) || 'Could not confirm TNG payment.');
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

    /* =====================================================================
       B. Credit / Debit Card (Luhn + Brand Detection + 3-D Secure OTP)
       ===================================================================== */
    function jsLuhnValid(digits) {
        if (!/^\d{13,19}$/.test(digits)) return false;
        let sum = 0;
        let alt = false;
        for (let i = digits.length - 1; i >= 0; i--) {
            let n = parseInt(digits[i], 10);
            if (alt) {
                n *= 2;
                if (n > 9) n -= 9;
            }
            sum += n;
            alt = !alt;
        }
        return (sum % 10) === 0;
    }

    function jsCardBrand(digits) {
        if (/^4/.test(digits)) return 'Visa';
        if (/^(5[1-5]|222[1-9]|22[3-9]\d|2[3-6]\d{2}|27[01]\d|2720)/.test(digits)) return 'Mastercard';
        if (/^3[47]/.test(digits)) return 'Amex';
        return 'Card';
    }

    $('#cardNumberInput').on('input', function () {
        const raw    = $(this).val().replace(/\D+/g, '').slice(0, 19);
        const brand  = jsCardBrand(raw);
        const groups = brand === 'Amex'
            ? raw.replace(/^(\d{0,4})(\d{0,6})(\d{0,5}).*/, (_, a, b, c) => [a, b, c].filter(Boolean).join(' '))
            : raw.replace(/(.{4})/g, '$1 ').trim();

        $(this).val(groups);
        $('#cardBrandBadge').text(brand);
        $('#cardCvvInput').attr('maxlength', brand === 'Amex' ? 4 : 3).attr('placeholder', brand === 'Amex' ? '••••' : '•••');

        if (raw.length >= 13) {
            if (jsLuhnValid(raw)) {
                $('#cardLuhnHint').html(`<span style="color:#4ade80;"><i class="fa-solid fa-circle-check"></i> Valid ${brand} card checksum</span>`);
            } else {
                $('#cardLuhnHint').html('<span style="color:#ff4444;"><i class="fa-solid fa-circle-exclamation"></i> Invalid card number checksum</span>');
            }
        } else {
            $('#cardLuhnHint').text('Enter 16-digit Visa/Mastercard or 15-digit Amex number.');
        }
    });

    $('#cardExpiryInput').on('input', function () {
        let v = $(this).val().replace(/\D+/g, '').slice(0, 4);
        if (v.length >= 3) {
            v = v.slice(0, 2) + '/' + v.slice(2);
        }
        $(this).val(v);
    });

    $('#cardCvvInput, #cardOtpInput, #fpxTacInput').on('input', function () {
        $(this).val($(this).val().replace(/\D+/g, ''));
    });

    $('#fillTestCardBtn').on('click', function () {
        $('#cardHolderName').val('JOHN DOE');
        $('#cardNumberInput').val('4242424242424242').trigger('input');
        $('#cardExpiryInput').val('12/28');
        $('#cardCvvInput').val('424');
    });

    $('#cardDetailsForm').on('submit', function (e) {
        e.preventDefault();
        const $form = $(this);
        const $btn  = $('#cardSubmitBtn');

        if (typeof clearFormHints === 'function') clearFormHints($form);
        if (typeof setButtonLoading === 'function') {
            setButtonLoading($btn, true, 'Validating Card...');
        }

        $.ajax({
            url: '/api/payments/create_intent.php',
            method: 'POST',
            data: $form.serialize() + '&invoice_id=' + encodeURIComponent(invoiceId) + '&channel=card',
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).done(res => {
            if (!res || res.status !== 'success') {
                if (typeof handleAjaxResponseError === 'function') {
                    handleAjaxResponseError(res, $form, 'Invalid card details.');
                } else {
                    notify('error', (res && res.message) || 'Invalid card details.');
                }
                return;
            }

            $('#cardTxId').val(res.tx_id);
            $('#cardOtpDesc').html(
                `Card <strong>${res.masked_meta}</strong> verified (${res.provider}). ` +
                `Enter the 6-digit 3-D Secure OTP sent to <strong>${res.email_masked || 'your email'}</strong>.`
            );

            if (res.sandbox_otp) {
                $('#cardSandboxOtpHint')
                    .html(`<i class="fa-solid fa-flask"></i> Sandbox 3DS OTP: <strong style="letter-spacing:0.2em; color:#ffee00;">${res.sandbox_otp}</strong>`)
                    .removeAttr('hidden');
            } else {
                $('#cardSandboxOtpHint').attr('hidden', true);
            }

            $('#cardOtpInput').val('');
            $('#cardDetailsForm').attr('hidden', true);
            $('#cardOtpForm').removeAttr('hidden');

            let rem = Number(res.expires_in) || 180;
            if (cardOtpInterval) clearInterval(cardOtpInterval);
            function tickOtp() {
                $('#cardOtpClock').text(formatClock(rem));
                if (rem <= 0) {
                    clearInterval(cardOtpInterval);
                    cardOtpInterval = null;
                    notify('error', '3-D Secure OTP expired. Please re-submit your card details.');
                    $('#cardOtpForm').attr('hidden', true);
                    $('#cardDetailsForm').removeAttr('hidden');
                    return;
                }
                rem--;
            }
            tickOtp();
            cardOtpInterval = setInterval(tickOtp, 1000);
            notify('success', res.message || '3-D Secure OTP issued.');
        }).fail(xhr => {
            if (typeof handleAjaxNetworkFail === 'function') {
                handleAjaxNetworkFail(xhr, 'Network error validating card.');
            }
        }).always(() => {
            if (typeof setButtonLoading === 'function') {
                setButtonLoading($btn, false);
            }
        });
    });

    $('#cardBackBtn').on('click', function () {
        if (cardOtpInterval) { clearInterval(cardOtpInterval); cardOtpInterval = null; }
        $('#cardOtpForm').attr('hidden', true);
        $('#cardDetailsForm').removeAttr('hidden');
    });

    function submitCardConfirmation(simulateFail) {
        const $btn = $('#cardOtpVerifyBtn');
        const txId = $('#cardTxId').val();
        if (!txId) return;

        if (typeof setButtonLoading === 'function') {
            setButtonLoading($btn, true, simulateFail ? 'Declining...' : 'Authorizing...');
        }

        $.ajax({
            url: '/api/payments/confirm.php',
            method: 'POST',
            data: {
                tx_id: txId,
                otp_code: $('#cardOtpInput').val(),
                simulate_fail: simulateFail ? '1' : '0'
            },
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).done(res => {
            if (res && res.status === 'success') {
                stopAllPaymentTimers();
                closeModalById('settlePaymentModal');
                notify('success', res.message || 'Card payment authorized!', 4500);
                setTimeout(() => window.location.reload(), 900);
            } else {
                notify('error', (res && res.message) || 'Card authorization failed.');
                if (simulateFail || (res && res.expired)) {
                    $('#cardBackBtn').trigger('click');
                }
                if (typeof setButtonLoading === 'function') {
                    setButtonLoading($btn, false);
                }
            }
        }).fail(xhr => {
            if (typeof handleAjaxNetworkFail === 'function') {
                handleAjaxNetworkFail(xhr, 'Network error during 3DS verification.');
            }
            if (typeof setButtonLoading === 'function') {
                setButtonLoading($btn, false);
            }
        });
    }

    $('#cardOtpForm').on('submit', function (e) {
        e.preventDefault();
        submitCardConfirmation(false);
    });

    $('#cardDeclineTestBtn').on('click', function () {
        submitCardConfirmation(true);
    });

    /* =====================================================================
       C. FPX Online Banking (Malaysian Bank Selection + Bank TAC Auth)
       ===================================================================== */
    $('#fpxInitForm').on('submit', function (e) {
        e.preventDefault();
        const $form = $(this);
        const $btn  = $('#fpxConnectBtn');

        if (!$('#fpxBankSelect').val()) {
            notify('error', 'Please select your Malaysian FPX bank.');
            return;
        }

        if (typeof setButtonLoading === 'function') {
            setButtonLoading($btn, true, 'Connecting to FPX...');
        }

        $.ajax({
            url: '/api/payments/create_intent.php',
            method: 'POST',
            data: $form.serialize() + '&invoice_id=' + encodeURIComponent(invoiceId) + '&channel=fpx',
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).done(res => {
            if (!res || res.status !== 'success') {
                notify('error', (res && res.message) || 'Could not initialize FPX session.');
                return;
            }

            $('#fpxTxId').val(res.tx_id);
            $('#fpxBankTitle').text(res.bank_name + ' (' + res.account_type + ')');
            $('#fpxMetaLine').html(`FPX Ref: <strong style="font-family:monospace;">${res.gateway_ref}</strong> &bull; Payable: <strong class="text-cyan">RM ${Number(res.amount).toFixed(2)}</strong>`);

            if (res.sandbox_tac) {
                $('#fpxSandboxTacHint')
                    .html(`<i class="fa-solid fa-flask"></i> Sandbox Bank TAC: <strong style="letter-spacing:0.2em; color:#ffee00;">${res.sandbox_tac}</strong>`)
                    .removeAttr('hidden');
            } else {
                $('#fpxSandboxTacHint').attr('hidden', true);
            }

            $('#fpxUsernameInput').val('');
            $('#fpxTacInput').val('');
            $('#fpxInitForm').attr('hidden', true);
            $('#fpxAuthForm').removeAttr('hidden');

            let rem = Number(res.expires_in) || 300;
            if (fpxInterval) clearInterval(fpxInterval);
            function tickFpx() {
                $('#fpxClock').text(formatClock(rem));
                if (rem <= 0) {
                    clearInterval(fpxInterval);
                    fpxInterval = null;
                    notify('error', 'FPX session expired (5:00 limit reached). Please reconnect.');
                    $('#fpxAuthForm').attr('hidden', true);
                    $('#fpxInitForm').removeAttr('hidden');
                    return;
                }
                rem--;
            }
            tickFpx();
            fpxInterval = setInterval(tickFpx, 1000);
            notify('success', res.message || 'Connected to FPX bank portal.');
        }).fail(xhr => {
            if (typeof handleAjaxNetworkFail === 'function') {
                handleAjaxNetworkFail(xhr, 'Network error initializing FPX.');
            }
        }).always(() => {
            if (typeof setButtonLoading === 'function') {
                setButtonLoading($btn, false);
            }
        });
    });

    $('#fpxBackBtn').on('click', function () {
        if (fpxInterval) { clearInterval(fpxInterval); fpxInterval = null; }
        $('#fpxAuthForm').attr('hidden', true);
        $('#fpxInitForm').removeAttr('hidden');
    });

    function submitFpxConfirmation(simulateFail) {
        const $btn = $('#fpxAuthorizeBtn');
        const txId = $('#fpxTxId').val();
        if (!txId) return;

        if (typeof setButtonLoading === 'function') {
            setButtonLoading($btn, true, simulateFail ? 'Cancelling...' : 'Verifying FPX...');
        }

        $.ajax({
            url: '/api/payments/confirm.php',
            method: 'POST',
            data: {
                tx_id: txId,
                fpx_username: $('#fpxUsernameInput').val(),
                tac_code: $('#fpxTacInput').val(),
                simulate_fail: simulateFail ? '1' : '0'
            },
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).done(res => {
            if (res && res.status === 'success') {
                stopAllPaymentTimers();
                closeModalById('settlePaymentModal');
                notify('success', res.message || 'FPX payment completed!', 4500);
                setTimeout(() => window.location.reload(), 900);
            } else {
                notify('error', (res && res.message) || 'FPX authorization failed.');
                if (simulateFail || (res && res.expired)) {
                    $('#fpxBackBtn').trigger('click');
                }
                if (typeof setButtonLoading === 'function') {
                    setButtonLoading($btn, false);
                }
            }
        }).fail(xhr => {
            if (typeof handleAjaxNetworkFail === 'function') {
                handleAjaxNetworkFail(xhr, 'Network error during FPX confirmation.');
            }
            if (typeof setButtonLoading === 'function') {
                setButtonLoading($btn, false);
            }
        });
    }

    $('#fpxAuthForm').on('submit', function (e) {
        e.preventDefault();
        submitFpxConfirmation(false);
    });

    $('#fpxDeclineTestBtn').on('click', function () {
        submitFpxConfirmation(true);
    });

    /* =====================================================================
       D. Cash (Workshop Counter — Staff Only)
       ===================================================================== */
    $('#cashTenderedInput').on('input', function () {
        const val  = parseFloat($(this).val());
        const $out = $('#cashChangeDue');
        if (isNaN(val) || val + 0.0001 < invoiceAmount) {
            $out.text('Insufficient').css('color', '#ff4444');
        } else {
            const chg = Math.max(0, val - invoiceAmount);
            $out.text('RM ' + chg.toFixed(2)).css('color', '#4ade80');
        }
    });

    $('#cashSettleForm').on('submit', function (e) {
        e.preventDefault();
        const $form = $(this);
        const $btn  = $('#cashConfirmBtn');

        if (typeof setButtonLoading === 'function') {
            setButtonLoading($btn, true, 'Settling Cash & PDF...');
        }

        $.ajax({
            url: '/api/payments/create_intent.php',
            method: 'POST',
            data: $form.serialize() + '&invoice_id=' + encodeURIComponent(invoiceId) + '&channel=cash',
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).done(res => {
            if (res && res.status === 'success') {
                stopAllPaymentTimers();
                closeModalById('settlePaymentModal');
                notify('success', res.message || 'Cash payment recorded!', 4500);
                setTimeout(() => window.location.reload(), 900);
            } else {
                notify('error', (res && res.message) || 'Cash settlement failed.');
                if (typeof setButtonLoading === 'function') {
                    setButtonLoading($btn, false);
                }
            }
        }).fail(xhr => {
            if (typeof handleAjaxNetworkFail === 'function') {
                handleAjaxNetworkFail(xhr, 'Network error settling cash payment.');
            }
            if (typeof setButtonLoading === 'function') {
                setButtonLoading($btn, false);
            }
        });
    });
});
