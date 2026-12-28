    var mode=1;
    var table;
    var type, list_photo;
    var items = [];
    // Khusus record dari API (PMO): detail campuran Masuk+Keluar disimpan absolut per
    // crd_type, jadi tampilkan bertanda (+ hijau / − merah) dan total = neto (= header).
    // Manual TIDAK memakai mode ini (nominal sudah bertanda dari input user).
    var armadaSignedDetail = false;
    var salesSignedDetail = false; // sama seperti armada, khusus record API Sales

    // API row = ada ref_payment_id (arah 1 operasional / 3 Keluar 1). Manual = null.
    function isApiCashRow(data) {
        return !!(data && data.ref_payment_id);
    }

    function formatSignedCashTotalHtml(total, signed) {
        var n = parseInt(total, 10) || 0;
        if (!signed) return `Rp ${formatRupiahMinus(n)}`;
        return (n < 0 ? '− Rp ' : 'Rp ') + formatRupiahMinus(Math.abs(n));
    }
    var sisa_kas = 0;
    var dates = null;
    var cashLoadXhr = null;
    var cashTableReady = false;
    var cashPendingDeepLink = null;

    /**
     * cr_img/cs_img are supposed to be a JSON-encoded array of filenames, but some rows (older
     * data, or rows inserted by another path such as the External API) store a single bare
     * filename string instead, or leave the field null/empty. `JSON.parse()` throws on a bare
     * filename or an empty string, and indexing `img[0]` on the resulting `null` throws too — both
     * were uncaught, silently aborting the whole click handler before it ever reached
     * `.modal("show")`, which is why the "Lihat"/"Update" eye/edit icon on Dompet Armada/Sales
     * appeared to do nothing. Always returns a plain array, empty when there's nothing usable.
     */
    function parseCashPhotoList(raw) {
        if (!raw) return [];
        try {
            var parsed = JSON.parse(raw);
            if (Array.isArray(parsed)) return parsed;
            if (parsed) return [parsed];
            return [];
        } catch (e) {
            return [raw];
        }
    }

    function updateCashOperationalFooter(debits, credits) {
        var sisa = (parseInt(debits, 10) || 0) - (parseInt(credits, 10) || 0);
        $('#tableCash tfoot .debits').html(`Rp ${formatRupiahMinus(debits)}`);
        $('#tableCash tfoot .credits').html(`(Rp ${formatRupiahMinus(credits)})`);
        $('#tableCash tfoot .sisa').html(`Rp ${formatRupiahMinus(sisa)}`);
    }

    function setCashTableLoading(isLoading) {
        var $wrap = $('#tableCash-wrap');
        if (!$wrap.length) return;
        $wrap.toggleClass('is-loading', !!isLoading);
    }

    function showCashSkeleton() {
        var $wrap = $('#tableCash-wrap');
        if (!cashTableReady || !table) {
            $wrap.removeClass('dt-ready is-loading').addClass('dt-pending');
        } else {
            $wrap.removeClass('dt-pending').addClass('dt-ready');
            setCashTableLoading(true);
        }
    }

    function beginCashTableLoad() {
        var $wrap = $('#tableCash-wrap');
        if (!cashTableReady) {
            $wrap.removeClass('dt-ready is-loading').addClass('dt-pending');
            return;
        }
        $wrap.removeClass('dt-pending').addClass('dt-ready');
        setCashTableLoading(true);
    }

    function hideCashSkeleton() {
        cashTableReady = true;
        $('#tableCash-wrap').removeClass('dt-pending is-loading').addClass('dt-ready');
        setCashTableLoading(false);
    }

    function abortCashLoad() {
        if (cashLoadXhr && cashLoadXhr.readyState !== 4) {
            cashLoadXhr.abort();
        }
        cashLoadXhr = null;
    }

    function cashControlColumn() {
        return {
            className: 'dt-control text-center',
            orderable: false,
            data: null,
            defaultContent: '',
            render: function (_data, _type, row) {
                if (!row.detail || !row.detail.length) return '';
                return '<i class="fe fe-plus-circle text-primary" title="Tampilkan / sembunyikan detail"></i>';
            },
            width: '1.5rem',
        };
    }

    function getCashSearchText() {
        if (type === 'admin') return 'Cari Kas Admin';
        if (type === 'gudang') return 'Cari Kas Gudang';
        if (type === 'armada') return 'Cari Kas Armada';
        if (type === 'sales') return 'Cari Kas Sales';
        return 'Cari Kas';
    }

    function personColumn() {
        return {
            data: null,
            width: '10%',
            render: function (_data, _type, row) {
                if (type === 'armada') return row.customer_notes || '-';
                return row.staff_name || '-';
            },
        };
    }

    function notesColumn() {
        return {
            data: null,
            // Proporsi fleksibel: deskripsi detail/parent sering panjang (faktur / No. Pengiriman).
            width: '17%',
            render: function (_data, _type, row) {
                if (type === 'admin') return row.ca_notes || '';
                if (type === 'gudang') return row.cg_notes || '';
                if (type === 'armada') return row.cr_notes || '';
                if (type === 'sales') return row.cs_notes || '';
                return '';
            },
        };
    }

    // GitHub #216: Ref. Pembayaran (PB/… dari API). Hanya Dompet Virtual Armada/Sales;
    // Kas Admin/Gudang disembunyikan (syncRefPaymentNumberColumn).
    var REF_PAYMENT_NUMBER_COLUMN = 5;
    var REF_SHIPMENT_COLUMN = 6;

    function refPaymentNumberColumn() {
        return {
            data: 'ref_payment_number',
            defaultContent: '-',
            className: 'col-cash-nowrap',
            width: '10%',
            visible: type === 'armada' || type === 'sales',
            render: function (data) {
                if (!data) return '<span class="text-muted">-</span>';
                return $('<div>').text(data).html();
            },
        };
    }

    function cashRefStackHtml(docs, fallback) {
        var nos = [];
        (Array.isArray(docs) ? docs : []).forEach(function (doc) {
            var no = String((doc && doc.no) || '').trim();
            if (no) nos.push(no);
        });
        if (!nos.length) {
            String(fallback || '').split(',').forEach(function (part) {
                var no = part.trim();
                if (no) nos.push(no);
            });
        }
        if (!nos.length) return '<span class="text-muted">-</span>';
        return nos.map(function (no) {
            return '<div>' + $('<div>').text(no).html() + '</div>';
        }).join('');
    }

    // Dompet Virtual Armada: tampilkan nomor dokumen saja (ref_shipment_no_doc),
    // jangan fallback ke ref_shipment_id (id internal PMO).
    function refShipmentColumn() {
        return {
            data: 'ref_shipment_no_doc',
            defaultContent: '-',
            className: 'col-cash-ref-stack',
            width: '12%',
            visible: type === 'armada' || type === 'sales',
            render: function (data, _type, row) {
                return cashRefStackHtml(row && row.return_docs, data);
            },
        };
    }

    function syncRefPaymentNumberColumn() {
        if (!table) return;
        table.column(REF_PAYMENT_NUMBER_COLUMN).visible(type === 'armada' || type === 'sales', false);
        table.column(REF_SHIPMENT_COLUMN).visible(type === 'armada' || type === 'sales', false);
        table.columns.adjust();
    }

    function setCashRefPaymentNumber(modal, value) {
        var $el = $(modal).find('.cash-ref-payment-number');
        $el.find('span').text(value || '');
        $el.toggleClass('d-none', !value);
    }

    $(document).on('hidden.bs.modal', '#add_cash_armada, #add_cash_sales', function () {
        setCashRefPaymentNumber(this, null);
    });

    $(document).on('show.bs.modal', '#add_cash_admin, #add_cash_gudang, #add_cash_armada, #add_cash_sales', function () {
        var isView = mode === 3;
        $(this).toggleClass('is-view-mode', isView);
        $(this).find('#tableDetail, #tableDetailGudang, #tableDetailArmada, #tableDetailSales').toggleClass('is-view-mode', isView);
        if (isView) {
            $(this).find('select:disabled').prop('disabled', true);
            $(this).find('.select2-container--focus').removeClass('select2-container--focus');
        }
    });

    function setupCashTypeUi() {
        $('#tableCash-wrap').attr('data-cash-type', type || 'admin');

        if (type === 'admin' || type === 'gudang') {
            $('#tableCash thead th').eq(3).text('Staff');
            $('.filter_person').html(`
                <label class="form-label" for="filter_staff_id">Staff</label>
                <div class="op-person-wrap">
                    <i class="fe fe-user op-person-ic" aria-hidden="true"></i>
                    <select class="form-select" id="filter_staff_id"></select>
                </div>
            `);
            autocompleteStaff('#filter_staff_id');
            $('.total-summary').hide();
            return;
        }

        if (type === 'armada') {
            $('#tableCash thead th').eq(3).text('Armada');
            $('.filter_person').html(`
                <label class="form-label" for="filter_customer_id">Armada</label>
                <div class="op-person-wrap">
                    <i class="fe fe-truck op-person-ic" aria-hidden="true"></i>
                    <select class="form-select" id="filter_customer_id"></select>
                </div>
            `);
            $('.info_card').html(`
                <span class="cash-summary-icon"><i class="fe fe-dollar-sign"></i></span>
                <span class="cash-summary-label">Kas Armada :</span>
                <span class="cash-summary-value" id="totalArmada">Rp 0</span>
            `);
            autocompleteCustomer('#filter_customer_id');
            $('.total-summary').show();
            return;
        }

        if (type === 'sales') {
            $('#tableCash thead th').eq(3).text('Sales');
            $('#tableCash thead th').eq(6).contents().first().replaceWith('Ref. Penagihan ');
            $('.filter_person').html(`
                <label class="form-label" for="filter_sales_id">Sales</label>
                <div class="op-person-wrap">
                    <i class="fe fe-user-check op-person-ic" aria-hidden="true"></i>
                    <select class="form-select" id="filter_sales_id"></select>
                </div>
            `);
            $('.info_card').html(`
                <span class="cash-summary-icon"><i class="fe fe-dollar-sign"></i></span>
                <span class="cash-summary-label">Kas Sales :</span>
                <span class="cash-summary-value" id="totalSales">Rp 0</span>
            `);
            autocompleteStaffSales('#filter_sales_id');
            $('.total-summary').show();
        }
    }

    function updateCashSearchPlaceholder() {
        var searchText = getCashSearchText();
        if (table) {
            table.settings()[0].oLanguage.sSearchPlaceholder = searchText;
        }
        $('.dataTables_filter input').attr('placeholder', searchText);
    }

    function collapseCashOperationalChildRows() {
        if (!table) return;
        table.rows('.shown').every(function () {
            this.child.hide();
            $(this.node()).removeClass('shown').find('td.dt-control i.fe')
                .removeClass('fe-minus-circle').addClass('fe-plus-circle');
        });
    }

    function reloadCashOperationalTable() {
        beginCashTableLoad();
        collapseCashOperationalChildRows();
        updateCashSearchPlaceholder();
        syncRefPaymentNumberColumn();
        table.ajax.reload(null, true);
    }

    function expandCashOperationalChildRows() {
        setTimeout(function () {
            $('#tableCash tbody td.dt-control').each(function () {
                var $cell = $(this);
                if (!$cell.find('i.fe').length) return;
                if ($cell.closest('tr').hasClass('shown')) return;
                $cell.trigger('click');
            });
        }, 0);
    }

    function captureCashDeepLink() {
        var params = new URLSearchParams(window.location.search);
        if (params.get('ca_id')) {
            cashPendingDeepLink = { type: 'admin', idKey: 'ca_id', id: params.get('ca_id'), btn: '.btn_view_admin' };
        } else if (params.get('cg_id')) {
            cashPendingDeepLink = { type: 'gudang', idKey: 'cg_id', id: params.get('cg_id'), btn: '.btn_view_gudang' };
        } else if (params.get('cr_id')) {
            cashPendingDeepLink = { type: 'armada', idKey: 'cr_id', id: params.get('cr_id'), btn: '.btn_view_armada' };
        } else if (params.get('cs_id')) {
            cashPendingDeepLink = { type: 'sales', idKey: 'cs_id', id: params.get('cs_id'), btn: '.btn_view_sales' };
        }
    }

    function getCashAjaxUrl() {
        if (type === 'admin') return '/getCashAdmin';
        if (type === 'gudang') return '/getCashGudang';
        if (type === 'armada') return '/getCashArmada';
        if (type === 'sales') return '/getCashSales';
        return null;
    }

    function getCashExtraParams() {
        var extra = { dates: dates, status: $('#filter_status').val() || '' };
        if (type === 'admin') {
            extra.staff_id = $('#filter_staff_id').val();
            if (cashPendingDeepLink && cashPendingDeepLink.type === 'admin') {
                extra.ca_id = cashPendingDeepLink.id;
            }
        } else if (type === 'gudang') {
            extra.staff_id = $('#filter_staff_id').val();
            if (cashPendingDeepLink && cashPendingDeepLink.type === 'gudang') {
                extra.cg_id = cashPendingDeepLink.id;
            }
        } else if (type === 'armada') {
            extra.customer_id = $('#filter_customer_id').val();
            if (cashPendingDeepLink && cashPendingDeepLink.type === 'armada') {
                extra.cr_id = cashPendingDeepLink.id;
            }
        } else if (type === 'sales') {
            extra.staff_id = $('#filter_sales_id').val();
            if (cashPendingDeepLink && cashPendingDeepLink.type === 'sales') {
                extra.cs_id = cashPendingDeepLink.id;
            }
        }
        return extra;
    }

    function applyCashMeta(json) {
        var meta = json && json.meta ? json.meta : {};
        if (meta.debits !== undefined) {
            updateCashOperationalFooter(meta.debits, meta.credits);
        }
        if (meta.sisa_kas !== undefined) {
            sisa_kas = meta.sisa_kas;
        }
        if (type === 'armada') {
            if ($('#filter_customer_id').val() != null && meta.customer_saldo !== undefined) {
                $('#totalArmada').html('Rp ' + formatRupiahMinus(meta.customer_saldo));
            } else if (!$('#filter_customer_id').val()) {
                $('#totalArmada').html('-');
            }
        }
        if (type === 'sales') {
            if ($('#filter_sales_id').val() != null && meta.staff_saldo !== undefined) {
                $('#totalSales').html('Rp ' + formatRupiahMinus(meta.staff_saldo));
            } else if (!$('#filter_sales_id').val()) {
                $('#totalSales').html('-');
            }
        }
    }

    function cashOperasionalAjax(dtData, callback) {
        abortCashLoad();
        var url = getCashAjaxUrl();
        if (!url) {
            callback({ draw: dtData.draw, recordsTotal: 0, recordsFiltered: 0, data: [] });
            hideCashSkeleton();
            return;
        }

        cashLoadXhr = $.ajax({
            url: url,
            data: $.extend({}, dtData, getCashExtraParams()),
            method: 'get',
            beforeSend: function () {
                beginCashTableLoad();
            },
            success: function (json) {
                applyCashMeta(json);
                callback(json);
            },
            error: function (err) {
                if (err && err.statusText === 'abort') return;
                if (handlePermissionError(err)) return;
                console.error('Gagal load kas operasional:', err);
                callback({
                    draw: dtData.draw,
                    recordsTotal: 0,
                    recordsFiltered: 0,
                    data: [],
                });
            },
            complete: function (_xhr, status) {
                if (status === 'abort') return;
                if (cashTableReady) setCashTableLoading(false);
            },
        });
    }

    function refreshCashTable(resetPaging) {
        if (!table) return;
        table.ajax.reload(null, resetPaging !== false);
    }

    let today = new Date();
    let yyyy = today.getFullYear();
    let mm = String(today.getMonth() + 1).padStart(2, '0');
    let dd = String(today.getDate()).padStart(2, '0');
    let todayStr = yyyy + '-' + mm + '-' + dd;

    /**
     * GitHub #196 item 28: hanya nama modul yang benar-benar terdaftar di
     * public/assets/json/permission.json (dan karenanya bisa dikelola dari halaman Izin Akses) —
     * tidak ada lagi alias legacy ("Kas Admin", "Kas Gudang", ...) atau modul generik "Kas
     * Operasional"/"Kas" sebagai fallback. Modul generik itu bisa diam-diam meloloskan/menolak
     * akses tanpa pernah terlihat/bisa diubah dari UI Izin Akses — lihat root-cause di
     * CashOperasionalPresenter::TYPE_MODULES untuk detail lengkapnya.
     */
    var CASH_TYPE_MODULES = {
        admin: "Kas Operasional Admin",
        gudang: "Kas Operasional Gudang",
        armada: "Kas Operasional Armada",
        sales: "Kas Operasional Sales",
    };

    function canViewCashType(type) {
        if (window.userRoleId === -1) return true;
        return !!CASH_TYPE_MODULES[type] && hasAccessAction(CASH_TYPE_MODULES[type], "view");
    }

    /**
     * Tombol "Tambah Aktivitas" di page-header dirender sekali di server berdasarkan akses
     * `create` ke SALAH SATU dari 4 tipe kas (lihat page-header.blade.php), tapi halaman ini satu
     * route untuk 4 tipe lewat dropdown #cashType — jadi kalau role hanya punya `create` di tipe
     * lain (bukan tipe yang sedang dipilih), tombolnya harus disembunyikan untuk tipe yang sedang
     * aktif itu. Dipanggil tiap #cashType berganti, sama seperti canViewCashType().
     */
    function canCreateCashType(type) {
        if (window.userRoleId === -1) return true;
        return !!CASH_TYPE_MODULES[type] && hasAccessAction(CASH_TYPE_MODULES[type], "create");
    }

    function sanitizeCashTypeOptions() {
        var $cashType = $("#cashType");
        if (!$cashType.length) return;

        $cashType.find("option").each(function () {
            var v = String($(this).val() || "");
            if (!canViewCashType(v)) {
                $(this).remove();
            }
        });

        if (!$cashType.find("option").length) {
            $cashType.append('<option value="" selected>Tidak ada akses</option>').prop("disabled", true);
            $("#tableCash tbody").html('<tr><td colspan="10" class="text-center text-muted">Anda tidak punya akses view Kas Operasional.</td></tr>');
            hideCashSkeleton();
            return;
        }

        if (!canViewCashType(String($cashType.val() || ""))) {
            $cashType.val($cashType.find("option:first").val() || "");
        }
    }

    var CASH_TYPE_STORAGE_KEY = 'pegasus.operationalCash.cashType';
    var cashTypeInitFromDeepLink = false;

    function loadSavedCashType() {
        try {
            return String(window.localStorage.getItem(CASH_TYPE_STORAGE_KEY) || '').trim();
        } catch (e) {
            return '';
        }
    }

    function saveCashType(val) {
        var v = String(val || '').trim();
        if (!v || !canViewCashType(v)) return;
        if (!$('#cashType option[value="' + v + '"]').length) return;
        try {
            window.localStorage.setItem(CASH_TYPE_STORAGE_KEY, v);
        } catch (e) { /* ignore */ }
    }

    $(document).ready(function(){
        sanitizeCashTypeOptions();
        if ($("#cashType").is(":disabled")) return;
        var params = new URLSearchParams(window.location.search);
        var deepLinkType = "";
        if (params.get("ca_id") && $('#cashType option[value="admin"]').length) {
            deepLinkType = "admin";
        } else if (params.get("cg_id") && $('#cashType option[value="gudang"]').length) {
            deepLinkType = "gudang";
        } else if (params.get("cr_id") && $('#cashType option[value="armada"]').length) {
            deepLinkType = "armada";
        } else if (params.get("cs_id") && $('#cashType option[value="sales"]').length) {
            deepLinkType = "sales";
        }
        if (deepLinkType) {
            cashTypeInitFromDeepLink = true;
            $("#cashType").val(deepLinkType);
        } else {
            var savedType = loadSavedCashType();
            if (savedType && canViewCashType(savedType) && $('#cashType option[value="' + savedType + '"]').length) {
                $("#cashType").val(savedType);
            }
        }
        captureCashDeepLink();
        if (!$('#cashType').val()) {
            $("#cashType").val($('#cashType option:first').val() || "");
        }
        $('#cashType').trigger('change');
        cashTypeInitFromDeepLink = false;
    });

    $(document).on('change', '#cashType', function () {
        items = [];
        type = $(this).val();
        if (!canViewCashType(String(type || ""))) {
            $(this).val($('#cashType option:first').val() || "");
            type = $(this).val();
            if (!canViewCashType(String(type || ""))) return;
        }
        if (!cashTypeInitFromDeepLink) {
            saveCashType(type);
        }

        $('.btnAddCash').toggle(canCreateCashType(String(type || "")));

        // Setting filter
        $('#filter_staff_id').empty(null);
        $('#filter_customer_id').empty(null);
        $('#filter_sales_id').empty(null);

        setupCashTypeUi();

        if (table && $.fn.DataTable.isDataTable('#tableCash')) {
            reloadCashOperationalTable();
            return;
        }

        showCashSkeleton();
        inisialisasi();
    });

    $(document).on('change', '#jenis_input', function(){
        items = [];
        if ($(this).val() == "saldo") {
            $('.saldo_kas').show();
            $('.operasional').hide();
            $('#row-add-catatan-admin').hide();
        } else if ($(this).val() == "operasional") {
            $('.saldo_kas').hide();
            $('.operasional').show();
            if (mode === 3) {
                $('#row-add-catatan-admin').hide();
            } else {
                $('#row-add-catatan-admin').show();
            }
        }
        $('#add_cash_admin input').val("");
        $("#oc_date").val(todayStr).attr('disabled', true);
        $('#staff_id').empty(null);
        $('.is-invalid').removeClass('is-invalid');
        $('.is-invalids').removeClass('is-invalids');
        $('#oc_transaksi').val(1);
        $('.total').html("Rp 0");
        autocompleteStaff('#staff_id', '#add_cash_admin .modal-body');
        if(sessionUser && mode == 1) {
            let option = new Option(sessionUser.staff_name, sessionUser.staff_id, true, true);
            $('#staff_id').empty().append(option).attr('disabled', false).trigger('change').attr('disabled', true);
        }
        $('#btn-foto-bukti').show();
        $('#btn-lihat-bukti').hide();
        $('#check_foto').hide();

        if ($(this).val() == "operasional") $('#tableDetail tr.row-detail').remove();
    })

    $(document).on('change', '#jenis_input_gudang', function(){
        items = [];
        if ($(this).val() == "saldo") {
            $('.saldo_kas').show();
            $('.operasional').hide();
        } else if ($(this).val() == "operasional") {
            $('.saldo_kas').hide();
            $('.operasional').show();
        }
        $('#add_cash_gudang input').val("");
        $("#oc_date_gudang").val(todayStr).attr('disabled', false);
        $('#staff_id_gudang').empty(null);
        $('.is-invalid').removeClass('is-invalid');
        $('.is-invalids').removeClass('is-invalids');
        $('#oc_transaksi_gudang').val(1);
        $('.total_gudang').html("Rp 0");
        autocompleteStaff('#staff_id_gudang', '#add_cash_gudang .modal-body');
        if(sessionUser && mode == 1) {
            let option = new Option(sessionUser.staff_name, sessionUser.staff_id, true, true);
            $('#staff_id_gudang').empty().append(option).attr('disabled', false).trigger('change').attr('disabled', true);
        }
        $('#btn-foto-bukti-gudang').show();
        $('#btn-lihat-bukti-gudang').hide();
        $('#check_foto_gudang').hide();

        if ($(this).val() == "operasional") $('#tableDetailGudang tr.row-detail').remove();
    })
    $(document).on('change', '#jenis_input_armada', function(){
        items = [];
        var jenis = $(this).val();
        if (jenis == "saldo") {
            $('.saldo_kas').show();
            $('.manajemen_saldo_kas').hide();
            $('.operasional').hide();
            $('#label_nominal_armada').html('Nominal Pengembalian<span class="text-danger">*</span>');
            $('#oc_notes_armada').attr('placeholder', 'Contoh: Pengembalian kas harian').attr('disabled', false);
            $('#add_cash_armada .pengembalian_docs').show();
            initPengirimanPengembalianSelect();
        } else if (jenis == "manajemen_saldo") {
            $('.saldo_kas').show();
            $('.manajemen_saldo_kas').show();
            $('.operasional').hide();
            $('#label_nominal_armada').html('Nominal<span class="text-danger">*</span>');
            $('#aksi_armada').val(2);
            autocompleteRekening('#bank_account_armada', '#add_cash_armada .modal-body');
            $('#oc_notes_armada').attr('placeholder', 'Contoh: Setor ke bank').attr('disabled', true);
            $('#add_cash_armada .pengembalian_docs').hide();
        } else if (jenis == "operasional") {
            $('.saldo_kas').hide();
            $('.manajemen_saldo_kas').hide();
            $('.operasional').show();
            $('#add_cash_armada .pengembalian_docs').hide();
        }
        $('#add_cash_armada input').val("");
        $("#oc_date_armada").val(todayStr).attr('disabled', false);
        $('#customer_id_armada').empty(null).trigger('change');
        $('#bank_account_armada').empty(null).trigger('change');
        $('.is-invalid').removeClass('is-invalid');
        $('.is-invalids').removeClass('is-invalids');
        $('#oc_transaksi_armada').val(1);
        $('.total_armada').html("Rp 0");
        autocompleteCustomer('#customer_id_armada', '#add_cash_armada .modal-body');
        if ($('#filter_customer_id').val()){
            let temp = $('#filter_customer_id').select2('data')[0];
            let option = new Option(temp.customer_notes, temp.customer_id, true, true);
            $(option).data('data', temp);
            $('#customer_id_armada').empty().append(option).attr('disabled',true).trigger('change');
        }
        $('#btn-foto-bukti-armada').show();
        $('#btn-lihat-bukti-armada').hide();
        $('#check_foto_armada').hide();

        if (jenis == "operasional") $('#tableDetailArmada tr.row-detail').remove();
    })
    $(document).on('change', '#jenis_input_sales', function(){
        items = [];
        if ($(this).val() == "saldo") {
            $('.saldo_kas').show();
            $('.operasional').hide();
            $('#aksi_sales').val(1).trigger('change');
        } else if ($(this).val() == "operasional") {
            $('.saldo_kas').hide();
            $('.operasional').show();
            $('#add_cash_sales .pengembalian_docs').hide();
        }
        $('#add_cash_sales input').val("");
        $("#date_sales").val(todayStr).attr('disabled', false);
        $('#staff_id_sales, #bank_account, #cc_id').empty(null);
        $('.is-invalid').removeClass('is-invalid');
        $('.is-invalids').removeClass('is-invalids');
        $('#oc_transaksi_sales').val(1);
        $('.total_sales').html("Rp 0");
        autocompleteStaffSales('#staff_id_sales', '#add_cash_sales .modal-body');
        if ($('#filter_sales_id').val()){
            let temp = $('#filter_sales_id').select2('data')[0];
            let option = new Option(temp.staff_name, temp.staff_id, true, true);
            $(option).data('data', temp);
            $('#staff_id_sales').empty().append(option).attr('disabled',true).trigger('change');
        }
        autocompleteRekening('#bank_account', '#add_cash_sales .modal-body');
        $('#btn-foto-bukti-sales').show();
        $('#btn-lihat-bukti-sales').hide();
        $('#check_foto_sales').hide();

        if ($(this).val() == "operasional") $('#tableDetailSales tr.row-detail').remove();
    })

    $(document).on('click','.btnAddCash',function(){
        mode=1;
        items = [];
        
        if (type == "admin"){
            $('#add_cash_admin input').val("").attr('disabled', false);
            $('#jenis_input, #staff_id, #oc_transaksi').attr('disabled', false);
            $('#oc_transaksi').val(1).attr('disabled', false).trigger('change');
            $("#oc_date").val(todayStr).attr('disabled', true);

            $('#row-cash').html(`
                <label>Nama Pengaju<span class="text-danger">*</span></label>
                <select class="form-select fill" id="staff_id"></select>
            `);

            $('#add_cash_admin .modal-title').html("Tambah Aktivitas Admin");
            $('#staff_id').empty(null).attr('disabled', false);
            $('#jenis_input').val("operasional").attr('disabled', false).trigger('change');
            autocompleteStaff('#staff_id', '#add_cash_admin .modal-body');
            $('.total').html("Rp 0");

            if(sessionUser) {
                let option = new Option(sessionUser.staff_name, sessionUser.staff_id, true, true);
                $('#staff_id').empty().append(option).attr('disabled', false).trigger('change').attr('disabled', true);
            }

            $('#btn-foto-bukti').show();
            $('#btn-lihat-bukti').hide();
            $('#check_foto').hide();

            if ($('#jenis_input').val() == "operasional") $('#tableDetail tr.row-detail').remove();
            
            $('#add_cash_admin').modal("show");
            $('.input_table, .btn_delete_row').show();
            $('.btn-save-admin').html('Tambah Aktivitas').show();
        }
        else if (type == "gudang"){
            $('#add_cash_gudang input').val("").attr('disabled', false);
            $('#jenis_input_gudang, #staff_id_gudang, #oc_transaksi_gudang').attr('disabled', false);
            $('#oc_transaksi_gudang').val(1).attr('disabled', false).trigger('change');
            $('#cgd_nominal').attr('disabled', true);
            $('.input_nominal').hide();
            $('#jenis_nominal').attr('disabled', false).val("");
            $("#oc_date_gudang").val(todayStr).attr('disabled', false);

            $('#add_cash_gudang .modal-title').html("Tambah Aktivitas Gudang");
            $('#staff_id_gudang').empty(null).attr('disabled', false);
            $('#customer_id').empty(null);
            $('#jenis_input_gudang').val("operasional").attr('disabled', false).trigger('change');
            autocompleteStaff('#staff_id_gudang', '#add_cash_gudang .modal-body');
            autocompleteCustomer('#customer_id', '#add_cash_gudang .modal-body');
            initCashGudangPengirimanSelect();
            clearCashGudangPengirimanSelect();
            
            if(sessionUser) {
                let option = new Option(sessionUser.staff_name, sessionUser.staff_id, true, true);
                $('#staff_id_gudang').empty().append(option).attr('disabled', false).trigger('change').attr('disabled', true);
            }
            $('.total_gudang').html("Rp 0");

            $('#btn-foto-bukti-gudang').show();
            $('#btn-lihat-bukti-gudang').hide();
            $('#check_foto_gudang').hide();

            if ($('#jenis_input_gudang').val() == "operasional") $('#tableDetailGudang tr.row-detail').remove();
            $('#add_cash_gudang').modal("show");
            $('.input_table, .btn_delete_row_gudang').show();
            $('.btn-save-gudang').html('Tambah Aktivitas').show();
        }
        else if (type == "armada"){
            $('#add_cash_armada input').val("").attr('disabled', false);
            $('#jenis_input_armada').attr('disabled', false).trigger('change');
            $('#oc_transaksi_armada').val(1).attr('disabled', false).show().trigger('change');
            $('#cc_id').empty(null).attr('disabled', false);
            $('#bank_account_armada').empty(null).attr('disabled', false);
            $('#add_cash_armada .modal-title').html("Tambah Aktivitas Armada");
            $('#customer_id_armada').empty(null).attr('disabled', false);
            $('#jenis_input_armada').val("operasional").attr('disabled', false).trigger('change');
            autocompleteCustomer('#customer_id_armada', '#add_cash_armada .modal-body');
            autocompleteCashCategory('#cc_id', '#add_cash_armada .modal-body');
            clearReturnDocSelect('#return_docs_armada');
            armadaSignedDetail = false; // input manual selalu mode lama
            $('.total_armada').html("Rp 0");
            $("#oc_date_armada").val(todayStr).attr('disabled', false);

            $('#btn-foto-bukti-armada').show();
            $('#btn-lihat-bukti-armada').hide();
            $('#check_foto_armada').hide();

            $('#tableDetailArmada tr.row-detail').remove();
            $('#add_cash_armada').modal("show");
            $('.input_table, .btn_delete_row_armada').show();
            $('.btn-save-armada').html('Tambah Aktivitas').show();

            if ($('#filter_customer_id').val()){
                let temp = $('#filter_customer_id').select2('data')[0];
                let option = new Option(temp.customer_notes, temp.customer_id, true, true);
                $(option).data('data', temp);
                $('#customer_id_armada').empty().append(option).attr('disabled',true).trigger('change');
            }
        }
        else if (type == "sales"){
            $('#add_cash_sales input').val("").attr('disabled', false);
            $('#jenis_input_sales').attr('disabled', false);
            $('#oc_transaksi_sales').val(1).attr('disabled', false).show().trigger('change');
            $('#add_cash_sales .modal-title').html("Tambah Aktivitas Sales");
            $('#staff_id_sales, #bank_account, #cc_id_sales').empty(null).attr('disabled', false);
            $('#jenis_input_sales').val("operasional").attr('disabled', false).trigger('change');
            $('#aksi_sales').val(1).attr('disabled', false).trigger('change');
            autocompleteStaffSales('#staff_id_sales', '#add_cash_sales .modal-body');
            autocompleteCashCategory('#cc_id_sales', '#add_cash_sales .modal-body');
            clearReturnDocSelect('#return_docs_sales');
            autocompleteRekening('#bank_account', '#add_cash_sales .modal-body');
            salesSignedDetail = false; // input manual selalu mode lama
            $('.total_sales').html("Rp 0");

            $('#btn-foto-bukti-sales').show();
            $('#btn-lihat-bukti-sales').hide();
            $('#check_foto_sales').hide();

            $('#tableDetailSales tr.row-detail').remove();
            $('#add_cash_sales').modal("show");
            $('.input_table, .btn_delete_row_sales').show();
            $('.btn-save-sales').html('Tambah Aktivitas').show();

            if ($('#filter_sales_id').val()){
                let temp = $('#filter_sales_id').select2('data')[0];
                let option = new Option(temp.staff_name, temp.staff_id, true, true);
                $(option).data('data', temp);
                $('#staff_id_sales').empty().append(option).attr('disabled',true).trigger('change');
            }
            $("#date_sales").val(todayStr).attr('disabled', false);
        }

        $('.is-invalid').removeClass('is-invalid');
        $('.is-invalids').removeClass('is-invalids');
        $('.cancel-btn').html('Batal');
    });

    $(document).on('change', '#oc_transaksi', function(){
        console.log($(this).val())
        if ($(this).val() == 1){
            $('#oc_nominal').val("").attr('disabled', false);
        } else {
            $('#oc_nominal').val(formatRupiahMinus(sisa_kas)).attr('disabled', false);
        }
    })

    $(document).on('change', '#oc_transaksi_gudang', function(){
        if ($(this).val() == 1){
            $('#oc_nominal_gudang').val("").attr('disabled', false);
        } else {
            $('#oc_nominal_gudang').val(formatRupiahMinus(sisa_kas)).attr('disabled', false);
        }
    })

    function autocompleteRows(res) {
        if (typeof res === 'string') {
            try { res = JSON.parse(res); } catch (e) { return []; }
        }
        return (res && res.data) ? res.data : [];
    }

    function fillNominalFromSaldo($input, saldo, onlyPositive) {
        var n = parseInt(saldo, 10);
        if (isNaN(n)) n = 0;
        if (onlyPositive && n <= 0) {
            $input.val('').attr('disabled', false);
            return;
        }
        $input.val(formatRupiahMinus(n)).attr('disabled', false);
    }

    function clearReturnDocSelect(sel) {
        var $el = $(sel);
        if ($el.hasClass('select2-hidden-accessible')) {
            $el.val(null).trigger('change');
        } else {
            $el.empty();
        }
    }

    function returnDocPayload(sel, idKey) {
        var docs = [];
        (($(sel).select2('data')) || []).forEach(function (row) {
            var no = String(row.id || row.text || '').trim();
            if (!no) return;
            docs.push({ id: String(row[idKey] || '').trim(), no: no });
        });
        return docs;
    }

    function fillReturnDocSelect(sel, docs, disabled) {
        var $el = $(sel);
        $el.empty();
        (docs || []).forEach(function (doc) {
            var no = String(doc.no || '').trim();
            if (!no) return;
            var opt = new Option(no, no, true, true);
            $(opt).data('data', { id: no, text: no, pengiriman_id: doc.id || '', penagihan_id: doc.id || '' });
            $el.append(opt);
        });
        $el.prop('disabled', !!disabled).trigger('change');
    }

    function initReturnDocSelect(sel, url, parent, extraData, placeholder) {
        var $el = $(sel);
        if ($el.hasClass('select2-hidden-accessible')) {
            $el.select2('destroy');
        }
        $el.select2({
            ajax: {
                url: url,
                dataType: 'json',
                type: 'post',
                delay: 250,
                data: function (params) {
                    return $.extend({
                        keyword: params.term,
                        _token: token
                    }, typeof extraData === 'function' ? extraData() : {});
                },
                processResults: function (data) {
                    return { results: data.data || [] };
                }
            },
            placeholder: placeholder,
            closeOnSelect: false,
            allowClear: true,
            width: '100%',
            dropdownParent: $(parent)
        });
    }

    function initPengirimanPengembalianSelect() {
        initReturnDocSelect('#return_docs_armada', '/autocompletePengirimanPengembalian', '#add_cash_armada .modal-body', function () {
            return {
                customer_id: $('#customer_id_armada').val() || '',
                cr_id: mode == 2 ? ($('#add_cash_armada').attr('cr_id') || '') : ''
            };
        }, 'Pilih No. Pengiriman');
    }

    function initPenagihanPengembalianSelect() {
        initReturnDocSelect('#return_docs_sales', '/autocompletePenagihanPengembalian', '#add_cash_sales .modal-body', function () {
            return {
                staff_id: $('#staff_id_sales').val() || '',
                cs_id: mode == 2 ? ($('#add_cash_sales').attr('cs_id') || '') : ''
            };
        }, 'Pilih No. Penagihan');
    }

    function toggleSalesPenagihanSelect() {
        var show = $('#jenis_input_sales').val() == 'saldo' && String($('#aksi_sales').val()) == '3';
        $('#add_cash_sales .pengembalian_docs').toggle(show);
        if (show) initPenagihanPengembalianSelect();
    }

    function fillArmadaNominalFromSaldo() {
        var jenis = $('#jenis_input_armada').val();
        if (mode != 1 || (jenis != 'saldo' && jenis != 'manajemen_saldo')) return;
        var customerId = $('#customer_id_armada').val();
        if (!customerId) {
            $('#oc_nominal_armada').val('').attr('disabled', false);
            return;
        }
        // Saldo diambil ulang: cache Select2 filter bisa basi. Respons autocomplete berupa teks JSON.
        $.ajax({
            url: '/autocompleteCustomer',
            method: 'post',
            dataType: 'json',
            data: { customer_id: customerId, _token: token },
            success: function (res) {
                var rows = autocompleteRows(res);
                var fresh = rows.find(function (r) { return String(r.customer_id) == String(customerId); }) || rows[0];
                fillNominalFromSaldo($('#oc_nominal_armada'), fresh ? fresh.customer_saldo : 0, jenis == 'manajemen_saldo');
            },
            error: function () {
                var temp = ($('#customer_id_armada').select2('data') || [])[0] || {};
                fillNominalFromSaldo($('#oc_nominal_armada'), temp.customer_saldo, jenis == 'manajemen_saldo');
            }
        });
    }

    function fillSalesNominalFromSaldo() {
        if (mode != 1 || $('#jenis_input_sales').val() != 'saldo') return;
        var aksi = String($('#aksi_sales').val() || '');
        if (aksi != '2' && aksi != '3') return;
        var staffId = $('#staff_id_sales').val();
        if (!staffId) {
            $('#oc_nominal_sales').val('').attr('disabled', false);
            return;
        }
        $.ajax({
            url: '/autocompleteStaffSales',
            method: 'post',
            dataType: 'json',
            data: { staff_id: staffId, _token: token },
            success: function (res) {
                var rows = autocompleteRows(res);
                var fresh = rows.find(function (r) { return String(r.staff_id) == String(staffId); }) || rows[0];
                fillNominalFromSaldo($('#oc_nominal_sales'), fresh ? fresh.staff_saldo : 0, aksi == '2');
            },
            error: function () {
                var temp = ($('#staff_id_sales').select2('data') || [])[0] || {};
                fillNominalFromSaldo($('#oc_nominal_sales'), temp.staff_saldo, aksi == '2');
            }
        });
    }

    $(document).on('change', '#customer_id_armada', function(){
        fillArmadaNominalFromSaldo();
        if ($('#jenis_input_armada').val() == "saldo") {
            clearReturnDocSelect('#return_docs_armada');
            initPengirimanPengembalianSelect();
        }
    })

    $(document).on('change', '#bank_account_armada, #oc_date_armada', function () {
        if ($('#jenis_input_armada').val() != "manajemen_saldo") return;
        if ($('#bank_account_armada').val()) {
            var temp = $('#bank_account_armada').select2('data')[0];
            var date = moment($('#oc_date_armada').val()).format('D MMM YYYY');
            $('#oc_notes_armada').val(`Setor ke bank ${temp.bank_kode} - ${date}`);
        } else {
            $('#oc_notes_armada').val("");
        }
    })

    $(document).on('change', '#aksi_sales', function(){
        if ($('#jenis_input_sales').val() == "saldo"){
            if ($('#filter_sales_id').val()){
                let temp = $('#filter_sales_id').select2('data')[0];
                let option = new Option(temp.staff_name, temp.staff_id, true, true);
                $(option).data('data', temp);
                $('#staff_id_sales').empty().append(option).attr('disabled',true);
            }
            if ($(this).val() == 2) {
                $('.banks').show();
                $('#oc_notes_sales').val("").attr('disabled', true);
                $('#bank_account').trigger('change');
            } else {
                $('.banks').hide();
                $('#oc_notes_sales').val("").attr('disabled', false);
            }
            if (($(this).val() == 2 || $(this).val() == 3) && $('#staff_id_sales').val()){
                fillSalesNominalFromSaldo();
            } else {
                $('#oc_nominal_sales').val("").attr('disabled', false);
            }
            toggleSalesPenagihanSelect();
        }
    })

    $(document).on('change', '#bank_account, #date_sales', function(){
        if ($('#bank_account').val()){
            var temp = $('#bank_account').select2('data')[0];
            var date = moment($('#date_sales').val()).format('D MMM YYYY');
            $('#oc_notes_sales').val(`Setor ke bank ${temp.bank_kode} - ${date}`);
        } else {
            $('#oc_notes_sales').val("");
        }
    })

    // Khusus untuk saldo di dompet Sales
    $(document).on('change', '#staff_id_sales', function(){
        if ($('#jenis_input_sales').val() == "saldo" && $('#aksi_sales').val() >= 2){
            fillSalesNominalFromSaldo();
        }
        if ($('#jenis_input_sales').val() == "saldo" && String($('#aksi_sales').val()) == "3") {
            clearReturnDocSelect('#return_docs_sales');
            initPenagihanPengembalianSelect();
        }
    })


    // Input nominal Operasional Gudang
    $(document).on('change', '#jenis_nominal', function() {
        if ($(this).val() == "manual"){
            $('#cgd_nominal').val("").attr('disabled', false);
            $('.input_nominal').show();
        }
        else if ($(this).val() == "" || $(this).val() == null || $(this).val() == "null") {
            $('.input_nominal').hide();
        }
        else {
            $('#cgd_nominal').val(formatRupiahMinus($(this).val())).attr('disabled', true);
            $('.input_nominal').hide();
        }
    })

    // No. Pengiriman yang sudah di tabel modal (belum/sudah save) tidak boleh muncul lagi di dropdown.
    function cashGudangPengirimanExcludeKeys() {
        var keys = [];
        (items || []).forEach(function (row) {
            if (row.cgd_notes) keys.push(String(row.cgd_notes));
            if (row.ref_shipment_id) keys.push(String(row.ref_shipment_id));
        });
        return keys;
    }

    function initCashGudangPengirimanSelect() {
        autocompletePengirimanPmo(
            '#cgd_notes',
            '#add_cash_gudang .modal-body',
            '#customer_id',
            cashGudangPengirimanExcludeKeys
        );
        // Tanpa armada: field No. Pengiriman dikunci (list kosong dari server/transport).
        var hasArmada = !!$('#customer_id').val();
        $('#cgd_notes').prop('disabled', !hasArmada);
    }

    function clearCashGudangPengirimanSelect() {
        var $ship = $('#cgd_notes');
        $ship.val(null).empty().trigger('change');
    }

    // Ganti armada → clear No. Pengiriman + re-init Select2 (hindari cache ajax list armada lama).
    $(document).on('change', '#add_cash_gudang #customer_id', function(){
        clearCashGudangPengirimanSelect();
        initCashGudangPengirimanSelect();
    })

    $(document).on('change', '#filter_customer_id', function(){
        refreshCashArmada();
    })
    $(document).on('change', '#filter_sales_id', function(){
        refreshCashSales();
    })
    
    function inisialisasi() {
        if ($.fn.DataTable.isDataTable('#tableCash')) {
            reloadCashOperationalTable();
            return;
        }

        var column = [
            cashControlColumn(),
            { data: 'date', className: 'col-cash-nowrap', width: '8%' },
            { data: 'status_text', width: '9%' },
            personColumn(),
            notesColumn(),
            refPaymentNumberColumn(),
            refShipmentColumn(),
            { data: 'debit_text', className: 'text-end col-cash-nowrap', width: '9%' },
            { data: 'credit_text', className: 'text-end col-cash-nowrap', width: '9%' },
            {
                data: 'cash_saldo',
                createdCell: function (cell, saldo, row) {
                    if (Number(row.status) === 2 && saldo != null) {
                        cell.title = row.cash_accepted_at ? 'ACC: ' + row.cash_accepted_at : 'Saldo sebelum pencatatan waktu ACC';
                    }
                },
                className: 'text-end col-cash-nowrap',
                width: '9%',
                defaultContent: '',
                render: function (saldo, _type, row) {
                    if (parseInt(row.status, 10) !== 2 || saldo === null || saldo === undefined || saldo === '') {
                        return '';
                    }
                    return 'Rp ' + formatRupiahMinus(saldo);
                },
            },
            { data: 'created_by_name', width: '6%', defaultContent: '-', render: function (data) { return typeof renderCreatedByName === 'function' ? renderCreatedByName(data) : data; } },
            { data: 'acc_by_name', width: '6%', defaultContent: '-' },
            {
                data: 'action',
                className: 'op-col-aksi text-center align-middle',
                width: '150px',
                render: function (data) {
                    return '<div class="op-aksi-inner">' + (data || '') + '</div>';
                }
            },
        ];
        var searchText = getCashSearchText();

        table = $('#tableCash').DataTable({
            destroy: true,
            autoWidth: false,
            processing: true,
            serverSide: true,
            deferRender: true,
            bFilter: true,
            sDom: 'fBtlpi',
            lengthMenu: [10, 25, 50, 100],
            pageLength: 10,
            ordering: false,
            searching: true,
            searchDelay: 400,
            responsive: false,
            language: {
                search: ' ',
                sLengthMenu: '_MENU_',
                searchPlaceholder: searchText,
                info: "_START_ - _END_ of _TOTAL_ items",
                processing: '<div class="d-flex align-items-center gap-2"><span class="spinner-border spinner-border-sm text-primary" role="status" aria-hidden="true"></span><span>Memuat data...</span></div>',
                paginate: {
                    next: '<i class="fa fa-angle-right"></i>',
                    previous: '<i class="fa fa-angle-left"></i>'
                },
            },
            columns: column,
            ajax: function (data, callback) {
                cashOperasionalAjax(data, callback);
            },
            initComplete: function () {
                var $filter = $('#tableCash_wrapper .dataTables_filter');
                if ($('#tableSearch').length) {
                    $filter.appendTo('#tableSearch');
                } else if ($('.search-input').length) {
                    $filter.appendTo('.search-input');
                }
                if (!$filter.find('label i.fa-search').length) {
                    $filter.find('label').prepend('<i class="fa fa-search"></i> ');
                }
                hideCashSkeleton();
            },
            drawCallback: function () {
                if (typeof feather !== 'undefined') feather.replace();
                expandCashOperationalChildRows();
                openCashFromDashboardLink();
            },
        });

        syncRefPaymentNumberColumn();

        $('#tableCash')
            .off('preXhr.dt.cashLoad xhr.dt.cashLoad')
            .on('preXhr.dt.cashLoad', function () {
                beginCashTableLoad();
            })
            .on('xhr.dt.cashLoad', function () {
                if (cashTableReady) {
                    setCashTableLoading(false);
                }
            });
    }

    function refreshCashAdmin() {
        refreshCashTable();
    }

    function refreshCashGudang() {
        refreshCashTable();
    }

    function refreshCashArmada() {
        refreshCashTable();
    }

    function refreshCashSales() {
        refreshCashTable();
    }

    /** Dari dashboard: /operationalCash?[ca_id|cg_id|cr_id|cs_id]=... — pakai tombol view yang sama seperti klik manual. */
    function openCashFromDashboardLink() {
        try {
            if (!table || !cashPendingDeepLink) {
                return;
            }
            var target = cashPendingDeepLink;
            if (type !== target.type) {
                if ($('#cashType option[value="' + target.type + '"]').length) {
                    $('#cashType').val(target.type).trigger('change');
                }
                return;
            }

            var params = new URLSearchParams(window.location.search);
            var stripParamFromUrl = function () {
                params.delete(target.idKey);
                var q = params.toString();
                window.history.replaceState(
                    {},
                    "",
                    window.location.pathname + (q ? "?" + q : "")
                );
                cashPendingDeepLink = null;
            };

            var $btn = $('#tableCash tbody ' + target.btn + '[data-id="' + target.id + '"]').first();
            if ($btn.length) {
                $btn.trigger('click');
                stripParamFromUrl();
            }
        } catch (err) {
            console.warn("openCashFromDashboardLink", err);
        }
    }

    function opCashRowDirection(rowData) {
        if (!rowData) return 'out';
        var debitDigits = String(rowData.debit_text || '').replace(/<[^>]*>/g, '').replace(/[^0-9]/g, '');
        var creditDigits = String(rowData.credit_text || '').replace(/<[^>]*>/g, '').replace(/[^0-9]/g, '');
        var debitNum = parseInt(debitDigits, 10) || 0;
        var creditNum = parseInt(creditDigits, 10) || 0;
        if (debitNum > 0 && creditNum === 0) return 'in';
        if (creditNum > 0 && debitNum === 0) return 'out';
        if (type === 'armada') return parseInt(rowData.cr_type, 10) === 1 ? 'in' : 'out';
        if (type === 'gudang') return parseInt(rowData.cg_type, 10) === 1 ? 'in' : 'out';
        if (type === 'admin') return parseInt(rowData.ca_type, 10) === 1 ? 'in' : 'out';
        if (type === 'sales') {
            var csType = parseInt(rowData.cs_type, 10) || 0;
            var csAksi = parseInt(rowData.cs_aksi, 10) || 0;
            var csTrx = parseInt(rowData.cs_transaction, 10) || 0;
            return ((csType === 1 && csAksi === 1) || (csType === 2 && csTrx === 1)) ? 'in' : 'out';
        }
        return 'out';
    }

    function opCashChildColWidths() {
        var $ths = $('#tableCash thead th:visible');
        if ($ths.length < 7) {
            return ['72px', '104px', '310px', '135px', '135px', 'auto', '140px'];
        }
        var widths = [];
        var masukIdx = -1;
        $ths.each(function (idx) {
            widths.push(this.getBoundingClientRect().width);
            if (masukIdx === -1 && $(this).text().trim().toLowerCase() === 'masuk') {
                masukIdx = idx;
            }
        });
        if (masukIdx < 3 || masukIdx >= widths.length - 1) {
            masukIdx = Math.min(5, widths.length - 2);
        }
        var keluarIdx = masukIdx + 1;
        var indentShift = 44;
        var indentW = widths[0] + indentShift;
        var tglW = widths[1];
        var noteW = 0;
        for (var i = 2; i < masukIdx; i++) noteW += widths[i];
        noteW = Math.max(120, noteW - indentShift);
        var masukW = widths[masukIdx];
        var keluarW = widths[keluarIdx];

        var aksiW = widths[widths.length - 1] || 150;
        var spacerW = 0;
        for (var j = keluarIdx + 1; j < widths.length - 1; j++) spacerW += widths[j];

        return [
            indentW.toFixed(2) + 'px',
            tglW.toFixed(2) + 'px',
            noteW.toFixed(2) + 'px',
            masukW.toFixed(2) + 'px',
            keluarW.toFixed(2) + 'px',
            spacerW.toFixed(2) + 'px',
            aksiW.toFixed(2) + 'px',
        ];
    }

    function opCashChildColgroupHtml() {
        var cols = opCashChildColWidths();
        return '<colgroup>' + cols.map(function (c) { return '<col style="width:' + c + '">'; }).join('') + '</colgroup>';
    }

    function opCashDetailItemHtml(dateStr, notesHtml, dir, amountText) {
        var inHtml = dir === 'in' ? amountText : '';
        var outHtml = dir === 'out' ? amountText : '';
        return '<tr>' +
            '<td></td>' +
            '<td class="op-ch-date">' + (dateStr || '') + '</td>' +
            '<td class="op-ch-note">' + (notesHtml || '') + '</td>' +
            '<td class="op-ch-money op-ch-money--in">' + inHtml + '</td>' +
            '<td class="op-ch-money op-ch-money--out">' + outHtml + '</td>' +
            '<td></td>' +
            '<td class="op-ch-sticky-pad"></td>' +
            '</tr>';
    }

    function opCashDetailTotalHtml(dir, amountText) {
        var inHtml = dir === 'in' ? amountText : '';
        var outHtml = dir === 'out' ? amountText : '';
        return '<tr class="op-ch-total">' +
            '<td></td>' +
            '<td></td>' +
            '<td class="op-ch-note">Total</td>' +
            '<td class="op-ch-money op-ch-money--in">' + inHtml + '</td>' +
            '<td class="op-ch-money op-ch-money--out">' + outHtml + '</td>' +
            '<td></td>' +
            '<td class="op-ch-sticky-pad"></td>' +
            '</tr>';
    }

    function opCashWrapChildShell(rowsHtml) {
        return '<div class="op-child-wrap"><table class="op-child-table">' +
            opCashChildColgroupHtml() +
            '<tbody>' + rowsHtml + '</tbody></table></div>';
    }

    function format(detailData, dir) {
        if (!detailData || detailData.length === 0) {
            return `
                <div class="p-3">
                    <em class="text-muted">Tidak ada detail</em>
                </div>
            `;
        }

        var dDir = dir || 'out';
        let total = 0;
        let dateStr = detailData.ca_date ? moment(detailData.ca_date).format('D MMM YYYY') : '';

        let html = '';
        detailData.forEach((d) => {
            var n = parseInt(d.cad_nominal, 10) || 0;
            total += n;
            html += opCashDetailItemHtml(dateStr, d.cad_notes || '', dDir, `Rp ${formatRupiahMinus(n)}`);
        });

        html += opCashDetailTotalHtml(dDir, `Rp ${formatRupiahMinus(total)}`);
        return opCashWrapChildShell(html);
    }

    function formatGudang(detailData, dir) {
        if (!detailData || detailData.length === 0) {
            return `
                <div class="p-3">
                    <em class="text-muted">Tidak ada detail</em>
                </div>
            `;
        }

        var dDir = dir || 'out';
        let total = 0;
        var dateStr = detailData.cg_date ? moment(detailData.cg_date).format('D MMM YYYY') : '';

        let html = '';
        detailData.forEach((d) => {
            var n = parseInt(d.cgd_nominal, 10) || 0;
            total += n;
            // Tampilkan no. dokumen (cgd_notes = pengiriman_no, mis. 00041/FLMNT/10/2026).
            // ref_shipment_id = id internal PMO (angka) — jangan dipakai sebagai label.
            var pengiriman = (d.cgd_notes || d.ref_shipment_id || '').toString().trim();
            var notesHtml = (d.customer_notes || '') +
                (pengiriman ? `<span class="text-dark ms-2"><span class="fw-semibold me-1">No. Pengiriman</span>${$('<div>').text(pengiriman).html()}</span>` : '');

            html += opCashDetailItemHtml(dateStr, notesHtml, dDir, `Rp ${formatRupiahMinus(n)}`);
        });

        html += opCashDetailTotalHtml(dDir, `Rp ${formatRupiahMinus(total)}`);
        return opCashWrapChildShell(html);
    }
    /** Child signed +/− hanya untuk baris External API (ref_payment_id). Manual tetap Rp biasa. */
    function formatApiSignedDetailLine(notes, amount, typeVal, dateStr) {
        var n = parseInt(amount, 10) || 0;
        var isKeluar = parseInt(typeVal, 10) === 2 || parseInt(typeVal, 10) === 3;
        var label = isKeluar ? '−' : '+';
        var typeName = parseInt(typeVal, 10) === 1 ? 'Masuk' : (parseInt(typeVal, 10) === 3 ? 'Keluar 1' : 'Keluar');
        return opCashDetailItemHtml(
            dateStr,
            `<span class="fw-semibold text-dark me-1">${typeName}</span>${notes || ''}`,
            isKeluar ? 'out' : 'in',
            `${label} Rp ${formatRupiahMinus(Math.abs(n))}`
        );
    }

    function formatArmada(detailData, isApiRow, dir) {
        if (!detailData || detailData.length === 0) {
            return `
                <div class="p-3">
                    <em class="text-muted">Tidak ada detail</em>
                </div>
            `;
        }

        var dDir = dir || 'out';
        let total = 0;
        let html = '';
        const dateStr = moment(detailData.cr_date).format('D MMM YYYY');

        detailData.forEach((d) => {
            var n = parseInt(d.crd_nominal, 10) || 0;
            if (isApiRow) {
                total += (parseInt(d.crd_type, 10) === 2 || parseInt(d.crd_type, 10) === 3) ? -n : n;
                html += formatApiSignedDetailLine(d.crd_notes, n, d.crd_type, dateStr);
                return;
            }
            total += n;
            html += opCashDetailItemHtml(dateStr, d.crd_notes || '', dDir, `Rp ${formatRupiahMinus(n)}`);
        });

        var totalDir = isApiRow ? (total < 0 ? 'out' : 'in') : dDir;
        var totalLabel = isApiRow
            ? `${total < 0 ? '−' : '+'} Rp ${formatRupiahMinus(Math.abs(total))}`
            : `Rp ${formatRupiahMinus(total)}`;

        html += opCashDetailTotalHtml(totalDir, totalLabel);
        return opCashWrapChildShell(html);
    }
    function formatSales(detailData, isApiRow, dir) {
        if (!detailData || detailData.length === 0) {
            return `
                <div class="p-3">
                    <em class="text-muted">Tidak ada detail</em>
                </div>
            `;
        }

        var dDir = dir || 'out';
        let total = 0;
        let html = '';
        const dateStr = moment(detailData.cs_date).format('D MMM YYYY');

        detailData.forEach((d) => {
            var n = parseInt(d.csd_nominal, 10) || 0;
            if (isApiRow) {
                total += (parseInt(d.csd_type, 10) === 2 || parseInt(d.csd_type, 10) === 3) ? -n : n;
                html += formatApiSignedDetailLine(d.csd_notes, n, d.csd_type, dateStr);
                return;
            }
            total += n;
            html += opCashDetailItemHtml(dateStr, d.csd_notes || '', dDir, `Rp ${formatRupiahMinus(n)}`);
        });

        var totalDir = isApiRow ? (total < 0 ? 'out' : 'in') : dDir;
        var totalLabel = isApiRow
            ? `${total < 0 ? '−' : '+'} Rp ${formatRupiahMinus(Math.abs(total))}`
            : `Rp ${formatRupiahMinus(total)}`;

        html += opCashDetailTotalHtml(totalDir, totalLabel);
        return opCashWrapChildShell(html);
    }

    function syncOpCashChildAlign() {
        var cols = opCashChildColWidths();
        $('#tableCash .op-child-table colgroup').each(function () {
            $(this).find('col').each(function (idx) {
                if (cols[idx]) $(this).css('width', cols[idx]);
            });
        });
    }

    $(window).off('resize.opCashChild').on('resize.opCashChild', syncOpCashChildAlign);

    $('#tableCash tbody').on('click', 'td.dt-control', function () {
        let tr = $(this).closest('tr');
        let row = table.row(tr);
        let $icon = $(this).find('i.fe');

        if (row.child.isShown()) {
            row.child.hide();
            tr.removeClass('shown');
            $icon.removeClass('fe-minus-circle').addClass('fe-plus-circle');
            return;
        }

        let rowData = row.data();
        let detail = rowData.detail ?? null;
        if (!detail || !detail.length) return;
        let dir = opCashRowDirection(rowData);

        if (type == "admin") {
            detail.ca_date = rowData.ca_date;
            row.child(format(detail, dir)).show();
        }
        else if (type == "gudang") {
            detail.cg_date = rowData.cg_date;
            row.child(formatGudang(detail, dir)).show();
        }
        else if (type == "armada") {
            detail.cr_date = rowData.cr_date;
            // Signed child hanya bila baris dari External API.
            row.child(formatArmada(detail, !!rowData.ref_payment_id, dir)).show();
        }
        else if (type == "sales") {
            detail.cs_date = rowData.cs_date;
            row.child(formatSales(detail, !!rowData.ref_payment_id, dir)).show();
        }
        tr.addClass('shown');
        $icon.removeClass('fe-plus-circle').addClass('fe-minus-circle');
        syncOpCashChildAlign();
    });

    // -------------- ROW DETAIL ADMIN --------------
    $(document).on('click', '.btn-add-catatan', function(){
        $('.is-invalid').removeClass('is-invalid');
        $('.is-invalids').removeClass('is-invalids');
        var valid=1;
        $("#add_cash_admin .fill_catatan").each(function(){
            if($(this).val()==null||$(this).val()=="null"||$(this).val()==""){
                valid=-1;
                $(this).addClass('is-invalid');
            }
        });

        if(valid==-1){
            notifikasi('error', "Gagal Insert", 'Silahkan cek kembali inputan anda');
            ResetLoadingButton('.btn-save-admin', mode == 1?"Tambah Aktivitas" : "Update Aktivitas"); 
            return false;
        };

        var data  = {
            "cad_notes": $('#cad_notes').val(),
            "cad_nominal": convertToAngkaMinus($('#cad_nominal').val()),
        };
        pgPopupTableInsert(items, data);

        var total = 0;
        items.forEach(element => {
            total += element.cad_nominal;
        });
        $('.total').html(`Rp ${formatRupiahMinus(total)}`)

        addRow();
        pgPopupTableScrollToEdge($('#tableDetail').closest('.pg-popup-table-scroll'));

        $('#cad_notes').val("");
        $('#cad_nominal').val("");
    })

    function addRow() {
        $('#tableDetail tbody').html("");
        if (items.length === 0) {
            $('#tableDetail tbody').html('<tr class="pg-popup-table-empty"><td colspan="4">Belum ada aktivitas. Tambahkan lewat form di atas.</td></tr>');
        }
        items.forEach((e, index) => {
            $('#tableDetail tbody').append(`
                <tr class="row-detail" data-id="${index}">
                    <td>${index+1}</td>
                    <td>${e.cad_notes}</td>
                    <td class="text-end">Rp ${formatRupiahMinus(e.cad_nominal)}</td>
                    <td class="text-center align-middle col-aksi">
                        ${mode === 3 ? '' : `
                        <a class="p-2 btn-action-icon btn_delete_row mx-auto"  href="javascript:void(0);">
                                <i class="fe fe-trash-2"></i>
                        </a>`}
                    </td>
                </tr>
            `);
        });
        $('#tableDetail').toggleClass('is-view-mode', mode === 3);
        $('#tableDetail thead .col-aksi').text(mode === 3 ? '' : 'Aksi');
    }

    $(document).on("click", ".btn_delete_row", function() {
        let row = $(this).closest("tr");
        let index = row.data("id");

        items.splice(index, 1);

        var total = 0;
        items.forEach(element => {
            total += element.cad_nominal;
        });
        $('.total').html(`Rp ${formatRupiahMinus(total)}`)

        addRow();
    });

    $(document).on("click",".btn-save-admin",function(){
        LoadingButton(this);
        $('.is-invalid').removeClass('is-invalid');
        $('.is-invalids').removeClass('is-invalids');

        var url = "";
        var valid=1;
        var jenis_input = $('#jenis_input').val();

        $("#add_cash_admin .fill").each(function(){
            if (jenis_input == "saldo"){
                if($(this).val()==null||$(this).val()=="null"||$(this).val()==""){
                    if ($(this).hasClass('saldos')){
                        valid=-1;
                        $(this).addClass('is-invalid');
                    }
                }
            }
            else if (jenis_input == "operasional"){
                if($(this).val()==null||$(this).val()=="null"||$(this).val()==""){
                    if ($(this).hasClass('operasional')){
                        valid=-1;
                        $(this).addClass('is-invalid');
                    }
                }
            } 
            else {
                if($(this).val()==null||$(this).val()=="null"||$(this).val()==""){
                    valid=-1;
                    $(this).addClass('is-invalid');
                }
            }
        });

        if(valid==-1){
            notifikasi('error', "Gagal Insert", 'Silahkan cek kembali inputan anda');
            ResetLoadingButton('.btn-save-admin', mode == 1?"Tambah Aktivitas" : "Update Aktivitas");
            return false;
        };

        if (($('#bukti').val() == ""|| $('#bukti').val() == null || $('#bukti').val() == "null") && jenis_input == "operasional"){
            notifikasi('error', "Gagal Insert", 'Harus ada 1 bukti foto');
            ResetLoadingButton('.btn-save-admin', mode == 1?"Tambah Aktivitas" : "Update Aktivitas");
            return false;
        }

        if ($("#tableDetail tbody tr").length == 0 && jenis_input == "operasional") {
            notifikasi('error', "Gagal Insert", 'Minimal input 1 aktivitas');
            ResetLoadingButton('.btn-save-admin', mode == 1?"Tambah Aktivitas" : "Update Aktivitas"); 
            return false;
        }

        // GitHub #99 (2026-09-01): blokir "Sisa kas tidak mencukupi" DIHAPUS. Aktivitas
        // operasional di sini cuma PENGAJUAN (status 1 = "Sedang Diajukan"); kas baru benar-benar
        // keluar saat ACC (acceptCashAdmin/acceptCashGudang). Selain salah waktu, `sisa_kas` yang
        // dipakai di sini adalah total SELURUH staff/gudang sepanjang waktu (lihat
        // CashAdmin::getCashAdmin()/CashGudang::getCashGudang()), bukan angka milik staff yang
        // sedang difilter di tabel — jadi kelebihan pakai di satu gudang ikut mengunci gudang
        // lain. Blokir ini juga cuma ada di sisi JS (tidak ada guard server), dan PM sudah
        // memutuskan 2026-08-05 saldo minus memang diizinkan (guard kembar di Kas Sales sudah
        // dimatikan lebih dulu, lihat blok komentar di handler .btn-save-sales).

        if (type == "admin"){
            param = {
                ca_date: $('#oc_date').val(),
                staff_id:$('#staff_id').val(),
                ca_notes: $('#oc_notes').val(),
                ca_nominal: convertToAngkaMinus($('#oc_nominal').val()),
                oc_transaksi: $('#oc_transaksi').val(),
                ca_type: jenis_input == "saldo" ? 1 : 2,
                jenis_input: jenis_input,
                photo:$('#bukti').val(),
                items: JSON.stringify(items),
                _token:token
            };

            if (mode == 1) url = "/insertCashAdmin";
            else if (mode == 2) {
                url = "/updateCashAdmin";
                param.ca_id = $('#add_cash_admin').attr("ca_id");
            }
        }
        else if (type == "gudang"){
            param = {
                staff_id:$('#staff_id').val(),
                cg_notes:$('#oc_notes').val(),
                cg_nominal:convertToAngkaMinus($('#oc_nominal').val()),
                _token:token
            };
            if (mode == 1) url = "/insertCashGudang";
            else if (mode == 2) {
                url = "/updateCashGudang";
                param.cg_id = $('#add_cash_admin').attr("cg_id");
            }
        }
        else if (type == "armada"){
            url ="/insertCashAdmin";
            param = {
                staff_id:$('#staff_id').val(),
                ca_notes:$('#oc_notes').val(),
                ca_nominal:convertToAngkaMinus($('#oc_nominal').val()),
                _token:token
            };
        }

        LoadingButton($(this));
        $.ajax({
            url:url,
            data: param,
            method:"post",
            headers: {
                'X-CSRF-TOKEN': token
            },
            success:function(e){      
                ResetLoadingButton(".btn-save-admin", mode == 1?"Tambah Aktivitas" : "Update Aktivitas");      
                afterInsert();
            },
            error:function(e){
                ResetLoadingButton(".btn-save-admin", mode == 1?"Tambah Aktivitas" : "Update Aktivitas");
                if (handlePermissionError(e)) return;
                console.log(e);
            }
        });
    });

    // -------------- ROW DETAIL GUDANG --------------
    $(document).on('click', '.btn-add-gudang', function(){
        $('.is-invalid').removeClass('is-invalid');
        $('.is-invalids').removeClass('is-invalids');
        var valid=1;
        $("#add_cash_gudang .fill_catatan").each(function(){
            if($(this).val()==null||$(this).val()=="null"||$(this).val()==""){
                valid=-1;
                $(this).addClass('is-invalid');
            }
        });

        if($('#customer_id').val()==null||$('#customer_id').val()=="null"||$('#customer_id').val()==""){
            valid=-1;
            $('#row-gudang .select2-selection--single').addClass('is-invalids');
        }

        if(!$('#cgd_notes').val()){
            valid=-1;
            $('#row-pengiriman .select2-selection--single').addClass('is-invalids');
        }

        if(valid==-1){
            notifikasi('error', "Gagal Insert", 'Silahkan cek kembali inputan anda');
            ResetLoadingButton('.btn-save-gudang', mode == 1?"Tambah Aktivitas" : "Update Aktivitas"); 
            return false;
        };

        var temp = $('#customer_id').select2("data")[0];
        var shipRow = ($('#cgd_notes').select2('data') || [])[0] || {};
        var pengirimanNo = $('#cgd_notes').val() || '';
        // ref_shipment_id = id PMO bila ada; else No. Pengiriman. Kolom nullable — kosong di baris non-pengiriman.
        var refShipment = (shipRow.pengiriman_id != null && String(shipRow.pengiriman_id) !== '')
            ? String(shipRow.pengiriman_id)
            : pengirimanNo;

        // Satu No. Pengiriman tidak boleh dobel dalam dokumen yang sama (server juga guard vs DB).
        if (items.some(function (row) {
            return (refShipment && String(row.ref_shipment_id || '') === String(refShipment))
                || (pengirimanNo && String(row.cgd_notes || '') === String(pengirimanNo));
        })) {
            notifikasi('error', 'Gagal Insert', 'No. Pengiriman "' + pengirimanNo + '" sudah ada di daftar baris ini.');
            return false;
        }

        var data  = {
            "customer_id": $('#customer_id').val(),
            "customer_notes": temp.customer_notes,
            "cgd_notes": pengirimanNo,
            "ref_shipment_id": refShipment,
            "cgd_nominal": convertToAngkaMinus($('#cgd_nominal').val()),
        };
        pgPopupTableInsert(items, data);

        var total = 0;
        items.forEach(element => {
            total += element.cgd_nominal;
        });
        $('.total_gudang').html(`Rp ${formatRupiahMinus(total)}`)

        addRowGudang();
        pgPopupTableScrollToEdge($('#tableDetailGudang').closest('.pg-popup-table-scroll'));

        $('#customer_id').val(null).empty().trigger('change');
        clearCashGudangPengirimanSelect();
        initCashGudangPengirimanSelect();
        $('#cgd_nominal').val("").attr('disabled', true);
        $('.input_nominal').hide();
        $('#jenis_nominal').val("").trigger('change');
    })

    function addRowGudang() {
        $('#tableDetailGudang tbody').html("");
        if (items.length === 0) {
            $('#tableDetailGudang tbody').html('<tr class="pg-popup-table-empty"><td colspan="5">Belum ada aktivitas. Tambahkan lewat form di atas.</td></tr>');
        }
        console.log(items);
        items.forEach((e, index) => {
            $('#tableDetailGudang tbody').append(`
                <tr class="row-detail" data-id="${index}">
                    <td>${index+1}</td>
                    <td>${e.customer_notes}</td>
                    <td>${e.cgd_notes}</td>
                    <td class="text-end">Rp ${formatRupiahMinus(e.cgd_nominal)}</td>
                    <td class="text-center align-middle col-aksi">
                        ${mode === 3 ? '' : `
                        <a class="p-2 btn-action-icon btn_delete_row_gudang mx-auto"  href="javascript:void(0);">
                                <i class="fe fe-trash-2"></i>
                        </a>`}
                    </td>
                </tr>
            `);
        });
        $('#tableDetailGudang').toggleClass('is-view-mode', mode === 3);
        $('#tableDetailGudang thead .col-aksi').text(mode === 3 ? '' : 'Aksi');
    }

    $(document).on("click", ".btn_delete_row_gudang", function() {
        let row = $(this).closest("tr");
        let index = row.data("id");

        items.splice(index, 1);

        var total = 0;
        items.forEach(element => {
            total += element.cgd_nominal;
        });
        console.log(total);
        $('.total_gudang').html(`Rp ${formatRupiahMinus(total)}`)

        addRowGudang();
    });

    $(document).on("click",".btn-save-gudang",function(){
        LoadingButton(this);
        $('.is-invalid').removeClass('is-invalid');
        $('.is-invalids').removeClass('is-invalids');

        var url = "";
        var valid=1;
        var jenis_input = $('#jenis_input_gudang').val();

        $("#add_cash_gudang .fill").each(function(){
            if (jenis_input == "saldo"){
                if($(this).val()==null||$(this).val()=="null"||$(this).val()==""){
                    if ($(this).hasClass("saldos")){
                        valid=-1;
                        $(this).addClass('is-invalid');
                    }
                }
            }
            else if (jenis_input == "operasional"){
                if($(this).val()==null||$(this).val()=="null"||$(this).val()==""){
                    if ($(this).hasClass('operasional')){
                        valid=-1;
                        $(this).addClass('is-invalid');
                    }
                }
            } 
            else {
                if($(this).val()==null||$(this).val()=="null"||$(this).val()==""){
                    valid=-1;
                    $(this).addClass('is-invalid');
                }
            }
        });

        if($('#staff_id_gudang').val()==null||$('#staff_id_gudang').val()=="null"||$('#staff_id_gudang').val()==""){
            valid=-1;
            $('#staff_id_gudang').next('.select2-container').find('.select2-selection--single').addClass('is-invalids');
        }

        if(valid==-1){
            notifikasi('error', "Gagal Insert", 'Silahkan cek kembali inputan anda');
            ResetLoadingButton('.btn-save-gudang', mode == 1?"Tambah Aktivitas" : "Update Aktivitas");
            return false;
        };

        if (($('#bukti_gudang').val() == ""|| $('#bukti_gudang').val() == null || $('#bukti_gudang').val() == "null") && jenis_input == "operasional"){
            notifikasi('error', "Gagal Insert", 'Harus ada 1 bukti foto');
            ResetLoadingButton('.btn-save-gudang', mode == 1?"Tambah Aktivitas" : "Update Aktivitas");
            return false;
        }

        if ($("#tableDetailGudang tbody tr").length == 0 && jenis_input == "operasional") {
            notifikasi('error', "Gagal Insert", 'Minimal input 1 armada');
            ResetLoadingButton('.btn-save-gudang', mode == 1?"Tambah Aktivitas" : "Update Aktivitas"); 
            return false;
        }

        // GitHub #99 (2026-09-01): blokir "Sisa kas tidak mencukupi" DIHAPUS. Aktivitas
        // operasional di sini cuma PENGAJUAN (status 1 = "Sedang Diajukan"); kas baru benar-benar
        // keluar saat ACC (acceptCashAdmin/acceptCashGudang). Selain salah waktu, `sisa_kas` yang
        // dipakai di sini adalah total SELURUH staff/gudang sepanjang waktu (lihat
        // CashAdmin::getCashAdmin()/CashGudang::getCashGudang()), bukan angka milik staff yang
        // sedang difilter di tabel — jadi kelebihan pakai di satu gudang ikut mengunci gudang
        // lain. Blokir ini juga cuma ada di sisi JS (tidak ada guard server), dan PM sudah
        // memutuskan 2026-08-05 saldo minus memang diizinkan (guard kembar di Kas Sales sudah
        // dimatikan lebih dulu, lihat blok komentar di handler .btn-save-sales).

        param = {
            cg_date: $('#oc_date_gudang').val(),
            staff_id:$('#staff_id_gudang').val(),
            cg_notes: $('#oc_notes_gudang').val(),
            cg_nominal: convertToAngkaMinus($('#oc_nominal_gudang').val()),
            oc_transaksi: $('#oc_transaksi_gudang').val(),
            cg_type: jenis_input == "saldo" ? 1 : 2,
            jenis_input: jenis_input,
            photo:$('#bukti_gudang').val(),
            items: JSON.stringify(items),
            _token:token
        };
        if (mode == 1) url = "/insertCashGudang";
        else if (mode == 2) {
            url = "/updateCashGudang";
            param.cg_id = $('#add_cash_gudang').attr("cg_id");
        }

        LoadingButton($(this));
        $.ajax({
            url:url,
            data: param,
            method:"post",
            headers: {
                'X-CSRF-TOKEN': token
            },
            success:function(e){
                if (typeof e === "object"){
                    notifikasi('error', e.header, e.message);
                    ResetLoadingButton(".btn-save-gudang", mode == 1?"Tambah Aktivitas" : "Update Aktivitas");
                    return false;
                } else {
                    ResetLoadingButton(".btn-save-gudang", mode == 1?"Tambah Aktivitas" : "Update Aktivitas");
                    afterInsert();
                }
            },
            error:function(e){
                ResetLoadingButton(".btn-save-gudang", mode == 1?"Tambah Aktivitas" : "Update Aktivitas");
                if (handlePermissionError(e)) return;
                console.log(e);
            }
        });
    });

    // -------------- ROW DETAIL ARMADA --------------
    $(document).on('click', '.btn-add-armada', function(){
        $('.is-invalid').removeClass('is-invalid');
        $('.is-invalids').removeClass('is-invalids');
        var valid=1;
        $("#add_cash_armada .fill_catatan").each(function(){
            if($(this).val()==null||$(this).val()=="null"||$(this).val()==""){
                valid=-1;
                $(this).addClass('is-invalid');
                console.log(this);
            }
        });

        if(valid==-1){
            notifikasi('error', "Gagal Insert", 'Silahkan cek kembali inputan anda');
            ResetLoadingButton('.btn-save-armada', mode == 1?"Tambah Aktivitas" : "Update Aktivitas"); 
            return false;
        };

        var temp = $('#cc_id').select2('data')[0];
        var newType = 0;
        if (temp.cc_type == "Masuk") newType = 1;
        else if (temp.cc_type == "Keluar") newType = 2;
        else if (temp.cc_type == "Keluar 1") newType = 3;
        var firstType = items.length > 0 ? items[0].crd_type : null;

        var data = {
            crd_type: newType,
            crd_notes: temp.cc_name,
            crd_nominal: convertToAngkaMinus($('#crd_nominal').val()),
        };

        if (items.length === 0) {
            pgPopupTableInsert(items, data);
        } else {
            if (
                (newType == 1 && firstType == 1) ||
                (newType == 2 && firstType == 2) ||
                (newType == 3 && firstType == 3)
            ) {
                pgPopupTableInsert(items, data);
            }
            else {
                $('#oc_transaksi_armada').addClass('is-invalid');
                notifikasi('error', "Gagal Insert", 'Tipe yang diinputkan wajib satu kategori');
                ResetLoadingButton('.btn-save-armada', mode == 1?"Tambah Aktivitas" : "Update Aktivitas");
                return false;
            }
        }

        $('.total_armada').html(formatSignedCashTotalHtml(armadaItemsTotal(), armadaSignedDetail));

        addRowArmada();
        pgPopupTableScrollToEdge($('#tableDetailArmada').closest('.pg-popup-table-scroll'));

        $('#customer_id').empty(null);
        $('#cc_id').empty(null);
        $('#crd_nominal').val("");
    })

    // Total detail armada. Mode API bertanda: Masuk +, Keluar/Keluar 1 − (nominal DB
    // absolut per crd_type) → neto sama dengan cr_nominal header. Mode manual: jumlah
    // apa adanya seperti sebelumnya (nominal sudah bertanda dari input).
    function armadaItemsTotal() {
        var total = 0;
        items.forEach(function (element) {
            var nominal = parseInt(element.crd_nominal, 10) || 0;
            total += armadaSignedDetail
                ? (element.crd_type == 1 ? Math.abs(nominal) : -Math.abs(nominal))
                : nominal;
        });
        return total;
    }

    function addRowArmada() {
        $('#tableDetailArmada tbody').html("");
        if (items.length === 0) {
            $('#tableDetailArmada tbody').html('<tr class="pg-popup-table-empty"><td colspan="5">Belum ada aktivitas. Tambahkan lewat form di atas.</td></tr>');
        }
        console.log(items);
        items.forEach((e, index) => {
            let type = "";
            if (e.crd_type == 1) type = "Masuk"
            else if (e.crd_type == 2) type = "Keluar"
            else if (e.crd_type == 3) type = "Keluar 1"
            console.log(e.crd_nominal)
            console.log(formatRupiahMinus(e.crd_nominal))
            // Mode bertanda khusus record API: Keluar tampil − merah, Masuk + hijau.
            var nominalHtml = `Rp ${formatRupiahMinus(e.crd_nominal)}`;
            if (armadaSignedDetail) {
                var absNominal = Math.abs(parseInt(e.crd_nominal, 10) || 0);
                nominalHtml = e.crd_type == 1
                    ? `<span style="color:#059669;font-weight:600;">+ Rp ${formatRupiahMinus(absNominal)}</span>`
                    : `<span style="color:#dc2626;font-weight:600;">- Rp ${formatRupiahMinus(absNominal)}</span>`;
            }
            $('#tableDetailArmada tbody').append(`
                <tr class="row-detail" data-id="${index}">
                    <td>${index+1}</td>
                    <td>${type}</td>
                    <td>${e.crd_notes}</td>
                    <td class="text-end">${nominalHtml}</td>
                    <td class="text-center align-middle col-aksi">
                        ${mode === 3 ? '' : `
                        <a class="p-2 btn-action-icon btn_delete_row_armada mx-auto"  href="javascript:void(0);">
                                <i class="fe fe-trash-2"></i>
                        </a>`}
                    </td>
                </tr>
            `);
        });
        $('#tableDetailArmada').toggleClass('is-view-mode', mode === 3);
        $('#tableDetailArmada thead .col-aksi').text(mode === 3 ? '' : 'Aksi');
    }

    $(document).on("click", ".btn_delete_row_armada", function() {
        let row = $(this).closest("tr");
        let index = row.data("id");

        items.splice(index, 1);

        $('.total_armada').html(formatSignedCashTotalHtml(armadaItemsTotal(), armadaSignedDetail));

        addRowArmada();
    });

    $(document).on("click",".btn-save-armada",function(){
        LoadingButton(this);
        $('.is-invalid').removeClass('is-invalid');
        $('.is-invalids').removeClass('is-invalids');
        var valid=1;

        var jenis_input = $('#jenis_input_armada').val();
        $("#add_cash_armada .fill").each(function(){
            if (jenis_input == "saldo" || jenis_input == "manajemen_saldo"){
                if($(this).val()==null||$(this).val()=="null"||$(this).val()==""){
                    if ($(this).hasClass("saldos")){
                        valid=-1;
                        $(this).addClass('is-invalid');
                    }
                }
            }
            else if (jenis_input == "operasional"){
                if($(this).val()==null||$(this).val()=="null"||$(this).val()==""){
                    if ($(this).hasClass('operasional')){
                        valid=-1;
                        $(this).addClass('is-invalid');
                    }
                }
            } 
            else {
                if($(this).val()==null||$(this).val()=="null"||$(this).val()==""){
                    valid=-1;
                    $(this).addClass('is-invalid');
                }
            }
        });

        if($('#customer_id_armada').val()==null||$('#customer_id_armada').val()=="null"||$('#customer_id_armada').val()==""){
            valid=-1;
            $('#customer_id_armada').next('.select2-container').find('.select2-selection--single').addClass('is-invalids');
        }

        if (jenis_input == "manajemen_saldo" && ($('#bank_account_armada').val()==null||$('#bank_account_armada').val()=="null"||$('#bank_account_armada').val()=="")){
            valid=-1;
            $('#row-bank-armada .select2-selection--single').addClass('is-invalids');
        }

        if(valid==-1){
            notifikasi('error', "Gagal Insert", 'Silahkan cek kembali inputan anda');
            ResetLoadingButton('.btn-save-armada', mode == 1?"Tambah Aktivitas" : "Update Aktivitas");
            return false;
        };

        if (($('#bukti_armada').val() == ""|| $('#bukti_armada').val() == null || $('#bukti_armada').val() == "null") && jenis_input == "operasional"){
            notifikasi('error', "Gagal Insert", 'Harus ada 1 bukti foto');
            ResetLoadingButton('.btn-save-armada', mode == 1?"Tambah Aktivitas" : "Update Aktivitas");
            return false;
        }

        if (($("#tableDetailArmada tbody tr").length == 0) && jenis_input == "operasional") {
            notifikasi('error', "Gagal Insert", 'Minimal input 1 armada');
            ResetLoadingButton('.btn-save-armada', mode == 1?"Tambah Aktivitas" : "Update Aktivitas"); 
            return false;
        }

        var crNominalSave = convertToAngkaMinus($('#oc_nominal_armada').val());
        if (jenis_input == "manajemen_saldo" && crNominalSave < 0){
            notifikasi('error', "Gagal Insert", 'Setor ke Bank tidak boleh minus');
            ResetLoadingButton('.btn-save-armada', mode == 1?"Tambah Aktivitas" : "Update Aktivitas");
            return false;
        }

        if (jenis_input == "saldo" && returnDocPayload('#return_docs_armada', 'pengiriman_id').length === 0) {
            notifikasi('error', "Gagal Insert", 'Pilih minimal 1 No. Pengiriman');
            ResetLoadingButton('.btn-save-armada', mode == 1?"Tambah Aktivitas" : "Update Aktivitas");
            return false;
        }

        param = {
            cr_date: $('#oc_date_armada').val(),
            customer_id:$('#customer_id_armada').val(),
            oc_transaksi: $('#jenis_input_armada').val(),
            cr_notes: $('#oc_notes_armada').val(),
            cr_nominal: crNominalSave,
            bank_id: (jenis_input == "manajemen_saldo" ? $('#bank_account_armada').val() : 0),
            items: JSON.stringify(items),
            return_docs: JSON.stringify(jenis_input == "saldo" ? returnDocPayload('#return_docs_armada', 'pengiriman_id') : []),
            _token:token
        };
        let url = "/insertCashArmada";
        if (mode == 2) {
            url = "/updateCashArmada";
            param.cr_id = $('#add_cash_armada').attr("cr_id");
            param.cash_id = $('#add_cash_armada').attr("cash_id");
        }
        else{
            param.photo = $('#bukti_armada').val();
        }

        LoadingButton($(this));
        $.ajax({
            url:url,
            data: param,
            method:"post",
            headers: {
                'X-CSRF-TOKEN': token
            },
            success:function(e){
                if (typeof e === "object"){
                    notifikasi('error', e.header, e.message);
                    ResetLoadingButton(".btn-save-armada", mode == 1?"Tambah Aktivitas" : "Update Aktivitas");   
                    return false;
                } else {
                    ResetLoadingButton(".btn-save-armada", mode == 1?"Tambah Aktivitas" : "Update Aktivitas");      
                    afterInsert();
                }
            },
            error:function(e){
                ResetLoadingButton(".btn-save-armada", mode == 1?"Tambah Aktivitas" : "Update Aktivitas");
                if (handlePermissionError(e)) return;
                console.log(e);
            }
        });
    });

    // -------------- ROW DETAIL SALES --------------
    $(document).on('click', '.btn-add-sales', function(){
        $('.is-invalid').removeClass('is-invalid');
        $('.is-invalids').removeClass('is-invalids');
        var valid=1;
        $("#add_cash_sales .fill_catatan").each(function(){
            if($(this).val()==null||$(this).val()=="null"||$(this).val()==""){
                valid=-1;
                $(this).addClass('is-invalid');
                console.log(this);
            }
        });

        if($('#cc_id_sales').val()==null||$('#cc_id_sales').val()=="null"||$('#cc_id_sales').val()==""){
            valid=-1;
            $('#cc_id_sales').next('.select2-container').find('.select2-selection--single').addClass('is-invalids');
        }

        if(valid==-1){
            notifikasi('error', "Gagal Insert", 'Silahkan cek kembali inputan anda');
            ResetLoadingButton('.btn-save-sales', mode == 1?"Tambah Aktivitas" : "Update Aktivitas"); 
            return false;
        };

        var temp = $('#cc_id_sales').select2('data')[0];
        var newType = 0;
        if (temp.cc_type == "Masuk") newType = 1;
        else if (temp.cc_type == "Keluar") newType = 2;
        else if (temp.cc_type == "Keluar 1") newType = 3;
        var firstType = items.length > 0 ? items[0].csd_type : null;

        var data = {
            csd_type: newType,
            csd_notes: temp.cc_name,
            csd_nominal: convertToAngkaMinus($('#csd_nominal').val()),
        };

        if (items.length === 0) {
            pgPopupTableInsert(items, data);
        } else {
            if (
                (newType == 1 && firstType == 1) ||
                (newType == 2 && firstType == 2) ||
                (newType == 3 && firstType == 3)
            ) {
                pgPopupTableInsert(items, data);
            }
            else {
                $('#oc_transaksi_sales').addClass('is-invalid');
                notifikasi('error', "Gagal Insert", 'Tipe yang diinputkan wajib satu kategori');
                ResetLoadingButton('.btn-save-sales', mode == 1?"Tambah Aktivitas" : "Update Aktivitas");
                return false;
            }
        }

        $('.total_sales').html(formatSignedCashTotalHtml(salesItemsTotal(), salesSignedDetail));

        addRowSales();
        pgPopupTableScrollToEdge($('#tableDetailSales').closest('.pg-popup-table-scroll'));

        $('#customer_id').empty(null);
        $('#cc_id_sales').empty(null);
        $('#csd_nominal').val("");
    })

    // Total detail sales — pasangan armadaItemsTotal() untuk field csd_*.
    function salesItemsTotal() {
        var total = 0;
        items.forEach(function (element) {
            var nominal = parseInt(element.csd_nominal, 10) || 0;
            total += salesSignedDetail
                ? (element.csd_type == 1 ? Math.abs(nominal) : -Math.abs(nominal))
                : nominal;
        });
        return total;
    }

    function addRowSales() {
        $('#tableDetailSales tbody').html("");
        if (items.length === 0) {
            $('#tableDetailSales tbody').html('<tr class="pg-popup-table-empty"><td colspan="5">Belum ada aktivitas. Tambahkan lewat form di atas.</td></tr>');
        }
        console.log(items);
        items.forEach((e, index) => {
            let type = "";
            if (e.csd_type == 1) type = "Masuk"
            else if (e.csd_type == 2) type = "Keluar"
            else if (e.csd_type == 3) type = "Keluar 1"
            // Mode bertanda khusus record API: Keluar tampil − merah, Masuk + hijau.
            var nominalHtml = `Rp ${formatRupiahMinus(e.csd_nominal)}`;
            if (salesSignedDetail) {
                var absNominal = Math.abs(parseInt(e.csd_nominal, 10) || 0);
                nominalHtml = e.csd_type == 1
                    ? `<span style="color:#059669;font-weight:600;">+ Rp ${formatRupiahMinus(absNominal)}</span>`
                    : `<span style="color:#dc2626;font-weight:600;">- Rp ${formatRupiahMinus(absNominal)}</span>`;
            }
            $('#tableDetailSales tbody').append(`
                <tr class="row-detail" data-id="${index}">
                    <td>${index+1}</td>
                    <td>${type}</td>
                    <td>${e.csd_notes}</td>
                    <td class="text-end">${nominalHtml}</td>
                    <td class="text-center align-middle col-aksi">
                        ${mode === 3 ? '' : `
                        <a class="p-2 btn-action-icon btn_delete_row_sales mx-auto"  href="javascript:void(0);">
                                <i class="fe fe-trash-2"></i>
                        </a>`}
                    </td>
                </tr>
            `);
        });
        $('#tableDetailSales').toggleClass('is-view-mode', mode === 3);
        $('#tableDetailSales thead .col-aksi').text(mode === 3 ? '' : 'Aksi');
    }

    $(document).on("click", ".btn_delete_row_sales", function() {
        let row = $(this).closest("tr");
        let index = row.data("id");

        items.splice(index, 1);

        $('.total_sales').html(formatSignedCashTotalHtml(salesItemsTotal(), salesSignedDetail));

        addRowSales();
    });

    $(document).on("click",".btn-save-sales",function(){
        LoadingButton(this);
        $('.is-invalid').removeClass('is-invalid');
        $('.is-invalids').removeClass('is-invalids');
        var valid=1;

        var jenis_input = $('#jenis_input_sales').val();
        $("#add_cash_sales .fill").each(function(){
            if (jenis_input == "saldo"){
                if($(this).val()==null||$(this).val()=="null"||$(this).val()==""){
                    if ($(this).hasClass("saldos")){
                        valid=-1;
                        $(this).addClass('is-invalid');
                    }
                }
            }
            else if (jenis_input == "operasional"){
                if($(this).val()==null||$(this).val()=="null"||$(this).val()==""){
                    if ($(this).hasClass('operasional')){
                        valid=-1;
                        $(this).addClass('is-invalid');
                    }
                }
            } 
            else {
                if($(this).val()==null||$(this).val()=="null"||$(this).val()==""){
                    valid=-1;
                    $(this).addClass('is-invalid');
                }
            }
        });

        if($('#staff_id_sales').val()==null||$('#staff_id_sales').val()=="null"||$('#staff_id_sales').val()==""){
            valid=-1;
            $('#staff_id_sales').next('.select2-container').find('.select2-selection--single').addClass('is-invalids');
        }

        if(($('#bank_account').val()==null||$('#bank_account').val()=="null"||$('#bank_account').val()=="") && jenis_input == "saldo" && $('#aksi_sales').val() == 2){
            valid=-1;
            $('#row-bank .select2-selection--single').addClass('is-invalids');
        }

        if(valid==-1){
            notifikasi('error', "Gagal Insert", 'Silahkan cek kembali inputan anda');
            ResetLoadingButton('.btn-save-sales', mode == 1?"Tambah Aktivitas" : "Update Aktivitas");
            return false;
        };

        // GitHub #130 (item 39): "Setor ke Bank" (aksi_sales==2) defaults its nominal from the
        // sales rep's current staff_saldo, which can itself be negative — but a bank deposit
        // itself can never sensibly be negative. This is a NEW, separate guard from the
        // pengembalian-negative-balance one below (which stays disabled per PM's 2026-08-05
        // decision that negative balances are allowed by design) — that decision was about letting
        // an account run into a deficit, not about accepting a literally-negative deposit amount.
        if ($('#aksi_sales').val() == 2 && jenis_input == "saldo" && convertToAngkaMinus($('#oc_nominal_sales').val()) < 0){
            notifikasi('error', "Gagal Insert", 'Setor ke Bank tidak boleh minus');
            ResetLoadingButton('.btn-save-sales', mode == 1?"Tambah Aktivitas" : "Update Aktivitas");
            $('#oc_nominal_sales').addClass('is-invalid');
            return false;
        }

        // if ($('#aksi_sales').val() == 3 && convertToAngkaMinus($('#oc_nominal_sales').val()) < 0){
        //     notifikasi('error', "Gagal Insert", 'Pengembalian tidak boleh kurang dari 0');
        //     ResetLoadingButton('.btn-save-sales', mode == 1?"Tambah Aktivitas" : "Update Aktivitas");
        //     $('#oc_nominal_sales').addClass('is-invalid');
        //     return false;
        // }

        if (($('#bukti_sales').val() == ""|| $('#bukti_sales').val() == null || $('#bukti_sales').val() == "null") && jenis_input == "operasional"){
            notifikasi('error', "Gagal Insert", 'Harus ada 1 bukti foto');
            ResetLoadingButton('.btn-save-sales', mode == 1?"Tambah Aktivitas" : "Update Aktivitas");
            return false;
        }

        if (($("#tableDetailSales tbody tr").length == 0) && jenis_input == "operasional") {
            notifikasi('error', "Gagal Insert", 'Minimal input 1 pengeluaran');
            ResetLoadingButton('.btn-save-sales', mode == 1?"Tambah Aktivitas" : "Update Aktivitas"); 
            return false;
        }

        // if ($('#aksi_sales').val() != 1 && $('#jenis_input_sales').val() != "saldo"){
        //     let total = 0;
        //     items.forEach(element => {
        //         total += element.csd_nominal;
        //     });
        //     if (total > sisa_kas){
        //         notifikasi('error', "Gagal Insert", 'Sisa kas tidak mencukupi');
        //         ResetLoadingButton('.btn-save-sales', mode == 1?"Tambah Aktivitas" : "Update Aktivitas"); 
        //         return false;
        //     }
        // }

        param = {
            staff_id:$('#staff_id_sales').val(),
            oc_transaksi: $('#jenis_input_sales').val(),
            cs_aksi: $('#aksi_sales').val(),
            cs_notes: $('#oc_notes_sales').val(),
            cs_nominal: convertToAngkaMinus($('#oc_nominal_sales').val()),
            bank_id: ($('#aksi_sales').val() == 2 ? $('#bank_account').val() : 0),
            cs_date: $('#date_sales').val(),
            items: JSON.stringify(items),
            return_docs: JSON.stringify(String($('#aksi_sales').val()) == "3" ? returnDocPayload('#return_docs_sales', 'penagihan_id') : []),
            _token:token
        };
        let url = "/insertCashSales";
        if (mode == 2) {
            url = "/updateCashSales";
            param.cs_id = $('#add_cash_sales').attr("cs_id");
            param.cash_id = $('#add_cash_sales').attr("cash_id");
        }
        else{
            param.photo = $('#bukti_sales').val();
        }

        LoadingButton($(this));
        $.ajax({
            url:url,
            data: param,
            method:"post",
            headers: {
                'X-CSRF-TOKEN': token
            },
            success:function(e){
                if (typeof e === "object"){
                    notifikasi('error', e.header, e.message);
                    ResetLoadingButton(".btn-save-sales", mode == 1?"Tambah Aktivitas" : "Update Aktivitas");   
                    return false;
                } else {
                    ResetLoadingButton(".btn-save-sales", mode == 1?"Tambah Aktivitas" : "Update Aktivitas");      
                    afterInsert();
                }
            },
            error:function(e){
                ResetLoadingButton(".btn-save-sales", mode == 1?"Tambah Aktivitas" : "Update Aktivitas");
                if (handlePermissionError(e)) return;
                console.log(e);
            }
        });
    });

    function afterInsert() {
        $(".modal").modal("hide");
        if(mode==1)notifikasi('success', "Berhasil Insert", "Berhasil Melakukan Pengajuan");
        else if(mode==2)notifikasi('success', "Berhasil Update", "Berhasil Update Pengajuan");
        if (type=="admin") refreshCashAdmin();
        else if (type=="gudang") refreshCashGudang();
        else if (type=="armada") refreshCashArmada();
        else if (type=="sales") refreshCashSales();
    }


    // ------------- Edit, View, Delete ADMIN -------------
    $(document).on('click', '.btn_edit_admin', function(){
        var data = $('#tableCash').DataTable().row($(this).parents('tr')).data();//ambil data dari table
        mode=2;
        items = [];
        console.log(data);
        $('#add_cash_admin .modal-title').html("Update Aktivitas Admin");
        $('#add_cash_admin input').empty().val("");
        $('#staff_id').empty(null);
        
        if (data.detail?.length) {
            $('#jenis_input').val("operasional").trigger('change').attr('disabled', true);

            let total = 0;
            data.detail.forEach(e => {
                var temp = {
                    "cad_id" : e.cad_id,
                    "cad_notes" : e.cad_notes,
                    "cad_nominal" : e.cad_nominal,
                };
                items.push(temp);
                total += parseInt(e.cad_nominal);
            })
            $('.total').html(`Rp ${formatRupiahMinus(total)}`)
            addRow();

            $('#oc_date').val(data.ca_date).attr('disabled', false);
            $('#btn-foto-bukti').hide();
            $('#btn-lihat-bukti').show().prop('disabled', !parseCashPhotoList(data.ca_img).length);
            $('#bukti').val(data.ca_img);
            $('#check_foto').show();
            imageValue(data.ca_img);
        }
        else {
            $('#jenis_input').val("saldo").trigger('change').attr('disabled', true);
            $('#oc_transaksi').val(data.ca_aksi).attr('disabled', true);
            $('#oc_nominal').val(formatRupiahMinus(data.ca_nominal)).attr('disabled', false);
            $('#oc_notes').val(data.ca_notes).attr('disabled', false);
            $('#oc_date').val(data.ca_date).attr('disabled', true);
        }
        $('#staff_id').append(`<option value="${data.staff_id}">${data.staff_name}</option>`).attr('disabled', true);

        $('.is-invalid').removeClass('is-invalid');
        $('.is-invalids').removeClass('is-invalids');
        $('.input_table, .btn_delete_row').show();
        if (data.detail?.length) {
            $('#row-add-catatan-admin').show();
        } else {
            $('#row-add-catatan-admin').hide();
        }
        $('.btn-save-admin').html('Update Aktivitas').show();
        $('.cancel-btn').html('Batal');
        $('#add_cash_admin').modal("show");
        $('#add_cash_admin').attr("ca_id", data.ca_id);
    })

    $(document).on('click', '.btn_view_admin', function(){
        var data = $('#tableCash').DataTable().row($(this).parents('tr')).data();//ambil data dari table
        mode=3;
        items = [];
        console.log(data);
        $('#add_cash_admin .modal-title').html("Lihat Aktivitas Admin");
        $('#add_cash_admin input').empty().val("");
        $('#staff_id').empty(null);
        
        if (data.detail?.length) {
            $('#jenis_input').val("operasional").trigger('change').attr('disabled', true);

            let total = 0;
            data.detail.forEach(e => {
                var temp = {
                    "cad_id" : e.cad_id,
                    "cad_notes" : e.cad_notes,
                    "cad_nominal" : e.cad_nominal,
                };
                items.push(temp);
                total += parseInt(e.cad_nominal);
            })
            $('.total').html(`Rp ${formatRupiahMinus(total)}`)
            addRow();

            $('#oc_date').val(data.ca_date).attr('disabled', true);
            $('#btn-foto-bukti').hide();
            $('#btn-lihat-bukti').show().prop('disabled', !parseCashPhotoList(data.ca_img).length);
            $('#bukti').val(data.ca_img);
            $('#check_foto').show();
            imageValue(data.ca_img);
        }
        else {
            $('#jenis_input').val("saldo").trigger('change').attr('disabled', true);
            $('#oc_transaksi').val(data.ca_aksi).attr('disabled', true);
            $('#oc_nominal').val(formatRupiahMinus(data.ca_nominal)).attr('disabled', true);
            $('#oc_notes').val(data.ca_notes).attr('disabled', true);
            $('#oc_date').val(data.ca_date).attr('disabled', true);
        }
        $('#staff_id').append(`<option value="${data.staff_id}">${data.staff_name}</option>`).attr('disabled', true);

        $('.is-invalid').removeClass('is-invalid');
        $('.is-invalids').removeClass('is-invalids');
        $('.input_table, .btn-save-admin, .btn_delete_row').hide();
        $('#row-add-catatan-admin').hide();
        $('.cancel-btn').html('Kembali');
        $('#add_cash_admin').modal("show");
        $('#add_cash_admin').attr("ca_id", data.ca_id);
    })

    $(document).on('click', '.btn_delete_admin', function(){
        var data = $('#tableCash').DataTable().row($(this).parents('tr')).data();//ambil data dari table
        showModalDelete("Apakah yakin ingin menghapus pengajuan ini?","btn-delete-admin");
        $('#btn-delete-admin').attr("ca_id", data.ca_id);
    })

    $(document).on("click","#btn-delete-admin",function(){
        LoadingButton(this);
        $.ajax({
            url:"/deleteCashAdmin",
            data:{
                ca_id:$('#btn-delete-admin').attr('ca_id'),
                _token:token
            },
            method:"post",
            success:function(e){
                ResetLoadingButton('#btn-delete-admin', "Delete");
                $('.modal').modal("hide");
                refreshCashAdmin();
                notifikasi('success', "Berhasil Delete", "Berhasil delete pengajuan");
            },
            error:function(e){
                ResetLoadingButton('#btn-delete-admin', "Delete");
                if (handlePermissionError(e)) return;
                console.log(e);
            }
        });
    });

    // ------------- Edit, View, Delete GUDANG -------------
    $(document).on('click', '.btn_edit_gudang', function(){
        var data = $('#tableCash').DataTable().row($(this).parents('tr')).data();//ambil data dari table
        mode=2;
        items = [];
        console.log(data);
        $('#add_cash_gudang .modal-title').html("Update Aktivitas Gudang");
        $('#add_cash_gudang input').empty().val("");
        $('#staff_id_gudang').empty(null);
        autocompleteCustomer('#customer_id', '#add_cash_gudang .modal-body');
        initCashGudangPengirimanSelect();
        $('#customer_id').val(null).empty().trigger('change');
        clearCashGudangPengirimanSelect();
        
        if (data.detail?.length) {
            $('#jenis_input').val("operasional").trigger('change').attr('disabled', true);

            let total = 0;
            data.detail.forEach(e => {
                var temp = {
                    "customer_id" : e.customer_id,
                    "customer_notes" : e.customer_notes,
                    "cgd_id" : e.cgd_id,
                    "cgd_notes" : e.cgd_notes,
                    "ref_shipment_id" : e.ref_shipment_id || null,
                    "cgd_nominal" : e.cgd_nominal,
                };
                items.push(temp);
                total += parseInt(e.cgd_nominal);
            })
            $('.total_gudang').html(`Rp ${formatRupiahMinus(total)}`)
            addRowGudang();

            $('#oc_date_gudang').val(data.cg_date).attr('disabled', false);
            $('#btn-foto-bukti-gudang').hide();
            $('#btn-lihat-bukti-gudang').show().prop('disabled', !parseCashPhotoList(data.cg_img).length);
            $('#bukti_gudang').val(data.cg_img);
            $('#check_foto_gudang').show();
            $('#jenis_nominal').val("").trigger('change');
            imageValue(data.cg_img);
        }
        else {
            $('#jenis_input_gudang').val("saldo").trigger('change').attr('disabled', true);
            $('#oc_transaksi_gudang').val(data.cg_aksi).attr('disabled', true);
            $('#oc_nominal_gudang').val(formatRupiahMinus(data.cg_nominal)).attr('disabled', false);
            $('#oc_notes_gudang').val(data.cg_notes).attr('disabled', false);
        }
        $('#staff_id_gudang').append(`<option value="${data.staff_id}">${data.staff_name}</option>`).attr('disabled', true);

        $('.is-invalid').removeClass('is-invalid');
        $('.is-invalids').removeClass('is-invalids');
        $('.btn-save-gudang').html('Update Aktivitas').show();
        $('.cancel-btn').html('Batal');
        $('.input_table, .btn_delete_row_gudang').show();
        $('#add_cash_gudang').modal("show");
        $('#add_cash_gudang').attr("cg_id", data.cg_id);
    })

    $(document).on('click', '.btn_view_gudang', function(){
        var data = $('#tableCash').DataTable().row($(this).parents('tr')).data();//ambil data dari table
        mode=3;
        items = [];
        console.log(data);
        $('#add_cash_gudang .modal-title').html("Lihat Aktivitas Gudang");
        $('#add_cash_gudang input').empty().val("");
        $('#staff_id_gudang').empty(null);
        
        if (data.detail?.length) {
            $('#jenis_input_gudang').val("operasional").trigger('change').attr('disabled', true);

            let total = 0;
            data.detail.forEach(e => {
                var temp = {
                    "customer_id" : e.customer_id,
                    "customer_notes" : e.customer_notes,
                    "cgd_id" : e.cgd_id,
                    "cgd_notes" : e.cgd_notes,
                    "ref_shipment_id" : e.ref_shipment_id || null,
                    "cgd_nominal" : e.cgd_nominal,
                };
                items.push(temp);
                total += parseInt(e.cgd_nominal);
            })
            $('.total_gudang').html(`Rp ${formatRupiahMinus(total)}`)
            addRowGudang();

            $('#oc_date_gudang').val(data.cg_date).attr('disabled', true);
            $('#btn-foto-bukti-gudang').hide();
            $('#btn-lihat-bukti-gudang').show().prop('disabled', !parseCashPhotoList(data.cg_img).length);
            $('#bukti_gudang').val(data.cg_img);
            $('#check_foto_gudang').show();
            imageValue(data.cg_img);
        }
        else {
            $('#jenis_input_gudang').val("saldo").trigger('change').attr('disabled', true);
            $('#oc_transaksi_gudang').val(data.cg_aksi).attr('disabled', true);
            $('#oc_nominal_gudang').val(formatRupiahMinus(data.cg_nominal)).attr('disabled', true);
            $('#oc_notes_gudang').val(data.cg_notes).attr('disabled', true);
        }
        $('#staff_id_gudang').append(`<option value="${data.staff_id}">${data.staff_name}</option>`).attr('disabled', true);

        $('.is-invalid').removeClass('is-invalid');
        $('.is-invalids').removeClass('is-invalids');
        $('.input_table, .btn-save-gudang, .btn_delete_row_gudang').hide();
        $('.cancel-btn').html('Kembali');
        $('#add_cash_gudang').modal("show");
        $('#add_cash_gudang').attr("cg_id", data.cg_id);
    })

    $(document).on('click', '.btn_delete_gudang', function(){
        var data = $('#tableCash').DataTable().row($(this).parents('tr')).data();//ambil data dari table
        showModalDelete("Apakah yakin ingin menghapus pengajuan ini?","btn-delete-gudang");
        $('#btn-delete-gudang').attr("cg_id", data.cg_id);
    })

    $(document).on("click","#btn-delete-gudang",function(){
        LoadingButton(this);
        $.ajax({
            url:"/deleteCashGudang",
            data:{
                cg_id:$('#btn-delete-gudang').attr('cg_id'),
                _token:token
            },
            method:"post",
            success:function(e){
                ResetLoadingButton('#btn-delete-gudang', "Delete");
                if (typeof e === "object"){
                    notifikasi('error', e.header, e.message);
                    return false;
                }
                $('.modal').modal("hide");
                refreshCashGudang();
                notifikasi('success', "Berhasil Delete", "Berhasil delete pengajuan");
            },
            error:function(e){
                ResetLoadingButton('#btn-delete-gudang', "Delete");
                if (handlePermissionError(e)) return;
                console.log(e);
            }
        });
    });

    // ------------- Edit, View, Delete ARMADA -------------
    $(document).on('click', '.btn_edit_armada', function(){
        var data = $('#tableCash').DataTable().row($(this).parents('tr')).data();//ambil data dari table
        mode=2;
        items = [];
        // API = signed net (= cr_nominal); manual tetap jumlah apa adanya.
        armadaSignedDetail = isApiCashRow(data);
        console.log(data);
        $('#add_cash_armada .modal-title').html("Update Aktivitas Armada");
        setCashRefPaymentNumber('#add_cash_armada', data.ref_payment_number);
        $('#add_cash_armada input').empty().val("");
        $('#customer_id_armada').empty(null);
        
        if (data.detail?.length){
            $('#jenis_input_armada').val("operasional").trigger('change').attr('disabled', true);
            data.detail.forEach(e => {
                items.push({
                    "crd_id" : e.crd_id,
                    "crd_notes" : e.crd_notes,
                    "crd_nominal" : e.crd_nominal,
                    "crd_type" : e.crd_type
                });
            })
            $('.total_armada').html(formatSignedCashTotalHtml(armadaItemsTotal(), armadaSignedDetail));
            addRowArmada();
            
            $('#oc_date_armada').val(data.cr_date).attr('disabled', false);
            $('.foto').show();
            $('#btn-foto-bukti-armada').hide();
            var img = parseCashPhotoList(data.cr_img);
            $('#btn-lihat-bukti-armada').show().prop('disabled', !img.length);
            list_photo = img;
            console.log(list_photo);

            if (img.length) {
                $('#modalViewPhoto .modal-footer').show();
                $('#fotoProduksiImage').attr('src', public+"kas_admin/armada/"+img[0]);
                $('#fotoProduksiImage').attr('index', 0);
                $('#btn_download_photo').attr('href', public+"kas_admin/armada/"+img[0]);
                $('#check_foto_armada').show();
                $('#jumlahFoto').html(list_photo.length);
            } else {
                $('#check_foto_armada').hide();
            }
            $('#bukti_armada').val(data.cr_img);
            
        } else if (parseInt(data.cr_aksi, 10) === 3) {
            $('.foto').hide();
            $('#jenis_input_armada').val("manajemen_saldo").trigger('change').attr('disabled', true);
            $('#aksi_armada').val(2).attr('disabled', true);
            $('#bank_account_armada').empty();
            if (data.bank_id) {
                $('#bank_account_armada').append(`<option value="${data.bank_id}">${data.bank_kode || data.bank_id}</option>`).attr('disabled', true);
            }
            $('#oc_notes_armada').val(data.cr_notes).attr('disabled', true);
            $('#oc_nominal_armada').val(formatRupiahMinus(data.cr_nominal)).attr('disabled', false);
            $('#oc_date_armada').val(data.cr_date).attr('disabled', false);
        } else {
            $('.foto').hide();
            $('#jenis_input_armada').val("saldo").trigger('change').attr('disabled', true);
            $('#oc_transaksi_armada').val(data.cr_aksi).attr('disabled', true);
            $('#oc_notes_armada').val(data.cr_notes).attr('disabled', false);
            $('#oc_nominal_armada').val(formatRupiahMinus(data.cr_nominal)).attr('disabled', false);
            $('#oc_date_armada').val(data.cr_date).attr('disabled', false);
        }

        $('#customer_id_armada').append(`<option value="${data.customer_id}">${data.customer_notes}</option>`).attr('disabled', true);
        if (parseInt(data.cr_aksi, 10) === 1) {
            initPengirimanPengembalianSelect();
            fillReturnDocSelect('#return_docs_armada', data.return_docs, false);
        }

        $('.is-invalid').removeClass('is-invalid');
        $('.is-invalids').removeClass('is-invalids');
        $('.btn-save-armada').html('Update Aktivitas').show();
        $('.cancel-btn').html('Batal');
        $('.input_table, .btn_delete_row_armada').show();
        $('#add_cash_armada').modal("show");
        $('#add_cash_armada').attr("cr_id", data.cr_id);
        $('#add_cash_armada').attr("cash_id", data.cash_id);
    })

    $(document).on('click', '.btn_view_armada', function(){
        var data = $('#tableCash').DataTable().row($(this).parents('tr')).data();//ambil data dari table
        mode=3;
        items = [];
        // API = signed net (= cr_nominal); manual tetap jumlah apa adanya.
        armadaSignedDetail = isApiCashRow(data);
        console.log(data);
        $('#add_cash_armada .modal-title').html("Lihat Aktivitas Armada");
        setCashRefPaymentNumber('#add_cash_armada', data.ref_payment_number);
        $('#add_cash_armada input').empty().val("");
        $('#customer_id_armada').empty(null);
        
        if (data.detail?.length){
            $('#jenis_input_armada').val("operasional").trigger('change').attr('disabled', true);
            data.detail.forEach(e => {
                items.push({
                    "crd_id" : e.crd_id,
                    "crd_notes" : e.crd_notes,
                    "crd_nominal" : e.crd_nominal,
                    "crd_type" : e.crd_type
                });
            })
            $('.total_armada').html(formatSignedCashTotalHtml(armadaItemsTotal(), armadaSignedDetail));
            addRowArmada();
            
            $('#oc_date_armada').val(data.cr_date).attr('disabled', true);
            $('.foto').show();
            $('#btn-foto-bukti-armada').hide();
            var img = parseCashPhotoList(data.cr_img);
            $('#btn-lihat-bukti-armada').show().prop('disabled', !img.length);
            list_photo = img;
            console.log(list_photo);

            if (img.length) {
                $('#modalViewPhoto .modal-footer').show();
                $('#fotoProduksiImage').attr('src', public+"kas_admin/armada/"+img[0]);
                $('#fotoProduksiImage').attr('index', 0);
                $('#btn_download_photo').attr('href', public+"kas_admin/armada/"+img[0]);
                $('#check_foto_armada').show();
                $('#jumlahFoto').html(list_photo.length);
            } else {
                $('#check_foto_armada').hide();
            }
            $('#bukti_armada').val(data.cr_img);
            
        } else if (parseInt(data.cr_aksi, 10) === 3) {
            $('.foto').hide();
            $('#jenis_input_armada').val("manajemen_saldo").trigger('change').attr('disabled', true);
            $('#aksi_armada').val(2).attr('disabled', true);
            $('#bank_account_armada').empty();
            if (data.bank_id) {
                $('#bank_account_armada').append(`<option value="${data.bank_id}">${data.bank_kode || data.bank_id}</option>`).attr('disabled', true);
            }
            $('#oc_notes_armada').val(data.cr_notes).attr('disabled', true);
            $('#oc_date_armada').val(data.cr_date).attr('disabled', true);
            $('#oc_nominal_armada').val(formatRupiahMinus(data.cr_nominal)).attr('disabled', true);
        } else {
            $('.foto').hide();
            $('#jenis_input_armada').val("saldo").trigger('change').attr('disabled', true);
            $('#oc_transaksi_armada').val(data.cr_aksi).attr('disabled', true);
            $('#oc_notes_armada').val(data.cr_notes).attr('disabled', true);
            $('#oc_date_armada').val(data.cr_date).attr('disabled', true);
            $('#oc_nominal_armada').val(formatRupiahMinus(data.cr_nominal)).attr('disabled', true);
        }

        $('#customer_id_armada').append(`<option value="${data.customer_id}">${data.customer_notes}</option>`).attr('disabled', true);
        if (parseInt(data.cr_aksi, 10) === 1) {
            initPengirimanPengembalianSelect();
            fillReturnDocSelect('#return_docs_armada', data.return_docs, true);
        }

        $('.is-invalid').removeClass('is-invalid');
        $('.is-invalids').removeClass('is-invalids');
        $('.input_table, .btn-save-armada, .btn_delete_row_armada').hide();
        $('.cancel-btn').html('Kembali');
        $('#add_cash_armada').modal("show");
        $('#add_cash_armada').attr("cr_id", data.cr_id);
    })

    $(document).on('click', '.btn_delete_armada', function(){
        var data = $('#tableCash').DataTable().row($(this).parents('tr')).data();//ambil data dari table
        showModalDelete("Apakah yakin ingin menghapus pengajuan ini?","btn-delete-armada");
        $('#btn-delete-armada').attr("cr_id", data.cr_id);
    })

    $(document).on("click","#btn-delete-armada",function(){
        LoadingButton(this);
        $.ajax({
            url:"/deleteCashArmada",
            data:{
                cr_id:$('#btn-delete-armada').attr('cr_id'),
                _token:token
            },
            method:"post",
            success:function(e){
                ResetLoadingButton('#btn-delete-armada', "Delete");
                $('.modal').modal("hide");
                refreshCashArmada();
                notifikasi('success', "Berhasil Delete", "Berhasil delete pengajuan");
            },
            error:function(e){
                ResetLoadingButton('#btn-delete-armada', "Delete");
                if (handlePermissionError(e)) return;
                console.log(e);
            }
        });
    });

    // ------------- Edit, View, Delete SALES -------------
    $(document).on('click', '.btn_edit_sales', function(){
        var data = $('#tableCash').DataTable().row($(this).parents('tr')).data();//ambil data dari table
        mode=2;
        items = [];
        // Kriteria API sama dengan CashOperasionalPresenter::isApiOperasional.
        salesSignedDetail = isApiCashRow(data);
        console.log(data);
        $('#add_cash_sales .modal-title').html("Update Aktivitas Sales");
        setCashRefPaymentNumber('#add_cash_sales', data.ref_payment_number);
        $('#add_cash_sales input').empty().val("");
        $('#staff_id_sales').empty(null);
        
        if (data.detail?.length){
            $('#jenis_input_sales').val("operasional").trigger('change').attr('disabled', true);
            data.detail.forEach(e => {
                items.push({
                    "csd_id" : e.csd_id,
                    "csd_notes" : e.csd_notes,
                    "csd_nominal" : e.csd_nominal,
                    "csd_type" : e.csd_type
                });
            })
            $('.total_sales').html(formatSignedCashTotalHtml(salesItemsTotal(), salesSignedDetail));
            addRowSales();
            
            $('.foto').show();
            $('#btn-foto-bukti-sales').hide();
            var img = parseCashPhotoList(data.cs_img);
            $('#btn-lihat-bukti-sales').show().prop('disabled', !img.length);
            list_photo = img;
            console.log(list_photo);

            if (img.length) {
                $('#modalViewPhoto .modal-footer').show();
                $('#fotoProduksiImage').attr('src', public+"kas_admin/sales/"+img[0]);
                $('#fotoProduksiImage').attr('index', 0);
                $('#btn_download_photo').attr('href', public+"kas_admin/sales/"+img[0]);
                $('#check_foto_sales').show();
                $('#jumlahFoto').html(list_photo.length);
            } else {
                $('#check_foto_sales').hide();
            }
            $('#bukti_sales').val(data.cs_img);
            
        } else {
            $('.foto').hide();
            $('#jenis_input_sales').val("saldo").trigger('change').attr('disabled', true);
            $('#aksi_sales').val(data.cs_aksi).attr('disabled', true);
            toggleSalesPenagihanSelect();
            $('#oc_transaksi_sales').val(data.cs_aksi).attr('disabled', true);
            $('#oc_notes_sales').val(data.cs_notes).attr('disabled', false);
            $('#oc_nominal_sales').val(formatRupiahMinus(data.cs_nominal)).attr('disabled', false);
        }

        $('#date_sales').val(data.cs_date).attr('disabled', false);
        $('#staff_id_sales').append(`<option value="${data.staff_id}">${data.staff_name}</option>`).attr('disabled', true);
        if (parseInt(data.cs_aksi, 10) === 3) {
            initPenagihanPengembalianSelect();
            fillReturnDocSelect('#return_docs_sales', data.return_docs, false);
        }

        $('.is-invalid').removeClass('is-invalid');
        $('.is-invalids').removeClass('is-invalids');
        $('.btn-save-sales').html('Update Aktivitas').show();
        $('.cancel-btn').html('Batal');
        $('.input_table, .btn_delete_row_sales').show();
        $('#add_cash_sales').modal("show");
        $('#add_cash_sales').attr("cs_id", data.cs_id);
        $('#add_cash_sales').attr("cash_id", data.cash_id);
    })

    $(document).on('click', '.btn_view_sales', function(){
        var data = $('#tableCash').DataTable().row($(this).parents('tr')).data();//ambil data dari table
        mode=3;
        items = [];
        salesSignedDetail = isApiCashRow(data);
        console.log(data);
        $('#add_cash_sales .modal-title').html("Lihat Aktivitas Sales");
        setCashRefPaymentNumber('#add_cash_sales', data.ref_payment_number);
        $('#add_cash_sales input').empty().val("");
        $('#staff_id_sales').empty(null);
        
        if (data.detail?.length){
            $('#jenis_input_sales').val("operasional").trigger('change').attr('disabled', true);
            data.detail.forEach(e => {
                items.push({
                    "csd_id" : e.csd_id,
                    "csd_notes" : e.csd_notes,
                    "csd_nominal" : e.csd_nominal,
                    "csd_type" : e.csd_type
                });
            })
            $('.total_sales').html(formatSignedCashTotalHtml(salesItemsTotal(), salesSignedDetail));
            addRowSales();
            
            $('.foto').show();
            $('#btn-foto-bukti-sales').hide();
            var img = parseCashPhotoList(data.cs_img);
            $('#btn-lihat-bukti-sales').show().prop('disabled', !img.length);
            list_photo = img;
            console.log(list_photo);

            if (img.length) {
                $('#modalViewPhoto .modal-footer').show();
                $('#fotoProduksiImage').attr('src', public+"kas_admin/sales/"+img[0]);
                $('#fotoProduksiImage').attr('index', 0);
                $('#btn_download_photo').attr('href', public+"kas_admin/sales/"+img[0]);
                $('#check_foto_sales').show();
                $('#jumlahFoto').html(list_photo.length);
            } else {
                $('#check_foto_sales').hide();
            }
            $('#bukti_sales').val(data.cs_img);
            
        } else {
            $('.foto').hide();
            $('#jenis_input_sales').val("saldo").trigger('change').attr('disabled', true);
            $('#oc_transaksi_sales').val(data.cs_aksi).attr('disabled', true);
            $('#oc_notes_sales').val(data.cs_notes).attr('disabled', true);
            $('#oc_nominal_sales').val(formatRupiahMinus(data.cs_nominal)).attr('disabled', true);
            $('#date_sales').val(data.cs_date).attr('disabled', true);
            $('#aksi_sales').val(data.cs_aksi).attr('disabled', true);

            if (data.cs_aksi != 2) {
                $('.banks').hide();
            } else {
                $('.banks').show();
                $('#bank_account').append(`<option value="${data.bank_id}">${data.bank_kode}</option>`).attr('disabled', true);
            }
        }

        $('#date_sales').val(data.cs_date).attr('disabled', true);
        $('#staff_id_sales').append(`<option value="${data.staff_id}">${data.staff_name}</option>`).attr('disabled', true);
        if (parseInt(data.cs_aksi, 10) === 3) {
            $('#add_cash_sales .pengembalian_docs').show();
            initPenagihanPengembalianSelect();
            fillReturnDocSelect('#return_docs_sales', data.return_docs, true);
        }

        $('.is-invalid').removeClass('is-invalid');
        $('.is-invalids').removeClass('is-invalids');
        $('.input_table, .btn-save-sales, .btn_delete_row_sales').hide();
        $('.cancel-btn').html('Kembali');
        $('#add_cash_sales').modal("show");
        $('#add_cash_sales').attr("cs_id", data.cs_id);
    })

    $(document).on('click', '.btn_delete_sales', function(){
        var data = $('#tableCash').DataTable().row($(this).parents('tr')).data();//ambil data dari table
        showModalDelete("Apakah yakin ingin menghapus pengajuan ini?","btn-delete-sales");
        $('#btn-delete-sales').attr("cs_id", data.cs_id);
    })

    $(document).on("click","#btn-delete-sales",function(){
        LoadingButton(this);
        $.ajax({
            url:"/deleteCashSales",
            data:{
                cs_id:$('#btn-delete-sales').attr('cs_id'),
                _token:token
            },
            method:"post",
            success:function(e){
                ResetLoadingButton('#btn-delete-sales', "Delete");
                $('.modal').modal("hide");
                refreshCashSales();
                notifikasi('success', "Berhasil Delete", "Berhasil delete pengajuan");
            },
            error:function(e){
                ResetLoadingButton('#btn-delete-sales', "Delete");
                if (handlePermissionError(e)) return;
                console.log(e);
            }
        });
    });

    // Proyeksi saldo setelah ACC — mirror rumus acceptCashSales / acceptCashArmada
    // di ReportController (per staff / per customer, bukan agregat semua).
    function projectedSaldoAfterAcceptSales(row) {
        var saldo = parseInt(row.staff_saldo, 10) || 0;
        var nominal = parseInt(row.cs_nominal, 10) || 0;
        var csType = parseInt(row.cs_type, 10) || 0;
        var csAksi = parseInt(row.cs_aksi, 10) || 0;
        var csTrx = parseInt(row.cs_transaction, 10) || 0;
        if ((csType === 1 && csAksi === 1) || (csType === 2 && csTrx === 1)) {
            return saldo + nominal;
        }
        return saldo - nominal;
    }

    function projectedSaldoAfterAcceptArmada(row) {
        var saldo = parseInt(row.customer_saldo, 10) || 0;
        var nominal = parseInt(row.cr_nominal, 10) || 0;
        var crType = parseInt(row.cr_type, 10) || 0;
        if (crType === 1) return saldo + nominal;
        if (crType >= 2) return saldo - nominal;
        return saldo;
    }

    function bindAcceptKasAttrs(row) {
        $('#btn-accept-kas').attr("cash_id", row.cash_id);
        if (type == "admin") $('#btn-accept-kas').attr("ca_id", row.ca_id);
        else if (type == "gudang") $('#btn-accept-kas').attr("cg_id", row.cg_id);
        else if (type == "armada") $('#btn-accept-kas').attr("cr_id", row.cr_id);
        else if (type == "sales") $('#btn-accept-kas').attr("cs_id", row.cs_id);
    }

    // Snapshot baris ACC — dipakai cek saldo minus di langkah 2 (modal merah).
    var pendingAcceptCashRow = null;
    var acceptKasNegWarnDone = false;

    // --------- ACC KAS OPERASIONAL ---------
    // Alur 2 langkah: (1) modal hijau SOP → (2) bila Sales/Armada akan minus, modal merah.
    $(document).on('click', '.btn_acc', function(){
        var data = $('#tableCash').DataTable().row($(this).parents('tr')).data();//ambil data dari table
        pendingAcceptCashRow = data;
        acceptKasNegWarnDone = false;
        showModalKonfirmasi(
            "Apakah yakin ingin Approve pengajuan ini?",
            "btn-accept-kas"
        );
        bindAcceptKasAttrs(data);
        $('#btn-accept-kas').html("Konfirmasi");
    })

    $(document).on('click', '#btn-accept-kas', function(){
        // Setelah konfirmasi hijau: cek proyeksi saldo per sales / per armada.
        if (!acceptKasNegWarnDone && pendingAcceptCashRow && (type === 'sales' || type === 'armada')) {
            var row = pendingAcceptCashRow;
            var willGoNegative = type === 'sales'
                ? projectedSaldoAfterAcceptSales(row) < 0
                : projectedSaldoAfterAcceptArmada(row) < 0;
            if (willGoNegative) {
                var ownerLabel = type === 'sales'
                    ? (row.staff_name ? (' sales <b>' + row.staff_name + '</b>') : ' sales terkait')
                    : (row.customer_notes ? (' armada <b>' + row.customer_notes + '</b>') : ' armada terkait');
                var dangerText = 'Apakah Anda yakin ingin melanjutkan persetujuan transaksi ini? '
                    + 'Transaksi tersebut akan mengakibatkan saldo kas' + ownerLabel + ' menjadi negatif.';
                acceptKasNegWarnDone = true;
                // Tunggu modal hijau tutup dulu supaya backdrop tidak dobel.
                $('#modalKonfirmasi').one('hidden.bs.modal', function () {
                    showModalDanger(dangerText, 'btn-accept-kas');
                    bindAcceptKasAttrs(row);
                });
                closeModalConfirm();
                return;
            }
        }

        LoadingButton(this);
        let url = "";
        if (type == "admin") {
            url = "/acceptCashAdmin";
            param = {
                cash_id:$('#btn-accept-kas').attr('cash_id'),
                ca_id:$('#btn-accept-kas').attr('ca_id'),
                _token:token
            };
        }
        else if (type == "gudang") {
            url = "/acceptCashGudang";
            param = {
                cash_id:$('#btn-accept-kas').attr('cash_id'),
                cg_id:$('#btn-accept-kas').attr('cg_id'),
                _token:token
            };
        }
        else if (type == "armada") {
            url = "/acceptCashArmada";
            param = {
                cash_id:$('#btn-accept-kas').attr('cash_id'),
                cr_id:$('#btn-accept-kas').attr('cr_id'),
                _token:token
            };
        }
        else if (type == "sales") {
            url = "/acceptCashSales";
            param = {
                cash_id:$('#btn-accept-kas').attr('cash_id'),
                cs_id:$('#btn-accept-kas').attr('cs_id'),
                _token:token
            };
        }
        $.ajax({
            url:url,
            data:param,
            method:"post",
            success:function(e){
                ResetLoadingButton('.btn-konfirmasi', "Konfirmasi");
                pendingAcceptCashRow = null;
                acceptKasNegWarnDone = false;
                $('.modal').modal("hide");
                if (e.status == -2){
                    notifikasi('error', e.header, e.message);
                    if (type=="admin") refreshCashAdmin();
                    else if (type=="gudang") refreshCashGudang();
                    else if (type=="armada") refreshCashArmada();
                    else if (type=="sales") refreshCashSales();
                    return false;
                }
                if (type=="admin") refreshCashAdmin();
                else if (type=="gudang") refreshCashGudang();
                else if (type=="armada") refreshCashArmada();
                else if (type=="sales") refreshCashSales();
                notifikasi('success', "Berhasil Terima", "Berhasil Terima Pengajuan");
                
            },
            error:function(e){
                ResetLoadingButton('.btn-konfirmasi', "Konfirmasi");
                if (handlePermissionError(e)) return;
                console.log(e);
            }
        });
    })

    $(document).on('click', '.btn_decline', function(){
        var data = $('#tableCash').DataTable().row($(this).parents('tr')).data();//ambil data dari table
        showModalDelete("Apakah yakin ingin tolak pengajuan ini?","btn-decline-kas");
        $('#btn-decline-kas').attr("cash_id", data.cash_id);
        if (type == "admin") $('#btn-decline-kas').attr("ca_id", data.ca_id);
        else if (type == "gudang") $('#btn-decline-kas').attr("cg_id", data.cg_id);
        else if (type == "armada") $('#btn-decline-kas').attr("cr_id", data.cr_id);
        else if (type == "sales") $('#btn-decline-kas').attr("cs_id", data.cs_id);
        $('#btn-decline-kas').html("Konfirmasi");
    })

    $(document).on('click', '#btn-decline-kas', function(){
        LoadingButton(this);
        let url = "";
        if (type == "admin") {
            url = "/declineCashAdmin";
            param = {
                cash_id:$('#btn-decline-kas').attr('cash_id'),
                ca_id:$('#btn-decline-kas').attr('ca_id'),
                _token:token
            };
        }
        else if (type == "gudang") {
            url = "/declineCashGudang";
            param = {
                cash_id:$('#btn-decline-kas').attr('cash_id'),
                cg_id:$('#btn-decline-kas').attr('cg_id'),
                _token:token
            };
        }
        else if (type == "armada") {
            url = "/declineCashArmada";
            param = {
                cash_id:$('#btn-decline-kas').attr('cash_id'),
                cr_id:$('#btn-decline-kas').attr('cr_id'),
                _token:token
            };
        }
        else if (type == "sales") {
            url = "/declineCashSales";
            param = {
                cash_id:$('#btn-decline-kas').attr('cash_id'),
                cs_id:$('#btn-decline-kas').attr('cs_id'),
                _token:token
            };
        }
        $.ajax({
            url:url,
            data:param,
            method:"post",
            success:function(e){
                ResetLoadingButton('.btn-konfirmasi', "Konfirmasi");
                $('.modal').modal("hide");
                if (e.status == -2){
                    notifikasi('error', e.header, e.message);
                    if (type=="admin") refreshCashAdmin();
                    else if (type=="gudang") refreshCashGudang();
                    else if (type=="armada") refreshCashArmada();
                    else if (type=="sales") refreshCashSales();
                    return false;
                }
                if (type=="admin") refreshCashAdmin();
                else if (type=="gudang") refreshCashGudang();
                else if (type=="armada") refreshCashArmada();
                else if (type=="sales") refreshCashSales();
                notifikasi('success', "Berhasil Tolak", "Berhasil Tolak Pengajuan");
                
            },
            error:function(e){
                ResetLoadingButton('.btn-konfirmasi', "Konfirmasi");
                if (handlePermissionError(e)) return;
                console.log(e);
            }
        });
    })

    function imageValue(image){
        $('#fotoProduksiImage').attr('src', public+"kas_admin/"+type+"/"+image);
        $('#fotoProduksiImage').attr('index', 0);
    }

    $(document).on("click", "#btn-lihat-bukti", function () {
        $("#add_cash_admin").modal("hide");
        $('.btn-prev,.btn-next').hide();
        $('#modalViewPhoto').modal("show");
    });
    $(document).on("click", "#btn-lihat-bukti-gudang", function () {
        $("#add_cash_gudang").modal("hide");
        $('.btn-prev,.btn-next').hide();
        $('#modalViewPhoto').modal("show");
    });
    $(document).on("click", "#btn-lihat-bukti-armada", function () {
        $("#add_cash_armada").modal("hide");
        $('.btn-prev,.btn-next').show();
        $('#modalViewPhoto').modal("show");
    });
    $(document).on("click", "#btn-lihat-bukti-sales", function () {
        $("#add_cash_sales").modal("hide");
        $('.btn-prev,.btn-next').show();
        $('#modalViewPhoto').modal("show");
    });

    $(document).on("hidden.bs.modal", "#modalViewPhoto", function () {
        if (type == "admin") $("#add_cash_admin").modal("show");
        else if (type == "gudang") $("#add_cash_gudang").modal("show");
        else if (type == "armada") $("#add_cash_armada").modal("show");
        else if (type == "sales") $("#add_cash_sales").modal("show");
        $('#modalViewPhoto').modal("hide");
    });

    $(document).on('click', '#btn-foto-bukti', function() {
        rotationAngle = 0;
        camRotation = 0;
        photoData = "";
        modeCamera=2;
        inputFile ="#bukti";
        cameraReturnModal = "#add_cash_admin";
        $("#video").removeClass("rot90 rot180 rot270");
        $("#preview-box").hide();
        $("#camera").show();

        startCamera();
        $("#add_cash_admin").modal("hide");
        $('#modalPhoto').modal('show');
    });

    $(document).on('click', '#btn-foto-bukti-gudang', function() {
        rotationAngle = 0;
        camRotation = 0;
        photoData = "";
        modeCamera=2;
        inputFile ="#bukti_gudang";
        cameraReturnModal = "#add_cash_gudang";
        $("#video").removeClass("rot90 rot180 rot270");
        $("#preview-box").hide();
        $("#camera").show();

        startCamera();
        $("#add_cash_gudang").modal("hide");
        $('#modalPhoto').modal('show');
    });
    $(document).on('click', '#btn-foto-bukti-armada', function() {
        rotationAngle = 0;
        camRotation = 0;
        photoData = "";
        modeCamera=3;
        inputFile ="#bukti_armada";
        cameraReturnModal = "#add_cash_armada";
        $("#video").removeClass("rot90 rot180 rot270");
        $("#preview-box").hide();
        $("#camera").show();

        startCamera();
        $("#add_cash_armada").modal("hide");
        $('#modalPhoto').modal('show');
    });
    $(document).on('click', '#btn-foto-bukti-sales', function() {
        rotationAngle = 0;
        camRotation = 0;
        photoData = "";
        modeCamera=3;
        inputFile ="#bukti_sales";
        cameraReturnModal = "#add_cash_sales";
        $("#video").removeClass("rot90 rot180 rot270");
        $("#preview-box").hide();
        $("#camera").show();

        startCamera();
        $("#add_cash_sales").modal("hide");
        $('#modalPhoto').modal('show');
    });

    $(document).on('click', '#uploadBtn', function(){
        if (type == "admin") {
            if (typeof hasPhotoInputValue === "function" ? hasPhotoInputValue($('#bukti').val()) : $('#bukti').val()) {
                $('#check_foto').show();
            } else {
                $('#check_foto').hide();
            }
            $("#add_cash_admin").modal("show");
        }
        else if (type == "gudang") {
            if (typeof hasPhotoInputValue === "function" ? hasPhotoInputValue($('#bukti_gudang').val()) : $('#bukti_gudang').val()) {
                $('#check_foto_gudang').show();
            } else {
                $('#check_foto_gudang').hide();
            }
            $("#add_cash_gudang").modal("show");
        }
        else if (type == "armada") {
            if (typeof hasPhotoInputValue === "function" ? hasPhotoInputValue($('#bukti_armada').val()) : $('#bukti_armada').val()) {
                $('#check_foto_armada').show();
            } else {
                $('#check_foto_armada').hide();
            }
            $("#add_cash_armada").modal("show");
        }
        else if (type == "sales") {
            if (typeof hasPhotoInputValue === "function" ? hasPhotoInputValue($('#bukti_sales').val()) : $('#bukti_sales').val()) {
                $('#check_foto_sales').show();
            } else {
                $('#check_foto_sales').hide();
            }
            $("#add_cash_sales").modal("show");
        }
    })

    $(document).on('click', '.btn-prev', function(){
        var index = parseInt($('#fotoProduksiImage').attr('index'));
        console.log("index : "+index);
        
        if(index > 0){
            index -= 1;
            if (type == "armada"){
                $('#fotoProduksiImage').attr('src', public+"kas_admin/armada/"+list_photo[index]);
                $('#fotoProduksiImage').attr('index', index);
                $('#btn_download_photo').attr('href', public+"kas_admin/armada/"+list_photo[index]);
            }
            else if (type == "sales"){
                $('#fotoProduksiImage').attr('src', public+"kas_admin/sales/"+list_photo[index]);
                $('#fotoProduksiImage').attr('index', index);
                $('#btn_download_photo').attr('href', public+"kas_admin/sales/"+list_photo[index]);
            }
        }
    });
    $(document).on('click', '.btn-next', function(){
        var index = parseInt($('#fotoProduksiImage').attr('index'));
        console.log("index : "+index);
        if(index < list_photo.length - 1){
            index += 1;
            if (type == "armada"){
                $('#fotoProduksiImage').attr('src', public+"kas_admin/armada/"+list_photo[index]);
                $('#fotoProduksiImage').attr('index', index);
                $('#btn_download_photo').attr('href', public+"kas_admin/armada/"+list_photo[index]);
            }
            else if (type == "sales"){
                $('#fotoProduksiImage').attr('src', public+"kas_admin/sales/"+list_photo[index]);
                $('#fotoProduksiImage').attr('index', index);
                $('#btn_download_photo').attr('href', public+"kas_admin/sales/"+list_photo[index]);
            }
        }
    });

    function initCashDateRangePicker() {
        var $dr = $('#filter_date_range');
        if (!$dr.length || typeof $dr.daterangepicker !== 'function' || typeof moment !== 'function') return;
        $dr.daterangepicker(
            {
                autoUpdateInput: false,
                alwaysShowCalendars: true,
                showDropdowns: true,
                locale: {
                    format: 'DD-MM-YYYY',
                    separator: ' — ',
                    applyLabel: 'Terapkan',
                    cancelLabel: 'Hapus',
                    fromLabel: 'Dari',
                    toLabel: 'Sampai',
                    customRangeLabel: 'Kustom',
                    daysOfWeek: ['Mg', 'Sn', 'Sl', 'Rb', 'Km', 'Jm', 'Sb'],
                    monthNames: [
                        'Januari',
                        'Februari',
                        'Maret',
                        'April',
                        'Mei',
                        'Juni',
                        'Juli',
                        'Agustus',
                        'September',
                        'Oktober',
                        'November',
                        'Desember',
                    ],
                    firstDay: 1,
                },
                ranges: {
                    'Hari Ini': [moment(), moment()],
                    Kemarin: [moment().subtract(1, 'days'), moment().subtract(1, 'days')],
                    '7 Hari Terakhir': [moment().subtract(6, 'days'), moment()],
                    '30 Hari Terakhir': [moment().subtract(29, 'days'), moment()],
                    'Bulan Ini': [moment().startOf('month'), moment().endOf('month')],
                    'Bulan Lalu': [
                        moment().subtract(1, 'month').startOf('month'),
                        moment().subtract(1, 'month').endOf('month'),
                    ],
                },
            },
            function (startDate, endDate) {
                dates = [startDate.format('YYYY-MM-DD'), endDate.format('YYYY-MM-DD')];
            }
        );
        $dr.on('apply.daterangepicker', function (ev, picker) {
            $(this).val(picker.startDate.format('DD-MM-YYYY') + ' — ' + picker.endDate.format('DD-MM-YYYY'));
            dates = [picker.startDate.format('YYYY-MM-DD'), picker.endDate.format('YYYY-MM-DD')];
            reloadCashOperationalTable();
        });
        $dr.on('cancel.daterangepicker', function () {
            $(this).val('');
            dates = null;
            reloadCashOperationalTable();
        });
        $dr.val('');
    }
    function formatOpCashStatusOption(opt) {
        if (!opt.id && opt.id !== '') return opt.text;
        var dotCls = opt.id === '1'
            ? 'cash-st-dot--wait'
            : (opt.id === '2' ? 'cash-st-dot--done' : (opt.id === '3' ? 'cash-st-dot--rej' : 'cash-st-dot--all'));
        return $('<span class="cash-st-opt"><span class="cash-st-dot ' + dotCls + '"></span><span></span></span>')
            .find('span:last').text(opt.text).end();
    }

    function initOpCashStatusFilter() {
        var $st = $('#filter_status');
        if (!$st.length || typeof $st.select2 !== 'function') return;
        if ($st.hasClass('select2-hidden-accessible')) $st.select2('destroy');
        $st.select2({
            width: '100%',
            minimumResultsForSearch: Infinity,
            dropdownCssClass: 'cash-status-dd',
            templateResult: formatOpCashStatusOption,
            templateSelection: formatOpCashStatusOption,
        });
    }

    function formatOpCashTypeOption(opt) {
        if (!opt.id) return opt.text;
        var map = {
            admin:  { ic: 'fe-briefcase',  cls: 'cash-type-ic--admin' },
            gudang: { ic: 'fe-home',       cls: 'cash-type-ic--gudang' },
            armada: { ic: 'fe-truck',      cls: 'cash-type-ic--armada' },
            sales:  { ic: 'fe-user-check', cls: 'cash-type-ic--sales' },
        };
        var cfg = map[opt.id];
        if (!cfg) return opt.text;
        return $('<span class="cash-st-opt"><i class="fe ' + cfg.ic + ' cash-type-ic ' + cfg.cls + '"></i><span></span></span>')
            .find('span:last').text(opt.text).end();
    }

    function syncOpCashTypeTabs() {
        var $tabs = $('#cashTypeTabs');
        var $ct = $('#cashType');
        if (!$tabs.length || !$ct.length) return;
        var current = String($ct.val() || '');
        $tabs.find('.cash-type-tab').each(function () {
            var active = String($(this).attr('data-value') || '') === current;
            $(this).toggleClass('is-active', active).attr('aria-selected', active ? 'true' : 'false');
        });
    }

    function initOpCashTypeFilter() {
        var $ct = $('#cashType');
        var $tabs = $('#cashTypeTabs');
        if (!$ct.length) return;

        if ($tabs.length) {
            if ($ct.hasClass('select2-hidden-accessible')) $ct.select2('destroy');
            var iconMap = {
                admin:  'fe-briefcase',
                gudang: 'fe-home',
                armada: 'fe-truck',
                sales:  'fe-user-check',
            };
            var shortLabelMap = {
                admin:  'Admin',
                gudang: 'Gudang',
                armada: 'Armada',
                sales:  'Sales',
            };
            $tabs.empty();
            $ct.find('option').each(function () {
                var val = String($(this).val() || '');
                var fullLabel = $(this).text();
                if (!val) return;
                var ic = iconMap[val] || 'fe-layers';
                var shortLabel = shortLabelMap[val] || fullLabel;
                var $btn = $('<button type="button" class="cash-type-tab" role="tab"></button>')
                    .attr('data-value', val)
                    .attr('title', fullLabel)
                    .append($('<i class="fe ' + ic + '" aria-hidden="true"></i>'))
                    .append($('<span></span>').text(shortLabel));
                $tabs.append($btn);
            });
            syncOpCashTypeTabs();

            $tabs.off('click.opTypeTab').on('click.opTypeTab', '.cash-type-tab', function () {
                var val = String($(this).attr('data-value') || '');
                if (!val || val === String($ct.val() || '')) return;
                $ct.val(val).trigger('change');
            });
            $ct.off('change.opTypeTabSync').on('change.opTypeTabSync', syncOpCashTypeTabs);
            return;
        }

        if (typeof $ct.select2 !== 'function') return;
        if ($ct.hasClass('select2-hidden-accessible')) $ct.select2('destroy');
        $ct.select2({
            width: '100%',
            minimumResultsForSearch: Infinity,
            dropdownCssClass: 'cash-status-dd',
            templateResult: formatOpCashTypeOption,
            templateSelection: formatOpCashTypeOption,
        });
    }

    function updateOpFilterActiveBadge() {
        var $badge = $('#opFilterActiveBadge');
        var $toggle = $('#opFilterToggle');
        if (!$badge.length) return;
        var count = 0;
        if (String($('#filter_date_range').val() || '').trim() !== '') count++;
        if (String($('#filter_staff_id').val() || '').trim() !== '') count++;
        if (String($('#filter_status').val() || '').trim() !== '') count++;
        if (count > 0) {
            $badge.text($toggle.length ? String(count) : count + ' filter aktif').removeClass('is-empty');
            $toggle.addClass('has-active');
        } else {
            $badge.text('').addClass('is-empty');
            $toggle.removeClass('has-active');
        }
    }

    $(function () {
        initCashDateRangePicker();
        initOpCashTypeFilter();
        initOpCashStatusFilter();
        updateOpFilterActiveBadge();

        // Terapkan panel dropdown modern (.cash-status-dd) + placeholder pencarian ke dropdown Staff / Armada / Sales
        $(document).on('select2:open', '#filter_staff_id, #filter_customer_id, #filter_sales_id', function () {
            var $dd = $('.select2-container--open .select2-dropdown');
            $dd.addClass('cash-status-dd');
            var id = $(this).attr('id');
            var ph = id === 'filter_customer_id' ? 'Cari armada...' : (id === 'filter_sales_id' ? 'Cari sales...' : 'Cari staff...');
            $dd.find('.select2-search__field').attr('placeholder', ph);
        });

        // Modernisasi semua dropdown di modal Tambah Aktivitas Armada & Sales
        if ($('#jenis_input_armada').length && typeof $('#jenis_input_armada').select2 === 'function') {
            $('#jenis_input_armada').select2({
                width: '100%',
                minimumResultsForSearch: Infinity,
                dropdownParent: $('#add_cash_armada .modal-body'),
                dropdownCssClass: 'armada-modal-dd',
            });
        }
        if ($('#jenis_input_sales').length && typeof $('#jenis_input_sales').select2 === 'function') {
            $('#jenis_input_sales').select2({
                width: '100%',
                minimumResultsForSearch: Infinity,
                dropdownParent: $('#add_cash_sales .modal-body'),
                dropdownCssClass: 'armada-modal-dd',
            });
        }
        if ($('#aksi_sales').length && typeof $('#aksi_sales').select2 === 'function') {
            $('#aksi_sales').select2({
                width: '100%',
                minimumResultsForSearch: Infinity,
                dropdownParent: $('#add_cash_sales .modal-body'),
                dropdownCssClass: 'armada-modal-dd',
            });
        }
        $(document).on('select2:open', '#add_cash_armada select, #add_cash_sales select', function () {
            var $dd = $('.select2-container--open .select2-dropdown');
            $dd.addClass('armada-modal-dd');
            var id = $(this).attr('id') || '';
            var phMap = {
                customer_id_armada: 'Cari armada...',
                bank_account_armada: 'Cari rekening bank...',
                cc_id: 'Cari nama pencatatan...',
                staff_id_sales: 'Cari sales...',
                bank_account: 'Cari rekening bank...',
                cc_id_sales: 'Cari nama pencatatan...',
            };
            if (phMap[id]) {
                $dd.find('.select2-search__field').attr('placeholder', phMap[id]);
            }
        });

        $('#opFilterToggle').on('click', function () {
            var $btn = $(this);
            var $drawer = $('#opFilterDrawer');
            var willOpen = !$drawer.hasClass('is-open');
            $drawer.stop(true, true).slideToggle(180, function () {
                $drawer.toggleClass('is-open', willOpen);
            });
            $btn.toggleClass('is-open', willOpen).attr('aria-expanded', willOpen ? 'true' : 'false');
        });

        $('#filter_date_range').on('apply.daterangepicker cancel.daterangepicker change', updateOpFilterActiveBadge);
        $('#filter_staff_id, #filter_status, #cashType').on('change', function () {
            setTimeout(updateOpFilterActiveBadge, 0);
        });
        $(document).on('click', '.btn-clear', function () {
            setTimeout(updateOpFilterActiveBadge, 0);
        });
    });

    $(document).on('click', '.btn-clear', function(){
        dates = null;
        $('#filter_date_range').val('');
        $('#filter_status').val('').trigger('change.select2');
        $('#filter_staff_id').empty();
        $('#filter_customer_id').empty();
        $('#filter_sales_id').empty();
        if (type=="admin") refreshCashAdmin();
        else if (type=="gudang") refreshCashGudang();
        else if (type=="armada") refreshCashArmada();
        else if (type=="sales") refreshCashSales();
    })
    $(document).on('change', '#filter_staff_id', function(){
        if (type=="admin") refreshCashAdmin();
        else if (type=="gudang") refreshCashGudang();
    })
    $(document).on('change', '#filter_status', function(){
        refreshCashTable();
    })