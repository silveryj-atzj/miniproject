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
            const isImg = /^image\/(jpeg|png|webp)$/.test(typeLow) || /\.(jpg|jpeg|png|webp)$/.test(nameLow);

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
});
