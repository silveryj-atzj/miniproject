$(function () {
    const $tbody = $('#partsTableBody');
    if (!$tbody.length) return;

    const isAdmin = String($tbody.data('is-admin')) === '1';

    function esc(str) {
        return typeof escapeHtml === 'function'
            ? escapeHtml(str)
            : String(str ?? '').replace(/[&<>"']/g, s => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
            }[s]));
    }

    function notify(type, msg, duration = 3400) {
        if (typeof showAjaxNotification === 'function') {
            showAjaxNotification(type, msg, duration);
        } else {
            alert(msg);
        }
    }

    function openModalById(id) {
        const $modal = $('#' + id);
        if ($modal.length) {
            $modal.removeAttr('hidden');
            $('body').css('overflow', 'hidden');
        }
    }

    function closeModalById(id) {
        const $modal = $('#' + id);
        if ($modal.length) {
            $modal.attr('hidden', true);
            $('body').css('overflow', '');
        }
    }

    function fmtRM(val) {
        const num = parseFloat(val);
        return isNaN(num) ? '0.00' : num.toFixed(2);
    }

    // Render catalog table rows from /api/inventory/search.php
    function renderParts(parts) {
        $('#partResultCount').text(parts.length);

        if (!parts.length) {
            $tbody.html('<tr><td colspan="8" class="table-empty">No matching spare parts found.</td></tr>');
            return;
        }

        const html = parts.map(pt => {
            const qty        = parseInt(pt.StockQuantity, 10) || 0;
            const thresh     = parseInt(pt.SafetyThreshold, 10) || 0;
            const isDisc     = parseInt(pt.IsDiscontinued, 10) === 1;
            const isOut      = qty === 0;
            const isLow      = !isDisc && qty <= thresh;
            const qtyColor   = isDisc ? '#888' : (isOut ? '#ff4444' : (isLow ? '#fb923c' : '#4ade80'));

            let statusPill = '<span class="status-pill status-available">In Stock</span>';
            if (isDisc) {
                statusPill = '<span class="status-pill status-danger">Archived</span>';
            } else if (isOut) {
                statusPill = '<span class="status-pill status-danger">Out of Stock</span>';
            } else if (isLow) {
                statusPill = '<span class="status-pill status-open-job">Low Stock</span>';
            }

            const oemHtml = pt.OemPartNumber
                ? `<div class="text-muted" style="font-size: 0.72rem;">${esc(pt.OemPartNumber)}</div>`
                : '';

            const supplierPart = pt.SupplierInfo ? ` &bull; ${esc(pt.SupplierInfo)}` : '';

            let actionsHtml = '';
            if (!isDisc && !isOut) {
                actionsHtml += `
                    <button type="button" class="btn-table btn-accept js-open-req"
                            style="min-width: auto; padding: 7px 12px;"
                            data-part-id="${esc(pt.PartID)}"
                            data-part-name="${esc(pt.PartName)}"
                            data-part-sku="${esc(pt.SKU)}"
                            data-part-price="${fmtRM(pt.SellingPrice)}"
                            data-part-stock="${qty}">
                        Requisition
                    </button>`;
            }

            if (isAdmin) {
                if (!isDisc) {
                    actionsHtml += `
                        <button type="button" class="btn-table btn-inspect js-open-restock"
                                style="min-width: auto; padding: 7px 10px;"
                                data-part-id="${esc(pt.PartID)}"
                                data-part-name="${esc(pt.PartName)}"
                                data-stock="${qty}"
                                data-cost="${fmtRM(pt.UnitCost)}"
                                data-price="${fmtRM(pt.SellingPrice)}"
                                data-threshold="${thresh}"
                                data-supplier="${esc(pt.SupplierInfo || '')}"
                                title="Restock &amp; Edit Pricing">
                            Restock
                        </button>`;
                }
                actionsHtml += `
                    <button type="button" class="btn-table ${isDisc ? 'btn-accept' : 'btn-danger'} js-toggle-archive"
                            style="min-width: auto; padding: 7px 10px;"
                            data-part-id="${esc(pt.PartID)}"
                            data-discontinued="${isDisc ? '1' : '0'}"
                            title="${isDisc ? 'Restore to Active Catalog' : 'Soft-Archive Discontinued SKU'}">
                        <i class="fa-solid ${isDisc ? 'fa-rotate-left' : 'fa-box-archive'}"></i>
                    </button>`;
            }

            return `
                <tr style="${isDisc ? 'opacity: 0.58;' : ''}">
                    <td>
                        <span class="bay-chip">${esc(pt.PartID)}</span>
                        <div style="font-family: monospace; font-size: 0.78rem; margin-top: 4px; color: var(--accent-gold);">${esc(pt.SKU)}</div>
                        ${oemHtml}
                    </td>
                    <td>
                        <strong>${esc(pt.PartName)}</strong>
                        <div class="text-muted" style="font-size: 0.78rem; margin-top: 2px;">${esc(pt.Brand)}${supplierPart}</div>
                    </td>
                    <td><span class="plate-tag">${esc(pt.Category)}</span></td>
                    <td class="text-muted">RM ${fmtRM(pt.UnitCost)}</td>
                    <td><strong class="text-cyan">RM ${fmtRM(pt.SellingPrice)}</strong></td>
                    <td>
                        <strong style="font-size: 1rem; color: ${qtyColor};">${qty}</strong>
                        <span class="text-muted" style="font-size: 0.78rem;"> / min ${thresh}</span>
                    </td>
                    <td>${statusPill}</td>
                    <td class="text-right">
                        <div style="display: inline-flex; gap: 6px; justify-content: flex-end;">
                            ${actionsHtml}
                        </div>
                    </td>
                </tr>`;
        }).join('');

        $tbody.html(html);
    }

    let searchTimer = null;
    function fetchParts() {
        const params = {
            q: ($('#partSearchInput').val() || '').trim(),
            category: $('#partCategoryFilter').val() || 'all',
            low_stock: $('#lowStockToggle').is(':checked') ? '1' : '0',
            discontinued: $('#showDiscontinuedToggle').is(':checked') ? '1' : '0'
        };

        $.ajax({
            url: '/api/inventory/search.php',
            method: 'GET',
            data: params,
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).done(res => {
            if (res && res.status === 'success') {
                renderParts(res.parts || []);
            } else {
                notify('error', (res && res.message) || 'Failed to load parts catalog.');
            }
        }).fail(xhr => {
            if (typeof handleAjaxNetworkFail === 'function') {
                handleAjaxNetworkFail(xhr, 'Failed to filter spare parts.');
            }
        });
    }

    $('#partSearchInput').on('input', function () {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(fetchParts, 220);
    });

    $('#partCategoryFilter, #lowStockToggle, #showDiscontinuedToggle').on('change', fetchParts);

    // Open Requisition modal (delegated for live-filtered rows)
    $(document).on('click', '.js-open-req', function () {
        const $btn  = $(this);
        const stock = parseInt($btn.attr('data-part-stock'), 10) || 1;
        const price = $btn.attr('data-part-price') || '0.00';

        $('#reqPartId').val($btn.attr('data-part-id'));
        $('#reqPartLabel').text($btn.attr('data-part-sku') + ' — ' + $btn.attr('data-part-name'));
        $('#reqPartMeta').text('RM ' + price + ' / ' + stock + ' in stock');
        $('#reqQuantity').attr('max', stock).val(1);
        $('#reqWorkOrderId').val('');

        openModalById('requisitionPartModal');
    });

    // Submit atomic parts requisition
    $('#invRequisitionForm').on('submit', function (e) {
        e.preventDefault();
        const $form = $(this);
        const $btn  = $form.find('button[type="submit"]');

        if (!$('#reqWorkOrderId').val()) {
            notify('error', 'Please select an active Work Order.');
            return;
        }

        if (typeof setButtonLoading === 'function') {
            setButtonLoading($btn, true, 'Locking Stock...');
        }

        $.ajax({
            url: '/api/inventory/requisition_add.php',
            method: 'POST',
            data: $form.serialize(),
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).done(res => {
            if (res && res.status === 'success') {
                closeModalById('requisitionPartModal');
                notify('success', res.message || 'Part requisitioned.');
                setTimeout(() => window.location.reload(), 650);
            } else {
                if (typeof handleAjaxResponseError === 'function') {
                    handleAjaxResponseError(res, $form, 'Failed to requisition part.');
                } else {
                    notify('error', (res && res.message) || 'Failed to requisition part.');
                }
            }
        }).fail(xhr => {
            if (typeof handleAjaxNetworkFail === 'function') {
                handleAjaxNetworkFail(xhr, 'Network error while requisitioning part.');
            }
        }).always(() => {
            if (typeof setButtonLoading === 'function') {
                setButtonLoading($btn, false);
            }
        });
    });

    // Open Admin Restock & Pricing modal
    $(document).on('click', '.js-open-restock', function () {
        const $btn = $(this);
        $('#rstPartId').val($btn.attr('data-part-id'));
        $('#rstPartName').text($btn.attr('data-part-name'));
        $('#rstCurrentStock').text($btn.attr('data-stock') + ' units');
        $('#rstAddQty').val('10');
        $('#rstThreshold').val($btn.attr('data-threshold'));
        $('#rstUnitCost').val($btn.attr('data-cost'));
        $('#rstSellPrice').val($btn.attr('data-price'));
        $('#rstSupplier').val($btn.attr('data-supplier') || '');

        openModalById('restockPartModal');
    });

    // Submit Admin Restock & Pricing update
    $('#restockPartForm').on('submit', function (e) {
        e.preventDefault();
        const $form = $(this);
        const $btn  = $form.find('button[type="submit"]');

        if (typeof setButtonLoading === 'function') {
            setButtonLoading($btn, true, 'Updating...');
        }

        $.ajax({
            url: '/api/inventory/restock.php',
            method: 'POST',
            data: $form.serialize(),
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).done(res => {
            if (res && res.status === 'success') {
                closeModalById('restockPartModal');
                notify('success', res.message || 'Stock updated.');
                setTimeout(() => window.location.reload(), 650);
            } else {
                if (typeof handleAjaxResponseError === 'function') {
                    handleAjaxResponseError(res, $form, 'Failed to update stock.');
                } else {
                    notify('error', (res && res.message) || 'Failed to update stock.');
                }
            }
        }).fail(xhr => {
            if (typeof handleAjaxNetworkFail === 'function') {
                handleAjaxNetworkFail(xhr, 'Network error while updating stock.');
            }
        }).always(() => {
            if (typeof setButtonLoading === 'function') {
                setButtonLoading($btn, false);
            }
        });
    });

    // Admin Soft-Archive / Restore toggle
    $(document).on('click', '.js-toggle-archive', function () {
        const $btn   = $(this);
        const partId = $btn.attr('data-part-id');
        const isDisc = $btn.attr('data-discontinued') === '1';
        const promptMsg = isDisc
            ? `Restore spare part ${partId} back to the active catalog?`
            : `Soft-archive spare part ${partId}? It will be hidden from active requisitions while preserving historical invoices.`;

        if (!confirm(promptMsg)) return;

        $btn.prop('disabled', true);
        $.ajax({
            url: '/api/inventory/restock.php',
            method: 'POST',
            data: { action: 'toggle_discontinued', part_id: partId },
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).done(res => {
            if (res && res.status === 'success') {
                notify('success', res.message || 'Catalog status updated.');
                fetchParts();
            } else {
                notify('error', (res && res.message) || 'Could not update archive status.');
                $btn.prop('disabled', false);
            }
        }).fail(xhr => {
            if (typeof handleAjaxNetworkFail === 'function') {
                handleAjaxNetworkFail(xhr, 'Network error.');
            }
            $btn.prop('disabled', false);
        });
    });

    // Cancel requisition & atomically restore stock
    $(document).on('click', '.js-void-requisition', function () {
        const $btn  = $(this);
        const reqId = $btn.attr('data-req-id');
        if (!confirm(`Cancel requisition ${reqId} and restore the deducted units back to warehouse stock?`)) {
            return;
        }

        if (typeof setButtonLoading === 'function') {
            setButtonLoading($btn, true, 'Restoring...');
        }

        $.ajax({
            url: '/api/inventory/requisition_void.php',
            method: 'POST',
            data: { requisition_id: reqId },
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).done(res => {
            if (res && res.status === 'success') {
                notify('success', res.message || 'Requisition cancelled and stock restored.');
                setTimeout(() => window.location.reload(), 650);
            } else {
                notify('error', (res && res.message) || 'Failed to cancel requisition.');
                if (typeof setButtonLoading === 'function') {
                    setButtonLoading($btn, false);
                }
            }
        }).fail(xhr => {
            if (typeof handleAjaxNetworkFail === 'function') {
                handleAjaxNetworkFail(xhr, 'Network error.');
            }
            if (typeof setButtonLoading === 'function') {
                setButtonLoading($btn, false);
            }
        });
    });
});
