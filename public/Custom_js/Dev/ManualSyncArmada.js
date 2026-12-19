(function () {
    var catalog = null;
    var createIds = {};

    function mappings() {
        var rows = [];
        $('#dms-body tr[data-customer]').each(function () {
            var from = parseInt($(this).data('customer'), 10);
            var val = String($(this).find('select').val() || '');
            if (!val) return;
            if (val === 'unlink') {
                rows.push({ from_customer_id: from, unlink: true });
            } else if (val.indexOf('pmo:') === 0) {
                rows.push({ from_customer_id: from, pmo_armada_id: val.slice(4) });
            }
        });
        return rows;
    }

    function creates() {
        return Object.keys(createIds).filter(function (id) { return createIds[id]; });
    }

    function haystack() {
        return Array.prototype.slice.call(arguments).join(' ').toLowerCase();
    }

    function pmoLabel(row) {
        return [row.code, row.pic_name, row.nomer_pol].filter(Boolean).join(' · ') || row.id;
    }

    function renderSnapshot(s) {
        if (!s) return;
        var items = [
            ['Armada aktif', s.customers_active],
            ['Aktif tanpa ref PMO', s.customers_active_no_ref],
            ['Sudah terhubung PMO', s.customers_linked],
            ['Total SO', s.so_total],
        ];
        var html = items.map(function (it) {
            return '<div class="col-md"><div class="card"><div class="card-body py-3"><div class="dms-note">' +
                it[0] + '</div><div class="fs-5 fw-semibold">' + it[1] + '</div></div></div></div>';
        }).join('');
        $('#dms-snapshot').html(html);
    }

    function optionHtml(row) {
        var html = '<option value="">Tidak diubah</option>';
        html += '<optgroup label="Hubungkan ke armada PMO">';
        (catalog.pmo_armadas || []).forEach(function (u) {
            html += '<option value="pmo:' + u.id + '">PMO · ' + pmoLabel(u) + '</option>';
        });
        html += '</optgroup>';
        if (row.ref_armada_id) {
            html += '<optgroup label="Lepas hubungan"><option value="unlink">Lepas ref PMO sekarang</option></optgroup>';
        }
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
        (catalog.pmo_armadas || []).forEach(function (u) {
            var ipm = (u.ipm_customers || []).map(function (x) {
                return (x.customer_pic || '-') + ' / ' + (x.customer_notes || '-') + ' #' + x.customer_id;
            }).join(', ') || '-';
            if (q && haystack(u.code, u.pic_name, u.nomer_pol, u.id, ipm).indexOf(q) === -1) return;
            var missing = !(u.ipm_customers || []).length;
            var createCell = missing
                ? '<input type="checkbox" class="form-check-input dms-create" data-pmo="' + u.id + '"' + (createIds[u.id] ? ' checked' : '') + '>'
                : '-';
            html += '<tr>' +
                '<td>' + (u.code || '-') + '</td>' +
                '<td>' + (u.pic_name || '-') + '</td>' +
                '<td>' + (u.nomer_pol || '-') + '</td>' +
                '<td>' + u.id + '</td>' +
                '<td>' + ipm + '</td>' +
                '<td>' + createCell + '</td>' +
                '</tr>';
        });
        $('#dms-pmo-body').html(html || '<tr><td colspan="6" class="text-center text-muted">Tidak ada armada PMO.</td></tr>');
    }

    function renderTable() {
        $('#dms-body select').each(function () {
            if ($(this).hasClass('select2-hidden-accessible')) $(this).select2('destroy');
        });
        var html = '';
        (catalog.ipm_customers || []).forEach(function (row) {
            var off = row.status !== 1 ? ' <span class="badge dms-badge-off">nonaktif</span>' : '';
            var pmoNow = row.pmo_label
                ? row.pmo_label + ' <span class="text-muted">' + row.ref_armada_id + '</span>'
                : (row.ref_armada_id || '-');
            html += '<tr data-customer="' + row.customer_id + '" data-search="' +
                haystack(row.customer_pic, row.customer_notes, row.customer_code, row.customer_id, row.ref_armada_id, row.pmo_label) + '">' +
                '<td>' + (row.customer_pic || row.customer_code || '-') + ' <span class="text-muted">#' + row.customer_id + ' · ' + row.customer_code + '</span>' + off + '</td>' +
                '<td>' + (row.customer_notes || '-') + '</td>' +
                '<td>' + pmoNow + '</td>' +
                '<td>' + row.usage + '</td>' +
                '<td><select class="form-select form-select-sm">' + optionHtml(row) + '</select></td>' +
                '</tr>';
        });
        $('#dms-body').html(html || '<tr><td colspan="5" class="text-center text-muted">Tidak ada armada.</td></tr>');
        initSelects();
        filterIpm();
    }

    function filterIpm() {
        var q = String($('#dms-search-ipm').val() || '').toLowerCase();
        $('#dms-body tr[data-customer]').each(function () {
            var hit = !q || String($(this).data('search') || '').indexOf(q) !== -1;
            $(this).toggle(hit);
        });
    }

    function loadCatalog() {
        createIds = {};
        $('#dms-pmo-body').html('<tr><td colspan="6" class="text-center py-4"><span class="spinner-border spinner-border-sm me-2"></span>Mengambil armada PMO...</td></tr>');
        $('#dms-body').html('<tr><td colspan="5" class="text-center py-4"><span class="spinner-border spinner-border-sm me-2"></span>Memuat armada...</td></tr>');
        $.getJSON('/dev/manual-sync/armada/data').done(function (res) {
            catalog = res;
            renderSnapshot(res.snapshot);
            if (res.pmo_error) {
                $('#dms-pmo-error').removeClass('d-none').text('PMO: ' + res.pmo_error + ' — mapping lokal tetap bisa dilihat.');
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
        $(document).on('change', '.dms-create', function () {
            createIds[String($(this).data('pmo'))] = $(this).is(':checked');
        });
        $('#dms-check-missing').on('click', function () {
            (catalog.pmo_armadas || []).forEach(function (u) {
                if (!(u.ipm_customers || []).length) createIds[u.id] = true;
            });
            renderPmoTable();
        });
        $('#dms-search-ipm').on('input', filterIpm);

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
                url: '/dev/manual-sync/armada/preview',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': token },
                contentType: 'application/json',
                data: JSON.stringify({ mappings: mappings(), creates: creates() }),
            }).done(showPreview).fail(function (xhr) {
                notifikasi('error', 'Preview gagal', (xhr.responseJSON && xhr.responseJSON.message) || 'Gagal preview.');
            }).always(function () {
                ResetLoadingButton($btn, 'Preview');
            });
        });

        $('#dms-apply').on('click', function () {
            var rows = mappings();
            if (!rows.length && !creates().length) {
                notifikasi('warning', 'Mapping kosong', 'Pilih mapping atau centang armada PMO yang belum ada.');
                return;
            }
            showModalKonfirmasi(
                'Simpan sekarang? Mapping existing hanya menulis ref PMO. Armada baru di-insert dari data PMO.',
                'dms-apply-ok',
                false,
                'Simpan'
            );
        });

        $(document).on('click', '#dms-apply-ok', function () {
            var $btn = $(this);
            LoadingButton($btn);
            $.ajax({
                url: '/dev/manual-sync/armada/apply',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': token },
                contentType: 'application/json',
                data: JSON.stringify({ mappings: mappings(), creates: creates() }),
            }).done(function (res) {
                $('#modalKonfirmasi').modal('hide');
                if (res.status === 1) {
                    notifikasi('success', 'Tersimpan', 'Mapping armada sudah disimpan. Halaman tetap terbuka.');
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
