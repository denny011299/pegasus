(function () {
    var root = $('#product-references');
    var catalog = null;
    var page = 0;
    var pageSize = 25;
    var busy = false;

    function escape(value) {
        return $('<div>').text(value == null ? '' : String(value)).html();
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
                '<td><span class="dms-shimmer" style="height:14px;width:82px;"></span></td>' +
                '<td><div class="dms-skel-stack"><span class="dms-shimmer" style="height:13px;width:74%;"></span><span class="dms-shimmer" style="height:10px;width:44%;"></span></div></td>' +
                '<td><span class="dms-shimmer" style="height:14px;width:82px;"></span></td>' +
                '<td class="text-center"><span class="dms-shimmer mx-auto" style="height:22px;width:82px;border-radius:5px;"></span></td>' +
                '<td class="text-center"><span class="dms-shimmer mx-auto" style="height:30px;width:86px;border-radius:7px;"></span></td>' +
                '</tr>';
        }
        return html;
    }

    function rowHtml(row, index) {
        var pmoSkus = row.skus && row.skus.length
            ? row.skus.map(function (s) {
                return '<span class="ref-sku-pmo">' + escape(s) + '</span>';
            }).join('')
            : '<span class="ref-empty-dash">—</span>';

        var ipmParts = [];
        var skuIpmParts = [];
        var actionParts = [];

        row.owners.forEach(function (v) {
            var isIpmActive = Number(v.status) === 1 && Number(v.product_status) === 1;
            var hasDistinctVariant = v.name && v.name !== v.product_name;
            var subMeta = [];
            if (hasDistinctVariant) subMeta.push(escape(v.name));
            if (!isIpmActive) subMeta.push('<span class="ref-meta-off">IPM nonaktif</span>');

            ipmParts.push(
                '<div class="ref-owner-item">' +
                    '<div class="ref-prod-name">' + escape(v.product_name) + '</div>' +
                    (subMeta.length ? '<div class="ref-prod-meta">' + subMeta.join(' · ') + '</div>' : '') +
                '</div>'
            );

            var hasSku = !!v.sku;
            var isSame = hasSku && row.skus.length && skuMatch(row, v);
            var isDiff = hasSku && row.skus.length && !isSame;
            skuIpmParts.push(
                '<div class="ref-owner-item"><div class="ref-sku-stack">' +
                    (hasSku
                        ? '<span class="ref-sku-ipm' + (isDiff ? ' ref-sku-ipm--diff' : '') + '">' + escape(v.sku) + '</span>'
                        : '<span class="ref-empty-dash">—</span>') +
                    (isDiff ? '<span class="ref-sku-diff-note">Beda SKU</span>' : '') +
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
                    '<div class="ref-prod-name">' + escape(p.product_name) + '</div>' +
                    '<div class="ref-prod-meta">' + subMeta.join(' · ') + '</div>' +
                '</div>'
            );
            skuIpmParts.push('<div class="ref-owner-item"><span class="ref-empty-dash">—</span></div>');
            actionParts.push(
                '<button type="button" class="dms-btn dms-btn-sm ref-btn-unlink ref-unlink-product" data-row="' + index +
                '" data-id="' + Number(p.product_id) + '"><i class="fe fe-link-2"></i> Lepas</button>'
            );
        });

        var isLinked = linked(row);
        var ownerHtml = ipmParts.length ? ipmParts.join('') : '<span class="ref-empty-dash">Belum ada relasi</span>';
        var skuIpmHtml = skuIpmParts.length ? skuIpmParts.join('') : '<span class="ref-empty-dash">—</span>';

        var pmoFlag = !row.present
            ? '<span class="ref-status-flag ref-status-flag--warn">Luar katalog</span>'
            : (!row.active ? '<span class="ref-status-flag ref-status-flag--off">PMO nonaktif</span>' : '');

        var statusHtml = '<div class="ref-status-cell">' +
            '<span class="ref-badge ' + (isLinked ? 'ref-badge--linked' : 'ref-badge--empty') + '">' +
                (isLinked ? 'Terhubung' : 'Belum terhubung') +
            '</span>' +
            pmoFlag +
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

        return '<tr>' +
            '<td><div class="ref-prod-name">' + escape(row.name) + '</div><div class="ref-prod-meta">ID ' + escape(row.id) + '</div></td>' +
            '<td><div class="ref-sku-stack">' + pmoSkus + '</div></td>' +
            '<td>' + ownerHtml + '</td>' +
            '<td>' + skuIpmHtml + '</td>' +
            '<td class="text-center">' + statusHtml + '</td>' +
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
        }).join('') || '<tr><td colspan="6" class="text-center text-muted py-4">Tidak ada produk yang sesuai.</td></tr>');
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
        var table = root.find('.dms-map-table');
        var position = table.scrollTop();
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
            $('#reference-body').html('<tr><td colspan="6" class="text-center text-muted py-4">Daftar relasi gagal dimuat.</td></tr>');
            $('#reference-chip-count').text('—');
            $('#reference-error').text('Daftar relasi gagal dimuat. Coba muat ulang.').removeClass('d-none');
        }).always(function () {
            busy = false;
            $('#reference-reload').prop('disabled', false);
            render();
            table.scrollTop(position);
        });
    }

    function change(action, row, id) {
        busy = true;
        render();
        $('#reference-reload').prop('disabled', true);
        $('#reference-count').text('Memperbarui relasi…');
        return $.ajax({
            url: root.data('change'), method: 'POST', dataType: 'json',
            data: { _token: root.data('token'), action: action, pmo_id: row.id, id: id }
        }).done(function (response) {
            if (!response || response.status !== 1) {
                Swal.fire({ icon: 'error', title: 'Gagal', text: 'Periksa kembali status relasi.' });
                return;
            }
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


    var picker = $('#ref-picker').appendTo(document.body);
    var dialog = bootstrap.Modal.getOrCreateInstance(picker[0]);
    var source, selected, opener, candidates, names, used, reviewing, scroll;

    function taken(v) {
        return !!(v.ref || v.product_ref);
    }

    function inactive(v) {
        return Number(v.product_status) !== 1 || Number(v.status) !== 1;
    }

    function owner(ref) {
        return (names.get(String(ref)) || 'Di luar katalog') + ' (#' + ref + ')';
    }

    function describe(v) {
        var sku = !v.sku || !source.skus.some(Boolean) ? 'SKU kosong' : skuMatch(source, v) ? 'SKU sama' : 'SKU berbeda';
        var flags = [sku];
        if (Number(v.product_status) !== 1) flags.push('Produk nonaktif');
        if (Number(v.status) !== 1) flags.push('Varian nonaktif');
        var locks = [];
        if (v.ref) locks.push('Ref varian → ' + owner(v.ref));
        if (v.product_ref) locks.push('Ref induk → ' + owner(v.product_ref));
        return '<strong>' + escape(variantLabel(v)) + '</strong><br>SKU: ' + escape(v.sku || '—') +
            flags.map(function (flag) {
                return ' <span class="badge ' + (flag === 'SKU sama' ? 'bg-success' : 'bg-warning text-dark') + '">' + flag + '</span>';
            }).join('') + (locks.length ? '<div class="small mt-1">' + escape(locks.join(' · ')) + '</div>' : '');
    }

    function selectVariant(v) {
        selected = v;
        $('#ref-summary').text(v ? variantLabel(v) : '');
        $('#ref-next').prop('disabled', !v);
    }

    function results() {
        var query = $('#ref-query').val().trim().toLowerCase();
        var matches = candidates.filter(function (v) {
            return [v.product_name, v.name, v.sku, v.id, v.product_id].join(' ').toLowerCase().includes(query);
        });
        var locked = matches.filter(taken).length;
        $('#ref-free').text('Tersedia (' + (matches.length - locked) + ')').toggleClass('active', !used).attr('aria-pressed', String(!used));
        $('#ref-used').text('Terpakai (' + locked + ')').toggleClass('active', used).attr('aria-pressed', String(used));
        var visible = matches.filter(function (v) { return taken(v) === used; });
        if (!visible.includes(selected)) selectVariant(null);
        var html = visible.map(function (v) {
            return '<label class="list-group-item ref-choice d-flex align-items-center gap-3">' +
                '<input type="radio" class="form-check-input flex-shrink-0" name="ipm-target" value="' + Number(v.id) + '"' +
                (used ? ' disabled' : '') + (selected === v ? ' checked' : '') + '><span>' + describe(v) + '</span></label>';
        }).join('');
        if (!html) {
            html = '<p class="py-3">' + (query ? 'Tidak ada hasil yang sesuai.' : 'Tidak ada varian di daftar ini.') + '</p>';
            if (!used && locked) html += '<button type="button" class="btn btn-link ref-show-used">Lihat yang terpakai (' + locked + ')</button>';
        } else if (used) {
            html = '<p>Lepaskan relasi lama di tabel utama terlebih dahulu.</p>' + html;
        }
        $('#ref-options').html(html);
        picker.find('.modal-body').scrollTop(0);
    }

    function review(on) {
        reviewing = on;
        $('#ref-picker-title').text(on ? 'Hubungkan produk?' : 'Pilih varian IPM');
        $('#ref-controls, #ref-options, #ref-summary').toggleClass('d-none', on);
        $('#ref-review').toggleClass('d-none', !on);
        $('#ref-back').text(on ? 'Kembali' : 'Batal');
        $('#ref-next').text(on ? 'Ya, hubungkan' : 'Tinjau hubungan');
        if (on) {
            scroll = picker.find('.modal-body').scrollTop();
            $('#ref-target').html('Varian IPM<br>' + describe(selected));
            var warnings = [];
            if (!skuMatch(source, selected)) warnings.push('SKU berbeda atau kosong.');
            if (!source.active || inactive(selected)) warnings.push('Ada produk atau varian nonaktif.');
            $('#ref-warning').text(warnings.join(' ')).toggleClass('d-none', !warnings.length);
            $('#ref-back').trigger('focus');
        }
    }

    root.on('click', '.ref-link', function () {
        if (busy || !catalog) return;
        var row = catalog.rows[Number($(this).data('row'))];
        if (!row || linked(row) || !row.present) return;
        opener = this;
        source = row;
        used = false;
        names = new Map(catalog.rows.map(function (r) { return [String(r.id), r.name]; }));
        candidates = catalog.variants.slice().sort(function (a, b) {
            return Number(skuMatch(row, b)) - Number(skuMatch(row, a)) ||
                Number(inactive(a)) - Number(inactive(b)) || variantLabel(a).localeCompare(variantLabel(b));
        });
        $('#ref-source').text('PMO · ' + row.name + ' (#' + row.id + ')');
        $('#ref-source-meta').text('SKU: ' + (row.skus.join(', ') || '—') + (row.active ? ' · Aktif' : ' · PMO nonaktif'));
        $('#ref-query').val('');
        selectVariant(null);
        review(false);
        results();
        dialog.show();
    });

    picker.on('shown.bs.modal', function () { $('#ref-query').trigger('focus'); });
    picker.on('hidden.bs.modal', function () {
        source = selected = null;
        if (opener) opener.focus({ preventScroll: true });
    });
    $('#ref-query').on('input', results);
    picker.on('click', '#ref-used, #ref-free, .ref-show-used', function () {
        used = this.id !== 'ref-free';
        results();
    });
    $('#ref-options').on('change', 'input:checked', function () {
        var id = this.value;
        selectVariant(candidates.find(function (v) { return String(v.id) === id && !taken(v); }));
    });
    $('#ref-back').on('click', function () {
        if (!reviewing) return dialog.hide();
        review(false);
        picker.find('.modal-body').scrollTop(scroll);
        $('#ref-options input:checked').trigger('focus');
    });
    $('#ref-next').on('click', function () {
        if (busy || !source || !source.present || linked(source) || used || !selected || taken(selected)) return;
        if (!reviewing) return review(true);
        var row = source, id = selected.id;
        $(this).prop('disabled', true);
        picker.one('hidden.bs.modal', function () { change('link', row, id); });
        dialog.hide();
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
