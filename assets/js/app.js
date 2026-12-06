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

    // Close modal when clicking outside the dialog
    $(document).on('click', '.modal-backdrop', function (e) {
        if (e.target === this) {
            $(this).prop('hidden', true);
        }
    });

    // Close any open modal with Escape key
    $(document).on('keydown', (e) => {
        if (e.key === 'Escape') {
            $('.modal-backdrop:not([hidden])').prop('hidden', true);
        }
    });

    // Password show/hide toggle
    $(document).on('click', '.password-toggle-btn', function () {
        const $btn   = $(this);
        const $input = $btn.closest('.password-field').find('input');
        if (!$input.length) return;

        const show = $input.attr('type') === 'password';
        $input.attr('type', show ? 'text' : 'password');
        $btn.attr('aria-label', show ? 'Hide password' : 'Show password');
        $btn.find('i')
            .toggleClass('fa-eye', !show)
            .toggleClass('fa-eye-slash', show);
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
            const isImg = mode === 'diagnostic'
                ? (/^image\/(jpeg|png)$/.test(typeLow) || /\.(jpg|jpeg|png)$/.test(nameLow))
                : (/^image\/(jpeg|png|webp)$/.test(typeLow) || /\.(jpg|jpeg|png|webp)$/.test(nameLow));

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
                    showAjaxNotification('error', 'Please select a JPG, PNG, or WEBP image.');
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

    // Offline ISO 3779 VIN Decoder
    window.decodeVIN = function (rawVin) {
        const vin = String(rawVin || '').trim().toUpperCase();
        if (!/^[A-Z0-9]{17}$/.test(vin)) {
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
            WBS: { make: 'BMW M', origin: 'Germany' },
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

        const wmi = wmiMap[vin.slice(0, 3)] || null;
        return {
            vin,
            make: wmi ? wmi.make : null,
            origin: wmi ? wmi.origin : null,
            year,
        };
    };

    function refreshVinDecodeBox($input) {
        const $row = $input.closest('.form-row');
        const $box = $row.find('.vin-decode-box');
        if (!$box.length) return;

        const info = window.decodeVIN($input.val());
        if (!info || (!info.make && !info.year)) {
            $box.prop('hidden', true).empty();
            return;
        }

        const parts = [];
        if (info.make) {
            parts.push(`Manufacturer: <strong>${info.make}</strong>${info.origin ? ` (${info.origin})` : ''}`);
        }
        if (info.year) {
            parts.push(`Model Year: <strong>${info.year}</strong>`);
        }

        $box.html(`
            <div class="vin-decode-inner">
                <span><i class="fa-solid fa-microchip"></i> VIN Decoded &mdash; ${parts.join(' &bull; ')}</span>
                <button type="button" class="btn btn-glass btn-sm js-apply-vin-decode"
                        data-make="${info.make || ''}" data-year="${info.year || ''}">
                    Auto-fill
                </button>
            </div>
        `).prop('hidden', false);
    }

    $(document).on('input blur', 'input[data-vin-decode]', function () {
        refreshVinDecodeBox($(this));
    });

    $(document).on('reset', 'form', function () {
        const $form = $(this);
        setTimeout(() => {
            $form.find('.vin-decode-box').prop('hidden', true).empty();
        }, 0);
    });

    $('input[data-vin-decode]').each(function () {
        refreshVinDecodeBox($(this));
    });

    $(document).on('click', '.js-apply-vin-decode', function () {
        const $btn  = $(this);
        const $form = $btn.closest('form');
        const make  = $btn.data('make');
        const year  = $btn.data('year');

        if (make) {
            $form.find('input[name="make"]').val(make).trigger('input');
        }
        if (year) {
            $form.find('input[name="year"]').val(year).trigger('input');
        }
        if (typeof showAjaxNotification === 'function') {
            showAjaxNotification('success', 'Applied decoded Make / Model Year from VIN.');
        }
    });
});
