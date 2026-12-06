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


// Admin user directory live search, role filter & create technician
$(() => {
    const $tableBody   = $('#userTableBody');
    const $searchForm  = $('#userSearchForm');
    const $searchInput = $('#userSearchInput');
    const $roleFilter  = $('#userRoleFilter');
    const $roleHidden  = $('#userRoleHidden');

    if (!$tableBody.length) return;

    let latestUserReq = 0;

    function fetchUsers() {
        const reqId = ++latestUserReq;
        const role  = $roleHidden.val() || 'all';
        const q     = $searchInput.val().trim();

        $.getJSON('/api/admin/users_search.php', { role, q }, (res) => {
            if (reqId !== latestUserReq) return;

            if (res.status !== 'success') {
                handleAjaxResponseError(res, null, 'Failed to load users.');
                return;
            }

            const rows = res.users || [];
            if (!rows.length) {
                $tableBody.html('<tr><td colspan="7" class="table-empty">No matching user accounts found.</td></tr>');
                return;
            }

            const html = rows.map((u) => {
                const isActive = String(u.AccountStatus).toLowerCase() === 'active';
                const isTech   = String(u.Role).toLowerCase() === 'technician';
                const created  = String(u.CreatedAt || '').slice(0, 10);

                return `
                    <tr>
                        <td><span class="bay-chip">${escapeHtml(u.UserID)}</span></td>
                        <td><strong>${escapeHtml(u.Username)}</strong></td>
                        <td class="text-muted">${escapeHtml(u.Email)}</td>
                        <td>${escapeHtml(u.PhoneNumber)}</td>
                        <td>
                            <span class="status-pill ${isTech ? 'status-in-progress' : 'status-open-job'}">
                                ${escapeHtml(u.Role)}
                            </span>
                        </td>
                        <td>
                            <span class="status-pill ${isActive ? 'status-available' : 'status-danger'}">
                                ${escapeHtml(u.AccountStatus)}
                            </span>
                        </td>
                        <td class="text-muted">${escapeHtml(created)}</td>
                    </tr>
                `;
            }).join('');

            $tableBody.html(html);
        }).fail((xhr) => {
            if (reqId !== latestUserReq) return;
            handleAjaxNetworkFail(xhr, 'Network error while searching users.');
        });
    }

    window.refreshAdminUsersTable = fetchUsers;

    $roleFilter.on('click', '.filter-btn', function (e) {
        e.preventDefault();
        const $btn = $(this);
        const role = $btn.data('role') || 'all';

        $roleFilter.find('.filter-btn').removeClass('active');
        $btn.addClass('active');
        $roleHidden.val(role);
        fetchUsers();
    });

    let timer = null;
    $searchInput.on('input', () => {
        clearTimeout(timer);
        timer = setTimeout(fetchUsers, 250);
    });

    $searchForm.on('submit', (e) => {
        e.preventDefault();
        clearTimeout(timer);
        fetchUsers();
    });

    $('#userSearchResetBtn').on('click', () => {
        clearTimeout(timer);
        $searchInput.val('');
        $roleHidden.val('all');
        $roleFilter.find('.filter-btn').removeClass('active')
            .filter('[data-role="all"]').addClass('active');
        fetchUsers();
    });
});

$(() => {
    const $form = $('#createTechForm');
    if (!$form.length) return;

    $form.on('submit', function (e) {
        e.preventDefault();
        const $btn = $form.find('button[type="submit"]');
        clearFormHints($form);
        setButtonLoading($btn, true, 'Creating...');

        $.ajax({
            url: '/pages/admin/users.php',
            method: 'POST',
            data: $form.serialize(),
            dataType: 'json',
        }).done((res) => {
            if (res.status === 'success') {
                $form[0].reset();
                clearFormHints($form);
                showAjaxNotification('success', res.message || 'Technician created.');
                if (typeof window.refreshAdminUsersTable === 'function') {
                    window.refreshAdminUsersTable();
                }
            } else {
                handleAjaxResponseError(res, $form, 'Could not create technician.');
            }
        }).fail((xhr) => {
            handleAjaxNetworkFail(xhr, 'Network error while creating technician.');
        }).always(() => {
            setButtonLoading($btn, false);
        });
    });
});


// Profile update & password change via AJAX
$(() => {
    const $profileForm = $('#updateProfileForm');
    if ($profileForm.length) {
        $profileForm.on('submit', function (e) {
            e.preventDefault();
            const $btn = $profileForm.find('button[type="submit"]');
            clearFormHints($profileForm);
            setButtonLoading($btn, true, 'Saving...');

            $.ajax({
                url: '/pages/account/profile.php',
                method: 'POST',
                data: $profileForm.serialize(),
                dataType: 'json',
            }).done((res) => {
                if (res.status === 'success') {
                    if (res.username && res.role) {
                        $('#navUserLabel').text(`${res.username} (${res.role})`);
                    }
                    showAjaxNotification('success', res.message || 'Profile updated.');
                } else {
                    handleAjaxResponseError(res, $profileForm, 'Failed to update profile.');
                }
            }).fail((xhr) => {
                handleAjaxNetworkFail(xhr, 'Network error while updating profile.');
            }).always(() => {
                setButtonLoading($btn, false);
            });
        });
    }

    const $pwdForm = $('#changePasswordForm');
    if ($pwdForm.length) {
        $pwdForm.on('submit', function (e) {
            e.preventDefault();
            const $btn = $pwdForm.find('button[type="submit"]');
            clearFormHints($pwdForm);
            setButtonLoading($btn, true, 'Updating...');

            $.ajax({
                url: '/pages/account/profile.php',
                method: 'POST',
                data: $pwdForm.serialize(),
                dataType: 'json',
            }).done((res) => {
                if (res.status === 'success') {
                    $pwdForm[0].reset();
                    showAjaxNotification('success', res.message || 'Password updated.');
                } else {
                    handleAjaxResponseError(res, $pwdForm, 'Failed to update password.');
                }
            }).fail((xhr) => {
                handleAjaxNetworkFail(xhr, 'Network error while updating password.');
            }).always(() => {
                setButtonLoading($btn, false);
            });
        });
    }
});

// Register Vehicle modal submission via AJAX
$(() => {
    const $form = $('#registerVehicleForm');
    if (!$form.length) return;

    $form.on('submit', function (e) {
        e.preventDefault();
        const $btn = $form.find('button[type="submit"]');
        clearFormHints($form);
        setButtonLoading($btn, true, 'Registering...');

        $.ajax({
            url: '/pages/vehicles/vehicle_index.php',
            method: 'POST',
            data: $form.serialize(),
            dataType: 'json',
        }).done((res) => {
            if (res.status === 'success') {
                $form[0].reset();
                clearFormHints($form);
                $('#registerVehicleModal').prop('hidden', true);
                showAjaxNotification('success', res.message || 'Vehicle registered.');
                if (typeof window.refreshVehiclesTable === 'function') {
                    window.refreshVehiclesTable();
                }
            } else {
                handleAjaxResponseError(res, $form, 'Could not register vehicle.');
            }
        }).fail((xhr) => {
            handleAjaxNetworkFail(xhr, 'Network error while registering vehicle.');
        }).always(() => {
            setButtonLoading($btn, false);
        });
    });
});
