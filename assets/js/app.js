$(() => {
    // Open modal buttons
    $(document).on('click', '[data-open-modal]', function () {
        const modalId = $(this).data('open-modal');
        const $modal = $('#' + modalId);
        if (!$modal.length) return;

        $modal.prop('hidden', false);
        const $firstInput = $modal.find('input:visible, select:visible').first();
        if ($firstInput.length) {
            $firstInput.trigger('focus');
        }
    });

    // Close modal buttons
    $(document).on('click', '[data-close-modal]', function () {
        const modalId = $(this).data('close-modal');
        $('#' + modalId).prop('hidden', true);
    });

    // Track where pointer press started so dragging out of a modal never closes it
    window._pistonModalMousedownTarget = null;
    $(document).on('mousedown', (e) => {
        window._pistonModalMousedownTarget = e.target;
    });

    // Close modal only when both mousedown and click occurred on the backdrop
    $(document).on('click', '.modal-backdrop', function (e) {
        const startedOnBackdrop = window._pistonModalMousedownTarget === this;
        window._pistonModalMousedownTarget = null;
        if (e.target === this && startedOnBackdrop) {
            $(this).prop('hidden', true);
        }
    });

    // Close any open modal with Escape key
    $(document).on('keydown', (e) => {
        if (e.key === 'Escape') {
            $('.modal-backdrop:not([hidden])').prop('hidden', true);
        }
    });

    // Password show/hide toggle (sync all password fields inside the same form)
    $(document).on('click', '.password-toggle-btn', function () {
        const $btn   = $(this);
        const $input = $btn.closest('.password-field').find('input');
        if (!$input.length) return;

        const show     = $input.attr('type') === 'password';
        const nextType = show ? 'text' : 'password';
        const $form    = $btn.closest('form');
        const $targets = $form.length ? $form.find('.password-field input') : $input;

        $targets.each(function () {
            const $fieldInput = $(this);
            const $fieldBtn   = $fieldInput.closest('.password-field').find('.password-toggle-btn');
            $fieldInput.attr('type', nextType);
            $fieldBtn.attr('aria-label', show ? 'Hide password' : 'Show password');
            $fieldBtn.find('i')
                .toggleClass('fa-eye', !show)
                .toggleClass('fa-eye-slash', show);
        });
    });

    // Uppercase input formatter preserving caret position
    $(document).on('input', '[data-upper]', function () {
        const el    = this;
        const start = el.selectionStart;
        const end   = el.selectionEnd;
        const upper = el.value.toUpperCase();
        if (el.value !== upper) {
            el.value = upper;
            if (typeof start === 'number' && typeof end === 'number') {
                el.setSelectionRange(start, end);
            }
        }
    });

    // Trim whitespace on blur
    $(document).on('blur', '[data-trim]', function () {
        const trimmed = this.value.trim();
        if (this.value !== trimmed) {
            this.value = trimmed;
        }
    });

    // Reusable Input Rule Message Dialog
    let inputRuleTimer = null;
    function hideInputRuleDialog() {
        const $dlg = $('#inputRuleDialog');
        if ($dlg.length) {
            $dlg.removeClass('is-visible');
        }
        clearTimeout(inputRuleTimer);
    }

    window.showInputRuleDialog = function (title, message, blockedText) {
        let $dlg = $('#inputRuleDialog');
        if (!$dlg.length) {
            $dlg = $(`
                <div id="inputRuleDialog" class="input-rule-dialog" role="alertdialog" aria-live="polite" aria-labelledby="inputRuleTitle">
                    <div class="input-rule-dialog-header">
                        <span class="input-rule-dialog-title">
                            <i class="fa-solid fa-circle-info"></i>
                            <span id="inputRuleTitle"></span>
                        </span>
                        <button type="button" class="input-rule-close" aria-label="Close input rule message">&times;</button>
                    </div>
                    <div class="input-rule-dialog-body">
                        <p id="inputRuleMsg"></p>
                        <div id="inputRuleBlocked" class="input-rule-blocked-pill" hidden></div>
                    </div>
                    <div class="input-rule-dialog-footer">
                        <button type="button" class="btn btn-primary btn-sm input-rule-ok">Got it</button>
                    </div>
                </div>
            `).appendTo('body');

            $dlg.on('click', '.input-rule-close, .input-rule-ok', hideInputRuleDialog);
        }

        $('#inputRuleTitle').text(title || 'Input Rule');
        $('#inputRuleMsg').text(message || 'This character is not allowed in this field.');

        const $blocked = $('#inputRuleBlocked');
        if (blockedText) {
            const label = blockedText === ' ' ? 'Space' : blockedText;
            $blocked.text(`Blocked character: "${label}"`).prop('hidden', false);
        } else {
            $blocked.text('').prop('hidden', true);
        }

        $dlg.addClass('is-visible');
        clearTimeout(inputRuleTimer);
        inputRuleTimer = setTimeout(hideInputRuleDialog, 4500);
    };

    $(document).on('keydown', (e) => {
        if (e.key === 'Escape') {
            hideInputRuleDialog();
        }
    });

    // Real-Time Illegal Character Blocking & Seamless Auto-Formatting
    const INPUT_GUARD_RULES = {
        username: {
            charRegex: /^[A-Za-z0-9_]$/,
            stripRegex: /[^A-Za-z0-9_]/g,
            title: 'Username Input Rule',
            message: 'Allowed: letters (A–Z, a–z), numbers (0–9), and underscore (_) only. Special symbols like - + * & and spaces are blocked.',
        },
        phone: {
            charRegex: /^[0-9]$/,
            stripRegex: /[^0-9]/g,
            title: 'Mobile Number Input Rule',
            message: 'Allowed: digits (0–9) only. Type 01X and the dash (-) is inserted automatically (e.g. 019-8876543 or 011-12345678).',
        },
        email: {
            charRegex: /^[A-Za-z0-9@._-]$/,
            stripRegex: /[^A-Za-z0-9@._-]/g,
            title: 'Email Address Input Rule',
            message: 'Allowed: letters, numbers, @, dot (.), underscore (_), and hyphen (-) only. Symbols like + * & and spaces are blocked.',
        },
        identifier: {
            charRegex: /^[A-Za-z0-9@._-]$/,
            stripRegex: /[^A-Za-z0-9@._-]/g,
            title: 'Username / Email Input Rule',
            message: 'Allowed: letters, numbers, @, dot (.), underscore (_), and hyphen (-) only. Spaces and other symbols are blocked.',
        },
        otp: {
            charRegex: /^[0-9]$/,
            stripRegex: /[^0-9]/g,
            title: 'OTP Code Input Rule',
            message: 'Allowed: digits (0–9) only (6 digits).',
        },
        captcha: {
            charRegex: /^[A-Za-z0-9]$/,
            stripRegex: /[^A-Za-z0-9]/g,
            uppercase: true,
            title: 'Security Code Input Rule',
            message: 'Allowed: letters (A–Z) and numbers (0–9) only (5 characters).',
        },
        plate: {
            charRegex: /^[A-Za-z0-9 ]$/,
            stripRegex: /[^A-Za-z0-9 ]/g,
            uppercase: true,
            title: 'License Plate Input Rule',
            message: 'Allowed: letters (A–Z), numbers (0–9), and single spaces only (e.g. WXY 8812). Symbols like - + * & are blocked.',
        },
        vin: {
            charRegex: /^[A-HJ-NPR-Za-hj-npr-z0-9]$/,
            stripRegex: /[^A-HJ-NPR-Za-hj-npr-z0-9]/g,
            uppercase: true,
            title: 'VIN Input Rule',
            message: 'Allowed: 17 valid VIN characters (A–Z excluding I, O, Q, and digits 0–9), or type NO_VIN to select Brand, Model & Year manually.',
        },
        mileage: {
            charRegex: /^[0-9]$/,
            stripRegex: /[^0-9]/g,
            title: 'Mileage Input Rule',
            message: 'Allowed: digits (0–9) only, auto-formatted with commas up to 999,999 km. Letters and symbols (+ - * &) are blocked.',
        },
    };

    window.parseMileageNumber = function (raw) {
        const digits = String(raw || '').replace(/\D/g, '');
        return digits ? Number(digits) : 0;
    };

    window.formatMileageCommas = function (raw) {
        let digits = String(raw || '').replace(/\D/g, '');
        if (!digits) return '';
        digits = (digits.replace(/^0+/, '') || '0').slice(0, 6);
        return digits.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    };

    function formatLicensePlate(raw) {
        let next = String(raw || '').toUpperCase().replace(/[^A-Z0-9 ]/g, '');
        next = next.replace(/^\s+/, '').replace(/\s{2,}/g, ' ');
        const m = /^([A-Z]{3})(\d{4})$/.exec(next);
        if (m) {
            return `${m[1]} ${m[2]}`;
        }
        return next;
    }

    function clearShakeState(el) {
        if (!el) return;
        if (el._shakeTimer) {
            clearTimeout(el._shakeTimer);
            el._shakeTimer = null;
        }
        $(el).removeClass('input-shake');
    }

    function triggerBlockedFeedback(el, rule, blockedChar) {
        const $el = $(el);
        clearShakeState(el);
        void el.offsetWidth;
        $el.addClass('input-shake');
        el._shakeTimer = setTimeout(() => {
            $el.removeClass('input-shake');
            el._shakeTimer = null;
        }, 900);
        window.showInputRuleDialog(rule.title, rule.message, blockedChar);
    }

    function formatMalaysianPhone(raw, isDeleteBack) {
        const digits = String(raw || '').replace(/\D/g, '');
        if (!digits) return '';

        const is60    = digits.startsWith('60');
        const prefixN = is60 ? 4 : 3;
        const maxLen  = is60 ? (digits.startsWith('6011') ? 12 : 11) : (digits.startsWith('011') ? 11 : 10);
        const clipped = digits.slice(0, maxLen);

        if (clipped.length < prefixN) {
            return clipped;
        }
        if (clipped.length === prefixN) {
            return isDeleteBack ? clipped : clipped + '-';
        }
        return clipped.slice(0, prefixN) + '-' + clipped.slice(prefixN);
    }

    function isNoVinPrefix(val) {
        const up = String(val || '').toUpperCase();
        return up.length > 0 && 'NO_VIN'.startsWith(up);
    }

    function isNoVinExact(val) {
        return String(val || '').trim().toUpperCase() === 'NO_VIN';
    }

    function canAcceptVinInsert(el, incoming) {
        const up    = String(incoming || '').toUpperCase();
        const start = typeof el.selectionStart === 'number' ? el.selectionStart : el.value.length;
        const end   = typeof el.selectionEnd === 'number' ? el.selectionEnd : el.value.length;
        const cand  = (el.value.slice(0, start) + up + el.value.slice(end)).toUpperCase();
        if (isNoVinPrefix(cand)) {
            return true;
        }
        const rest = (el.value.slice(0, start) + el.value.slice(end)).toUpperCase();
        if (/[IO_]/.test(rest)) {
            return false;
        }
        return /^[A-HJ-NPR-Z0-9]+$/.test(up);
    }

    $(document).on('keydown', '[data-input-guard]', function (e) {
        if (e.ctrlKey || e.metaKey || e.altKey) return;
        if (!e.key || e.key.length !== 1) return;

        const key  = String($(this).data('input-guard'));
        const rule = INPUT_GUARD_RULES[key];
        if (!rule) return;

        if (key === 'vin') {
            if (!canAcceptVinInsert(this, e.key)) {
                e.preventDefault();
                triggerBlockedFeedback(this, rule, e.key);
            }
            return;
        }

        if (!rule.charRegex.test(e.key)) {
            e.preventDefault();
            triggerBlockedFeedback(this, rule, e.key);
        }
    });

    $(document).on('beforeinput', '[data-input-guard]', function (e) {
        const orig = e.originalEvent;
        if (!orig) return;

        this.dataset.lastInputType   = orig.inputType || '';
        this.dataset.wasTrailingDash = this.value.endsWith('-') ? '1' : '0';

        const key  = String($(this).data('input-guard'));
        const rule = INPUT_GUARD_RULES[key];
        if (!rule) return;

        if (orig.inputType && orig.inputType.startsWith('insert') && orig.inputType !== 'insertFromPaste' && orig.data) {
            if (key === 'vin') {
                if (!canAcceptVinInsert(this, orig.data)) {
                    e.preventDefault();
                    triggerBlockedFeedback(this, rule, orig.data);
                }
                return;
            }
            const invalid = [...orig.data].filter((ch) => !rule.charRegex.test(ch));
            if (invalid.length) {
                e.preventDefault();
                triggerBlockedFeedback(this, rule, invalid.join(''));
            }
        }
    });

    $(document).on('paste', '[data-input-guard]', function (e) {
        const key  = String($(this).data('input-guard'));
        const rule = INPUT_GUARD_RULES[key];
        if (!rule) return;

        const cd   = (e.originalEvent && e.originalEvent.clipboardData) || window.clipboardData;
        const text = cd ? cd.getData('text') : '';
        if (!text) return;

        e.preventDefault();

        const el    = this;
        const start = typeof el.selectionStart === 'number' ? el.selectionStart : el.value.length;
        const end   = typeof el.selectionEnd === 'number' ? el.selectionEnd : el.value.length;

        if (key === 'vin') {
            const trimmedUpper = text.trim().toUpperCase();
            const cand = (el.value.slice(0, start) + trimmedUpper + el.value.slice(end)).trim().toUpperCase();
            if (isNoVinPrefix(cand)) {
                el.value = cand;
                if (typeof el.setSelectionRange === 'function') {
                    el.setSelectionRange(cand.length, cand.length);
                }
                $(el).trigger('input');
                return;
            }
        }

        const removed = text.match(rule.stripRegex);
        let cleaned   = text.replace(rule.stripRegex, '');
        if (rule.uppercase) {
            cleaned = cleaned.toUpperCase();
        }

        let nextVal = el.value.slice(0, start) + cleaned + el.value.slice(end);

        if (key === 'phone') {
            nextVal = formatMalaysianPhone(nextVal, false);
        } else if (key === 'plate') {
            nextVal = formatLicensePlate(nextVal);
        } else if (key === 'mileage') {
            nextVal = window.formatMileageCommas(nextVal);
        }

        const maxAttr = parseInt(el.getAttribute('maxlength') || '0', 10);
        if (maxAttr > 0 && nextVal.length > maxAttr) {
            nextVal = nextVal.slice(0, maxAttr);
        }

        el.value = nextVal;
        if (typeof el.setSelectionRange === 'function') {
            el.setSelectionRange(nextVal.length, nextVal.length);
        }
        $(el).trigger('input');

        if (removed && removed.length) {
            triggerBlockedFeedback(el, rule, [...new Set(removed)].slice(0, 5).join(''));
        }
    });

    $(document).on('input', '[data-input-guard]', function () {
        clearShakeState(this);

        const key  = String($(this).data('input-guard'));
        const rule = INPUT_GUARD_RULES[key];
        if (!rule) return;

        const el           = this;
        const prevRaw      = el.value;
        const prevCaret    = typeof el.selectionStart === 'number' ? el.selectionStart : prevRaw.length;
        const isDeleteBack = el.dataset.lastInputType === 'deleteContentBackward' && el.dataset.wasTrailingDash === '1';

        if (key === 'mileage') {
            const digitsBefore = prevRaw.slice(0, prevCaret).replace(/\D/g, '').length;
            const next = window.formatMileageCommas(prevRaw);
            if (prevRaw !== next) {
                el.value = next;
                if (typeof el.setSelectionRange === 'function') {
                    let pos = next.length;
                    if (digitsBefore === 0) {
                        pos = 0;
                    } else {
                        let seen = 0;
                        for (let i = 0; i < next.length; i++) {
                            if (/\d/.test(next[i])) {
                                seen++;
                                if (seen === digitsBefore) {
                                    pos = i + 1;
                                    break;
                                }
                            }
                        }
                    }
                    el.setSelectionRange(pos, pos);
                }
            }
            return;
        }

        if (key === 'vin') {
            const upperRaw = prevRaw.trim().toUpperCase();
            if (isNoVinPrefix(upperRaw)) {
                if (prevRaw !== upperRaw) {
                    el.value = upperRaw;
                }
                return;
            }
        }

        let next = prevRaw.replace(rule.stripRegex, '');
        if (rule.uppercase) {
            next = next.toUpperCase();
        }

        if (key === 'phone') {
            next = formatMalaysianPhone(next, isDeleteBack);
            if (prevRaw !== next) {
                el.value = next;
                if (typeof el.setSelectionRange === 'function') {
                    el.setSelectionRange(next.length, next.length);
                }
            }
            return;
        }

        if (key === 'plate') {
            const normalizedNoAutoSpace = next.replace(/^\s+/, '').replace(/\s{2,}/g, ' ');
            next = formatLicensePlate(normalizedNoAutoSpace);
            const maxAttr = parseInt(el.getAttribute('maxlength') || '0', 10);
            if (maxAttr > 0 && next.length > maxAttr) {
                next = next.slice(0, maxAttr);
            }
            if (prevRaw !== next) {
                const insertedAutoSpace = normalizedNoAutoSpace.length + 1 === next.length && /^[A-Z]{3} \d{4}$/.test(next);
                el.value = next;
                if (typeof el.setSelectionRange === 'function') {
                    const pos = insertedAutoSpace && prevCaret >= 3
                        ? Math.min(next.length, prevCaret + 1)
                        : Math.min(prevCaret, next.length);
                    el.setSelectionRange(pos, pos);
                }
            }
            return;
        }

        const maxAttr = parseInt(el.getAttribute('maxlength') || '0', 10);
        if (maxAttr > 0 && next.length > maxAttr) {
            next = next.slice(0, maxAttr);
        }

        if (prevRaw !== next) {
            el.value = next;
            if (typeof el.setSelectionRange === 'function') {
                const pos = Math.min(prevCaret, next.length);
                el.setSelectionRange(pos, pos);
            }
        }
    });

    $(document).on('input', '.form-input.is-invalid', function () {
        $(this).removeClass('is-invalid');
    });

    $(document).on('blur', '[data-input-guard]', function () {
        clearShakeState(this);
    });

    // Format pre-filled mileage inputs on initial load
    $('[data-input-guard="mileage"]').each(function () {
        if (this.value !== '') {
            this.value = window.formatMileageCommas(this.value);
        }
    });

    // Captcha refresh (click image or refresh button)
    $(document).on('click', '[data-captcha-refresh], .captcha-img[data-captcha-context]', function () {
        const $el      = $(this);
        const context  = $el.data('captcha-refresh') || $el.data('captcha-context') || 'login';
        const $box     = $el.closest('.captcha-box');
        const $img     = $box.find('.captcha-img');
        const $input   = $box.find('.captcha-input');
        const $icon    = $box.find('.captcha-refresh-btn i');

        if ($img.length) {
            $img.attr('src', `/api/account/captcha.php?context=${encodeURIComponent(context)}&t=${Date.now()}`);
        }
        $icon.addClass('fa-spin');
        setTimeout(() => $icon.removeClass('fa-spin'), 450);

        if ($input.length) {
            $input.val('').trigger('focus');
        }
    });

    // Reusable Drag-and-Drop Image Dropzone + Canvas 90-degree rotation
    window.PistonDropzones = (() => {
        const instances = {};

        function renderPreview($zone, state) {
            const $prompt   = $zone.find('.dropzone-prompt');
            const $preview  = $zone.find('.dropzone-preview');
            const $thumb    = $zone.find('.dropzone-thumb');
            const $pdfBadge = $zone.find('.dropzone-pdf-badge');
            const $fname    = $zone.find('.dropzone-filename');
            const $rotBtns  = $zone.find('.js-rotate-left, .js-rotate-right');

            if (!state.file) {
                $preview.prop('hidden', true);
                $prompt.prop('hidden', false);
                $thumb.attr('src', '').prop('hidden', true);
                $pdfBadge.prop('hidden', true);
                $fname.text('');
                return;
            }

            $prompt.prop('hidden', true);
            $preview.prop('hidden', false);
            $fname.text(state.file.name);

            if (state.isImage && state.img) {
                const canvas = document.createElement('canvas');
                const ctx    = canvas.getContext('2d');
                const angle  = ((state.rotation % 360) + 360) % 360;
                const swap   = angle === 90 || angle === 270;

                const maxDim = $zone.data('dropzone') === 'avatar' ? 512 : 1600;
                let w = state.img.naturalWidth || state.img.width;
                let h = state.img.naturalHeight || state.img.height;
                const scale = Math.min(1, maxDim / Math.max(w, h));
                w = Math.max(1, Math.round(w * scale));
                h = Math.max(1, Math.round(h * scale));

                canvas.width  = swap ? h : w;
                canvas.height = swap ? w : h;

                ctx.save();
                ctx.translate(canvas.width / 2, canvas.height / 2);
                ctx.rotate((angle * Math.PI) / 180);
                ctx.drawImage(state.img, -w / 2, -h / 2, w, h);
                ctx.restore();

                state.canvas = canvas;
                $thumb.attr('src', canvas.toDataURL(state.mimeOut)).prop('hidden', false);
                $pdfBadge.prop('hidden', true);
                $rotBtns.prop('hidden', false);
            } else {
                state.canvas = null;
                $thumb.attr('src', '').prop('hidden', true);
                $pdfBadge.prop('hidden', false);
                $rotBtns.prop('hidden', true);
            }
        }

        function handleFile($zone, state, file) {
            if (!file) return;

            const maxMb    = Number($zone.data('max-mb') || 5);
            const mode     = String($zone.data('types') || 'image');
            const nameLow  = (file.name || '').toLowerCase();
            const typeLow  = (file.type || '').toLowerCase();

            const isPdf = typeLow === 'application/pdf' || nameLow.endsWith('.pdf');
            const isImg = /^image\/(jpeg|png)$/.test(typeLow) || /\.(jpg|jpeg|png)$/.test(nameLow);

            if (file.size > maxMb * 1024 * 1024) {
                if (typeof showAjaxNotification === 'function') {
                    showAjaxNotification('error', `File exceeds ${maxMb} MB limit.`);
                } else {
                    window.alert(`File exceeds ${maxMb} MB limit.`);
                }
                return;
            }

            if (mode === 'image' && !isImg) {
                if (typeof showAjaxNotification === 'function') {
                    showAjaxNotification('error', 'Please select a JPG, JPEG, or PNG image.');
                }
                return;
            }

            if (mode === 'diagnostic' && !isImg && !isPdf) {
                if (typeof showAjaxNotification === 'function') {
                    showAjaxNotification('error', 'Only PDF, JPG, or PNG files are allowed.');
                }
                return;
            }

            state.file     = file;
            state.rotation = 0;
            state.isImage  = isImg;
            state.mimeOut  = typeLow === 'image/png' ? 'image/png' : 'image/jpeg';

            if (isImg) {
                const reader = new FileReader();
                reader.onload = (ev) => {
                    const img = new Image();
                    img.onload = () => {
                        state.img = img;
                        renderPreview($zone, state);
                    };
                    img.onerror = () => {
                        reset(String($zone.data('dropzone')));
                        if (typeof showAjaxNotification === 'function') {
                            showAjaxNotification('error', 'Could not read image file. Please select a valid image.');
                        }
                    };
                    img.src = ev.target.result;
                };
                reader.readAsDataURL(file);
            } else {
                state.img = null;
                renderPreview($zone, state);
            }
        }

        $('.dropzone[data-dropzone]').each(function () {
            const $zone  = $(this);
            const key    = String($zone.data('dropzone'));
            const $input = $($zone.data('input'));
            const state  = { file: null, img: null, canvas: null, rotation: 0, isImage: false, mimeOut: 'image/jpeg' };

            instances[key] = { $zone, $input, state };

            $zone.on('click', function (e) {
                if ($(e.target).closest('button').length) return;
                $input.trigger('click');
            });

            $zone.on('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    $input.trigger('click');
                }
            });

            $zone.on('dragover dragenter', function (e) {
                e.preventDefault();
                $zone.addClass('drag-over');
            });

            $zone.on('dragleave dragend', function () {
                $zone.removeClass('drag-over');
            });

            $zone.on('drop', function (e) {
                e.preventDefault();
                $zone.removeClass('drag-over');
                const dt = e.originalEvent && e.originalEvent.dataTransfer;
                if (dt && dt.files && dt.files.length) {
                    handleFile($zone, state, dt.files[0]);
                }
            });

            $input.on('change', function () {
                if (this.files && this.files.length) {
                    handleFile($zone, state, this.files[0]);
                }
            });

            $zone.on('click', '.js-rotate-left', function (e) {
                e.stopPropagation();
                state.rotation = (state.rotation - 90) % 360;
                renderPreview($zone, state);
            });

            $zone.on('click', '.js-rotate-right', function (e) {
                e.stopPropagation();
                state.rotation = (state.rotation + 90) % 360;
                renderPreview($zone, state);
            });

            $zone.on('click', '.js-clear-dropzone', function (e) {
                e.stopPropagation();
                reset(key);
            });
        });

        function reset(key) {
            const inst = instances[key];
            if (!inst) return;
            inst.state.file     = null;
            inst.state.img      = null;
            inst.state.canvas   = null;
            inst.state.rotation = 0;
            inst.state.isImage  = false;
            inst.$input.val('');
            renderPreview(inst.$zone, inst.state);
        }

        function getPreparedFile(key) {
            return new Promise((resolve) => {
                const inst = instances[key];
                if (!inst || !inst.state.file) {
                    resolve(null);
                    return;
                }

                if (inst.state.isImage && inst.state.canvas && (inst.state.rotation !== 0 || key === 'avatar')) {
                    const ext  = inst.state.mimeOut === 'image/png' ? 'png' : 'jpg';
                    const name = inst.state.file.name.replace(/\.[^.]+$/, '') + '.' + ext;
                    inst.state.canvas.toBlob((blob) => {
                        resolve(blob ? { blob, filename: name } : { blob: inst.state.file, filename: inst.state.file.name });
                    }, inst.state.mimeOut, 0.9);
                    return;
                }

                resolve({ blob: inst.state.file, filename: inst.state.file.name });
            });
        }

        return { getPreparedFile, reset };
    })();

    // Cascading Brand -> Model -> Year Vehicle Catalog
    window.PISTON_VEHICLE_CATALOG = window.PISTON_VEHICLE_CATALOG || {
        Lamborghini: {
            Revuelto: [2023, null],
            Huracan: [2014, 2024],
            Aventador: [2011, 2022],
            Urus: [2018, null],
        },
        Porsche: {
            '911 GT3 RS': [2003, null],
            '911 Carrera': [1990, null],
            '911 Turbo S': [1992, null],
            '718 Cayman GT4': [2019, 2024],
            Taycan: [2019, null],
            Cayenne: [2002, null],
        },
        Ferrari: {
            '296 GTB': [2022, null],
            'SF90 Stradale': [2019, 2024],
            'F8 Tributo': [2019, 2023],
            '488 Pista': [2018, 2020],
            Roma: [2020, null],
            '812 Superfast': [2017, 2024],
        },
        McLaren: {
            '750S': [2023, null],
            '720S': [2017, 2023],
            Artura: [2022, null],
            '570S': [2015, 2021],
            GT: [2019, 2024],
        },
        'Aston Martin': {
            Vantage: [2005, null],
            DB12: [2023, null],
            'DBS Superleggera': [2018, 2024],
            DBX707: [2022, null],
        },
        BMW: {
            'M4 Competition': [2016, null],
            'M3 Competition': [2016, null],
            'M8 Competition': [2019, null],
            '330i M Sport': [2015, null],
            X5: [1999, null],
        },
        'Mercedes-Benz': {
            'AMG GT': [2015, null],
            'C63 AMG': [2008, null],
            'A45 S AMG': [2019, null],
            E300: [2009, null],
            'G63 AMG': [2012, null],
        },
        Audi: {
            'R8 V10': [2009, 2024],
            'RS6 Avant': [2002, null],
            RS3: [2011, null],
            'TT RS': [2009, 2023],
            Q8: [2018, null],
        },
        Lexus: {
            'LC 500': [2017, null],
            'RC F': [2015, null],
            'IS 300': [2001, null],
            'RX 350': [2006, null],
        },
        Honda: {
            Civic: [1990, null],
            Accord: [1990, null],
            'CR-V': [1995, null],
            'HR-V': [1999, null],
            City: [1996, null],
            NSX: [1990, 2022],
        },
        Toyota: {
            'GR Supra': [2019, null],
            'GR Yaris': [2020, null],
            GR86: [2021, null],
            Camry: [1990, null],
            Vios: [2002, null],
            Alphard: [2002, null],
        },
        Nissan: {
            'GT-R R35': [2007, 2025],
            Z: [2022, null],
            Almera: [1995, null],
            'X-Trail': [2000, null],
        },
        Mazda: {
            'MX-5': [1990, null],
            'Mazda 3': [2003, null],
            'CX-5': [2012, null],
            'CX-30': [2019, null],
        },
        Subaru: {
            'WRX STI': [1994, 2021],
            BRZ: [2012, null],
            Forester: [1997, null],
        },
        Volkswagen: {
            'Golf R': [2009, null],
            'Golf GTI': [1990, null],
            Arteon: [2017, 2024],
            Tiguan: [2007, null],
        },
        Ford: {
            'Mustang GT': [1990, null],
            'Ranger Raptor': [2018, null],
            'Focus ST': [2005, null],
        },
        Tesla: {
            'Model 3': [2017, null],
            'Model Y': [2020, null],
            'Model S Plaid': [2021, null],
        },
        BYD: {
            Seal: [2022, null],
            'Atto 3': [2022, null],
            Dolphin: [2021, null],
        },
        Proton: {
            X50: [2020, null],
            X70: [2018, null],
            S70: [2023, null],
            Saga: [1990, null],
            Persona: [2007, null],
        },
        Perodua: {
            Myvi: [2005, null],
            Ativa: [2021, null],
            Alza: [2009, null],
            Bezza: [2016, null],
            Axia: [2014, null],
        },
    };

    function getModelYearBounds(make, model) {
        const globalMax = Number(window.PISTON_MAX_YEAR || (new Date().getFullYear() + 1));
        const catalog   = window.PISTON_VEHICLE_CATALOG || {};
        const brandMap  = make && catalog[make] ? catalog[make] : null;
        if (brandMap && !Array.isArray(brandMap) && model && brandMap[model]) {
            const bounds = brandMap[model];
            const minY   = Number(bounds[0] || 1990);
            const rawMax = bounds[1] === null || bounds[1] === undefined ? globalMax : Number(bounds[1]);
            return [minY, Math.min(globalMax, rawMax)];
        }
        return [1990, globalMax];
    }

    function populateVehicleYears($form, make, model, selectedYear) {
        const $year = $form.find('select[data-vehicle-year]');
        if (!$year.length) return;

        $year.empty();
        if (!make || !model) {
            $year.append('<option value="">-- Select Model First --</option>');
            $year.prop('disabled', true);
            return;
        }

        const [minY, maxY] = getModelYearBounds(make, model);
        $year.prop('disabled', false);
        $year.append(`<option value="">-- Select Year (${minY}–${maxY}) --</option>`);

        const selStr = selectedYear !== undefined && selectedYear !== null ? String(selectedYear) : '';
        const selNum = selStr ? Number(selStr) : NaN;
        if (selStr && !Number.isNaN(selNum) && (selNum < minY || selNum > maxY)) {
            $year.append($('<option>').val(selStr).text(selStr).prop('selected', true));
        }

        for (let y = maxY; y >= minY; y--) {
            const yStr = String(y);
            const opt  = $('<option>').val(yStr).text(yStr);
            if (selStr && selStr === yStr) {
                opt.prop('selected', true);
            }
            $year.append(opt);
        }
    }

    function populateVehicleModels($form, make, selectedModel, selectedYear) {
        const $model = $form.find('select[data-vehicle-model]');
        if (!$model.length) return;

        $model.empty();
        const brandEntry = make && window.PISTON_VEHICLE_CATALOG[make]
            ? window.PISTON_VEHICLE_CATALOG[make]
            : null;
        const models = brandEntry
            ? (Array.isArray(brandEntry) ? brandEntry.slice() : Object.keys(brandEntry))
            : [];

        if (!make) {
            $model.append('<option value="">-- Select Brand First --</option>');
            $model.prop('disabled', true);
            populateVehicleYears($form, '', '', '');
            return;
        }

        $model.prop('disabled', false);
        $model.append('<option value="">-- Select Model --</option>');

        if (selectedModel && !models.includes(selectedModel)) {
            models.unshift(selectedModel);
        }

        models.forEach((m) => {
            const opt = $('<option>').val(m).text(m);
            if (selectedModel && m === selectedModel) {
                opt.prop('selected', true);
            }
            $model.append(opt);
        });

        populateVehicleYears($form, make, $model.val() || '', selectedYear || '');
    }

    $('select[data-vehicle-make]').each(function () {
        const $make     = $(this);
        const $form     = $make.closest('form');
        const $model    = $form.find('select[data-vehicle-model]');
        const $year     = $form.find('select[data-vehicle-year]');
        const initModel = $model.attr('data-selected-model') || '';
        const initYear  = $year.attr('data-selected-year') || '';
        populateVehicleModels($form, $make.val(), initModel, initYear);
    });

    $(document).on('change', 'select[data-vehicle-make]', function () {
        const $make = $(this);
        const $form = $make.closest('form');
        populateVehicleModels($form, $make.val(), '', '');
    });

    $(document).on('change', 'select[data-vehicle-model]', function () {
        const $model = $(this);
        const $form  = $model.closest('form');
        const make   = $form.find('select[data-vehicle-make]').val() || '';
        populateVehicleYears($form, make, $model.val(), '');
    });

    // Offline ISO 3779 VIN Decoder (Brand, Model, Origin & Year)
    window.decodeVIN = function (rawVin) {
        const vin = String(rawVin || '').trim().toUpperCase();
        if (!/^[A-HJ-NPR-Z0-9]{17}$/.test(vin)) {
            return null;
        }

        const wmiMap = {
            PM2: { make: 'Perodua', origin: 'Malaysia' },
            PL1: { make: 'Proton', origin: 'Malaysia' },
            PN1: { make: 'Toyota', origin: 'Malaysia' },
            PN8: { make: 'Toyota', origin: 'Malaysia' },
            PMH: { make: 'Honda', origin: 'Malaysia' },
            PM1: { make: 'Honda', origin: 'Malaysia' },
            PP1: { make: 'Mazda', origin: 'Malaysia' },
            PM9: { make: 'BMW', origin: 'Malaysia' },
            JHM: { make: 'Honda', origin: 'Japan' },
            '1HG': { make: 'Honda', origin: 'USA' },
            '2HG': { make: 'Honda', origin: 'Canada' },
            JTD: { make: 'Toyota', origin: 'Japan' },
            JTE: { make: 'Toyota', origin: 'Japan' },
            '4T1': { make: 'Toyota', origin: 'USA' },
            MR0: { make: 'Toyota', origin: 'Thailand' },
            WZ1: { make: 'Toyota', origin: 'Austria/Japan' },
            JTH: { make: 'Lexus', origin: 'Japan' },
            JN1: { make: 'Nissan', origin: 'Japan' },
            MNT: { make: 'Nissan', origin: 'Thailand' },
            JMZ: { make: 'Mazda', origin: 'Japan' },
            JM1: { make: 'Mazda', origin: 'Japan' },
            MM8: { make: 'Mazda', origin: 'Thailand' },
            JA3: { make: 'Mitsubishi', origin: 'Japan' },
            MMB: { make: 'Mitsubishi', origin: 'Thailand' },
            JS2: { make: 'Suzuki', origin: 'Japan' },
            JF1: { make: 'Subaru', origin: 'Japan' },
            WBA: { make: 'BMW', origin: 'Germany' },
            WBS: { make: 'BMW', origin: 'Germany' },
            WDB: { make: 'Mercedes-Benz', origin: 'Germany' },
            WDD: { make: 'Mercedes-Benz', origin: 'Germany' },
            W1K: { make: 'Mercedes-Benz', origin: 'Germany' },
            WP0: { make: 'Porsche', origin: 'Germany' },
            WP1: { make: 'Porsche', origin: 'Germany' },
            WAU: { make: 'Audi', origin: 'Germany' },
            WVW: { make: 'Volkswagen', origin: 'Germany' },
            YV1: { make: 'Volvo', origin: 'Sweden' },
            ZHW: { make: 'Lamborghini', origin: 'Italy' },
            ZFF: { make: 'Ferrari', origin: 'Italy' },
            SBM: { make: 'McLaren', origin: 'United Kingdom' },
            SCF: { make: 'Aston Martin', origin: 'United Kingdom' },
            KMH: { make: 'Hyundai', origin: 'South Korea' },
            KNA: { make: 'Kia', origin: 'South Korea' },
            '1FA': { make: 'Ford', origin: 'USA' },
            '1FT': { make: 'Ford', origin: 'USA' },
            MNB: { make: 'Ford', origin: 'Thailand' },
            '1G1': { make: 'Chevrolet', origin: 'USA' },
            '5YJ': { make: 'Tesla', origin: 'USA' },
            '7SA': { make: 'Tesla', origin: 'USA' },
            LRW: { make: 'Tesla', origin: 'China' },
            LGX: { make: 'BYD', origin: 'China' },
            LVV: { make: 'Chery', origin: 'China' },
            L6T: { make: 'Geely', origin: 'China' },
        };

        const vdsModelMap = {
            '1HGCM826': { make: 'Honda', model: 'Accord' },
            '2HGFE2F5': { make: 'Honda', model: 'Civic' },
            PMHFC165:   { make: 'Honda', model: 'Civic' },
            ZHWUC1ZF:   { make: 'Lamborghini', model: 'Revuelto' },
            ZHWUF4ZF:   { make: 'Lamborghini', model: 'Huracan' },
            ZHWUA1ZL:   { make: 'Lamborghini', model: 'Urus' },
            WP0ZZZ99:   { make: 'Porsche', model: '911 GT3 RS' },
            WP0AB2A9:   { make: 'Porsche', model: '911 Carrera' },
            WP0AD2A9:   { make: 'Porsche', model: '911 Turbo S' },
            ZFF92LLA:   { make: 'Ferrari', model: '296 GTB' },
            ZFF95NLA:   { make: 'Ferrari', model: 'SF90 Stradale' },
            SBM14DCA:   { make: 'McLaren', model: '750S' },
            SBM13DAA:   { make: 'McLaren', model: '720S' },
            SCFHDDAJ:   { make: 'Aston Martin', model: 'Vantage' },
            WBS43AZ0:   { make: 'BMW', model: 'M4 Competition' },
            W1K7X8KB:   { make: 'Mercedes-Benz', model: 'AMG GT' },
            JN1AR5EF:   { make: 'Nissan', model: 'GT-R R35' },
            WZ1DB0C0:   { make: 'Toyota', model: 'GR Supra' },
            PM2L200S:   { make: 'Perodua', model: 'Myvi' },
            PL1CF6CR:   { make: 'Proton', model: 'X50' },
        };

        const yearCodes = 'ABCDEFGHJKLMNPRSTVWXY123456789';
        const code10    = vin.charAt(9);
        const char7     = vin.charAt(6);
        const yIdx      = yearCodes.indexOf(code10);
        const curMax    = new Date().getFullYear() + 1;

        let year = null;
        if (yIdx !== -1) {
            const candidateModern = 2010 + yIdx;
            const candidateLegacy = 1980 + yIdx;
            const isNa            = /^[1-5]/.test(vin);
            if (!isNa) {
                year = candidateModern <= curMax ? candidateModern : candidateLegacy;
            } else {
                year = /[A-Z]/.test(char7) && candidateModern <= curMax ? candidateModern : candidateLegacy;
            }
        }

        const wmi      = wmiMap[vin.slice(0, 3)] || null;
        const vdsMatch = vdsModelMap[vin.slice(0, 8)] || null;
        const make     = (vdsMatch && vdsMatch.make) || (wmi && wmi.make) || null;
        const model    = (vdsMatch && vdsMatch.model) || null;
        return {
            vin,
            make,
            model,
            origin: wmi ? wmi.origin : null,
            year,
        };
    };

    window.setVehicleFieldsLocked = function ($form, locked) {
        if (!$form || !$form.length) return;
        const $selects = $form.find('select[data-vehicle-make], select[data-vehicle-model], select[data-vehicle-year]');
        const $hint    = $form.find('.js-vin-lock-hint');

        if (locked) {
            $selects
                .prop('disabled', false)
                .addClass('vin-locked-select')
                .attr('tabindex', '-1')
                .attr('aria-disabled', 'true')
                .attr('data-vin-locked', '1');
            if ($hint.length) {
                $hint.html('Brand, Model &amp; Year are locked to VIN decoding. Type <strong>NO_VIN</strong> above to select manually.');
            }
        } else {
            $selects
                .removeClass('vin-locked-select')
                .removeAttr('tabindex')
                .removeAttr('aria-disabled')
                .removeAttr('data-vin-locked');
            const $make  = $form.find('select[data-vehicle-make]');
            const $model = $form.find('select[data-vehicle-model]');
            const $year  = $form.find('select[data-vehicle-year]');
            $make.prop('disabled', false);
            $model.prop('disabled', !$make.val());
            $year.prop('disabled', !($make.val() && $model.val()));
            if ($hint.length) {
                $hint.html('Manual mode active (<strong>NO_VIN</strong>): select Brand, Model &amp; Year below.');
            }
        }
    };

    function clearVehicleSelects($form) {
        const $makeEl = $form.find('select[data-vehicle-make]');
        if ($makeEl.length) {
            $makeEl.val('');
            populateVehicleModels($form, '', '', '');
        }
    }

    function applyDecodedVehicleToForm($form, info) {
        if (!$form || !$form.length || !info) return;
        const make  = info.make ? String(info.make) : '';
        const model = info.model ? String(info.model) : '';
        const year  = info.year ? String(info.year) : '';

        if (make) {
            const $makeEl = $form.find('[name="make"]');
            if ($makeEl.is('select') && !$makeEl.find('option').filter(function () { return this.value === make; }).length) {
                $makeEl.append($('<option>').val(make).text(make));
            }
            $makeEl.val(make);
            populateVehicleModels($form, make, model, year);
        } else {
            if (model) {
                const $modelEl = $form.find('[name="model"]');
                if ($modelEl.is('select') && !$modelEl.find('option').filter(function () { return this.value === model; }).length) {
                    $modelEl.append($('<option>').val(model).text(model));
                }
                $modelEl.val(model);
            }
            if (year) {
                const $yearEl = $form.find('[name="year"]');
                if ($yearEl.is('select') && !$yearEl.find('option').filter(function () { return this.value === year; }).length) {
                    $yearEl.append($('<option>').val(year).text(year));
                }
                $yearEl.val(year);
            }
        }

        window.setVehicleFieldsLocked($form, true);
    }

    $(document).on('mousedown keydown', 'select[data-vin-locked="1"]', function (e) {
        e.preventDefault();
        this.blur();
    });

    $(document).on('focus', 'select[data-vin-locked="1"]', function () {
        this.blur();
    });

    function renderVinDecodeBox($box, info, sourceLabel, mode) {
        $box.removeClass('vin-decode-error vin-decode-manual');
        if (mode === 'error') {
            $box.addClass('vin-decode-error');
            $box.html(`
                <div class="vin-decode-inner">
                    <span><i class="fa-solid fa-triangle-exclamation"></i> ${$('<div>').text(sourceLabel || 'VIN could not be matched.').html()}</span>
                </div>
            `).prop('hidden', false);
            return;
        }
        if (mode === 'manual') {
            $box.addClass('vin-decode-manual');
            $box.html(`
                <div class="vin-decode-inner">
                    <span><i class="fa-solid fa-sliders"></i> Manual Selection Mode (<strong>NO_VIN</strong>) &mdash; Select Brand, Model &amp; Year below.</span>
                </div>
            `).prop('hidden', false);
            return;
        }

        if (!info || (!info.make && !info.model && !info.year)) {
            $box.prop('hidden', true).empty();
            return;
        }

        const parts = [];
        if (info.make) {
            parts.push(`Manufacturer: <strong>${$('<div>').text(info.make).html()}</strong>${info.origin ? ` (${$('<div>').text(info.origin).html()})` : ''}`);
        }
        if (info.model) {
            parts.push(`Model: <strong>${$('<div>').text(info.model).html()}</strong>`);
        }
        if (info.year) {
            parts.push(`Model Year: <strong>${$('<div>').text(info.year).html()}</strong>`);
        }
        const badge = sourceLabel ? ` <small class="text-muted">[${$('<div>').text(sourceLabel).html()}]</small>` : '';

        $box.html(`
            <div class="vin-decode-inner">
                <span><i class="fa-solid fa-lock"></i> VIN Matched &amp; Locked &mdash; ${parts.join(' &bull; ')}${badge}</span>
            </div>
        `).prop('hidden', false);
    }

    function refreshVinDecodeBox($input, immediateLookup, isInitialLoad) {
        const $form = $input.closest('form');
        const $row  = $input.closest('.form-row');
        const $box  = $row.find('.vin-decode-box');
        if (!$box.length) return;

        const vin = String($input.val() || '').trim().toUpperCase();
        const prevTimer = $input.data('vinTimer');
        if (prevTimer) clearTimeout(prevTimer);

        const reqId = Number($input.data('vinReqId') || 0) + 1;
        $input.data('vinReqId', reqId);

        if (isNoVinExact(vin)) {
            window.setVehicleFieldsLocked($form, false);
            renderVinDecodeBox($box, null, '', 'manual');
            return;
        }

        window.setVehicleFieldsLocked($form, true);

        if (!/^[A-HJ-NPR-Z0-9]{17}$/.test(vin)) {
            $box.removeClass('vin-decode-error vin-decode-manual').prop('hidden', true).empty();
            if ($form.is('#registerVehicleForm') || !isInitialLoad) {
                if ($form.is('#registerVehicleForm')) {
                    clearVehicleSelects($form);
                }
            }
            return;
        }

        const info = window.decodeVIN(vin);
        if (info && info.make && info.model && info.year) {
            applyDecodedVehicleToForm($form, info);
            renderVinDecodeBox($box, info, 'ISO 3779');
            return;
        }

        $box.removeClass('vin-decode-error vin-decode-manual').html(`
            <div class="vin-decode-inner">
                <span><i class="fa-solid fa-spinner fa-spin"></i> Matching VIN via NHTSA vPIC...</span>
            </div>
        `).prop('hidden', false);

        const timer = setTimeout(() => {
            $.getJSON('/api/vehicles/decode_vin.php', { vin }, (res) => {
                if (Number($input.data('vinReqId')) !== reqId) return;
                if ($input.val().trim().toUpperCase() !== vin) return;

                if (res && res.status === 'success' && res.make && res.model && res.year) {
                    const merged = {
                        make:   res.make,
                        model:  res.model,
                        year:   res.year,
                        origin: res.origin || (info ? info.origin : ''),
                    };
                    applyDecodedVehicleToForm($form, merged);
                    renderVinDecodeBox($box, merged, res.source || 'NHTSA vPIC');
                } else {
                    if ($form.is('#registerVehicleForm')) {
                        clearVehicleSelects($form);
                    }
                    if (isInitialLoad && $form.is('#updateVehicleForm')) {
                        $box.removeClass('vin-decode-error vin-decode-manual').prop('hidden', true).empty();
                    } else {
                        renderVinDecodeBox(
                            $box,
                            null,
                            'VIN could not be matched to Brand, Model & Year. Enter a valid VIN or type NO_VIN to select manually.',
                            'error'
                        );
                    }
                }
            }).fail(() => {
                if (Number($input.data('vinReqId')) !== reqId) return;
                if ($form.is('#registerVehicleForm')) {
                    clearVehicleSelects($form);
                }
                renderVinDecodeBox(
                    $box,
                    null,
                    'Unable to match VIN right now. Enter a valid VIN or type NO_VIN to select manually.',
                    'error'
                );
            });
        }, immediateLookup ? 0 : 280);

        $input.data('vinTimer', timer);
    }

    $(document).on('input', 'input[data-vin-decode]', function () {
        refreshVinDecodeBox($(this), false, false);
    });

    $(document).on('blur', 'input[data-vin-decode]', function () {
        refreshVinDecodeBox($(this), true, false);
    });

    $(document).on('reset', 'form', function () {
        const $form = $(this);
        setTimeout(() => {
            $form.find('.input-shake, .is-invalid').removeClass('input-shake is-invalid');
            $form.find('.vin-decode-box').removeClass('vin-decode-error vin-decode-manual').prop('hidden', true).empty();
            const $makeSelect = $form.find('select[data-vehicle-make]');
            if ($makeSelect.length) {
                populateVehicleModels($form, $makeSelect.val(), '', '');
                window.setVehicleFieldsLocked($form, true);
            }
        }, 0);
    });

    $('input[data-vin-decode]').each(function () {
        refreshVinDecodeBox($(this), true, true);
    });
});
