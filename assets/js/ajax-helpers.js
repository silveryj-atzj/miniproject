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