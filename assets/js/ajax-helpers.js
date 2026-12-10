function showAjaxNotification(type, message, duration = 3000) {
    const container = $('#toastContainer');
    if (!container.length) return;

    const color = type === 'error' ? '#ff4444' : (type === 'success' ? '#4ade80' : '#ffbc0d');
    const toast = $('<div>').addClass('toast').append(
        $('<span>').addClass('toast-accent').css({
            backgroundColor: color,
            boxShadow: `0 0 8px ${color}`,
        }),
        $('<span>').text(message)
    );

    container.append(toast);

    setTimeout(() => {
        toast.fadeOut(240, () => toast.remove());
    }, duration);
}

function setFieldHint($input, state, message) {
    const $pwdWrap = $input.closest('.password-field');
    const $target  = $pwdWrap.length ? $pwdWrap : $input;

    $target.siblings('.err, .ok').remove();
    if (state === 'err' && message) {
        $input.addClass('is-invalid');
    } else {
        $input.removeClass('input-shake is-invalid');
    }

    if (!message) return;

    const cls = state === 'ok' ? 'ok' : 'err';
    $target.after($('<span>').addClass(cls).text(message));
}

function escapeHtml(text) {
    return $('<div>').text(text ?? '').html();
}

function clearFormHints($form) {
    if (!$form || !$form.length) return;
    $form.find('.err, .ok').remove();
    $form.find('.input-shake, .is-invalid').removeClass('input-shake is-invalid');
    $form.find('.ajax-inline-alert').remove();
}

function applyFormErrors($form, errors, fallbackMessage) {
    const entries = Object.entries(errors || {});
    const generalErrors = [];
    let $firstErrored = null;

    for (const [name, msg] of entries) {
        const $field = $form.find('[name="' + name + '"]').first();
        if ($field.length) {
            setFieldHint($field, 'err', msg);
            if (!$firstErrored) {
                $firstErrored = $field;
            }
        } else if (msg) {
            generalErrors.push(msg);
        }
    }

    if ($firstErrored && $firstErrored.is(':visible')) {
        $firstErrored.trigger('focus');
    }

    if (generalErrors.length) {
        $form.prepend(
            $('<div>')
                .addClass('alert alert-error ajax-inline-alert')
                .css('margin-bottom', '12px')
                .text(generalErrors[0])
        );
    }

    showAjaxNotification('error', fallbackMessage || generalErrors[0] || 'Please check your input.');
}

function setButtonLoading($btn, isLoading, loadingText = 'Processing...') {
    if (!$btn || !$btn.length) return;

    if (isLoading) {
        if ($btn.data('orig-html') === undefined) {
            $btn.data('orig-html', $btn.html());
        }
        $btn.prop('disabled', true).text(loadingText);
    } else {
        $btn.prop('disabled', false);
        const origHtml = $btn.data('orig-html');
        if (origHtml !== undefined) {
            $btn.html(origHtml);
        }
    }
}

function handleAjaxResponseError(res, $form, fallbackMsg) {
    if (res && res.redirect) {
        showAjaxNotification('error', res.message || 'Session expired.');
        setTimeout(() => {
            window.location.href = res.redirect;
        }, 800);
        return;
    }

    if (res && res.errors && $form && $form.length) {
        applyFormErrors($form, res.errors, res.message || fallbackMsg);
        return;
    }

    showAjaxNotification('error', (res && res.message) || fallbackMsg || 'Request failed.');
}

function handleAjaxNetworkFail(xhr, fallbackMsg) {
    const res = xhr && xhr.responseJSON ? xhr.responseJSON : null;
    if (res && res.redirect) {
        handleAjaxResponseError(res, null, fallbackMsg);
        return;
    }
    if (res && res.message) {
        showAjaxNotification('error', res.message);
        return;
    }
    showAjaxNotification('error', fallbackMsg || 'Network or server error. Please try again.');
}

function renderPaginationBar($container, pagination, onPageChange) {
    if (!$container || !$container.length || !pagination) return;

    const page       = Number(pagination.page || 1);
    const total      = Number(pagination.total || 0);
    const perPage    = Number(pagination.perPage || 10);
    const totalPages = Math.max(1, Number(pagination.totalPages || 1));

    if (total === 0) {
        $container.empty();
        return;
    }

    const from = ((page - 1) * perPage) + 1;
    const to   = Math.min(total, page * perPage);

    const $info = $('<span>')
        .addClass('pagination-info')
        .text(`Showing ${from}\u2013${to} of ${total}`);

    const $controls = $('<div>').addClass('pagination-controls');

    function makeBtn(label, targetPage, disabled, active) {
        const $b = $('<button>')
            .attr('type', 'button')
            .addClass('page-btn')
            .prop('disabled', disabled)
            .text(label);
        if (active) $b.addClass('active');
        if (!disabled && !active) {
            $b.on('click', () => onPageChange(targetPage));
        }
        return $b;
    }

    $controls.append(makeBtn('Prev', page - 1, page <= 1, false));

    const start = Math.max(1, page - 2);
    const end   = Math.min(totalPages, page + 2);
    for (let p = start; p <= end; p++) {
        $controls.append(makeBtn(String(p), p, false, p === page));
    }

    $controls.append(makeBtn('Next', page + 1, page >= totalPages, false));

    $container.empty().append($info, $controls);
}
