$(function () {
    const $range = $('#audit-range');
    const $search = $('#audit-search');
    const $wrap = $('#audit-table-wrap');
    let date = {};
    let filters = {};
    let request = null;
    let generation = 0;
    let searchTimer = null;
    let auditTableReady = false;

    function showAuditSkeleton() {
        $wrap.attr('aria-busy', 'true');
        if (!auditTableReady) {
            $wrap.removeClass('dt-ready is-loading').addClass('dt-pending');
        } else {
            $wrap.removeClass('dt-pending').addClass('dt-ready is-loading');
        }
    }

    function hideAuditSkeleton() {
        auditTableReady = true;
        $wrap.removeClass('dt-pending is-loading').addClass('dt-ready').attr('aria-busy', 'false');
    }

    function esc(val) {
        return $('<div>').text(val == null ? '' : String(val)).html();
    }

    function paintDate() {
        $range.val(
            date.from && date.to
                ? moment(date.from).format('DD-MM-YYYY') + ' — ' + moment(date.to).format('DD-MM-YYYY')
                : ''
        );
    }

    function syncFiltersAndReload() {
        filters = {
            ...date,
            staff: $('#audit-staff').val() || '',
            warehouse: $('#audit-warehouse').val() || '',
            type: $('#audit-type').val() || '',
            outcome: $('#audit-outcome').val() || ''
        };
        table.ajax.reload();
    }

    $range.daterangepicker({
        autoUpdateInput: false,
        alwaysShowCalendars: true,
        showDropdowns: true,
        opens: 'right',
        locale: {
            format: 'DD-MM-YYYY',
            separator: ' — ',
            applyLabel: 'Terapkan',
            cancelLabel: 'Hapus',
            customRangeLabel: 'Kustom',
            firstDay: 1
        },
        ranges: {
            'Hari Ini': [moment(), moment()],
            'Kemarin': [moment().subtract(1, 'day'), moment().subtract(1, 'day')],
            '7 Hari Terakhir': [moment().subtract(6, 'days'), moment()],
            '30 Hari Terakhir': [moment().subtract(29, 'days'), moment()],
            'Bulan Ini': [moment().startOf('month'), moment().endOf('month')]
        }
    }).on('apply.daterangepicker', function (event, picker) {
        date = {
            from: picker.startDate.format('YYYY-MM-DD'),
            to: picker.endDate.format('YYYY-MM-DD')
        };
        paintDate();
        syncFiltersAndReload();
    }).on('cancel.daterangepicker', function () {
        date = {};
        paintDate();
        syncFiltersAndReload();
    });
    paintDate();

    // Select2 with unified Pegasus dropdown styling
    $('#audit-staff').select2({
        width: '100%',
        placeholder: 'Semua Pengguna',
        allowClear: true,
        dropdownCssClass: 'al-s2-dd'
    });
    $('#audit-warehouse').select2({
        width: '100%',
        placeholder: 'Semua Gudang',
        allowClear: true,
        dropdownCssClass: 'al-s2-dd'
    });
    $('#audit-type').select2({
        width: '100%',
        minimumResultsForSearch: Infinity,
        dropdownCssClass: 'al-s2-dd'
    });

    function formatStatusOption(option) {
        if (!option.id && option.id !== '') return option.text;
        const val = option.id || 'all';
        return $(
            '<span class="d-inline-flex align-items-center">' +
                '<span class="al-opt-dot al-opt-dot--' + esc(val) + '"></span>' +
                '<span>' + esc(option.text) + '</span>' +
            '</span>'
        );
    }

    $('#audit-outcome').select2({
        width: '100%',
        minimumResultsForSearch: Infinity,
        dropdownCssClass: 'al-s2-dd',
        templateResult: formatStatusOption,
        templateSelection: formatStatusOption
    });

    function renderStatusBadge(label, outcome) {
        const cls = outcome === 'success'
            ? 'al-status--success'
            : outcome === 'failed'
                ? 'al-status--failed'
                : 'al-status--redirect';
        return '<span class="al-status ' + cls + '">' + esc(label || '—') + '</span>';
    }

    function renderTypeBadge(label) {
        const lower = String(label || '').toLowerCase();
        let mod = 'al-type-pill--open';
        if (lower.includes('ubah') || lower.includes('change')) mod = 'al-type-pill--change';
        else if (lower.includes('request')) mod = 'al-type-pill--request';
        else if (lower.includes('login') || lower.includes('logout') || lower.includes('auth')) mod = 'al-type-pill--auth';
        return '<span class="al-type-pill ' + mod + '">' + esc(label || '—') + '</span>';
    }

    const text = $.fn.dataTable.render.text();
    showAuditSkeleton();
    const table = $('#audit-table').DataTable({
        processing: true,
        serverSide: true,
        deferRender: true,
        searchDelay: 400,
        order: [[0, 'desc']],
        pageLength: 25,
        lengthMenu: [10, 25, 50, 100],
        dom: 'rt<"row align-items-center"<"col-sm-12 col-md-5 d-flex align-items-center gap-3"li><"col-sm-12 col-md-7"p>>',
        ajax: function (data, callback) {
            const current = ++generation;
            if (request) request.abort();
            showAuditSkeleton();
            $('#audit-error').addClass('d-none');

            function fail(message) {
                $('#audit-error').text(message).removeClass('d-none');
                callback({draw: data.draw, recordsTotal: 0, recordsFiltered: 0, data: []});
            }

            request = $.ajax({
                url: $('#audit-table').data('url'),
                method: 'GET',
                dataType: 'json',
                timeout: 30000,
                data: Object.assign({}, data, filters),
                success: function (result) {
                    if (current !== generation) return;
                    if (!result || Number(result.draw) !== Number(data.draw) || !Array.isArray(result.data)) {
                        fail('Respons Audit Log tidak valid. Coba muat ulang.');
                        return;
                    }
                    callback(result);
                },
                error: function (xhr, status) {
                    if (current !== generation) return;
                    fail(status === 'timeout'
                        ? 'Waktu memuat habis. Coba ulangi filter.'
                        : 'Gagal memuat Audit Log (HTTP ' + xhr.status + '). Coba ulangi filter.');
                },
                complete: function () {
                    if (current === generation) {
                        request = null;
                        hideAuditSkeleton();
                    }
                }
            });
        },
        drawCallback: function () {
            if (!request) {
                hideAuditSkeleton();
            }
        },
        columns: [
            {
                data: 'time',
                render: function (data, type) {
                    if (type !== 'display' || !data) return esc(data || '—');
                    const parts = String(data).split(' ');
                    if (parts.length >= 2) {
                        return '<div class="al-time-date">' + esc(parts[0]) + '</div>' +
                               '<div class="al-time-clock">' + esc(parts[1]) + '</div>';
                    }
                    return '<span class="al-time-date">' + esc(data) + '</span>';
                }
            },
            {
                data: 'staff',
                orderable: false,
                render: function (data) {
                    return '<span class="al-staff-name">' + esc(data || '—') + '</span>';
                }
            },
            {
                data: 'type',
                orderable: false,
                render: function (data) {
                    return renderTypeBadge(data);
                }
            },
            {
                data: 'module',
                orderable: false,
                render: function (data, type, row) {
                    return '<div class="al-module-title">' + esc(data || '—') + '</div>' +
                           (row.activity ? '<div class="al-module-sub">' + esc(row.activity) + '</div>' : '');
                }
            },
            {
                data: 'warehouse',
                orderable: false,
                render: text
            },
            {
                data: 'ip',
                orderable: false,
                render: function (data) {
                    return '<span class="al-ip-code">' + esc(data || '—') + '</span>';
                }
            },
            {
                data: 'status',
                orderable: false,
                className: 'text-center',
                render: function (data, type, row) {
                    return renderStatusBadge(data, row.outcome);
                }
            },
            {
                data: null,
                searchable: false,
                orderable: false,
                className: 'text-center',
                defaultContent: '<button type="button" class="al-act-btn audit-detail" title="Lihat Detail Aktivitas"><i class="fe fe-eye"></i></button>'
            }
        ],
        language: {
            emptyTable: 'Tidak ada aktivitas',
            zeroRecords: 'Tidak ada aktivitas sesuai filter',
            lengthMenu: 'Tampilkan _MENU_',
            info: '_START_–_END_ dari _TOTAL_',
            infoEmpty: '0 aktivitas',
            infoFiltered: '(dari _MAX_)',
            paginate: {previous: '<i class="fe fe-chevron-left"></i>', next: '<i class="fe fe-chevron-right"></i>'}
        }
    });

    // Debounced live search wired to DataTables server-side search
    $search.on('input', function () {
        const val = $(this).val();
        clearTimeout(searchTimer);
        searchTimer = setTimeout(function () {
            table.search(val).draw();
        }, 350);
    });

    // Auto-reload when dropdown filters change
    $('#audit-staff, #audit-type, #audit-outcome, #audit-warehouse').on('change', function () {
        syncFiltersAndReload();
    });

    $('#audit-filters').on('submit', function (event) {
        event.preventDefault();
        clearTimeout(searchTimer);
        filters = {
            ...date,
            staff: $('#audit-staff').val() || '',
            warehouse: $('#audit-warehouse').val() || '',
            type: $('#audit-type').val() || '',
            outcome: $('#audit-outcome').val() || ''
        };
        table.search($search.val()).draw();
    });

    $('#audit-reset').on('click', function () {
        clearTimeout(searchTimer);
        date = {};
        $range.data('daterangepicker').setStartDate(moment());
        $range.data('daterangepicker').setEndDate(moment());
        paintDate();
        $search.val('');
        $('#audit-staff, #audit-type, #audit-outcome, #audit-warehouse').val('').trigger('change.select2');
        filters = {};
        table.search('').ajax.reload();
    });

    $('#audit-table').on('click', '.audit-detail', function () {
        const row = table.row($(this).closest('tr')).data();
        if (!row) return;

        const d = row.detail || {};
        const hasVal = (v) => v !== null && v !== undefined && String(v).trim() !== '' && String(v).trim() !== '—';
        const kv = (label, rawVal, opts) => {
            const o = opts || {};
            const empty = !hasVal(rawVal);
            const htmlVal = o.html
                ? '<div class="al-kv-v">' + rawVal + '</div>'
                : '<div class="al-kv-v' + (empty ? ' is-muted' : '') + '">' + esc(empty ? '—' : rawVal) + '</div>';
            return '<div class="al-kv-row' + (o.full ? ' al-kv-row--full' : '') + '">' +
                '<div class="al-kv-k">' + esc(label) + '</div>' +
                htmlVal +
            '</div>';
        };

        $('#audit-detail-title').text(row.module ? 'Detail — ' + row.module : 'Detail Aktivitas');
        $('#audit-detail-subtitle').text((row.activity || 'Catatan aktivitas pengguna') + (row.time ? ' • ' + row.time : ''));

        const roleSub = hasVal(d['Role']) ? '<span class="al-meta-sub">' + esc(d['Role']) + '</span>' : '';
        $('#audit-detail-meta').html(
            '<div class="al-meta-item">' +
                '<span class="al-meta-lbl">Pengguna</span>' +
                '<div class="al-meta-val">' + esc(row.staff || '—') + '</div>' +
                roleSub +
            '</div>' +
            '<div class="al-meta-item">' +
                '<span class="al-meta-lbl">Waktu</span>' +
                '<div class="al-meta-val font-monospace" style="white-space:nowrap;">' + esc(row.time || '—') + '</div>' +
            '</div>' +
            '<div class="al-meta-item">' +
                '<span class="al-meta-lbl">Gudang</span>' +
                '<div class="al-meta-val">' + esc(row.warehouse || '—') + '</div>' +
            '</div>' +
            '<div class="al-meta-item al-meta-item--status">' +
                '<span class="al-meta-lbl">Status</span>' +
                '<div>' + renderStatusBadge(row.status, row.outcome) + '</div>' +
            '</div>'
        );

        const tabVal = d['Tab browser'];
        const isKnownTab = hasVal(tabVal) && String(tabVal).toLowerCase() !== 'belum diketahui';
        const pageVal = d['Halaman asal'];
        const isKnownPage = hasVal(pageVal) && String(pageVal).toLowerCase() !== 'belum diketahui';
        const deviceVal = hasVal(d['Perangkat'])
            ? String(d['Perangkat']).charAt(0).toUpperCase() + String(d['Perangkat']).slice(1)
            : '—';
        const locDevice = d['Lokasi perangkat'];
        const hasCoords = hasVal(locDevice) && String(locDevice).toLowerCase() !== 'belum dibagikan';

        // Section 1: Ringkasan Aktivitas
        const secActivity =
            '<div class="al-sec">' +
                '<div class="al-sec-head"><i class="fe fe-file-text"></i> Ringkasan Aktivitas</div>' +
                '<div class="al-kv-grid">' +
                    kv('Jenis Aktivitas', renderTypeBadge(d['Jenis'] || row.type), {html: true}) +
                    kv('Halaman Asal', isKnownPage ? esc(pageVal) : '<span class="is-muted">Belum diketahui</span>', {html: true}) +
                    kv('Aktivitas', d['Aktivitas'] || row.activity) +
                    kv('Tab Browser', isKnownTab ? '<span class="al-ip-code">' + esc(tabVal) + '</span>' : '<span class="is-muted">Belum diketahui</span>', {html: true}) +
                    kv('Referensi', d['Referensi']) +
                    kv('ID Staf', hasVal(d['ID staf']) ? '#' + d['ID staf'] : '—') +
                '</div>' +
            '</div>';

        // Section 2: Perangkat & Jaringan (+ Lokasi Perangkat terpadu)
        let deviceRows =
            kv('IP Address', hasVal(d['IP Address']) ? '<span class="al-ip-code">' + esc(d['IP Address']) + '</span>' : '<span class="is-muted">—</span>', {html: true}) +
            kv('Lokasi Jaringan', d['Lokasi jaringan']) +
            kv('Browser', d['Browser']) +
            kv('Sistem Operasi', d['Sistem operasi']) +
            kv('Perangkat', deviceVal);

        if (hasCoords) {
            deviceRows +=
                kv('Koordinat', '<span class="al-ip-code">' + esc(locDevice) + '</span>', {html: true}) +
                kv('Akurasi Lokasi', hasVal(d['Akurasi lokasi (meter)']) ? d['Akurasi lokasi (meter)'] + ' m' : '—') +
                kv('Lokasi Diambil', d['Lokasi diambil']);
        } else {
            deviceRows += kv('Lokasi Perangkat', '<span class="is-muted">Belum dibagikan</span>', {html: true});
        }

        const secDevice =
            '<div class="al-sec">' +
                '<div class="al-sec-head"><i class="fe fe-monitor"></i> Perangkat & Jaringan</div>' +
                '<div class="al-kv-grid">' + deviceRows + '</div>' +
            '</div>';

        // Any extra keys not covered above
        const handledKeys = new Set([
            'Halaman asal', 'Tab browser', 'Lokasi jaringan', 'Lokasi perangkat',
            'Akurasi lokasi (meter)', 'Lokasi diambil', 'Waktu', 'Staf', 'ID staf',
            'Role', 'Gudang', 'Aktivitas', 'Referensi', 'Jenis', 'Status',
            'IP Address', 'Browser', 'Sistem operasi', 'Perangkat'
        ]);
        const extras = Object.entries(d).filter(([k]) => !handledKeys.has(k));
        let secExtra = '';
        if (extras.length) {
            secExtra =
                '<div class="al-sec">' +
                    '<div class="al-sec-head"><i class="fe fe-info"></i> Informasi Lainnya</div>' +
                    '<div class="al-kv-grid">' +
                        extras.map(([k, v]) => kv(k, v)).join('') +
                    '</div>' +
                '</div>';
        }

        $('#audit-detail-content').html(secActivity + secDevice + secExtra);

        const $tech = $('#audit-technical-content').empty();
        Object.entries(row.technical || {}).forEach(([label, value]) => {
            $(
                '<div class="al-tech-row">' +
                    '<div class="al-tech-k">' + esc(label) + '</div>' +
                    '<div class="al-tech-v">' + esc(value ?? '—') + '</div>' +
                '</div>'
            ).appendTo($tech);
        });

        $('#audit-detail-modal details').prop('open', false);
        $('#audit-detail-modal').modal('show');
    });
});
