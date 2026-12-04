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
});
