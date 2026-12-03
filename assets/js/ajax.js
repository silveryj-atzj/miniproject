$(() => {
    $('#navToggle').on('click', () => {
        $('#navLinks').toggleClass('open');
    });
});

$(() => {
    const $searchInput   = $('#vehicleSearchInput');
    const $archivedCheck = $('#showArchivedToggle');
    const $tableBody     = $('#vehicleTableBody');

    if (!$tableBody.length) return;

    function escapeHtml(text) {
        return $('<div>').text(text ?? '').html();
    }

    function renderDueBadge(v) {
        if (!v.ComputedDueStatus) {
            return '<span class="text-muted">No schedule yet</span>';
        }
        const isOverdue = v.ComputedDueStatus === 'Overdue';
        const pillClass = isOverdue ? 'status-open-job' : 'status-available';
        return `
            <span class="status-pill ${pillClass}">${escapeHtml(v.ComputedDueStatus)}</span>
            <div class="text-muted" style="font-size: 0.76rem; margin-top: 4px;">
                ${escapeHtml(v.NextDueDate)} &bull; ${Number(v.NextDueMileage).toLocaleString()} km
            </div>
        `;
    }

    function fetchVehicles() {
        const q        = $searchInput.val().trim();
        const archived = $archivedCheck.length && $archivedCheck.is(':checked') ? '1' : '0';

        $.getJSON('/api/vehicles/search.php', { q, archived }, (res) => {
            if (res.status !== 'success') {
                showAjaxNotification('error', res.message || 'Failed to search vehicles.');
                return;
            }

            const rows = res.vehicles || [];
            $('#vehicleResultCount').text(rows.length);

            if (!rows.length) {
                $tableBody.html('<tr><td colspan="8" class="table-empty">No vehicles match your search.</td></tr>');
                return;
            }

            const html = rows.map((v) => {
                const archivedBadge = Number(v.IsActive) === 0
                    ? ' <span class="status-pill status-danger">Archived</span>'
                    : '';

                return `
                    <tr>
                        <td><span class="bay-chip">${escapeHtml(v.VehicleID)}</span></td>
                        <td><span class="plate-tag">${escapeHtml(v.LicensePlate)}</span>${archivedBadge}</td>
                        <td style="font-family: monospace; font-size: 0.82rem;">${escapeHtml(v.VIN)}</td>
                        <td><strong>${escapeHtml(v.Make)} ${escapeHtml(v.Model)}</strong> <span class="text-muted">(${escapeHtml(v.Year)})</span></td>
                        <td>${escapeHtml(v.OwnerName)}</td>
                        <td>${Number(v.CurrentMileage).toLocaleString()} km</td>
                        <td>${renderDueBadge(v)}</td>
                        <td class="text-right">
                            <a href="/pages/vehicles/detail.php?id=${encodeURIComponent(v.VehicleID)}" class="btn-table btn-inspect">View Details</a>
                        </td>
                    </tr>
                `;
            }).join('');

            $tableBody.html(html);
        }).fail(() => {
            showAjaxNotification('error', 'Network error while searching.');
        });
    }

    let searchTimer = null;
    $searchInput.on('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(fetchVehicles, 250);
    });

    $archivedCheck.on('change', fetchVehicles);
});