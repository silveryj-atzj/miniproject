function showAjaxNotification(type, message, duration = 3000) {
    const container = $('#toastContainer');
    if (!container.length) return;

    const color = type === 'error' ? '#ff4444' : '#ffbc0d';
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
    // 先清掉这个输入框同级已有的 .err / .ok（包括 PHP 原来输出的 .err）
    $input.siblings('.err, .ok').remove();

    if (!message) return;

    const cls = state === 'ok' ? 'ok' : 'err';
    $input.after($('<span>').addClass(cls).text(message));
}