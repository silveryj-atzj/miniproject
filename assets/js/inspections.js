/**
 * PistonPro — Module 3: Inspections & Diagnostics Interactivity
 * Handles live search/filter, work-order/vehicle auto-sync, inline checklist CRUD,
 * multi-image defect photo upload (isolated button trigger), customer untick confirmation,
 * and full-resolution lightbox preview.
 */

$(() => {
    const SUBSYSTEMS = ['Brakes', 'Tires', 'Suspension', 'Fluids', 'Battery', 'Lighting', 'Engine', 'Other'];

    function escapeHtml(text) {
        return $('<div>').text(text ?? '').html();
    }

    function notify(type, message) {
        if (typeof showAjaxNotification === 'function') {
            showAjaxNotification(type, message, 3600);
        } else {
            alert(message);
        }
    }

    /* ======================================================================
       1. Inspection Directory Page (inspection_index.php)
       ====================================================================== */
    const $woSelect      = $('#wo_select');
    const $vehicleSelect = $('#vehicle_select');

    if ($woSelect.length && $vehicleSelect.length) {
        $woSelect.on('change', function () {
            const linkedVehicleId = $(this).find(':selected').data('vehicle-id');
            if (linkedVehicleId) {
                $vehicleSelect.val(String(linkedVehicleId));
            }
        });
    }

    const $searchInput = $('#inspectionSearchInput');
    const $tableBody   = $('#inspectionTableBody');
    const $filterBar   = $('#inspectionStatusFilter');

    if ($tableBody.length) {
        const isTech     = String($tableBody.data('is-tech')) === '1';
        const isCustomer = String($tableBody.data('is-customer')) === '1';
        let activeStatus = 'all';
        let searchTimer  = null;

        function statusPillClass(st) {
            if (st === 'Approved') return 'status-available';
            if (st === 'Rejected') return 'status-danger';
            if (st === 'Submitted') return 'status-in-progress';
            return 'status-open-job';
        }

        function renderFindings(row) {
            const fails    = Number(row.FailCount) || 0;
            const attns    = Number(row.AttentionCount) || 0;
            const items    = Number(row.ItemCount) || 0;
            const approved = Number(row.ApprovedItemCount) || 0;
            const photos   = Number(row.PhotoCount) || 0;

            let html = '<div style="display:flex;flex-wrap:wrap;gap:5px;align-items:center;">';
            if (row.ReportStatus === 'Approved') {
                html += `<span class="status-pill status-available">${approved} / ${items} Approved</span>`;
            } else if (items === 0) {
                html += '<span class="text-muted">No items yet</span>';
            } else {
                if (fails > 0) html += `<span class="status-pill status-danger">${fails} Fail</span>`;
                if (attns > 0) html += `<span class="status-pill status-open-job">${attns} Attention</span>`;
                if (fails === 0 && attns === 0) html += `<span class="status-pill status-available">${items} Item(s)</span>`;
            }
            if (photos > 0) {
                html += `<span class="text-muted" style="font-size:0.78rem;"><i class="fa-solid fa-images"></i> ${photos}</span>`;
            }
            html += '</div>';
            return html;
        }

        function fetchInspections() {
            const q = ($searchInput.val() || '').trim();
            $.getJSON('/api/inspections/search.php', { q, status: activeStatus }, (res) => {
                if (res.status !== 'success') {
                    notify('error', res.message || 'Failed to search inspections.');
                    return;
                }

                const rows = res.inspections || [];
                $('#inspectionResultCount').text(rows.length);

                if (!rows.length) {
                    $tableBody.html('<tr><td colspan="8" class="table-empty">No inspection reports match your filter.</td></tr>');
                    return;
                }

                const html = rows.map((row) => {
                    const stClass = statusPillClass(row.ReportStatus);
                    const woHref  = isCustomer
                        ? `/pages/work_orders/track.php?id=${encodeURIComponent(row.WorkOrderID || '')}`
                        : `/pages/work_orders/wo_detail.php?id=${encodeURIComponent(row.WorkOrderID || '')}`;
                    const woStatusHtml = row.WorkOrderStatus
                        ? `<div class="text-muted" style="font-size:0.72rem;margin-top:4px;">${escapeHtml(row.WorkOrderStatus)}</div>`
                        : '';
                    const woHtml  = row.WorkOrderID
                        ? `<a href="${woHref}" class="plate-tag" style="color:var(--accent-gold);border-color:var(--border-strong);">${escapeHtml(row.WorkOrderID)}</a>${woStatusHtml}`
                        : '<span class="text-muted">&mdash;</span>';
                    const obdHtml = row.ObdCodes
                        ? `<span class="plate-tag" style="font-family:monospace;color:var(--accent-gold);">${escapeHtml(row.ObdCodes)}</span>`
                        : '<span class="text-muted">No DTCs</span>';

                    let actionLabel = 'View Report';
                    let actionClass = 'btn-inspect';
                    if (isCustomer && row.ReportStatus === 'Submitted') {
                        actionLabel = 'Review & Decide';
                        actionClass = 'btn-accept';
                    } else if (isTech && row.ReportStatus === 'Draft') {
                        actionLabel = 'Edit Draft';
                    }

                    const vehicleSub = row.Make
                        ? `<strong>${escapeHtml(row.Make)} ${escapeHtml(row.Model)}</strong> <span class="text-muted">(${escapeHtml(row.Year)})</span>`
                        : '<span class="text-muted">Walk-in Vehicle</span>';

                    return `
                        <tr>
                            <td>
                                <span class="bay-chip">${escapeHtml(row.InspectionID)}</span>
                                <div class="text-muted" style="font-size:0.74rem;margin-top:4px;">
                                    ${escapeHtml(String(row.CreatedAt || '').slice(0, 10))} &bull; ${escapeHtml(row.TechName)}
                                </div>
                            </td>
                            <td>${woHtml}</td>
                            <td>
                                <span class="plate-tag">${escapeHtml(row.LicensePlate || 'N/A')}</span>
                                <div style="font-size:0.84rem;margin-top:4px;">
                                    ${vehicleSub}
                                </div>
                            </td>
                            <td>${obdHtml}</td>
                            <td>${renderFindings(row)}</td>
                            <td><strong>${Number(row.EstimatedLaborHours || 0).toFixed(2)} hrs</strong></td>
                            <td><span class="status-pill ${stClass}">${escapeHtml(row.ReportStatus)}</span></td>
                            <td class="text-right">
                                <div style="display:inline-flex;gap:6px;justify-content:flex-end;">
                                    <a href="/pages/inspections/detail.php?id=${encodeURIComponent(row.InspectionID)}" class="btn-table ${actionClass}">${actionLabel}</a>
                                </div>
                            </td>
                        </tr>
                    `;
                }).join('');

                $tableBody.html(html);
            }).fail(() => {
                notify('error', 'Network error while searching inspections.');
            });
        }

        $searchInput.on('input', () => {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(fetchInspections, 240);
        });

        $filterBar.on('click', '[data-status-filter]', function () {
            activeStatus = $(this).data('status-filter') || 'all';
            $filterBar.find('.filter-btn').removeClass('active');
            $(this).addClass('active');
            fetchInspections();
        });
    }

    /* ======================================================================
       2. Inspection Workbench Page (detail.php)
       ====================================================================== */
    const $workbench = $('#inspectionWorkbench');
    if (!$workbench.length) return;

    const inspectionId = String($workbench.data('inspection-id') || '');
    const canEdit      = String($workbench.data('can-edit')) === '1';
    const isDraft      = String($workbench.data('is-draft')) === '1';
    const $list        = $('#checklistItemsContainer');

    function updateSummaryCounters() {
        let pass = 0;
        let attention = 0;
        let fail = 0;

        $list.find('.insp-item-card').each(function () {
            const rating = $(this).attr('data-rating');
            if (rating === 'Fail') fail++;
            else if (rating === 'Attention Required') attention++;
            else pass++;
        });

        $('#countPass').text(pass);
        $('#countAttention').text(attention);
        $('#countFail').text(fail);
        $('#countPhotos').text($list.find('.insp-photo-thumb').length);
    }

    function buildPhotoThumbHtml(photo) {
        const timeShort = String(photo.CapturedAt || '').slice(11, 16) || 'Now';
        const delHtml   = canEdit
            ? `<button type="button" class="insp-photo-del" data-photo-id="${Number(photo.PhotoID)}" title="Remove photo">&times;</button>`
            : '';

        return `
            <div class="insp-photo-thumb" data-photo-id="${Number(photo.PhotoID)}">
                <img
                    src="${escapeHtml(photo.FilePath)}"
                    alt="${escapeHtml(photo.Caption || 'Defect Evidence')}"
                    class="insp-lightbox-trigger"
                    data-full-src="${escapeHtml(photo.FilePath)}"
                    data-caption="${escapeHtml(photo.Caption || 'Defect Evidence')}"
                    data-meta="Captured ${escapeHtml(photo.CapturedAt)} by ${escapeHtml(photo.UploaderName || 'Technician')}"
                >
                <span class="insp-photo-time">${escapeHtml(timeShort)}</span>
                ${delHtml}
            </div>
        `;
    }

    function buildItemCardHtml(item) {
        const subOptions = SUBSYSTEMS.map((s) =>
            `<option value="${escapeHtml(s)}"${s === item.Subsystem ? ' selected' : ''}>${escapeHtml(s)}</option>`
        ).join('');

        return `
            <article class="insp-item-card" data-item-id="${Number(item.ItemID)}" data-rating="${escapeHtml(item.ConditionRating)}">
                <div class="insp-item-top">
                    <div class="insp-item-fields">
                        <select class="form-input insp-subsystem-select" aria-label="Subsystem Category">${subOptions}</select>
                        <input type="text" class="form-input insp-desc-input" value="${escapeHtml(item.ItemDescription)}" maxlength="255" aria-label="Item Description">
                    </div>
                    <div class="insp-item-controls">
                        <div class="insp-rating-group" role="radiogroup" aria-label="Condition Rating">
                            <button type="button" class="insp-rate-btn rate-pass${item.ConditionRating === 'Pass' ? ' active' : ''}" data-rate="Pass">Pass</button>
                            <button type="button" class="insp-rate-btn rate-attention${item.ConditionRating === 'Attention Required' ? ' active' : ''}" data-rate="Attention Required">Attention</button>
                            <button type="button" class="insp-rate-btn rate-fail${item.ConditionRating === 'Fail' ? ' active' : ''}" data-rate="Fail">Fail</button>
                        </div>
                        <button type="button" class="btn btn-glass btn-sm insp-save-item-btn" title="Save item changes">
                            <i class="fa-solid fa-check"></i> Save
                        </button>
                        <button type="button" class="btn btn-danger btn-sm insp-delete-item-btn" title="Remove checklist item">
                            <i class="fa-solid fa-trash"></i>
                        </button>
                    </div>
                </div>
                <div class="insp-photo-bar">
                    <div class="insp-photo-strip" data-photo-strip="${Number(item.ItemID)}"></div>
                    <div class="insp-upload-actions">
                        <button type="button" class="btn btn-glass btn-sm insp-upload-trigger" data-item-id="${Number(item.ItemID)}"
                                title="Upload one or multiple photos (.jpg, .jpeg, .png, max 5 MB each)">
                            <i class="fa-solid fa-images"></i> Upload Photos
                        </button>
                        <input type="file" class="insp-photo-input" data-item-id="${Number(item.ItemID)}"
                               accept=".jpg,.jpeg,.png,image/jpeg,image/png" multiple
                               style="position:fixed;left:-9999px;top:-9999px;opacity:0;width:1px;height:1px;">
                    </div>
                </div>
            </article>
        `;
    }

    function saveItemCard($card, silentSuccess = false) {
        const itemId      = Number($card.data('item-id'));
        const subsystem   = $card.find('.insp-subsystem-select').val();
        const description = ($card.find('.insp-desc-input').val() || '').trim();
        const rating      = $card.attr('data-rating') || 'Pass';

        if (!description) {
            notify('error', 'Item description cannot be empty.');
            return;
        }

        $.ajax({
            url: '/api/inspections/item_save.php',
            method: 'POST',
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            data: {
                inspection_id: inspectionId,
                item_id: itemId,
                subsystem: subsystem,
                item_description: description,
                condition_rating: rating,
            },
        }).done((res) => {
            if (res.status === 'success') {
                updateSummaryCounters();
                if (!silentSuccess) notify('success', res.message || 'Checklist item saved.');
            } else {
                notify('error', res.message || 'Failed to update checklist item.');
            }
        }).fail(() => {
            notify('error', 'Network error while saving checklist item.');
        });
    }

    // Add new checklist item manually
    $('#addChecklistItemForm').on('submit', function (e) {
        e.preventDefault();
        if (!canEdit) return;

        const subsystem   = $('#newItemSubsystem').val();
        const description = ($('#newItemDesc').val() || '').trim();
        const rating      = $('#newItemRating').val();

        if (!description) {
            notify('error', 'Please enter a checklist item description.');
            $('#newItemDesc').trigger('focus');
            return;
        }

        $.ajax({
            url: '/api/inspections/item_save.php',
            method: 'POST',
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            data: {
                inspection_id: inspectionId,
                subsystem: subsystem,
                item_description: description,
                condition_rating: rating,
            },
        }).done((res) => {
            if (res.status === 'success' && res.item) {
                $('#emptyChecklistMsg').remove();
                $list.append(buildItemCardHtml(res.item));
                $('#newItemDesc').val('').trigger('focus');
                updateSummaryCounters();
                notify('success', 'Checklist item added.');
            } else {
                notify('error', res.message || 'Could not add checklist item.');
            }
        }).fail(() => {
            notify('error', 'Network error while adding checklist item.');
        });
    });

    // Click condition rating toggle -> immediate save
    $list.on('click', '.insp-rate-btn', function () {
        if (!canEdit) return;
        const $btn  = $(this);
        const $card = $btn.closest('.insp-item-card');
        const rate  = $btn.data('rate');

        $card.find('.insp-rate-btn').removeClass('active');
        $btn.addClass('active');
        $card.attr('data-rating', rate);

        updateSummaryCounters();
        saveItemCard($card, false);
    });

    // Click explicit Save button on item card
    $list.on('click', '.insp-save-item-btn', function () {
        if (!canEdit) return;
        saveItemCard($(this).closest('.insp-item-card'), false);
    });

    // Remove redundant checklist item (Draft only)
    $list.on('click', '.insp-delete-item-btn', function () {
        if (!isDraft) return;
        const $card  = $(this).closest('.insp-item-card');
        const itemId = Number($card.data('item-id'));

        if (!confirm('Remove this checklist item and any attached photos?')) return;

        $.ajax({
            url: '/api/inspections/item_delete.php',
            method: 'POST',
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            data: {
                inspection_id: inspectionId,
                item_id: itemId,
            },
        }).done((res) => {
            if (res.status === 'success') {
                $card.fadeOut(180, () => {
                    $card.remove();
                    updateSummaryCounters();
                    if (!$list.find('.insp-item-card').length) {
                        $list.html('<div class="table-empty" id="emptyChecklistMsg">No checklist items added yet. Select a subsystem above and click "+ Add Item" to record your findings.</div>');
                    }
                });
                notify('success', 'Checklist item removed.');
            } else {
                notify('error', res.message || 'Failed to remove item.');
            }
        }).fail(() => {
            notify('error', 'Network error while removing checklist item.');
        });
    });

    /* ----------------------------------------------------------------------
       Fixed Multi-Image Defect Photo Upload (Isolated Trigger — No Camera)
       ---------------------------------------------------------------------- */
    $list.on('click', '.insp-upload-trigger', function (e) {
        e.preventDefault();
        e.stopPropagation();
        if (!canEdit) return;

        const itemId  = Number($(this).data('item-id'));
        const inputEl = $list.find(`.insp-photo-input[data-item-id="${itemId}"]`)[0];
        if (inputEl) {
            inputEl.click();
        }
    });

    $list.on('click', '.insp-photo-input', function (e) {
        e.stopPropagation();
    });

    $list.on('change', '.insp-photo-input', function (e) {
        e.stopPropagation();
        if (!canEdit) return;

        const input  = this;
        const files  = Array.from(input.files || []);
        const itemId = Number($(input).data('item-id'));

        if (!files.length || !itemId) return;

        const maxBytes = 5 * 1024 * 1024;
        const allowed  = ['image/jpeg', 'image/png'];
        const formData = new FormData();
        formData.append('inspection_id', inspectionId);
        formData.append('item_id', String(itemId));

        let validCount = 0;
        const skipped  = [];

        files.forEach((file) => {
            if (!allowed.includes(file.type)) {
                skipped.push(`${file.name} (only .jpg/.jpeg/.png allowed)`);
                return;
            }
            if (file.size > maxBytes) {
                skipped.push(`${file.name} (exceeds 5 MB)`);
                return;
            }
            formData.append('photos[]', file);
            validCount++;
        });

        if (skipped.length) {
            notify('error', 'Skipped: ' + skipped.join(', '));
        }

        if (validCount === 0) {
            input.value = '';
            return;
        }

        const $btn     = $list.find(`.insp-upload-trigger[data-item-id="${itemId}"]`);
        const origHtml = $btn.html();
        $btn.prop('disabled', true).html('<i class="fa-solid fa-spinner fa-spin"></i> Uploading...');

        $.ajax({
            url: '/api/inspections/photo_upload.php',
            method: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        }).done((res) => {
            if (res.status === 'success' && Array.isArray(res.uploaded)) {
                const $strip = $list.find(`[data-photo-strip="${itemId}"]`);
                res.uploaded.forEach((photo) => {
                    $strip.prepend(buildPhotoThumbHtml(photo));
                });
                updateSummaryCounters();
                notify('success', res.message || 'Photos uploaded.');
            } else {
                notify('error', res.message || 'Photo upload failed.');
            }
        }).fail(() => {
            notify('error', 'Network error while uploading defect photos.');
        }).always(() => {
            $btn.prop('disabled', false).html(origHtml);
            input.value = '';
        });
    });

    // Delete single photo
    $list.on('click', '.insp-photo-del', function (e) {
        e.preventDefault();
        e.stopPropagation();
        if (!canEdit) return;

        const $btn    = $(this);
        const photoId = Number($btn.data('photo-id'));
        const $thumb  = $btn.closest('.insp-photo-thumb');

        if (!confirm('Remove this defect photo?')) return;

        $.ajax({
            url: '/api/inspections/photo_delete.php',
            method: 'POST',
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            data: { photo_id: photoId },
        }).done((res) => {
            if (res.status === 'success') {
                $thumb.fadeOut(160, () => {
                    $thumb.remove();
                    updateSummaryCounters();
                });
                notify('success', 'Photo removed.');
            } else {
                notify('error', res.message || 'Failed to delete photo.');
            }
        }).fail(() => {
            notify('error', 'Network error while deleting photo.');
        });
    });

    /* ----------------------------------------------------------------------
       3. Customer Approval Checkboxes + Untick Confirmation Modal
       ---------------------------------------------------------------------- */
    const $custForm    = $('#customerDecisionForm');
    const $untickModal = $('#untickConfirmModal');
    let pendingUntickCheckbox = null;

    function refreshCustomerItemVisual($checkbox) {
        const isChecked = $checkbox.is(':checked');
        const $card     = $checkbox.closest('.insp-item-card');
        const $badge    = $card.find('.cust-item-state-badge');

        $card.toggleClass('insp-item-declined', !isChecked);
        if ($badge.length) {
            $badge
                .toggleClass('status-available', isChecked)
                .toggleClass('status-danger', !isChecked)
                .text(isChecked ? 'Selected for Repair' : 'Declined by Customer');
        }

        const totalChecked = $custForm.find('.cust-approve-checkbox:checked').length;
        $('#customerSelectedCount').text(totalChecked);
    }

    function cancelPendingUntick() {
        if (pendingUntickCheckbox) {
            pendingUntickCheckbox.prop('checked', true);
            refreshCustomerItemVisual(pendingUntickCheckbox);
            pendingUntickCheckbox = null;
        }
        $untickModal.prop('hidden', true);
    }

    if ($custForm.length) {
        $custForm.on('change', '.cust-approve-checkbox', function () {
            const $cb = $(this);

            if ($cb.is(':checked')) {
                // Re-approving needs no confirmation
                refreshCustomerItemVisual($cb);
                return;
            }

            // Customer unticked a technician-specified subsystem -> require confirmation
            pendingUntickCheckbox = $cb;
            $cb.prop('checked', true); // Keep checked until confirmed

            $('#untickModalSubsystem').text($cb.data('subsystem') || 'Subsystem');
            $('#untickModalDesc').text($cb.data('description') || '');
            $('#untickModalRating').text($cb.data('rating') || '');
            $untickModal.prop('hidden', false);
        });

        $('#untickConfirmBtn').on('click', () => {
            if (pendingUntickCheckbox) {
                pendingUntickCheckbox.prop('checked', false);
                refreshCustomerItemVisual(pendingUntickCheckbox);
                pendingUntickCheckbox = null;
            }
            $untickModal.prop('hidden', true);
        });

        $('#untickKeepBtn, #untickCancelX').on('click', cancelPendingUntick);

        $untickModal.on('click', function (e) {
            if (e.target === this && window._pistonModalMousedownTarget === this) cancelPendingUntick();
        });

        $(document).on('keydown', (e) => {
            if (e.key === 'Escape' && !$untickModal.prop('hidden')) {
                cancelPendingUntick();
            }
        });

        $('#customerApproveBtn').on('click', function (e) {
            const checkedCount = $custForm.find('.cust-approve-checkbox:checked').length;
            if (checkedCount === 0) {
                e.preventDefault();
                notify('error', 'Please keep at least one subsystem ticked to approve, or click "Reject Inspection".');
            }
        });

        $('#customerRejectBtn').on('click', function (e) {
            if (!confirm('Are you sure you want to reject this inspection report? The technician will be notified with your comment (if provided).')) {
                e.preventDefault();
            }
        });
    }

    /* ----------------------------------------------------------------------
       4. Full-Resolution Photo Lightbox Preview
       ---------------------------------------------------------------------- */
    $(document).on('click', '.insp-lightbox-trigger', function () {
        const $img = $(this);
        $('#lightboxImg').attr('src', $img.data('full-src') || $img.attr('src'));
        $('#lightboxCaption').text($img.data('caption') || '');
        $('#lightboxMeta').text($img.data('meta') || '');
        $('#photoLightboxModal').prop('hidden', false);
    });
});
