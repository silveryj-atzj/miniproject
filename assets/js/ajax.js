$(() => {
    $('#navToggle').on('click', () => {
        $('#navLinks').toggleClass('open');
    });
});

$(() => {
    const $searchInput   = $('#vehicleSearchInput');
    const $archivedCheck = $('#showArchivedToggle');
    const $tableBody     = $('#vehicleTableBody');
    const $table         = $('#vehicleRegistryTable');
    const $perPageSelect = $('#vehiclePerPage');
    const $paginationBar = $('#vehiclePaginationBar');

    if (!$tableBody.length) return;

    let latestVehicleReq = 0;
    const state = {
        sort: 'VehicleID',
        dir: 'desc',
        page: 1,
        perPage: Number($perPageSelect.val() || 10),
    };

    function updateSortHeaders() {
        $table.find('.sortable-th').each(function () {
            const $th   = $(this);
            const col   = $th.data('sort');
            const $icon = $th.find('.sort-icon i');
            if (col === state.sort) {
                $th.addClass('sort-active').attr('data-dir', state.dir);
                $icon.attr('class', state.dir === 'asc' ? 'fa-solid fa-sort-up' : 'fa-solid fa-sort-down');
            } else {
                $th.removeClass('sort-active').removeAttr('data-dir');
                $icon.attr('class', 'fa-solid fa-sort');
            }
        });
    }

    function renderDueBadge(v) {
        if (!v.ComputedDueStatus) {
            return '<span class="text-muted">No schedule yet</span>';
        }
        const isOverdue = v.ComputedDueStatus === 'Overdue';
        const pillClass = isOverdue ? 'status-open-job' : 'status-available';
        const cdClass   = v.CountdownUrgency === 'overdue'
            ? 'countdown-overdue'
            : (v.CountdownUrgency === 'soon' ? 'countdown-soon' : 'text-muted');
        const cdHtml    = v.CountdownText
            ? `<div class="due-countdown-mini ${cdClass}">${escapeHtml(v.CountdownText)}</div>`
            : '';

        return `
            <span class="status-pill ${pillClass}">${escapeHtml(v.ComputedDueStatus)}</span>
            <div class="text-muted" style="font-size: 0.76rem; margin-top: 4px;">
                ${escapeHtml(v.NextDueDate)} &bull; ${Number(v.NextDueMileage).toLocaleString()} km
            </div>
            ${cdHtml}
        `;
    }

    function fetchVehicles() {
        const reqId    = ++latestVehicleReq;
        const q        = $searchInput.val().trim();
        const archived = $archivedCheck.length && $archivedCheck.is(':checked') ? '1' : '0';

        $.getJSON('/api/vehicles/search.php', {
            q,
            archived,
            sort: state.sort,
            dir: state.dir,
            page: state.page,
            per_page: state.perPage,
        }, (res) => {
            if (reqId !== latestVehicleReq) return;

            if (res.status !== 'success') {
                handleAjaxResponseError(res, null, 'Failed to search vehicles.');
                return;
            }

            const rows       = res.vehicles || [];
            const pagination = res.pagination || { page: state.page, perPage: state.perPage, total: rows.length, totalPages: 1 };
            state.page       = pagination.page;
            $('#vehicleResultCount').text(pagination.total);

            renderPaginationBar($paginationBar, pagination, (nextPage) => {
                state.page = nextPage;
                fetchVehicles();
            });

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
                        <td><span class="plate-hover-wrap"><span class="plate-tag">${escapeHtml(v.LicensePlate)}</span><span class="plate-hover-tip">${escapeHtml(v.Make)} ${escapeHtml(v.Model)} (${escapeHtml(v.Year)})</span></span>${archivedBadge}</td>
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

    if ($paginationBar.length && Number($paginationBar.data('total') || 0) > 0) {
        renderPaginationBar($paginationBar, {
            page: Number($paginationBar.data('page') || 1),
            perPage: Number($paginationBar.data('per-page') || 10),
            total: Number($paginationBar.data('total') || 0),
            totalPages: Number($paginationBar.data('total-pages') || 1),
        }, (nextPage) => {
            state.page = nextPage;
            fetchVehicles();
        });
    }

    $table.on('click', '.sortable-th', function () {
        const col = $(this).data('sort');
        if (!col) return;
        if (state.sort === col) {
            state.dir = state.dir === 'asc' ? 'desc' : 'asc';
        } else {
            state.sort = col;
            state.dir  = 'asc';
        }
        state.page = 1;
        updateSortHeaders();
        fetchVehicles();
    });

    $perPageSelect.on('change', function () {
        state.perPage = Number($(this).val() || 10);
        state.page    = 1;
        fetchVehicles();
    });

    let searchTimer = null;
    $searchInput.on('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => {
            state.page = 1;
            fetchVehicles();
        }, 250);
    });

    $archivedCheck.on('change', () => {
        state.page = 1;
        fetchVehicles();
    });
});

