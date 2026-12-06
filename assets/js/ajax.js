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

    let latestVehicleReq = 0;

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
        const reqId    = ++latestVehicleReq;
        const q        = $searchInput.val().trim();
        const archived = $archivedCheck.length && $archivedCheck.is(':checked') ? '1' : '0';

        $.getJSON('/api/vehicles/search.php', { q, archived }, (res) => {
            if (reqId !== latestVehicleReq) return;

            if (res.status !== 'success') {
                handleAjaxResponseError(res, null, 'Failed to search vehicles.');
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
        }).fail((xhr) => {
            if (reqId !== latestVehicleReq) return;
            handleAjaxNetworkFail(xhr, 'Network error while searching.');
        });
    }

    window.refreshVehiclesTable = fetchVehicles;

    let searchTimer = null;
    $searchInput.on('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(fetchVehicles, 250);
    });

    $archivedCheck.on('change', fetchVehicles);
});

// Real-time account field uniqueness validation
$(() => {
    const $forms = $('form[data-account-check]');
    if (!$forms.length) return;

    $forms.find('input[name="username"], input[name="email"], input[name="phone"]').each(function () {
        const $input = $(this);
        const field  = $input.attr('name');
        let timer    = null;

        function runCheck() {
            const val = $input.val().trim();
            if (!val) {
                setFieldHint($input, '', '');
                return;
            }

            $.getJSON('/api/account/check_unique.php', { field, value: val }, (res) => {
                if ($input.val().trim() !== val) return;

                if (res.status === 'success') {
                    setFieldHint($input, 'ok', res.message || 'Available');
                } else {
                    setFieldHint($input, 'err', res.message || 'Invalid value.');
                }
            }).fail(() => {
                if ($input.val().trim() !== val) return;
                setFieldHint($input, 'err', 'Unable to verify right now.');
            });
        }

        $input.on('input', () => {
            clearTimeout(timer);
            timer = setTimeout(runCheck, 300);
        });

        $input.on('blur', () => {
            clearTimeout(timer);
            runCheck();
        });
    });
});

// Real-time vehicle plate & VIN uniqueness validation
$(() => {
    const $forms = $('form[data-vehicle-check]');
    if (!$forms.length) return;

    $forms.each(function () {
        const $form     = $(this);
        const excludeId = $form.data('exclude-id') || '';

        $form.find('input[name="license_plate"], input[name="vin"]').each(function () {
            const $input = $(this);
            const field  = $input.attr('name');
            let timer    = null;

            function runCheck() {
                const val = $input.val().trim().toUpperCase();
                if (!val) {
                    setFieldHint($input, '', '');
                    return;
                }

                $.getJSON('/api/vehicles/check_unique.php', {
                    field,
                    value: val,
                    exclude_id: excludeId,
                }, (res) => {
                    if ($input.val().trim().toUpperCase() !== val) return;

                    if (res.status === 'success') {
                        setFieldHint($input, 'ok', res.message || 'Available');
                    } else if (res.redirect) {
                        handleAjaxResponseError(res, null, 'Session expired.');
                    } else {
                        setFieldHint($input, 'err', res.message || 'Invalid value.');
                    }
                }).fail(() => {
                    if ($input.val().trim().toUpperCase() !== val) return;
                    setFieldHint($input, 'err', 'Unable to verify right now.');
                });
            }

            $input.on('input', () => {
                clearTimeout(timer);
                timer = setTimeout(runCheck, 300);
            });

            $input.on('blur', () => {
                clearTimeout(timer);
                runCheck();
            });
        });
    });
});
