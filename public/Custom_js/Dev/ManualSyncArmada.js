(function () {
    var catalog = null;
    var createIds = {};
    var pmoFilter = 'all';
    var ipmFilter = 'all';
    var syncUrl = window.MANUAL_SYNC || {};

    function esc(v) {
        return $('<div>').text(v == null ? '' : String(v)).html();
    }

    function updatePendingBar() {
        var m = mappings();
        var c = creates();
        var total = m.length + c.length;
        $('#dms-pending-dot').toggleClass('has-changes', total > 0);
        $('#dms-reset-changes').toggleClass('d-none', total === 0);
        if (!total) {
            $('#dms-pending-text').text('Belum ada perubahan dipilih');
            return;
        }
        var parts = [];
        if (c.length) parts.push(c.length + ' buat baru di IPM');
        if (m.length) parts.push(m.length + ' mapping IPM');
        $('#dms-pending-text').text(parts.join(' · ') + ' siap disimpan');
    }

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
            { lbl: 'Armada Aktif', val: s.customers_active, cls: 'dms-kpi--blue', ic: 'fe-truck' },
            { lbl: 'Belum Terhubung PMO', val: s.customers_active_no_ref, cls: 'dms-kpi--amber', ic: 'fe-alert-circle' },
            { lbl: 'Sudah Terhubung PMO', val: s.customers_linked, cls: 'dms-kpi--green', ic: 'fe-link' },
            { lbl: 'Total SO', val: Number(s.so_total || 0).toLocaleString('id-ID'), cls: 'dms-kpi--indigo', ic: 'fe-shopping-bag' },
        ];
        var isGrid = !$('#dms-snapshot').hasClass('row');
        var html = items.map(function (it) {
            if (isGrid) {
                return '<div class="dms-kpi ' + it.cls + '">' +
                    '<div class="dms-kpi-top"><span class="dms-kpi-lbl">' + it.lbl + '</span><span class="dms-kpi-ic"><i class="fe ' + it.ic + '"></i></span></div>' +
                    '<div class="dms-kpi-val">' + it.val + '</div></div>';
            }
            return '<div class="col-md"><div class="card"><div class="card-body py-3"><div class="dms-note">' +
                it.lbl + '</div><div class="fs-5 fw-semibold">' + it.val + '</div></div></div></div>';
        }).join('');
        $('#dms-snapshot').html(html);
    }

    function holderSelectValue(customerId) {
        var $sel = $('#dms-body tr[data-customer="' + customerId + '"] select');
        return $sel.length ? String($sel.val() || '') : '';
    }

    function pmoTakenMessage(pmoId, exceptCustomerId) {
        var holders = [];
        (catalog.pmo_armadas || []).forEach(function (u) {
            if (String(u.id) !== String(pmoId)) return;
            holders = u.ipm_customers || [];
        });
        for (var i = 0; i < holders.length; i++) {
            var holder = holders[i];
            if (exceptCustomerId && Number(holder.customer_id) === Number(exceptCustomerId)) continue;
            if (holderSelectValue(holder.customer_id) === 'unlink') continue;
            return 'Armada PMO ini sudah terhubung ke ' + (holder.customer_pic || 'armada') + ' #' + holder.customer_id + '. Lepas dulu hubungan itu.';
        }
        var pickedElsewhere = false;
        $('#dms-body tr[data-customer]').each(function () {
            var id = Number($(this).data('customer'));
            if (exceptCustomerId && id === Number(exceptCustomerId)) return;
            if (String($(this).find('select').val() || '') === 'pmo:' + pmoId) pickedElsewhere = true;
        });
        if (pickedElsewhere) {
            return 'Armada PMO ini sudah dipilih di baris armada IPM lain.';
        }
        if (exceptCustomerId && createIds[String(pmoId)]) {
            return 'Armada PMO ini sudah dicentang untuk dibuat baru di IPM.';
        }
        return '';
    }

    function optionHtml(row) {
        var html = '<option value="">Tidak diubah</option>';
        html += '<optgroup label="Hubungkan ke armada PMO">';
        (catalog.pmo_armadas || []).forEach(function (u) {
            html += '<option value="pmo:' + u.id + '">PMO · ' + pmoLabel(u) + '</option>';
        });
        html += '</optgroup>';
        if (row.ref_armada_id) {
            html += '<optgroup label="Lepas hubungan"><option value="unlink">Lepas hubungan</option></optgroup>';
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
        var rows = catalog.pmo_armadas || [];
        var missingCount = 0;
        var linkedCount = 0;
        rows.forEach(function (u) {
            if ((u.ipm_customers || []).length) linkedCount++;
            else missingCount++;
        });
        $('[data-pmo-count="all"]').text(rows.length);
        $('[data-pmo-count="missing"]').text(missingCount);
        $('[data-pmo-count="linked"]').text(linkedCount);

        var html = '';
        rows.forEach(function (u) {
            var linkedList = u.ipm_customers || [];
            var missing = !linkedList.length;
            if (pmoFilter === 'missing' && !missing) return;
            if (pmoFilter === 'linked' && missing) return;
            var ipmText = linkedList.map(function (x) {
                return (x.customer_pic || '-') + ' / ' + (x.customer_notes || '-') + ' #' + x.customer_id;
            }).join(', ');
            if (q && haystack(u.code, u.pic_name, u.nomer_pol, u.id, ipmText).indexOf(q) === -1) return;

            var statusHtml = missing
                ? '<span class="text-muted">—</span>'
                : '<span class="fw-medium text-dark">' + esc(ipmText) + '</span>';
            var checked = !!createIds[u.id];
            var createCell = missing
                ? '<label class="dms-create-label"><input type="checkbox" class="form-check-input dms-create" data-pmo="' + esc(u.id) + '"' + (checked ? ' checked' : '') + '><span>Buat baru</span></label>'
                : '<span class="text-muted small">Sudah ada</span>';
            html += '<tr class="' + (checked ? 'is-changed' : '') + '">' +
                '<td><span class="dms-code-chip">' + esc(u.code || '-') + '</span></td>' +
                '<td class="fw-semibold text-dark">' + esc(u.pic_name || '-') + '</td>' +
                '<td><span class="dms-nopol">' + esc(u.nomer_pol || '-') + '</span></td>' +
                '<td><span class="dms-id-muted">' + esc(u.id) + '</span></td>' +
                '<td>' + statusHtml + '</td>' +
                '<td class="text-center">' + createCell + '</td>' +
                '</tr>';
        });
        $('#dms-pmo-body').html(html || '<tr><td colspan="6" class="text-center text-muted py-4">Tidak ada armada PMO yang sesuai filter.</td></tr>');
        updatePendingBar();
    }

    function renderTable() {
        $('#dms-body select').each(function () {
            if ($(this).hasClass('select2-hidden-accessible')) $(this).select2('destroy');
        });
        var rows = catalog.ipm_customers || [];
        var linkedCount = 0;
        var unlinkedCount = 0;
        rows.forEach(function (r) {
            if (r.ref_armada_id) linkedCount++;
            else unlinkedCount++;
        });
        $('[data-ipm-count="all"]').text(rows.length);
        $('[data-ipm-count="unlinked"]').text(unlinkedCount);
        $('[data-ipm-count="linked"]').text(linkedCount);

        var html = '';
        rows.forEach(function (row) {
            var off = row.status !== 1 ? '<span class="dms-badge-off">nonaktif</span>' : '';
            var isLinked = !!row.ref_armada_id;
            var pmoNow = isLinked
                ? '<div class="fw-medium text-dark">' + esc(row.pmo_label || row.ref_armada_id) + '</div>' +
                  (row.pmo_label ? '<div class="dms-id-muted">' + esc(row.ref_armada_id) + '</div>' : '')
                : '<span class="text-muted">—</span>';
            html += '<tr data-customer="' + row.customer_id + '" data-linked="' + (isLinked ? '1' : '0') + '" data-search="' +
                esc(haystack(row.customer_pic, row.customer_notes, row.customer_code, row.customer_id, row.ref_armada_id, row.pmo_label)) + '">' +
                '<td><div class="dms-armada-name">' + esc(row.customer_pic || row.customer_code || '-') + off + '</div><div class="dms-note">#' + row.customer_id + ' · ' + esc(row.customer_code || '-') + '</div></td>' +
                '<td><span class="dms-nopol">' + esc(row.customer_notes || '-') + '</span></td>' +
                '<td>' + pmoNow + '</td>' +
                '<td class="text-center"><span class="dms-so-pill">' + Number(row.usage || 0).toLocaleString('id-ID') + '</span></td>' +
                '<td><div class="dms-map-select"><select class="form-select form-select-sm">' + optionHtml(row) + '</select></div></td>' +
                '<td class="text-center">' +
                (isLinked ? '<button type="button" class="dms-btn-unlink dms-unlink" title="Lepas hubungan PMO"><i class="fe fe-x-circle"></i><span>Lepas</span></button>' : '<span class="text-muted">—</span>') +
                '</td>' +
                '</tr>';
        });
        $('#dms-body').html(html || '<tr><td colspan="6" class="text-center text-muted py-4">Tidak ada armada IPM.</td></tr>');
        initSelects();
        filterIpm();
        updatePendingBar();
    }

    function filterIpm() {
        var q = String($('#dms-search-ipm').val() || '').toLowerCase();
        $('#dms-body tr[data-customer]').each(function () {
            var linked = String($(this).data('linked')) === '1';
            var matchFilter = ipmFilter === 'all' || (ipmFilter === 'linked' && linked) || (ipmFilter === 'unlinked' && !linked);
            var hit = matchFilter && (!q || String($(this).data('search') || '').indexOf(q) !== -1);
            $(this).toggle(hit);
        });
    }

    function loadCatalog() {
        createIds = {};
        $('#dms-pmo-body').html('<tr><td colspan="6" class="text-center py-4"><span class="spinner-border spinner-border-sm me-2"></span>Mengambil armada PMO...</td></tr>');
        $('#dms-body').html('<tr><td colspan="6" class="text-center py-4"><span class="spinner-border spinner-border-sm me-2"></span>Memuat armada...</td></tr>');
        $.getJSON(syncUrl.data || '/dev/manual-sync/armada/data').done(function (res) {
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
            return;
        }
        notifikasi('success', 'Preview', res.jobs.length + ' perubahan siap. Belum disimpan.');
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
        $(document).on('click', '#dms-pmo-filters [data-pmo-filter]', function () {
            pmoFilter = $(this).data('pmo-filter') || 'all';
            $('#dms-pmo-filters .dms-pill-btn').removeClass('is-active');
            $(this).addClass('is-active');
            renderPmoTable();
        });
        $(document).on('click', '#dms-ipm-filters [data-ipm-filter]', function () {
            ipmFilter = $(this).data('ipm-filter') || 'all';
            $('#dms-ipm-filters .dms-pill-btn').removeClass('is-active');
            $(this).addClass('is-active');
            filterIpm();
        });
        $(document).on('change', '.dms-create', function () {
            var pmoId = String($(this).data('pmo'));
            var checked = $(this).is(':checked');
            if (checked) {
                var message = pmoTakenMessage(pmoId, 0);
                if (message) {
                    $(this).prop('checked', false);
                    createIds[pmoId] = false;
                    notifikasi('error', 'Sudah terdaftar', message);
                    return;
                }
            }
            createIds[pmoId] = checked;
            $(this).closest('tr').toggleClass('is-changed', checked);
            updatePendingBar();
        });
        $('#dms-check-missing').on('click', function () {
            if (!catalog) {
                notifikasi('warning', 'Belum siap', 'Data armada masih dimuat. Tunggu sebentar.');
                return;
            }
            var missing = 0;
            var added = 0;
            (catalog.pmo_armadas || []).forEach(function (u) {
                if ((u.ipm_customers || []).length) return;
                missing++;
                if (!createIds[u.id]) added++;
                createIds[u.id] = true;
            });
            renderPmoTable();
            if (!missing) {
                notifikasi('info', 'Tidak ada yang dicentang', 'Semua armada PMO sudah terhubung ke IPM.');
                return;
            }
            if (!added) {
                notifikasi('info', 'Sudah dicentang', missing + ' armada yang belum ada di IPM sudah dicentang.');
                return;
            }
            notifikasi('success', 'Dicentang', added + ' armada PMO dicentang untuk dibuat baru di IPM.');
        });
        $('#dms-reset-changes').on('click', function () {
            createIds = {};
            $('#dms-body select').val('').trigger('change');
            $('#dms-preview-box').addClass('d-none').empty();
            renderPmoTable();
            updatePendingBar();
            notifikasi('info', 'Dibatalkan', 'Pilihan yang belum disimpan sudah dikosongkan.');
        });
        $('#dms-search-ipm').on('input', filterIpm);

        var checkingPick = false;
        $(document).on('change', '#dms-body select', function () {
            if (checkingPick) return;
            var val = String($(this).val() || '');
            var $tr = $(this).closest('tr');
            if (val.indexOf('pmo:') === 0) {
                var customerId = Number($tr.data('customer'));
                var message = pmoTakenMessage(val.slice(4), customerId);
                if (message) {
                    checkingPick = true;
                    $(this).val('').trigger('change');
                    checkingPick = false;
                    $tr.removeClass('is-changed is-unlinked');
                    updatePendingBar();
                    notifikasi('error', 'Sudah terdaftar', message);
                    return;
                }
            }
            $tr.toggleClass('is-changed', val.indexOf('pmo:') === 0);
            $tr.toggleClass('is-unlinked', val === 'unlink');
            var isUnlink = val === 'unlink';
            $tr.find('.dms-unlink')
                .toggleClass('is-active', isUnlink)
                .html(isUnlink ? '<i class="fe fe-rotate-ccw"></i><span>Batal</span>' : '<i class="fe fe-x-circle"></i><span>Lepas</span>');
            updatePendingBar();
        });

        $(document).on('click', '.dms-unlink', function () {
            var $sel = $(this).closest('tr').find('select');
            var linked = String($sel.val() || '') === 'unlink';
            $sel.val(linked ? '' : 'unlink').trigger('change');
            if (linked) {
                notifikasi('info', 'Dibatalkan', 'Lepas hubungan dibatalkan. Tautan tetap seperti semula.');
                return;
            }
            notifikasi('info', 'Lepas hubungan', 'Hubungan baris ini akan dilepas saat Simpan. Setelah itu armada PMO bisa dihubungkan ke baris lain.');
        });

        $('#dms-lock').on('click', function () {
            $.ajax({
                url: '/dev/manual-sync/lock',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': token },
            }).done(function () { location.reload(); });
        });

        $('#dms-preview').on('click', function () {
            if (!mappings().length && !creates().length) {
                notifikasi('warning', 'Belum ada perubahan', 'Pilih mapping atau centang armada PMO yang belum ada.');
                return;
            }
            var $btn = $(this);
            LoadingButton($btn);
            $.ajax({
                url: syncUrl.preview || '/dev/manual-sync/armada/preview',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': token },
                contentType: 'application/json',
                data: JSON.stringify({ mappings: mappings(), creates: creates() }),
            }).done(showPreview).fail(function (xhr) {
                notifikasi('error', 'Preview gagal', (xhr.responseJSON && xhr.responseJSON.message) || 'Gagal preview.');
            }).always(function () {
                ResetLoadingButton($btn, '<i class="fe fe-eye"></i> Preview');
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
                url: syncUrl.apply || '/dev/manual-sync/armada/apply',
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