// Real-time account field uniqueness validation
$(() => {
    const $forms = $('form[data-account-check]');
    if (!$forms.length) return;

    $forms.find('input[name="username"], input[name="email"], input[name="phone"]').each(function () {
        const $input = $(this);
        const $form  = $input.closest('form');
        const scope  = $form.attr('data-account-check') || '';
        const field  = $input.attr('name');
        let timer    = null;

        function runCheck() {
            if ($input.prop('disabled')) return;
            const val = $input.val().trim();
            if (!val) {
                setFieldHint($input, '', '');
                return;
            }

            $.getJSON('/api/account/check_unique.php', { field, value: val, scope }, (res) => {
                if ($input.prop('disabled') || $input.val().trim() !== val) return;

                if (res.status === 'success') {
                    setFieldHint($input, 'ok', res.message || 'Available');
                } else {
                    setFieldHint($input, 'err', res.message || 'Invalid value.');
                }
            }).fail(() => {
                if ($input.prop('disabled') || $input.val().trim() !== val) return;
                setFieldHint($input, 'err', 'Unable to verify right now.');
            });
        }

        $input.on('input', () => {
            clearTimeout(timer);
            timer = setTimeout(runCheck, 300);
        });

        $input.on('blur', (e) => {
            clearTimeout(timer);
            if (e.relatedTarget && e.relatedTarget.id === 'cancelProfileBtn') return;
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


// Admin user directory live search, role filter, sort, pagination & create technician
$(() => {
    const $tableBody     = $('#userTableBody');
    const $table         = $('#userDirectoryTable');
    const $searchForm    = $('#userSearchForm');
    const $searchInput   = $('#userSearchInput');
    const $roleFilter    = $('#userRoleFilter');
    const $roleHidden    = $('#userRoleHidden');
    const $perPageSelect = $('#userPerPage');
    const $paginationBar = $('#userPaginationBar');

    if (!$tableBody.length) return;

    let latestUserReq = 0;
    const state = {
        sort: 'CreatedAt',
        dir: 'desc',
        page: 1,
        perPage: Number($perPageSelect.val() || 10),
    };

    function updateUserSortHeaders() {
        $table.find('.sortable-th').each(function () {
            const $th   = $(this);
            const col   = $th.data('sort');
            const $icon = $th.find('.sort-icon i');
            if (col === state.sort) {
                $th.addClass('sort-active').attr('data-dir', state.dir);
                $icon.attr('class', state.dir === 'asc' ? 'fa-solid fa-sort-up' : 'fa-solid fa-sort-down');
            } else {
                $th.removeClass('sort-active').removeAttr('data-dir');
                $icon.attr('class', 'fa-solid fa-sort');
            }
        });
    }

    function fetchUsers() {
        const reqId = ++latestUserReq;
        const role  = $roleHidden.val() || 'all';
        const q     = $searchInput.val().trim();

        $.getJSON('/api/admin/users_search.php', {
            role,
            q,
            sort: state.sort,
            dir: state.dir,
            page: state.page,
            per_page: state.perPage,
            _: Date.now(),
        }, (res) => {
            if (reqId !== latestUserReq) return;

            if (res.status !== 'success') {
                handleAjaxResponseError(res, null, 'Failed to load users.');
                return;
            }

            const rows       = res.users || [];
            const pagination = res.pagination || { page: state.page, perPage: state.perPage, total: rows.length, totalPages: 1 };
            state.page       = pagination.page;

            renderPaginationBar($paginationBar, pagination, (nextPage) => {
                state.page = nextPage;
                fetchUsers();
            });

            if (!rows.length) {
                $tableBody.html('<tr><td colspan="8" class="table-empty">No matching user accounts found.</td></tr>');
                return;
            }

            const html = rows.map((u) => {
                const isActive = String(u.AccountStatus).toLowerCase() === 'active';
                const roleLow  = String(u.Role).toLowerCase();
                const roleCls  = roleLow === 'admin'
                    ? 'status-admin'
                    : (roleLow === 'technician' ? 'status-in-progress' : 'status-open-job');
                const created  = String(u.CreatedAt || '').slice(0, 10);
                const init     = String(u.Username || 'U').trim().charAt(0).toUpperCase() || 'U';
                const avatarHtml = u.AvatarUrl
                    ? `<img src="${escapeHtml(u.AvatarUrl)}" alt="">`
                    : escapeHtml(init);

                const actionCell = roleLow !== 'admin'
                    ? (isActive
                        ? `
                            <form method="post"
                                  class="deactivate-user-form"
                                  style="display:inline;"
                                  data-user-id="${escapeHtml(u.UserID)}"
                                  data-username="${escapeHtml(u.Username)}">
                                <input type="hidden" name="action" value="deactivate_user">
                                <input type="hidden" name="user_id" value="${escapeHtml(u.UserID)}">
                                <button type="submit" class="btn-table btn-deactivate">Deactivate</button>
                            </form>
                        `
                        : `
                            <form method="post"
                                  class="reactivate-user-form"
                                  style="display:inline;"
                                  data-user-id="${escapeHtml(u.UserID)}"
                                  data-username="${escapeHtml(u.Username)}">
                                <input type="hidden" name="action" value="reactivate_user">
                                <input type="hidden" name="user_id" value="${escapeHtml(u.UserID)}">
                                <button type="submit" class="btn-table btn-reactivate">Reactivate</button>
                            </form>
                        `)
                    : '<span class="text-muted">&mdash;</span>';

                return `
                    <tr>
                        <td><span class="bay-chip">${escapeHtml(u.UserID)}</span></td>
                        <td>
                            <div class="user-cell">
                                <span class="mini-avatar">${avatarHtml}</span>
                                <strong>${escapeHtml(u.Username)}</strong>
                            </div>
                        </td>
                        <td class="text-muted">${escapeHtml(u.Email)}</td>
                        <td>${escapeHtml(u.PhoneNumber)}</td>
                        <td>
                            <span class="status-pill ${roleCls}">
                                ${escapeHtml(u.Role)}
                            </span>
                        </td>
                        <td>
                            <span class="status-pill ${isActive ? 'status-available' : 'status-danger'}">
                                ${escapeHtml(u.AccountStatus)}
                            </span>
                            ${!isActive && u.DeactivationRemark ? `
                                <div class="text-muted" style="font-size: 0.75rem; margin-top: 4px; max-width: 220px; line-height: 1.3;">
                                    Reason: ${escapeHtml(u.DeactivationRemark)}
                                </div>
                            ` : ''}
                        </td>
                        <td class="text-muted">${escapeHtml(created)}</td>
                        <td class="text-right">${actionCell}</td>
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

    if ($paginationBar.length && Number($paginationBar.data('total') || 0) > 0) {
        renderPaginationBar($paginationBar, {
            page: Number($paginationBar.data('page') || 1),
            perPage: Number($paginationBar.data('per-page') || 10),
            total: Number($paginationBar.data('total') || 0),
            totalPages: Number($paginationBar.data('total-pages') || 1),
        }, (nextPage) => {
            state.page = nextPage;
            fetchUsers();
        });
    }

    $table.on('click', '.sortable-th', function () {
        const col = $(this).data('sort');
        if (!col) return;
        if (state.sort === col) {
            state.dir = state.dir === 'asc' ? 'desc' : 'asc';
        } else {
            state.sort = col;
            state.dir  = 'asc';
        }
        state.page = 1;
        updateUserSortHeaders();
        fetchUsers();
    });

    $perPageSelect.on('change', function () {
        state.perPage = Number($(this).val() || 10);
        state.page    = 1;
        fetchUsers();
    });

    $roleFilter.on('click', '.filter-btn', function (e) {
        e.preventDefault();
        const $btn = $(this);
        const role = $btn.data('role') || 'all';

        $roleFilter.find('.filter-btn').removeClass('active');
        $btn.addClass('active');
        $roleHidden.val(role);
        state.page = 1;
        fetchUsers();
    });

    let timer = null;
    $searchInput.on('input', () => {
        clearTimeout(timer);
        timer = setTimeout(() => {
            state.page = 1;
            fetchUsers();
        }, 250);
    });

    $searchForm.on('submit', (e) => {
        e.preventDefault();
        clearTimeout(timer);
        state.page = 1;
        fetchUsers();
    });

    $('#userSearchResetBtn').on('click', () => {
        clearTimeout(timer);
        $searchInput.val('');
        $roleHidden.val('all');
        $roleFilter.find('.filter-btn').removeClass('active')
            .filter('[data-role="all"]').addClass('active');
        state.page = 1;
        fetchUsers();
    });

    $(document).on('submit', '.deactivate-user-form', function (e) {
        e.preventDefault();
        const $form    = $(this);
        const userId   = $form.attr('data-user-id') || '';
        const username = $form.attr('data-username') || userId;
        const $modal   = $('#deactivateUserModal');

        if ($modal.length) {
            $('#deactivateUserId').val(userId);
            $('#deactivateUserLabel').text(`${userId} (${username})`);
            $('#deactivateRemark').val('').removeClass('is-invalid');
            $('#deactivateRemarkErr').text('').attr('hidden', true);
            $modal.removeAttr('hidden');
            setTimeout(() => $('#deactivateRemark').trigger('focus'), 30);
            return;
        }
    });

    $(document).on('input', '#deactivateRemark', function () {
        $(this).removeClass('is-invalid');
        $('#deactivateRemarkErr').text('').attr('hidden', true);
    });

    $(document).on('submit', '#deactivateUserForm', function (e) {
        e.preventDefault();
        const $form  = $(this);
        const $rem   = $('#deactivateRemark');
        const $err   = $('#deactivateRemarkErr');
        const remark = ($rem.val() || '').trim();

        if (!remark) {
            $rem.addClass('is-invalid').trigger('focus');
            $err.text('Please provide a reason/remark for deactivating this account.').removeAttr('hidden');
            return;
        }

        const $btn = $form.find('button[type="submit"]');
        setButtonLoading($btn, true, 'Deactivating...');

        $.ajax({
            url: '/pages/admin/users.php',
            method: 'POST',
            data: $form.serialize(),
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            dataType: 'json',
        }).done((res) => {
            setButtonLoading($btn, false);
            if (res.status === 'success') {
                $('#deactivateUserModal').attr('hidden', true);
                showAjaxNotification('success', res.message || 'Account deactivated.');
                if (typeof window.refreshAdminUsersTable === 'function') {
                    window.refreshAdminUsersTable();
                }
            } else {
                const msg = (res.errors && res.errors.remark) || res.message || 'Failed to deactivate account.';
                $rem.addClass('is-invalid');
                $err.text(msg).removeAttr('hidden');
                handleAjaxResponseError(res, null, msg);
            }
        }).fail((xhr) => {
            setButtonLoading($btn, false);
            handleAjaxNetworkFail(xhr, 'Network error while deactivating account.');
        });
    });

    $(document).on('submit', '.reactivate-user-form', function (e) {
        e.preventDefault();
        const $form    = $(this);
        const userId   = $form.attr('data-user-id') || '';
        const username = $form.attr('data-username') || userId;
        if (!window.confirm(`Reactivate account ${userId} (${username})? The user will be able to sign in again.`)) {
            return;
        }

        const $btn = $form.find('button[type="submit"]');
        setButtonLoading($btn, true, 'Reactivating...');

        $.ajax({
            url: '/pages/admin/users.php',
            method: 'POST',
            data: $form.serialize(),
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            dataType: 'json',
        }).done((res) => {
            if (res.status === 'success') {
                showAjaxNotification('success', res.message || 'Account reactivated.');
                if (typeof window.refreshAdminUsersTable === 'function') {
                    window.refreshAdminUsersTable();
                }
            } else {
                setButtonLoading($btn, false);
                handleAjaxResponseError(res, null, 'Failed to reactivate account.');
            }
        }).fail((xhr) => {
            setButtonLoading($btn, false);
            handleAjaxNetworkFail(xhr, 'Network error while reactivating account.');
        });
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
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            dataType: 'json',
        }).done((res) => {
            if (res.status === 'success') {
                $form[0].reset();
                $form.find('.password-field input').attr('type', 'password');
                $form.find('.password-toggle-btn')
                    .attr('aria-label', 'Show password')
                    .find('i').removeClass('fa-eye-slash').addClass('fa-eye');
                clearFormHints($form);
                $('#createTechModal').prop('hidden', true);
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
        const $fields   = $profileForm.find('#username, #email, #phone');
        const $editBtn  = $('#editProfileBtn');
        const $saveBtn  = $('#saveProfileBtn');
        const $cancelBtn = $('#cancelProfileBtn');

        function setProfileEditMode(editing) {
            $fields.prop('disabled', !editing);
            $editBtn.prop('hidden', editing);
            $saveBtn.prop('hidden', !editing);
            $cancelBtn.prop('hidden', !editing);
            if (editing) {
                $fields.first().trigger('focus');
            } else {
                clearFormHints($profileForm);
            }
        }

        $editBtn.on('click', () => setProfileEditMode(true));

        $cancelBtn.on('click', () => {
            $fields.each(function () {
                const $el = $(this);
                $el.val($el.attr('data-orig') || '');
            });
            setProfileEditMode(false);
        });

        $profileForm.on('submit', function (e) {
            e.preventDefault();
            if ($fields.first().prop('disabled')) return;

            const $btn = $saveBtn;
            clearFormHints($profileForm);
            setButtonLoading($btn, true, 'Saving...');

            $.ajax({
                url: '/pages/account/profile.php',
                method: 'POST',
                data: $profileForm.serialize(),
                dataType: 'json',
            }).done((res) => {
                if (res.status === 'success') {
                    if (res.username) $('#username').val(res.username).attr('data-orig', res.username);
                    if (res.email) $('#email').val(res.email).attr('data-orig', res.email);
                    if (res.phone) $('#phone').val(res.phone).attr('data-orig', res.phone);

                    if (res.username && res.role) {
                        $('#navUserLabel').text(`${res.username} (${res.role})`);
                    }
                    if (res.initial) {
                        const $navAvatar = $('#navUserAvatar');
                        if ($navAvatar.length && !$navAvatar.find('img').length) {
                            $navAvatar.text(res.initial);
                        }
                        const $fallback = $('#avatarPreviewFallback');
                        if ($fallback.length) {
                            $fallback.text(res.initial);
                        }
                    }
                    setProfileEditMode(false);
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

    const $pwdForm     = $('#changePasswordForm');
    const $pwdWrap     = $('#changePasswordFormWrap');
    const $openPwdBtn  = $('#openChangePasswordBtn');
    const $cancelPwdBtn = $('#cancelChangePasswordBtn');
    if ($pwdForm.length) {
        function setPasswordEditMode(open) {
            $openPwdBtn.prop('hidden', open);
            $pwdWrap.prop('hidden', !open);
            if (open) {
                $('#current_password').trigger('focus');
            } else {
                $pwdForm[0].reset();
                $pwdForm.find('.password-field input').attr('type', 'password');
                $pwdForm.find('.password-toggle-btn')
                    .attr('aria-label', 'Show password')
                    .find('i').removeClass('fa-eye-slash').addClass('fa-eye');
                clearFormHints($pwdForm);
            }
        }

        $openPwdBtn.on('click', () => setPasswordEditMode(true));
        $cancelPwdBtn.on('click', () => setPasswordEditMode(false));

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
                    setPasswordEditMode(false);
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

    function syncAvatarNodes(avatarUrl, initial) {
        const $navAvatar    = $('#navUserAvatar');
        const $circleAvatar = $('#avatarCirclePreview');
        const safeInit      = escapeHtml(initial || 'U');

        if (avatarUrl) {
            const imgTag = `<img src="${escapeHtml(avatarUrl)}" alt="Avatar">`;
            $navAvatar.html(imgTag);
            $circleAvatar.html(`<img src="${escapeHtml(avatarUrl)}" alt="Profile avatar" id="avatarPreviewImg">`);
            $('#removeAvatarBtn').prop('hidden', false);
        } else {
            $navAvatar.text(initial || 'U');
            $circleAvatar.html(`<span id="avatarPreviewFallback">${safeInit}</span>`);
            $('#removeAvatarBtn').prop('hidden', true);
        }
    }

    const $avatarForm = $('#avatarUploadForm');
    if ($avatarForm.length) {
        $avatarForm.on('submit', async function (e) {
            e.preventDefault();
            const $btn = $('#uploadAvatarBtn');
            clearFormHints($avatarForm);

            const prepared = window.PistonDropzones
                ? await window.PistonDropzones.getPreparedFile('avatar')
                : null;

            if (!prepared || !prepared.blob) {
                showAjaxNotification('error', 'Please choose or drop an image file first.');
                return;
            }

            const fd = new FormData();
            fd.append('action', 'upload_avatar');
            fd.append('avatar', prepared.blob, prepared.filename);

            setButtonLoading($btn, true, 'Uploading...');
            $.ajax({
                url: '/pages/account/profile.php',
                method: 'POST',
                data: fd,
                processData: false,
                contentType: false,
                dataType: 'json',
            }).done((res) => {
                if (res.status === 'success') {
                    syncAvatarNodes(res.avatarUrl, res.initial);
                    if (window.PistonDropzones) {
                        window.PistonDropzones.reset('avatar');
                    }
                    showAjaxNotification('success', res.message || 'Profile photo updated.');
                } else {
                    handleAjaxResponseError(res, $avatarForm, 'Failed to upload profile photo.');
                }
            }).fail((xhr) => {
                handleAjaxNetworkFail(xhr, 'Network error while uploading avatar.');
            }).always(() => {
                setButtonLoading($btn, false);
            });
        });

        $('#removeAvatarBtn').on('click', function () {
            if (!window.confirm('Remove your current profile photo?')) return;
            const $btn = $(this);
            setButtonLoading($btn, true, 'Removing...');

            $.ajax({
                url: '/pages/account/profile.php',
                method: 'POST',
                data: { action: 'remove_avatar' },
                dataType: 'json',
            }).done((res) => {
                if (res.status === 'success') {
                    syncAvatarNodes(null, res.initial);
                    showAjaxNotification('success', res.message || 'Profile photo removed.');
                } else {
                    handleAjaxResponseError(res, null, 'Failed to remove profile photo.');
                }
            }).fail((xhr) => {
                handleAjaxNetworkFail(xhr, 'Network error while removing profile photo.');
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
                $form.find('select[data-vehicle-make]').trigger('change');
                if (typeof window.setVehicleFieldsLocked === 'function') {
                    window.setVehicleFieldsLocked($form, true);
                }
                $form.find('.vin-decode-box').removeClass('vin-decode-error vin-decode-manual').prop('hidden', true).empty();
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

    // Batch CSV/TXT import submission
    const $importForm = $('#batchImportForm');
    if ($importForm.length) {
        $importForm.on('submit', function (e) {
            e.preventDefault();
            const fileInput = $('#import_file')[0];
            const $results  = $('#batchImportResults');
            const $btn      = $('#runBatchImportBtn');

            if (!fileInput || !fileInput.files || !fileInput.files.length) {
                showAjaxNotification('error', 'Please select a CSV or TXT file first.');
                return;
            }

            const fd = new FormData(this);
            $results.prop('hidden', true).empty();
            setButtonLoading($btn, true, 'Importing...');

            $.ajax({
                url: '/api/vehicles/import.php',
                method: 'POST',
                data: fd,
                processData: false,
                contentType: false,
                dataType: 'json',
            }).done((res) => {
                if (res.status !== 'success') {
                    handleAjaxResponseError(res, null, 'Batch import failed.');
                    return;
                }

                const okCount  = Number(res.importedCount || 0);
                const errCount = Number(res.errorCount || 0);
                const errs     = res.errors || [];

                let html = `
                    <div class="alert ${errCount > 0 && okCount === 0 ? 'alert-error' : 'alert-success'}" style="margin-bottom: 10px;">
                        <i class="fa-solid ${errCount > 0 && okCount === 0 ? 'fa-triangle-exclamation' : 'fa-circle-check'}"></i>
                        <span>${escapeHtml(res.message || 'Completed.')}</span>
                    </div>
                `;

                if (errs.length) {
                    const listHtml = errs.map((item) => `
                        <li>
                            <strong>Line ${escapeHtml(item.line)}</strong>
                            ${item.plate ? `(<span class="plate-tag">${escapeHtml(item.plate)}</span>)` : ''}:
                            ${escapeHtml(item.reason)}
                        </li>
                    `).join('');
                    html += `<ul class="import-error-list">${listHtml}</ul>`;
                }

                $results.html(html).prop('hidden', false);

                if (okCount > 0 && !res.dryRun && typeof window.refreshVehiclesTable === 'function') {
                    window.refreshVehiclesTable();
                }

                showAjaxNotification(errCount > 0 && okCount === 0 ? 'error' : 'success', res.message || 'Import complete.');
            }).fail((xhr) => {
                handleAjaxNetworkFail(xhr, 'Network error during batch import.');
            }).always(() => {
                setButtonLoading($btn, false);
            });
        });
    }
});


// Vehicle detail page full AJAX handlers (edit vehicle, odometer, service due, service record upload, void)
$(() => {
    const $odoDisplay = $('#currentOdometerDisplay');
    if (!$odoDisplay.length) return;

    const endpointUrl = window.location.href;

    function renderServiceDue(due) {
        if (!due) return;

        const $badge   = $('#dueStatusBadge');
        const $summary = $('#dueSummaryContent');

        if (due.hasDue && due.status) {
            $badge
                .text(due.status)
                .removeClass('status-open-job status-available')
                .addClass(due.status === 'Overdue' ? 'status-open-job' : 'status-available')
                .prop('hidden', false);

            let html = `
                <div class="inspect-summary" style="margin-bottom: 16px;">
                    <div>
                        <span>Next Due Date</span>
                        <strong>${escapeHtml(due.nextDueDate)}</strong>
                        <small class="text-muted">${escapeHtml(due.daysText)}</small>
                    </div>
                    <div>
                        <span>Target Mileage</span>
                        <strong>${Number(due.nextDueMileage).toLocaleString()} km</strong>
                        <small class="text-muted">${escapeHtml(due.kmText)}</small>
                    </div>
                </div>
            `;
            if (due.updatedByName) {
                html += `
                    <p class="text-muted" style="font-size: 0.78rem; margin-bottom: 12px;">
                        Manually overridden by: ${escapeHtml(due.updatedByName)}
                    </p>
                `;
            }
            $summary.html(html);
        } else {
            $badge.prop('hidden', true).text('');
            $summary.html(`
                <p class="text-muted" style="margin-bottom: 16px;">
                    No active due schedule yet. Log a completed service below to auto-calculate (+6 months / +5,000 km).
                </p>
            `);
        }

        $('#sendDueReminderBtn').prop('hidden', !(due.hasDue && due.status));

        $('#overrideScheduleId').val(due.scheduleId || '');
        const $dueDateInput = $('#next_due_date');
        const minDate       = $dueDateInput.attr('min') || '';
        if (due.nextDueDate && (!minDate || due.nextDueDate >= minDate)) {
            $dueDateInput.val(due.nextDueDate);
        }
        if (due.nextDueMileage) {
            const $dueKmInput = $('#next_due_mileage');
            const currentMin  = typeof window.parseMileageNumber === 'function'
                ? window.parseMileageNumber($dueKmInput.attr('min') || '0')
                : Number(String($dueKmInput.attr('min') || '0').replace(/,/g, ''));
            if (Number(due.nextDueMileage) >= currentMin) {
                const formatted = typeof window.formatMileageCommas === 'function'
                    ? window.formatMileageCommas(due.nextDueMileage)
                    : due.nextDueMileage;
                $dueKmInput.val(formatted);
            }
        }
    }

    function syncMileageUI(newMileage) {
        const km = Number(newMileage);
        if (Number.isNaN(km)) return;

        const fmtKm = typeof window.formatMileageCommas === 'function'
            ? window.formatMileageCommas(km)
            : km.toLocaleString();

        $odoDisplay.text(`${km.toLocaleString()} km`);
        $('#new_mileage').val(fmtKm);
        $('#recorded_mileage').val(fmtKm);

        const $dueKm = $('#next_due_mileage');
        if ($dueKm.length) {
            $dueKm.attr('min', Math.min(999999, km + 1));
            $dueKm.attr('max', 999999);
            const curDueKm = typeof window.parseMileageNumber === 'function'
                ? window.parseMileageNumber($dueKm.val())
                : Number(String($dueKm.val() || '').replace(/,/g, ''));
            if (curDueKm <= km) {
                const nextTarget = Math.min(999999, km + 5000);
                $dueKm.val(typeof window.formatMileageCommas === 'function' ? window.formatMileageCommas(nextTarget) : nextTarget);
            }
        }
    }

    // 1. Update Vehicle Profile & Ownership
    const $updateVehicleForm = $('#updateVehicleForm');
    if ($updateVehicleForm.length) {
        $updateVehicleForm.on('submit', function (e) {
            e.preventDefault();
            const $btn = $updateVehicleForm.find('button[type="submit"]');
            clearFormHints($updateVehicleForm);
            setButtonLoading($btn, true, 'Updating...');

            $.ajax({
                url: endpointUrl,
                method: 'POST',
                data: $updateVehicleForm.serialize(),
                dataType: 'json',
            }).done((res) => {
                if (res.status === 'success') {
                    if (res.vehicle) {
                        $('#vehicleTitleHeading').text(`${res.vehicle.plate} \u2022 ${res.vehicle.make} ${res.vehicle.model}`);
                        $('#vehicleVinText').text(res.vehicle.vin);
                        $('#vehicleOwnerText').text(res.vehicle.ownerName);
                        if (res.vehicle.plate) {
                            $updateVehicleForm.find('#license_plate')
                                .val(res.vehicle.plate)
                                .attr('data-orig', res.vehicle.plate);
                        }
                        if (res.vehicle.vin) {
                            $updateVehicleForm.find('#vin').val(res.vehicle.vin);
                        }
                        if (res.vehicle.year) {
                            $('#service_date').attr('min', `${res.vehicle.year}-01-01`);
                        }
                        document.title = `${res.vehicle.plate} \u2014 Vehicle Detail`;
                    }
                    showAjaxNotification('success', res.message || 'Vehicle updated.');
                } else {
                    handleAjaxResponseError(res, $updateVehicleForm, 'Failed to update vehicle.');
                    if (res && res.errors && res.errors.license_plate) {
                        const $plateInput = $updateVehicleForm.find('#license_plate');
                        const origPlate   = $plateInput.attr('data-orig');
                        if (origPlate) {
                            $plateInput.val(origPlate);
                        }
                    }
                }
            }).fail((xhr) => {
                handleAjaxNetworkFail(xhr, 'Network error while updating vehicle.');
            }).always(() => {
                setButtonLoading($btn, false);
            });
        });
    }

    // 2. Correct / Update Odometer
    const $odoForm = $('#correctOdometerForm');
    if ($odoForm.length) {
        $odoForm.on('submit', function (e) {
            e.preventDefault();
            const $btn = $odoForm.find('button[type="submit"]');
            clearFormHints($odoForm);
            setButtonLoading($btn, true, 'Saving...');

            $.ajax({
                url: endpointUrl,
                method: 'POST',
                data: $odoForm.serialize(),
                dataType: 'json',
            }).done((res) => {
                if (res.status === 'success') {
                    syncMileageUI(res.currentMileage);
                    renderServiceDue(res.due);
                    if (res.mileageSeries) {
                        renderMileageTrendChart(res.mileageSeries);
                    }
                    $('#reason').val('');

                    if (res.auditLog) {
                        const $auditBody = $('#odometerAuditBody');
                        $auditBody.find('.table-empty').closest('tr').remove();
                        const rowHtml = `
                            <tr>
                                <td>${Number(res.auditLog.oldMileage).toLocaleString()} km</td>
                                <td><strong class="text-cyan">${Number(res.auditLog.newMileage).toLocaleString()} km</strong></td>
                                <td>${escapeHtml(res.auditLog.reason)}</td>
                                <td>${escapeHtml(res.auditLog.updatedBy)}</td>
                                <td class="text-muted">${escapeHtml(res.auditLog.updatedAt)}</td>
                            </tr>
                        `;
                        $auditBody.prepend(rowHtml);
                    }

                    showAjaxNotification('success', res.message || 'Odometer updated.');
                } else {
                    handleAjaxResponseError(res, $odoForm, 'Failed to update odometer.');
                }
            }).fail((xhr) => {
                handleAjaxNetworkFail(xhr, 'Network error while updating odometer.');
            }).always(() => {
                setButtonLoading($btn, false);
            });
        });
    }

    // 3. Override Service Due Threshold
    const $dueForm = $('#overrideDueForm');
    if ($dueForm.length) {
        $dueForm.on('submit', function (e) {
            e.preventDefault();
            const $btn = $dueForm.find('button[type="submit"]');
            clearFormHints($dueForm);
            setButtonLoading($btn, true, 'Updating...');

            $.ajax({
                url: endpointUrl,
                method: 'POST',
                data: $dueForm.serialize(),
                dataType: 'json',
            }).done((res) => {
                if (res.status === 'success') {
                    renderServiceDue(res.due);
                    showAjaxNotification('success', res.message || 'Service due updated.');
                } else {
                    handleAjaxResponseError(res, $dueForm, 'Failed to update due threshold.');
                }
            }).fail((xhr) => {
                handleAjaxNetworkFail(xhr, 'Network error while updating due threshold.');
            }).always(() => {
                setButtonLoading($btn, false);
            });
        });
    }

    // 4. Add Completed Service Record (with FormData file upload + dropzone rotation)
    const $serviceForm = $('#addServiceRecordForm');
    if ($serviceForm.length) {
        $serviceForm.on('submit', async function (e) {
            e.preventDefault();
            const $btn     = $serviceForm.find('button[type="submit"]');
            const formData = new FormData(this);
            clearFormHints($serviceForm);
            setButtonLoading($btn, true, 'Logging...');

            if (window.PistonDropzones) {
                const prepared = await window.PistonDropzones.getPreparedFile('diagnostic');
                if (prepared && prepared.blob) {
                    formData.set('diagnostic_doc', prepared.blob, prepared.filename);
                }
            }

            $.ajax({
                url: endpointUrl,
                method: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                dataType: 'json',
            }).done((res) => {
                if (res.status === 'success') {
                    $('#service_summary').val('');
                    $('#diagnostic_doc').val('');
                    if (window.PistonDropzones) {
                        window.PistonDropzones.reset('diagnostic');
                    }
                    syncMileageUI(res.currentMileage);
                    renderServiceDue(res.due);
                    if (res.mileageSeries) {
                        renderMileageTrendChart(res.mileageSeries);
                    }

                    if (res.history) {
                        const h = res.history;
                        const $histBody = $('#serviceHistoryBody');
                        $histBody.find('.table-empty').closest('tr').remove();

                        const attachHtml = h.diagnosticDocUrl
                            ? `<a href="${escapeHtml(h.diagnosticDocUrl)}" target="_blank" class="btn-table btn-inspect">View File</a>`
                            : '<span class="text-muted">\u2014</span>';

                        const adminCellHtml = res.isAdmin
                            ? `
                                <td class="text-right">
                                    <form method="post" class="void-history-form" style="display:inline;">
                                        <input type="hidden" name="action" value="void_history">
                                        <input type="hidden" name="history_id" value="${escapeHtml(h.historyId)}">
                                        <button type="submit" class="btn-table btn-danger">Void</button>
                                    </form>
                                </td>
                            `
                            : '';

                        const rowHtml = `
                            <tr data-history-id="${escapeHtml(h.historyId)}">
                                <td><span class="bay-chip">${escapeHtml(h.historyId)}</span></td>
                                <td>${escapeHtml(h.serviceDate)}</td>
                                <td>${Number(h.recordedMileage).toLocaleString()} km</td>
                                <td>${escapeHtml(h.serviceSummary)}</td>
                                <td>${attachHtml}</td>
                                <td><span class="status-pill status-available">Verified</span></td>
                                ${adminCellHtml}
                            </tr>
                        `;
                        $histBody.prepend(rowHtml);
                    }

                    showAjaxNotification('success', res.message || 'Service record logged.');
                } else {
                    handleAjaxResponseError(res, $serviceForm, 'Failed to save service record.');
                }
            }).fail((xhr) => {
                handleAjaxNetworkFail(xhr, 'Network error while logging service record.');
            }).always(() => {
                setButtonLoading($btn, false);
            });
        });
    }

    // 5. Void Service History Record (Admin only, delegated for dynamically added rows)
    $(document).on('submit', '.void-history-form', function (e) {
        e.preventDefault();
        if (!window.confirm('Void this erroneous history record?')) {
            return;
        }

        const $form = $(this);
        const $btn  = $form.find('button[type="submit"]');
        const $row  = $form.closest('tr');
        setButtonLoading($btn, true, 'Voiding...');

        $.ajax({
            url: endpointUrl,
            method: 'POST',
            data: $form.serialize(),
            dataType: 'json',
        }).done((res) => {
            if (res.status === 'success') {
                $row.css('opacity', '0.55');
                $row.find('.status-pill')
                    .removeClass('status-available')
                    .addClass('status-danger')
                    .text('Voided');
                $form.closest('td').html('<span class="text-muted">Voided</span>');
                if (res.mileageSeries) {
                    renderMileageTrendChart(res.mileageSeries);
                }
                showAjaxNotification('success', res.message || 'Service record voided.');
            } else {
                setButtonLoading($btn, false);
                handleAjaxResponseError(res, null, 'Failed to void service record.');
            }
        }).fail((xhr) => {
            setButtonLoading($btn, false);
            handleAjaxNetworkFail(xhr, 'Network error while voiding service record.');
        });
    });

    // 6. Send Service Due Reminder Email
    const $reminderBtn = $('#sendDueReminderBtn');
    if ($reminderBtn.length) {
        $reminderBtn.on('click', function () {
            setButtonLoading($reminderBtn, true, 'Sending...');
            $.ajax({
                url: endpointUrl,
                method: 'POST',
                data: { action: 'send_due_reminder' },
                dataType: 'json',
            }).done((res) => {
                if (res.status === 'success') {
                    showAjaxNotification('success', res.message || 'Reminder email sent.');
                } else {
                    handleAjaxResponseError(res, null, 'Failed to send reminder email.');
                }
            }).fail((xhr) => {
                handleAjaxNetworkFail(xhr, 'Network error while sending reminder email.');
            }).always(() => {
                setButtonLoading($reminderBtn, false);
            });
        });
    }

    // 7. Historical Mileage Trend SVG Chart
    function renderMileageTrendChart(series) {
        const $wrap    = $('#mileageTrendChart');
        const $summary = $('#mileageTrendSummary');
        if (!$wrap.length) return;

        const pts = Array.isArray(series) ? series : [];
        if (!pts.length) {
            $summary.text('No mileage points logged yet.');
            $wrap.html('<div class="table-empty" style="padding: 28px 16px;">No mileage history available to plot yet.</div>');
            return;
        }

        const miles   = pts.map((p) => Number(p.mileage || 0));
        const minKm   = Math.min(...miles);
        const maxKm   = Math.max(...miles);
        const firstKm = miles[0];
        const lastKm  = miles[miles.length - 1];
        const spanKm  = Math.max(0, lastKm - firstKm);

        let avgTxt = '';
        if (pts.length >= 2) {
            const d1   = new Date(pts[0].date);
            const d2   = new Date(pts[pts.length - 1].date);
            const days = Math.max(1, Math.round((d2 - d1) / 86400000));
            const perMonth = Math.round((spanKm / days) * 30);
            avgTxt = ` • Avg ~${perMonth.toLocaleString()} km/month`;
        }
        $summary.text(`${pts.length} checkpoint(s) • Range: ${minKm.toLocaleString()}–${maxKm.toLocaleString()} km${avgTxt}`);

        const w      = 760;
        const h      = 230;
        const padL   = 68;
        const padR   = 26;
        const padT   = 24;
        const padB   = 42;
        const plotW  = w - padL - padR;
        const plotH  = h - padT - padB;
        const yRange = Math.max(1000, maxKm - minKm);
        const yMin   = Math.max(0, minKm - Math.round(yRange * 0.12));
        const yMax   = maxKm + Math.round(yRange * 0.12);
        const ySpan  = Math.max(1, yMax - yMin);

        const coords = pts.map((p, idx) => {
            const x = pts.length === 1
                ? padL + plotW / 2
                : padL + (idx / (pts.length - 1)) * plotW;
            const y = padT + plotH - (((Number(p.mileage) - yMin) / ySpan) * plotH);
            return { x, y, ...p };
        });

        const gridLines = [];
        for (let i = 0; i <= 4; i++) {
            const ratio = i / 4;
            const gy    = padT + plotH - (ratio * plotH);
            const val   = Math.round(yMin + ratio * ySpan);
            gridLines.push(
                `<line x1="${padL}" y1="${gy.toFixed(1)}" x2="${w - padR}" y2="${gy.toFixed(1)}" stroke="rgba(255,255,255,0.08)" stroke-width="1"/>` +
                `<text x="${padL - 8}" y="${(gy + 4).toFixed(1)}" fill="#888888" font-size="11" text-anchor="end">${val.toLocaleString()}</text>`
            );
        }

        const linePts = coords.map((c) => `${c.x.toFixed(1)},${c.y.toFixed(1)}`).join(' ');
        const areaPts = `${coords[0].x.toFixed(1)},${padT + plotH} ${linePts} ${coords[coords.length - 1].x.toFixed(1)},${padT + plotH}`;

        const dotsHtml = coords.map((c, idx) => {
            const tip = `${escapeHtml(c.date)} • ${Number(c.mileage).toLocaleString()} km (${escapeHtml(c.label)})`;
            const showDate = pts.length <= 6 || idx === 0 || idx === pts.length - 1 || idx % Math.ceil(pts.length / 5) === 0;
            const dateLabel = showDate
                ? `<text x="${c.x.toFixed(1)}" y="${h - 14}" fill="#9ca3af" font-size="10.5" text-anchor="middle">${escapeHtml(c.date)}</text>`
                : '';
            return `
                ${dateLabel}
                <circle cx="${c.x.toFixed(1)}" cy="${c.y.toFixed(1)}" r="5" fill="#ffee00" stroke="#0d0d0d" stroke-width="2" class="mileage-point">
                    <title>${tip}</title>
                </circle>
            `;
        }).join('');

        const svg = `
            <svg viewBox="0 0 ${w} ${h}" class="mileage-chart-svg" role="img" aria-label="Historical mileage trend chart">
                <defs>
                    <linearGradient id="mileageAreaGrad" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0%" stop-color="#ffbc0d" stop-opacity="0.34"/>
                        <stop offset="100%" stop-color="#ffbc0d" stop-opacity="0.02"/>
                    </linearGradient>
                </defs>
                ${gridLines.join('')}
                ${coords.length > 1 ? `<polygon points="${areaPts}" fill="url(#mileageAreaGrad)"/>` : ''}
                ${coords.length > 1 ? `<polyline points="${linePts}" fill="none" stroke="#ffbc0d" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>` : ''}
                ${dotsHtml}
            </svg>
        `;

        $wrap.html(svg);
    }

    const $initialChart = $('#mileageTrendChart');
    if ($initialChart.length) {
        try {
            const raw = $initialChart.attr('data-series');
            renderMileageTrendChart(raw ? JSON.parse(raw) : []);
        } catch (err) {
            renderMileageTrendChart([]);
        }
    }
});


// Dashboard KPI live 15s auto-polling
$(() => {
    const $kpiGrid  = $('#dashboardKpiGrid');
    const $lastSync = $('#kpiLastUpdated');

    if (!$kpiGrid.length) return;

    let pollTimer = null;

    function fetchDashboardKpis() {
        $.getJSON('/api/dashboard/kpis.php', (res) => {
            if (res.status !== 'success') {
                if (res.redirect && pollTimer) {
                    clearInterval(pollTimer);
                    pollTimer = null;
                    handleAjaxResponseError(res, null, 'Session expired.');
                }
                return;
            }

            const items = res.kpis || [];
            items.forEach((item, idx) => {
                const $card = $kpiGrid.find(`.kpi-card[data-kpi-index="${idx}"]`);
                if (!$card.length) return;
                $card.find('.kpi-label').text(item.label ?? '');
                $card.find('.kpi-value').text(item.value ?? 0);
                $card.find('.kpi-meta').text(item.meta ?? '');
            });

            if (res.updatedAt) {
                $lastSync.text(`Live synced \u2022 ${res.updatedAt}`);
            }
        });
    }

    pollTimer = setInterval(() => {
        if (document.visibilityState === 'visible') {
            fetchDashboardKpis();
        }
    }, 15000);
});


// OTP Resend with 60s countdown timer (Register Step 2 & Forgot Password Step 2)
$(() => {
    const $btns = $('.js-resend-otp-btn');
    if (!$btns.length) return;

    function startCooldown($btn, seconds) {
        let left = Number(seconds) || 0;
        if (left <= 0) {
            $btn.prop('disabled', false).text('Resend OTP');
            return;
        }

        const existingTimer = $btn.data('cooldownTimer');
        if (existingTimer) {
            clearInterval(existingTimer);
        }

        $btn.prop('disabled', true).text(`Resend OTP (${left}s)`);
        const timerId = setInterval(() => {
            left -= 1;
            if (left <= 0) {
                clearInterval(timerId);
                $btn.removeData('cooldownTimer');
                $btn.prop('disabled', false).text('Resend OTP');
            } else {
                $btn.text(`Resend OTP (${left}s)`);
            }
        }, 1000);

        $btn.data('cooldownTimer', timerId);
    }

    $btns.each(function () {
        const $btn     = $(this);
        const initial  = Number($btn.data('cooldown') || 0);
        if (initial > 0) {
            startCooldown($btn, initial);
        }
    });

    $btns.closest('form').on('submit', function (e) {
        e.preventDefault();
        const $form    = $(this);
        const $btn     = $form.find('.js-resend-otp-btn');
        const endpoint = $btn.data('endpoint') || window.location.pathname;

        setButtonLoading($btn, true, 'Sending...');

        $.ajax({
            url: endpoint,
            method: 'POST',
            data: $form.serialize(),
            dataType: 'json',
        }).done((res) => {
            if (res.status === 'success') {
                if (res.demoOtp) {
                    const $code = $('#demoOtpCode');
                    if ($code.length) {
                        $code.text(res.demoOtp);
                    }
                }
                showAjaxNotification('success', res.message || 'New OTP sent.');
                setButtonLoading($btn, false);
                startCooldown($btn, res.cooldown || 60);
            } else {
                setButtonLoading($btn, false);
                if (res.cooldown) {
                    startCooldown($btn, res.cooldown);
                }
                handleAjaxResponseError(res, null, 'Unable to resend OTP.');
            }
        }).fail((xhr) => {
            setButtonLoading($btn, false);
            handleAjaxNetworkFail(xhr, 'Network error while resending OTP.');
        });
    });
});
