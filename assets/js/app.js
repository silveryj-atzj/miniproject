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
});
