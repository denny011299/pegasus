(function () {
    var root = $('#product-references');
    var catalog = null;
    var page = 0;
    var pageSize = 25;
    var busy = false;

    function escape(value) {
        return $('<div>').text(value == null ? '' : String(value)).html();
    }

    function badge(text, color) {
        return '<span class="dms-tag dms-tag--' + color + '">' + escape(text) + '</span>';
    }

    function skuMatch(row, variant) {
        return !!variant.sku && row.skus.indexOf(variant.sku) !== -1;
    }

    function linked(row) {
        return row.owners.length > 0 || row.legacy_owners.length > 0;
    }

    function variantLabel(v) {
        return v.product_name + (v.name && v.name !== v.product_name ? ' / ' + v.name : '') + ' (#' + v.id + ')';
    }

    function formatFilterOption(opt) {
        if (!opt.id && opt.id !== '') return opt.text;
        var dotMap = {
            '': 'ref-opt-dot--all',
            linked: 'ref-opt-dot--ok',
            empty: 'ref-opt-dot--wait',
            inactive: 'ref-opt-dot--off',
            different: 'ref-opt-dot--diff'
        };
        var cls = dotMap[opt.id] || 'ref-opt-dot--all';
        return $('<span class="ref-opt"><span class="ref-opt-dot ' + cls + '"></span><span></span></span>')
            .find('span:last').text(opt.text).end();
    }

    function initFilterSelect() {
        var $select = $('#reference-filter');
        if (!$select.length || !$.fn.select2) return;
        if ($select.hasClass('select2-hidden-accessible')) $select.select2('destroy');
        $select.select2({
            minimumResultsForSearch: Infinity,
            width: '100%',
            dropdownCssClass: 'ref-filter-dd',
            templateResult: formatFilterOption,
            templateSelection: formatFilterOption
        });
    }

    function skeletonRows() {
        var html = '';
        for (var i = 0; i < 6; i++) {
            html += '<tr>' +
                '<td><div class="dms-skel-stack"><span class="dms-shimmer" style="height:13px;width:78%;"></span><span class="dms-shimmer" style="height:10px;width:46%;"></span></div></td>' +
                '<td><span class="dms-shimmer" style="height:22px;width:76px;border-radius:5px;"></span></td>' +
                '<td class="ref-conn-cell"><span class="dms-shimmer mx-auto" style="height:22px;width:22px;border-radius:50%;"></span></td>' +
                '<td class="ref-col-ipm-start"><div class="dms-skel-stack"><span class="dms-shimmer" style="height:13px;width:74%;"></span><span class="dms-shimmer" style="height:10px;width:44%;"></span></div></td>' +
                '<td><span class="dms-shimmer" style="height:22px;width:76px;border-radius:5px;"></span></td>' +
                '<td><div class="dms-skel-stack"><span class="dms-shimmer" style="height:13px;width:82px;"></span><span class="dms-shimmer" style="height:10px;width:58px;"></span></div></td>' +
                '<td class="text-center"><span class="dms-shimmer mx-auto" style="height:30px;width:88px;border-radius:8px;"></span></td>' +
                '</tr>';
        }
        return html;
    }

    function rowHtml(row, index) {
        var pmoSkus = row.skus && row.skus.length
            ? row.skus.map(function (s) {
                return '<span class="ref-sku-code ref-sku-code--pmo">' + escape(s) + '</span>';
            }).join('')
            : '<span class="ref-empty-dash">—</span>';

        var ipmParts = [];
        var skuIpmParts = [];
        var actionParts = [];
        var hasSkuDiff = false;

        row.owners.forEach(function (v) {
            var isIpmActive = Number(v.status) === 1 && Number(v.product_status) === 1;
            var hasDistinctVariant = v.name && v.name !== v.product_name;
            var subMeta = [];
            if (hasDistinctVariant) subMeta.push(escape(v.name));
            if (!isIpmActive) subMeta.push('<span class="ref-meta-off">IPM nonaktif</span>');

            ipmParts.push(
                '<div class="ref-owner-item">' +
                    '<div class="dms-prod-title">' + escape(v.product_name) + '</div>' +
                    (subMeta.length ? '<div class="dms-prod-sub">' + subMeta.join(' · ') + '</div>' : '') +
                '</div>'
            );

            var hasSku = !!v.sku;
            var isSame = hasSku && row.skus.length && skuMatch(row, v);
            var isDiff = hasSku && row.skus.length && !isSame;
            if (isDiff) hasSkuDiff = true;
            skuIpmParts.push(
                '<div class="ref-owner-item"><div class="ref-sku-stack">' +
                    (hasSku
                        ? '<span class="ref-sku-code' + (isDiff ? ' ref-sku-code--diff' : '') + '">' + escape(v.sku) + '</span>'
                        : '<span class="ref-empty-dash">—</span>') +
                    (isDiff ? '<span class="ref-sku-note">Berbeda dari PMO</span>' : '') +
                '</div></div>'
            );

            actionParts.push(
                '<button type="button" class="dms-btn dms-btn-sm ref-btn-unlink ref-unlink" data-row="' + index +
                '" data-id="' + Number(v.id) + '" title="Lepas ref ' + escape(variantLabel(v)) + '">' +
                '<i class="fe fe-link-2"></i> Lepas</button>'
            );
        });

        row.legacy_owners.forEach(function (p) {
            var isProdActive = Number(p.status) === 1;
            var subMeta = ['<span class="ref-meta-warn">Ref produk lama</span>'];
            if (!isProdActive) subMeta.push('<span class="ref-meta-off">IPM nonaktif</span>');
            ipmParts.push(
                '<div class="ref-owner-item">' +
                    '<div class="dms-prod-title">' + escape(p.product_name) + '</div>' +
                    '<div class="dms-prod-sub">' + subMeta.join(' · ') + '</div>' +
                '</div>'
            );
            skuIpmParts.push('<div class="ref-owner-item"><span class="ref-empty-dash">—</span></div>');
            actionParts.push(
                '<button type="button" class="dms-btn dms-btn-sm ref-btn-unlink ref-unlink-product" data-row="' + index +
                '" data-id="' + Number(p.product_id) + '"><i class="fe fe-link-2"></i> Lepas</button>'
            );
        });

        var isLinked = linked(row);
        var ownerHtml = ipmParts.length
            ? ipmParts.join('')
            : (row.present
                ? '<button type="button" class="ref-empty-slot ref-link" data-row="' + index + '"><i class="fe fe-plus-circle"></i> Pilih varian IPM</button>'
                : '<span class="ref-empty-slot">Belum ada relasi</span>');
        var skuIpmHtml = skuIpmParts.length ? skuIpmParts.join('') : '<span class="ref-empty-dash">—</span>';

        var connHtml = isLinked
            ? '<span class="ref-conn-ic ref-conn-ic--ok" title="Terhubung"><i class="fe fe-arrow-right"></i></span>'
            : '<span class="ref-conn-ic ref-conn-ic--empty" title="Belum terhubung"><i class="fe fe-minus"></i></span>';

        var pmoSub = !row.present
            ? '<span class="ref-status-sub ref-status-sub--warn">Luar katalog</span>'
            : (row.active
                ? '<span class="ref-status-sub">PMO aktif</span>'
                : '<span class="ref-status-sub ref-status-sub--off">PMO nonaktif</span>');

        var statusHtml = '<div class="ref-status-cell">' +
            '<span class="ref-status-main' + (isLinked ? '' : ' ref-status-main--wait') + '">' +
                '<span class="ref-status-dot ' + (isLinked ? 'ref-status-dot--ok' : 'ref-status-dot--wait') + '"></span>' +
                (isLinked ? 'Terhubung' : 'Belum terhubung') +
            '</span>' +
            pmoSub +
            '</div>';

        var actionHtml = '';
        if (actionParts.length) {
            actionHtml = '<div class="ref-action-stack">' + actionParts.join('') + '</div>';
        } else if (row.present) {
            actionHtml = '<button type="button" class="dms-btn dms-btn-sm ref-btn-link ref-link" data-row="' + index + '">' +
                '<i class="fe fe-link"></i> Hubungkan</button>';
        } else {
            actionHtml = '<span class="ref-empty-dash">—</span>';
        }

        var rowCls = !isLinked
            ? 'ref-row--empty'
            : ((!row.present || !row.active || hasSkuDiff) ? 'ref-row--warn' : 'ref-row--linked');

        return '<tr class="' + rowCls + '">' +
            '<td><div class="dms-prod-title">' + escape(row.name) + '</div><div class="dms-prod-sub">ID ' + escape(row.id) + '</div></td>' +
            '<td><div class="ref-sku-stack">' + pmoSkus + '</div></td>' +
            '<td class="ref-conn-cell">' + connHtml + '</td>' +
            '<td class="ref-col-ipm-start">' + ownerHtml + '</td>' +
            '<td>' + skuIpmHtml + '</td>' +
            '<td>' + statusHtml + '</td>' +
            '<td class="text-center">' + actionHtml + '</td>' +
            '</tr>';
    }

    function render() {
        if (!catalog) return;
        var query = String($('#reference-search').val() || '').trim().toLowerCase();
        var filter = $('#reference-filter').val();
        var rows = catalog.rows.map(function (row, index) { return { row: row, index: index }; }).filter(function (item) {
            var row = item.row;
            var searchable = [row.name, row.id, row.skus.join(' ')]
                .concat(row.owners.map(function (v) { return variantLabel(v) + ' ' + (v.sku || ''); }))
                .concat(row.legacy_owners.map(function (p) { return p.product_name; })).join(' ').toLowerCase();
            if (query && searchable.indexOf(query) === -1) return false;
            if (filter === 'linked') return linked(row);
            if (filter === 'empty') return !linked(row);
            if (filter === 'inactive') return !row.present || !row.active;
            if (filter === 'different') return row.owners.some(function (v) { return v.sku && row.skus.length && !skuMatch(row, v); });
            return true;
        });
        page = Math.min(page, Math.max(0, Math.ceil(rows.length / pageSize) - 1));
        var start = page * pageSize;
        $('#reference-body').html(rows.slice(start, start + pageSize).map(function (item) {
            return rowHtml(item.row, item.index);
        }).join('') || '<tr><td colspan="7" class="text-center text-muted py-4">Tidak ada produk yang sesuai.</td></tr>');
        $('.ref-kpi-filter').each(function () {
            $(this).toggleClass('is-active', String($(this).data('filter') || '') === String(filter || ''));
        });
        $('#reference-chip-count').text(rows.length + ' / ' + catalog.rows.length);
        $('#reference-count').text(rows.length ? (start + 1) + '–' + Math.min(start + pageSize, rows.length) + ' dari ' + rows.length + ' produk' : '0 produk');
        $('#reference-prev').prop('disabled', page === 0 || busy);
        $('#reference-next').prop('disabled', start + pageSize >= rows.length || busy);
        $('#reference-body button').prop('disabled', busy);
    }

    function load() {
        busy = true;
        $('#reference-error').addClass('d-none');
        $('#reference-reload, #reference-prev, #reference-next, #reference-body button').prop('disabled', true);
        $('#reference-body').html(skeletonRows());
        return $.getJSON(root.data('url')).done(function (data) {
            catalog = data;
            var count = data.rows.filter(linked).length;
            $('#reference-total').text(data.rows.length);
            $('#reference-linked').text(count);
            $('#reference-empty').text(data.rows.length - count);
            $('#reference-inactive').text(data.rows.filter(function (r) { return !r.active || !r.present; }).length);
            $('#reference-date').text(data.fetched_at ? 'Katalog PMO: ' + data.fetched_at : 'Belum ada katalog. Ambil ulang dari halaman sinkronisasi.');
        }).fail(function () {
            catalog = null;
            $('#reference-body').html('<tr><td colspan="7" class="text-center text-muted py-4">Daftar relasi gagal dimuat.</td></tr>');
            $('#reference-chip-count').text('—');
            $('#reference-error').text('Daftar relasi gagal dimuat. Coba muat ulang.').removeClass('d-none');
        }).always(function () {
            busy = false;
            $('#reference-reload').prop('disabled', false);
            render();
        });
    }

    function change(action, row, id) {
        busy = true;
        render();
        $('#reference-reload').prop('disabled', true);
        return $.ajax({
            url: root.data('change'), method: 'POST', dataType: 'json',
            data: { _token: root.data('token'), action: action, pmo_id: row.id, id: id }
        }).done(function () {
            Swal.fire({ icon: 'success', title: 'Berhasil', text: action === 'link' ? 'Varian telah terhubung.' : 'Ref telah dilepas.', timer: 1400, showConfirmButton: false });
        }).fail(function (xhr) {
            var message = xhr.status === 409 && xhr.responseJSON ? xhr.responseJSON.message : 'Perubahan relasi gagal. Coba lagi.';
            Swal.fire({ icon: 'error', title: 'Gagal', text: message });
        }).always(load);
    }

    root.on('click', '.ref-unlink, .ref-unlink-product', function () {
        if (busy || !catalog) return;
        var row = catalog.rows[Number($(this).data('row'))];
        var id = Number($(this).data('id'));
        var legacy = $(this).hasClass('ref-unlink-product');
        var owner = legacy ? row.legacy_owners.find(function (p) { return Number(p.product_id) === id; }) :
            row.owners.find(function (v) { return Number(v.id) === id; });
        if (!owner) return;
        Swal.fire({
            icon: 'warning', title: 'Lepas hubungan PMO?',
            text: row.name + ' akan dilepas dari ' + (legacy ? owner.product_name : variantLabel(owner)) + '. Ref langsung dikosongkan setelah konfirmasi.',
            showCancelButton: true, confirmButtonText: 'Ya, lepaskan', cancelButtonText: 'Batal', confirmButtonColor: '#dc3545'
        }).then(function (result) {
            if (result.isConfirmed && !busy) change(legacy ? 'unlink_product' : 'unlink', row, id);
        });
    });

    root.on('click', '.ref-link', function () {
        if (busy || !catalog) return;
        var row = catalog.rows[Number($(this).data('row'))];
        var options = {};
        var candidates = catalog.variants.filter(function (v) { return !v.ref && !v.product_ref; });
        candidates.sort(function (a, b) { return Number(skuMatch(row, b)) - Number(skuMatch(row, a)) || variantLabel(a).localeCompare(variantLabel(b)); });
        candidates.forEach(function (v) {
            options[v.id] = variantLabel(v) + ' | SKU: ' + (v.sku || '—') +
                (skuMatch(row, v) ? ' | SKU sama' : ' | SKU berbeda / kosong') +
                (Number(v.status) !== 1 || Number(v.product_status) !== 1 ? ' | Nonaktif' : '');
        });
        if (!candidates.length) {
            Swal.fire({ icon: 'info', title: 'Tidak ada target kosong', text: 'Lepaskan ref varian IPM yang sudah terhubung terlebih dahulu.' });
            return;
        }
        Swal.fire({
            title: 'Pilih varian IPM', text: 'Hanya varian tanpa ref yang tersedia. Target yang sudah terhubung harus dilepas dulu.',
            input: 'select', inputOptions: options, inputPlaceholder: 'Pilih produk / varian IPM',
            showCancelButton: true, confirmButtonText: 'Lanjut', cancelButtonText: 'Batal',
            inputValidator: function (value) { return value ? undefined : 'Pilih varian terlebih dahulu.'; },
            didOpen: function () {
                var select = $(Swal.getInput());
                if ($.fn.select2) select.select2({ width: '100%', dropdownParent: $(Swal.getPopup()), dropdownCssClass: 'ref-variant-dd' });
            },
            willClose: function () {
                var select = $(Swal.getInput());
                if (select.hasClass('select2-hidden-accessible')) select.select2('destroy');
            }
        }).then(function (result) {
            if (!result.isConfirmed || busy) return;
            var target = candidates.find(function (v) { return String(v.id) === String(result.value); });
            if (!target) return;
            var warning = (skuMatch(row, target) ? 'SKU sama.' : 'Perhatian: SKU berbeda atau kosong.') +
                (!row.active || Number(target.status) !== 1 || Number(target.product_status) !== 1 ? ' Perhatian: produk PMO atau IPM nonaktif.' : '');
            Swal.fire({
                icon: 'warning', title: 'Hubungkan produk?',
                text: row.name + ' → ' + variantLabel(target) + '. ' + warning + ' Hanya ref yang akan diubah.',
                showCancelButton: true, confirmButtonText: 'Ya, hubungkan', cancelButtonText: 'Batal'
            }).then(function (confirmed) { if (confirmed.isConfirmed && !busy) change('link', row, target.id); });
        });
    });

    $('#reference-search, #reference-filter').on('input change', function () { page = 0; render(); });
    root.on('click keydown', '.ref-kpi-filter', function (e) {
        if (e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ') return;
        if (e.type === 'keydown') e.preventDefault();
        var nextFilter = String($(this).data('filter') || '');
        $('#reference-filter').val(nextFilter).trigger('change');
    });
    function changePage(offset) {
        page += offset;
        render();
        var table = root.find('.dms-map-table').scrollTop(0)[0];
        var top = table.getBoundingClientRect().top;
        var header = document.querySelector('.header');
        var visibleTop = Math.max(0, header ? header.getBoundingClientRect().bottom : 0) + 12;
        if (top < visibleTop) {
            window.scrollBy({ top: top - visibleTop, behavior: 'instant' });
        }
    }

    $('#reference-prev').on('click', function () { changePage(-1); });
    $('#reference-next').on('click', function () { changePage(1); });
    $('#reference-reload').on('click', load);
    initFilterSelect();
    load();
})();
