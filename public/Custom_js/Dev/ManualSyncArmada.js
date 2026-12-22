(function () {
    var catalog = null;
    var createIds = {};
    var pmoFilter = 'all';
    var syncUrl = window.MANUAL_SYNC || {};

    function esc(v) {
        return $('<div>').text(v == null ? '' : String(v)).html();
    }

    function haystack() {
        return Array.prototype.slice.call(arguments).join(' ').toLowerCase();
    }

    function pmoLabel(row) {
        return [row.code, row.pic_name, row.nomer_pol].filter(Boolean).join(' · ') || row.id;
    }

    function ipmLabel(row) {
        return (row.customer_pic || row.customer_code || '-') + ' · ' + (row.customer_notes || '-') + ' #' + row.customer_id;
    }

    function ipmById(customerId) {
        var hit = null;
        (catalog && catalog.ipm_customers || []).forEach(function (row) {
            if (Number(row.customer_id) === Number(customerId)) hit = row;
        });
        return hit;
    }

    function pmoById(pmoId) {
        var hit = null;
        (catalog && catalog.pmo_armadas || []).forEach(function (row) {
            if (String(row.id) === String(pmoId)) hit = row;
        });
        return hit;
    }

    function holderOf(pmo) {
        var list = (pmo && pmo.ipm_customers) || [];
        return list.length ? list[0] : null;
    }

    function recommendHtml(pmo) {
        var rec = (pmo && pmo.recommend) || {};
        var kind = rec.kind || 'none';
        if (kind === 'linked') return '';
        var names = (rec.customers || []).slice(0, 3).map(function (row) {
            return (row.customer_pic || '-') + ' / ' + (row.customer_notes || '-') + ' #' + row.customer_id;
        }).join(', ');
        if ((rec.customers || []).length > 3) names += ' …';
        var tone = (kind === 'exact' || kind === 'plate') ? 'text-success' : (kind === 'none' ? 'text-muted' : 'text-warning');
        var html = '<div class="dms-note ' + tone + '">' + esc(rec.label || 'Tidak ada rekomendasi') +
            (names ? ': ' + esc(names) : '') + '</div>';
        var canPick = (kind === 'exact' || kind === 'plate' || kind === 'pic' || kind === 'phone') && rec.customers && rec.customers.length === 1;
        if (canPick) {
            html += '<button type="button" class="dms-btn-soft dms-use-rec" data-pmo="' + esc(pmo.id) + '" data-ipm="' + esc(rec.customers[0].customer_id) + '">Pakai rekomendasi</button>';
        }
        return html;
    }

    function rowSelect(pmoId) {
        return $('#dms-body tr[data-pmo="' + pmoId + '"] select');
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
        if (m.length) parts.push(m.length + ' mapping');
        $('#dms-pending-text').text(parts.join(' · ') + ' siap disimpan');
    }

    function mappings() {
        var links = [];
        var linkedCustomers = {};
        var release = {};
        $('#dms-body tr[data-pmo]').each(function () {
            var pmoId = String($(this).data('pmo') || '');
            var val = String($(this).find('select').val() || '');
            var holder = holderOf(pmoById(pmoId));
            if (val === 'unlink' && holder) {
                release[holder.customer_id] = true;
                return;
            }
            if (val.indexOf('ipm:') !== 0) return;
            var customerId = parseInt(val.slice(4), 10);
            if (!customerId) return;
            if (holder && Number(holder.customer_id) !== customerId) {
                release[holder.customer_id] = true;
            }
            linkedCustomers[customerId] = true;
            links.push({ from_customer_id: customerId, pmo_armada_id: pmoId });
        });
        var rows = [];
        Object.keys(release).forEach(function (customerId) {
            if (linkedCustomers[customerId]) return;
            rows.push({ from_customer_id: parseInt(customerId, 10), unlink: true });
        });
        return rows.concat(links);
    }

    function creates() {
        return Object.keys(createIds).filter(function (id) { return createIds[id]; });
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

    function ipmTakenMessage(customerId, pmoId) {
        var pickedElsewhere = false;
        $('#dms-body tr[data-pmo]').each(function () {
            if (String($(this).data('pmo')) === String(pmoId)) return;
            if (String($(this).find('select').val() || '') === 'ipm:' + customerId) pickedElsewhere = true;
        });
        if (pickedElsewhere) return 'Armada IPM ini sudah dipilih di baris PMO lain.';

        var ipm = ipmById(customerId);
        if (!ipm || !ipm.ref_armada_id || String(ipm.ref_armada_id) === String(pmoId)) return '';
        var otherVal = String(rowSelect(ipm.ref_armada_id).val() || '');
        if (otherVal === 'unlink' || otherVal.indexOf('ipm:') === 0) return '';
        return 'Armada IPM ini sudah terhubung ke PMO ' + ipm.ref_armada_id + '. Lepas dulu di baris PMO itu.';
    }

    function optionHtml(linked) {
        var html = '<option value="">Tidak diubah</option>';
        html += '<optgroup label="Hubungkan ke armada IPM">';
        (catalog.ipm_customers || []).forEach(function (row) {
            var off = Number(row.status) !== 1 ? ' (nonaktif)' : '';
            html += '<option value="ipm:' + row.customer_id + '">' + esc(ipmLabel(row) + off) + '</option>';
        });
        html += '</optgroup>';
        if (linked) {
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

    function renderTable() {
        $('#dms-body select').each(function () {
            if ($(this).hasClass('select2-hidden-accessible')) $(this).select2('destroy');
        });
        var rows = (catalog && catalog.pmo_armadas) || [];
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
            var holder = holderOf(u);
            var linked = !!holder;
            var ipmText = holder
                ? (holder.customer_pic || '-') + ' / ' + (holder.customer_notes || '-') + ' #' + holder.customer_id
                : '';
            var checked = !!createIds[u.id];
            var action = linked
                ? '<button type="button" class="dms-btn-unlink dms-unlink" title="Lepas hubungan IPM"><i class="fe fe-x-circle"></i><span>Lepas</span></button>'
                : '<label class="dms-create-label"><input type="checkbox" class="form-check-input dms-create" data-pmo="' + esc(u.id) + '"' + (checked ? ' checked' : '') + '><span>Buat baru</span></label>';
            var rec = u.recommend || {};
            html += '<tr data-pmo="' + esc(u.id) + '" data-linked="' + (linked ? '1' : '0') + '" data-search="' + esc(haystack(u.code, u.pic_name, u.nomer_pol, u.id, ipmText, rec.label)) + '" class="' + (checked ? 'is-changed' : '') + '">' +
                '<td><div class="fw-semibold text-dark">' + esc(u.pic_name || u.code || '-') + '</div><div class="dms-note">' + esc(u.code || '-') + '</div></td>' +
                '<td><span class="dms-nopol">' + esc(u.nomer_pol || '-') + '</span></td>' +
                '<td><span class="dms-id-muted">' + esc(u.id) + '</span></td>' +
                '<td>' + (linked ? '<span class="fw-medium text-dark">' + esc(ipmText) + '</span>' : '<span class="text-muted">—</span>') + recommendHtml(u) + '</td>' +
                '<td><div class="dms-map-select"><select class="form-select form-select-sm">' + optionHtml(linked) + '</select></div></td>' +
                '<td class="text-center">' + action + '</td>' +
                '</tr>';
        });
        $('#dms-body').html(html || '<tr><td colspan="6" class="text-center text-muted py-4">Tidak ada armada PMO.</td></tr>');
        initSelects();
        filterRows();
        updatePendingBar();
    }

    function filterRows() {
        var q = String($('#dms-search-pmo').val() || '').toLowerCase();
        var shown = 0;
        $('#dms-body tr[data-pmo]').each(function () {
            var linked = String($(this).data('linked')) === '1';
            var matchFilter = pmoFilter === 'all' || (pmoFilter === 'linked' && linked) || (pmoFilter === 'missing' && !linked);
            var hit = matchFilter && (!q || String($(this).data('search') || '').indexOf(q) !== -1);
            $(this).toggle(hit);
            if (hit) shown++;
        });
        if (!shown && $('#dms-body tr[data-pmo]').length) {
            if (!$('#dms-body tr.dms-empty-filter').length) {
                $('#dms-body').append('<tr class="dms-empty-filter"><td colspan="6" class="text-center text-muted py-4">Tidak ada armada PMO yang sesuai filter.</td></tr>');
            }
        } else {
            $('#dms-body tr.dms-empty-filter').remove();
        }
    }

    function loadCatalog() {
        createIds = {};
        $('#dms-body').html('<tr><td colspan="6" class="text-center py-4"><span class="spinner-border spinner-border-sm me-2"></span>Mengambil armada PMO...</td></tr>');
        $.getJSON(syncUrl.data || '/dev/manual-sync/armada/data').done(function (res) {
            catalog = res;
            renderSnapshot(res.snapshot);
            if (res.pmo_error) {
                $('#dms-pmo-error').removeClass('d-none').text('PMO: ' + res.pmo_error + ' — mapping lokal tetap bisa dilihat.');
            } else {
                $('#dms-pmo-error').addClass('d-none');
            }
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

        $('#dms-search-pmo').on('input', filterRows);
        $(document).on('click', '#dms-pmo-filters [data-pmo-filter]', function () {
            pmoFilter = $(this).data('pmo-filter') || 'all';
            $('#dms-pmo-filters .dms-pill-btn').removeClass('is-active');
            $(this).addClass('is-active');
            filterRows();
        });
        $(document).on('click', '.dms-use-rec', function () {
            var pmoId = String($(this).attr('data-pmo') || '');
            var customerId = parseInt($(this).attr('data-ipm'), 10);
            var message = ipmTakenMessage(customerId, pmoId);
            if (message) {
                notifikasi('error', 'Sudah terdaftar', message);
                return;
            }
            createIds[pmoId] = false;
            var $tr = $(this).closest('tr');
            $tr.find('.dms-create').prop('checked', false);
            rowSelect(pmoId).val('ipm:' + customerId).trigger('change');
        });
        $(document).on('change', '.dms-create', function () {
            var pmoId = String($(this).data('pmo'));
            var checked = $(this).is(':checked');
            if (checked && String(rowSelect(pmoId).val() || '').indexOf('ipm:') === 0) {
                $(this).prop('checked', false);
                createIds[pmoId] = false;
                notifikasi('error', 'Sudah dipilih', 'Baris ini sudah memilih armada IPM. Kosongkan dulu kalau mau buat baru.');
                return;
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
                if (String(rowSelect(u.id).val() || '').indexOf('ipm:') === 0) return;
                missing++;
                if (!createIds[u.id]) added++;
                createIds[u.id] = true;
            });
            renderTable();
            if (!missing) {
                notifikasi('info', 'Tidak ada yang dicentang', 'Semua armada PMO sudah terhubung atau sudah dipilih ke IPM.');
                return;
            }
            notifikasi('success', 'Dicentang', added + ' armada PMO dicentang untuk dibuat baru di IPM.');
        });
        $('#dms-reset-changes').on('click', function () {
            createIds = {};
            $('#dms-preview-box').addClass('d-none').empty();
            renderTable();
            notifikasi('info', 'Dibatalkan', 'Pilihan yang belum disimpan sudah dikosongkan.');
        });

        var checkingPick = false;
        $(document).on('change', '#dms-body select', function () {
            if (checkingPick) return;
            var val = String($(this).val() || '');
            var $tr = $(this).closest('tr');
            var pmoId = String($tr.data('pmo') || '');
            if (val.indexOf('ipm:') === 0) {
                var message = ipmTakenMessage(parseInt(val.slice(4), 10), pmoId);
                if (message) {
                    checkingPick = true;
                    $(this).val('').trigger('change');
                    checkingPick = false;
                    $tr.removeClass('is-changed is-unlinked');
                    updatePendingBar();
                    notifikasi('error', 'Sudah terdaftar', message);
                    return;
                }
                if (createIds[pmoId]) {
                    createIds[pmoId] = false;
                    $tr.find('.dms-create').prop('checked', false);
                }
            }
            $tr.toggleClass('is-changed', val.indexOf('ipm:') === 0 || !!createIds[pmoId]);
            $tr.toggleClass('is-unlinked', val === 'unlink');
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
            notifikasi('info', 'Lepas hubungan', 'Hubungan baris ini akan dilepas saat Simpan.');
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
                notifikasi('warning', 'Belum ada perubahan', 'Pilih armada IPM atau centang armada PMO yang belum ada.');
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
                notifikasi('warning', 'Mapping kosong', 'Pilih armada IPM atau centang armada PMO yang belum ada.');
                return;
            }
            var used = {};
            var clash = '';
            rows.forEach(function (row) {
                if (row.unlink) return;
                if (used[row.from_customer_id]) clash = 'Ada armada IPM yang dipilih lebih dari sekali.';
                used[row.from_customer_id] = true;
            });
            if (clash) {
                notifikasi('warning', 'Mapping bentrok', clash);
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
