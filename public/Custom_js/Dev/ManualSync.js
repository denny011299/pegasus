(function () {
    var catalog = null;
    var openPmoId = null;
    var createIds = {};

    function mappings() {
        var rows = [];
        $('#dms-body tr[data-unit]').each(function () {
            var from = parseInt($(this).data('unit'), 10);
            var val = String($(this).find('select').val() || '');
            if (!val) return;
            if (val.indexOf('pmo:') === 0) {
                rows.push({ from_unit_id: from, pmo_unit_id: val.slice(4) });
            } else if (val.indexOf('ipm:') === 0) {
                rows.push({ from_unit_id: from, to_unit_id: parseInt(val.slice(4), 10) });
            }
        });
        return rows;
    }

    function creates() {
        return Object.keys(createIds).filter(function (id) { return createIds[id]; });
    }

    function deactivate() {
        return $('#dms-deactivate').is(':checked');
    }

    function haystack() {
        return Array.prototype.slice.call(arguments).join(' ').toLowerCase();
    }

    function renderSnapshot(s) {
        if (!s) return;
        var items = [
            ['Satuan aktif', s.units_active],
            ['Aktif tanpa ref PMO', s.units_active_no_ref],
            ['Produk di satuan nonaktif', s.products_on_inactive_unit],
            ['Produk terhubung PMO', s.products_pmo_linked],
            ['Opname produk open', s.open_product_opname],
        ];
        var html = items.map(function (it) {
            return '<div class="col-md"><div class="card"><div class="card-body py-3"><div class="dms-note">' +
                it[0] + '</div><div class="fs-5 fw-semibold">' + it[1] + '</div></div></div></div>';
        }).join('');
        $('#dms-snapshot').html(html);
    }

    function optionHtml(row) {
        var html = '<option value="">Tidak diubah</option>';
        html += '<optgroup label="Hubungkan ke satuan PMO">';
        (catalog.pmo_units || []).forEach(function (u) {
            html += '<option value="pmo:' + u.id + '">PMO · ' + u.name + ' · default ' + (u.default_active || 0) + '</option>';
        });
        html += '</optgroup><optgroup label="Gabung ke satuan IPM lain">';
        (catalog.ipm_units || []).forEach(function (u) {
            if (u.unit_id === row.unit_id) return;
            html += '<option value="ipm:' + u.unit_id + '">IPM · ' + u.unit_name + ' (#' + u.unit_id + ')</option>';
        });
        html += '</optgroup>';
        return html;
    }

    function initSelects() {
        $('#dms-body select').each(function () {
            var $sel = $(this);
            if ($sel.hasClass('select2-hidden-accessible')) $sel.select2('destroy');
            $sel.select2({
                width: '100%',
                dropdownParent: $(document.body),
                placeholder: 'Tidak diubah',
            });
        });
    }

    function renderPmoTable() {
        var q = String($('#dms-search-pmo').val() || '').toLowerCase();
        var html = '';
        (catalog.pmo_units || []).forEach(function (u) {
            var ipm = (u.ipm_units || []).map(function (x) {
                return x.unit_name + ' #' + x.unit_id;
            }).join(', ') || '-';
            var productHit = (u.products || []).some(function (p) {
                return haystack(p.product_name, p.sku, p.ref_product_id).indexOf(q) !== -1;
            });
            if (q && haystack(u.name, u.id, ipm).indexOf(q) === -1 && !productHit) return;
            var missing = !(u.ipm_units || []).length;
            var createCell = missing
                ? '<input type="checkbox" class="form-check-input dms-create" data-pmo="' + u.id + '"' + (createIds[u.id] ? ' checked' : '') + '>'
                : '-';
            html += '<tr class="dms-pmo-row' + (openPmoId === u.id ? ' is-open' : '') + '" data-pmo="' + u.id + '">' +
                '<td>' + u.name + '</td>' +
                '<td>' + u.id + '</td>' +
                '<td>' + (u.default_active || 0) + (u.default_all !== u.default_active ? ' <span class="text-muted">/ ' + u.default_all + ' total</span>' : '') + '</td>' +
                '<td>' + ipm + '</td>' +
                '<td>' + createCell + '</td>' +
                '<td class="text-end"><button type="button" class="btn btn-sm btn-outline-primary dms-pmo-open">Lihat produk</button></td>' +
                '</tr>';
        });
        $('#dms-pmo-body').html(html || '<tr><td colspan="6" class="text-center text-muted">Tidak ada satuan PMO.</td></tr>');
        if (openPmoId) renderPmoProducts(openPmoId);
    }

    function renderPmoProducts(pmoId) {
        var unit = (catalog.pmo_units || []).filter(function (u) { return u.id === pmoId; })[0];
        if (!unit) {
            $('#dms-pmo-detail').addClass('d-none');
            return;
        }
        var q = String($('#dms-search-product').val() || $('#dms-search-pmo').val() || '').toLowerCase();
        var html = '';
        (unit.products || []).forEach(function (p) {
            if (q && haystack(p.product_name, p.sku, p.ref_product_id).indexOf(q) === -1) return;
            html += '<tr>' +
                '<td>' + (p.product_name || '-') + '</td>' +
                '<td>' + (p.sku || '-') + '</td>' +
                '<td>' + (p.ref_product_id || '-') + '</td>' +
                '<td>' + (p.is_active ? 'aktif' : 'nonaktif') + '</td>' +
                '</tr>';
        });
        $('#dms-pmo-detail-title').text(unit.name + ' dipakai sebagai default di ' + (unit.products || []).length + ' produk PMO');
        $('#dms-pmo-products').html(html || '<tr><td colspan="4" class="text-center text-muted">Tidak ada produk.</td></tr>');
        $('#dms-pmo-detail').removeClass('d-none');
    }

    function renderTable() {
        $('#dms-body select').each(function () {
            if ($(this).hasClass('select2-hidden-accessible')) $(this).select2('destroy');
        });
        var html = '';
        (catalog.ipm_units || []).forEach(function (row) {
            var off = row.status !== 1 ? ' <span class="badge dms-badge-off">nonaktif</span>' : '';
            var pmoNow = row.pmo_unit_name
                ? row.pmo_unit_name + ' <span class="text-muted">' + row.ref_unit_id + '</span>'
                : (row.ref_unit_id || '-');
            html += '<tr data-unit="' + row.unit_id + '" data-search="' + haystack(row.unit_name, row.unit_id, row.ref_unit_id, row.pmo_unit_name) + '">' +
                '<td>' + row.unit_name + ' <span class="text-muted">#' + row.unit_id + '</span>' + off + '</td>' +
                '<td>' + pmoNow + '</td>' +
                '<td>' + row.usage + '</td>' +
                '<td><select class="form-select form-select-sm">' + optionHtml(row) + '</select></td>' +
                '</tr>';
        });
        $('#dms-body').html(html || '<tr><td colspan="4" class="text-center text-muted">Tidak ada satuan.</td></tr>');
        initSelects();
        filterIpm();
    }

    function filterIpm() {
        var q = String($('#dms-search-ipm').val() || '').toLowerCase();
        $('#dms-body tr[data-unit]').each(function () {
            var hit = !q || String($(this).data('search') || '').indexOf(q) !== -1;
            $(this).toggle(hit);
        });
    }

    function loadCatalog() {
        createIds = {};
        $('#dms-pmo-body').html('<tr><td colspan="6" class="text-center py-4"><span class="spinner-border spinner-border-sm me-2"></span>Mengambil satuan & produk PMO...</td></tr>');
        $('#dms-body').html('<tr><td colspan="4" class="text-center py-4"><span class="spinner-border spinner-border-sm me-2"></span>Memuat satuan...</td></tr>');
        $.getJSON('/dev/manual-sync/data').done(function (res) {
            catalog = res;
            renderSnapshot(res.snapshot);
            if (res.pmo_note) $('#dms-pmo-note').text(res.pmo_note);
            if (res.pmo_error) {
                $('#dms-pmo-error').removeClass('d-none').text('PMO: ' + res.pmo_error + ' — mapping ke satuan IPM lokal tetap bisa.');
            } else {
                $('#dms-pmo-error').addClass('d-none');
            }
            renderPmoTable();
            renderTable();
        }).fail(function (xhr) {
            notifikasi('error', 'Gagal', (xhr.responseJSON && xhr.responseJSON.message) || 'Tidak bisa memuat data.');
        });
    }

    function showPreview(res) {
        if (!res.ok) {
            notifikasi('error', 'Preview gagal', res.message || 'Mapping tidak valid.');
            return;
        }
        $('#dms-preview-box').removeClass('d-none').text(JSON.stringify(res.jobs, null, 2));
        if (!res.jobs.length) {
            notifikasi('info', 'Preview', 'Tidak ada perubahan.');
        }
    }

    $(document).ready(function () {
        $('#dms-unlock').on('click', function () {
            var $btn = $(this);
            LoadingButton($btn);
            $.ajax({
                url: '/dev/manual-sync/unlock',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': token },
                data: { password: $('#dms-password').val() },
            }).done(function (res) {
                if (res.status === 1) {
                    location.reload();
                    return;
                }
                ResetLoadingButton($btn, 'Buka');
                notifikasi('error', 'Terkunci', res.message || 'Password salah.');
            }).fail(function () {
                ResetLoadingButton($btn, 'Buka');
                notifikasi('error', 'Terkunci', 'Tidak bisa membuka halaman.');
            });
        });

        $('#dms-password').on('keydown', function (e) {
            if (e.key === 'Enter') $('#dms-unlock').click();
        });

        if (!$('#dms-body').length) return;

        loadCatalog();

        $('#dms-search-pmo').on('input', renderPmoTable);
        $(document).on('change', '.dms-create', function (e) {
            e.stopPropagation();
            createIds[String($(this).data('pmo'))] = $(this).is(':checked');
        });
        $(document).on('click', '.dms-create', function (e) {
            e.stopPropagation();
        });
        $('#dms-check-missing').on('click', function () {
            (catalog.pmo_units || []).forEach(function (u) {
                if (!(u.ipm_units || []).length) createIds[u.id] = true;
            });
            renderPmoTable();
        });
        $('#dms-search-product').on('input', function () {
            if (openPmoId) renderPmoProducts(openPmoId);
        });
        $('#dms-search-ipm').on('input', filterIpm);

        $(document).on('click', '.dms-pmo-row', function () {
            openPmoId = String($(this).data('pmo'));
            $('#dms-search-product').val('');
            renderPmoTable();
        });

        $('#dms-lock').on('click', function () {
            $.ajax({
                url: '/dev/manual-sync/lock',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': token },
            }).done(function () { location.reload(); });
        });

        $('#dms-preview').on('click', function () {
            var $btn = $(this);
            LoadingButton($btn);
            $.ajax({
                url: '/dev/manual-sync/preview',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': token },
                contentType: 'application/json',
                data: JSON.stringify({ mappings: mappings(), creates: creates(), deactivate: deactivate() }),
            }).done(showPreview).fail(function (xhr) {
                notifikasi('error', 'Preview gagal', (xhr.responseJSON && xhr.responseJSON.message) || 'Gagal preview.');
            }).always(function () {
                ResetLoadingButton($btn, 'Preview');
            });
        });

        $('#dms-apply').on('click', function () {
            var rows = mappings();
            if (!rows.length && !creates().length) {
                notifikasi('warning', 'Mapping kosong', 'Pilih mapping atau centang satuan PMO yang belum ada.');
                return;
            }
            showModalKonfirmasi(
                'Simpan sekarang? Mapping mengubah identitas satuan. Satuan baru dari PMO hanya di-insert, stok tidak diubah.',
                'dms-apply-ok',
                false,
                'Simpan'
            );
        });

        $(document).on('click', '#dms-apply-ok', function () {
            var $btn = $(this);
            LoadingButton($btn);
            $.ajax({
                url: '/dev/manual-sync/apply',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': token },
                contentType: 'application/json',
                data: JSON.stringify({ mappings: mappings(), creates: creates(), deactivate: deactivate() }),
            }).done(function (res) {
                $('#modalKonfirmasi').modal('hide');
                if (res.status === 1) {
                    notifikasi('success', 'Tersimpan', 'Mapping satuan sudah disimpan. Halaman tetap terbuka.');
                    showPreview(res);
                    loadCatalog();
                    return;
                }
                notifikasi('error', 'Gagal', res.message || 'Apply gagal.');
            }).fail(function (xhr) {
                notifikasi('error', 'Gagal', (xhr.responseJSON && xhr.responseJSON.message) || 'Apply gagal.');
            }).always(function () {
                ResetLoadingButton($btn, '<i class="fe fe-check-circle me-1"></i>Simpan');
            });
        });
    });
})();
