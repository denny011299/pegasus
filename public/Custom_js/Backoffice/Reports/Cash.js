    var mode=1;
    var table;
    let debit = 0, credit1 = 0, credit2 = 0;
    var dates = null;
    var list_photo;
    var cashLoadXhr = null;
    var cashTableReady = false;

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

    function cashChildHas(rows) {
        return Array.isArray(rows) && rows.length > 0;
    }

    function cashNoteHtml(text) {
        return $("<div>").text(text == null ? "" : String(text)).html();
    }

    function cashChildColWidths() {
        var $aksiTh = $('#tableCash thead th:last-child');
        var aksiW = $aksiTh.length ? Math.round($aksiTh.outerWidth()) : 76;
        var $refTh = $('#tableCash thead th').eq(4);
        var refW = $refTh.length ? Math.round($refTh.outerWidth()) : 120;
        return [
            '72px',
            '104px',
            '310px',
            refW + 'px',
            '122px',
            '122px',
            '122px',
            '110px',
            '44px',
            'auto',
            aksiW + 'px',
        ];
    }

    function cashChildColgroupHtml() {
        var cols = cashChildColWidths();
        return '<colgroup>' + cols.map(function (c) { return '<col style="width:' + c + '">'; }).join('') + '</colgroup>';
    }

    function syncCashChildWidths() {
        var cols = cashChildColWidths();
        $('#tableCash .cash-child-table colgroup').each(function () {
            $(this).find('col').each(function (idx) {
                if (cols[idx]) $(this).css('width', cols[idx]);
            });
        });
    }

    function cashChildRowHtml(dateText, noteHtml, colKey, amountHtml, actionHtml) {
        var masuk = colKey === 'in' ? amountHtml : '';
        var keluar = colKey === 'out' ? amountHtml : '';
        var keluar1 = colKey === 'out1' ? amountHtml : '';
        return '<tr>' +
            '<td></td>' +
            '<td class="cash-ch-date">' + (dateText || '') + '</td>' +
            '<td class="cash-ch-note">' + (noteHtml || '') + '</td>' +
            '<td></td>' +
            '<td class="cash-ch-money cash-ch-money--in">' + masuk + '</td>' +
            '<td class="cash-ch-money cash-ch-money--out">' + keluar + '</td>' +
            '<td class="cash-ch-money cash-ch-money--out1">' + keluar1 + '</td>' +
            '<td></td>' +
            '<td class="cash-ch-act">' + (actionHtml || '') + '</td>' +
            '<td></td>' +
            '<td class="cash-ch-sticky-pad"></td>' +
            '</tr>';
    }

    function cashChildTotalRowHtml(total, hasOut, hasOut1) {
        var absText = formatRupiahMinus(Math.abs(total));
        var colKey = total >= 0 ? 'in' : (hasOut1 && !hasOut ? 'out1' : 'out');
        var valHtml = (total >= 0 ? '+ Rp ' : '- Rp ') + absText;
        var masuk = colKey === 'in' ? valHtml : '';
        var keluar = colKey === 'out' ? valHtml : '';
        var keluar1 = colKey === 'out1' ? valHtml : '';
        return '<tr class="cash-ch-total">' +
            '<td></td>' +
            '<td></td>' +
            '<td class="cash-ch-note">Total Akhir</td>' +
            '<td></td>' +
            '<td class="cash-ch-money cash-ch-money--in">' + masuk + '</td>' +
            '<td class="cash-ch-money cash-ch-money--out">' + keluar + '</td>' +
            '<td class="cash-ch-money cash-ch-money--out1">' + keluar1 + '</td>' +
            '<td></td>' +
            '<td></td>' +
            '<td></td>' +
            '<td class="cash-ch-sticky-pad"></td>' +
            '</tr>';
    }

    function cashChildWrapHtml(rowsHtml) {
        return '<div class="cash-child-wrap"><table class="cash-child-table">' +
            cashChildColgroupHtml() +
            '<tbody>' + rowsHtml + '</tbody></table></div>';
    }

    // Baris anakan Kas Besar: sejajar kolom Masuk / Keluar / Keluar 1 pada #tableCash.
    function cashDetailLine(dateValue, notes, amount, typeVal, fallbackOut, actionHtml) {
        var n = Math.abs(parseInt(amount, 10) || 0);
        var type = parseInt(typeVal, 10);
        var isOut = type === 2 || type === 3 || (!(type > 0) && !!fallbackOut);
        if (type === 1) isOut = false;
        var isOut1 = type === 3;
        var colKey = isOut1 ? 'out1' : (isOut ? 'out' : 'in');
        var typeName = isOut1 ? "Keluar 1" : (isOut ? "Keluar" : "Masuk");
        var signed = isOut ? -n : n;
        var dateText = dateValue ? moment(dateValue).format("D MMM YYYY") : "";
        var noteHtml = '<span class="fw-semibold text-dark me-1">' + typeName + '</span>' + cashNoteHtml(notes);
        var amountHtml = (isOut ? "- Rp " : "+ Rp ") + formatRupiahMinus(n);
        return {
            signed: signed,
            colKey: colKey,
            html: cashChildRowHtml(dateText, noteHtml, colKey, amountHtml, actionHtml || ''),
        };
    }

    function cashHasChildRow(rowData) {
        return !!(
            cashChildHas(rowData.armada_operasional) ||
            cashChildHas(rowData.armada_penyerahan) ||
            cashChildHas(rowData.sales_operasional) ||
            cashChildHas(rowData.sales_penyerahan) ||
            cashChildHas(rowData.admin_operasional) ||
            cashChildHas(rowData.admin_penyerahan)
        );
    }

    function cashControlColumn() {
        return {
            className: 'dt-control text-center',
            orderable: false,
            data: null,
            defaultContent: '',
            render: function (_data, _type, row) {
                return cashHasChildRow(row) ? '<i class="fe fe-plus-circle text-primary"></i>' : '';
            },
            width: '1%',
        };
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

    function expandCashChildRows() {
        setTimeout(function () {
            $('#tableCash tbody td.dt-control').each(function () {
                var $cell = $(this);
                if (!$cell.find('i.fe').length) return;
                if ($cell.closest('tr').hasClass('shown')) return;
                $cell.trigger('click');
            });
        }, 0);
    }

    function getCashExtraParams() {
        return {
            dates: dates,
            status: $('#filter_status').val() || '',
            created_by: $('#filter_cash_creator').val() || '',
            cash_source: $('#filter_cash_source').val() || '',
        };
    }

    function applyCashBesarMeta(json) {
        var meta = json && json.meta ? json.meta : {};
        if (meta.debits !== undefined) {
            updateCashFooterTotals(
                meta.debits,
                meta.credits1,
                meta.credits2,
                meta.sisa,
                meta.setor
            );
        }
    }

    function cashBesarAjax(dtData, callback) {
        abortCashLoad();
        cashLoadXhr = $.ajax({
            url: '/getCash',
            data: $.extend({}, dtData, getCashExtraParams()),
            method: 'get',
            beforeSend: function () {
                beginCashTableLoad();
            },
            success: function (json) {
                applyCashBesarMeta(json);
                callback(json);
            },
            error: function (err) {
                if (err && err.statusText === 'abort') return;
                if (handlePermissionError(err)) return;
                console.error('Gagal load kas:', err);
                callback({
                    draw: dtData.draw,
                    recordsTotal: 0,
                    recordsFiltered: 0,
                    data: [],
                });
            },
            complete: function (_xhr, status) {
                if (status === 'abort') return;
                hideCashSkeleton();
            },
        });
    }

    function refreshCash(resetPaging) {
        if (!table) return;
        table.ajax.reload(null, resetPaging !== false);
    }

    $(document).ready(function(){
        showCashSkeleton();
        inisialisasi();
    });
    
    $(document).on('click','.btnAdd',function(){
        mode=1;
        $('#add_cash .modal-title').html("Tambah Pencatatan Kas");
        $('#add_cash input').val("");
        $('.is-invalid').removeClass('is-invalid');
        $('#add_cash').modal("show");
        $('#cash_select').val("debit").trigger('change');
        $('#cash_tujuan').val("");

        let today = new Date();
        let yyyy = today.getFullYear();
        let mm = String(today.getMonth() + 1).padStart(2, '0');
        let dd = String(today.getDate()).padStart(2, '0');
        let todayStr = yyyy + '-' + mm + '-' + dd;
        $("#cash_date").val(todayStr);
    });
    
    function inisialisasi() {
        if ($.fn.DataTable.isDataTable('#tableCash')) {
            $('#tableCash').DataTable().destroy();
            $('#tableCash tbody').empty();
            cashTableReady = false;
        }

        table = $('#tableCash').DataTable({
            destroy: true,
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
            autoWidth: false,
            language: {
                search: ' ',
                sLengthMenu: '_MENU_',
                searchPlaceholder: "Cari Kas",
                info: "_START_ - _END_ of _TOTAL_ items",
                processing: '<div class="d-flex align-items-center gap-2"><span class="spinner-border spinner-border-sm text-primary" role="status" aria-hidden="true"></span><span>Memuat data...</span></div>',
                paginate: {
                    next: ' <i class=" fa fa-angle-right"></i>',
                    previous: '<i class="fa fa-angle-left"></i> '
                },
            },
            columns: [
                cashControlColumn(),
                { data: "date", width: "9%"},
                { data: "status_text", className: "text-center", width: "14%"},
                { data: "cash_description", width: "14%"},
                {
                    data: "return_docs",
                    width: "12%",
                    className: "col-cash-ref-stack",
                    defaultContent: "-",
                    render: function (docs) {
                        var nos = [];
                        (Array.isArray(docs) ? docs : []).forEach(function (doc) {
                            var no = String((doc && doc.no) || "").trim();
                            if (no) nos.push(no);
                        });
                        if (!nos.length) return '<span class="text-muted">-</span>';
                        return nos.map(function (no) {
                            return "<div>" + cashNoteHtml(no) + "</div>";
                        }).join("");
                    },
                },
                { data: "debit_text", className: "text-end", width: "10%"},
                { data: "credit_text1", className: "text-end", width: "12%"},
                { data: "credit_text2", className: "text-end", width: "12%"},
                {
                    data: "cash_saldo",
                    createdCell: function (cell, saldo, row) {
                        if (Number(row.status) === 2 && saldo != null) {
                            cell.title = row.cash_accepted_at ? 'ACC: ' + row.cash_accepted_at : 'Saldo sebelum pencatatan waktu ACC';
                        }
                    },
                    className: "text-end",
                    width: "11%",
                    defaultContent: "",
                    render: function (saldo, _type, row) {
                        if (parseInt(row.status, 10) !== 2 || saldo === null || saldo === undefined || saldo === "") {
                            return "";
                        }
                        return "Rp " + formatRupiahMinus(saldo);
                    },
                },
                { data: "created_by_name", defaultContent: "-" , render: function(data) { return typeof renderCreatedByName === "function" ? renderCreatedByName(data) : data; } },
                { data: "acc_by_name", defaultContent: "-" },
                { data: "updated_at_text", defaultContent: "-" },
                { data: "action", className: "text-center align-middle", width: "15%"},
            ],
            ajax: function (data, callback) {
                cashBesarAjax(data, callback);
            },
            initComplete: function () {
                var $filter = $('#tableCash_filter');
                if ($filter.length) {
                    $filter.find('label i.fa-search').remove();
                    $filter.find('label').prepend('<i class="fa fa-search"></i> ');
                    $('#tableSearch').empty().append($filter);
                }
                hideCashSkeleton();
            },
            drawCallback: function () {
                if (typeof feather !== 'undefined') feather.replace();
                expandCashChildRows();
            },
        });

        $('#tableCash')
            .off('preXhr.dt.cashLoad xhr.dt.cashLoad')
            .on('preXhr.dt.cashLoad', function () {
                beginCashTableLoad();
            })
            .on('xhr.dt.cashLoad', function () {
                setCashTableLoading(false);
            });
    }

    function updateCashFooterTotals(debits, credits1, credits2, sisa, setor) {
        $('#tableCash tfoot .debits').html(`Rp ${formatRupiahMinus(debits)}`);
        $('#tableCash tfoot .credits1').html(`(Rp ${formatRupiahMinus(credits1)})`);
        $('#tableCash tfoot .credits2').html(`(Rp ${formatRupiahMinus(credits2)})`);
        $('#tableCash tfoot .sisa').html(`Rp ${formatRupiahMinus(sisa)}`);
        $('#tableCash tfoot .setor').html(`Rp ${formatRupiahMinus(setor)}`);
        $('#totalAll').html(`Rp ${formatRupiahMinus(sisa)}`);
    }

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
        if (!cashHasChildRow(rowData)) return;

        if (cashChildHas(rowData.armada_operasional) || cashChildHas(rowData.armada_penyerahan)) {
            row.child(formatArmada(rowData)).show();
        }
        else if (cashChildHas(rowData.sales_operasional) || cashChildHas(rowData.sales_penyerahan)) {
            row.child(formatSales(rowData)).show();
        }
        else if (cashChildHas(rowData.admin_operasional) || cashChildHas(rowData.admin_penyerahan)) {
            row.child(formatAdmin(rowData)).show();
        }
        tr.addClass('shown');
        $icon.removeClass('fe-plus-circle').addClass('fe-minus-circle');
        syncCashChildWidths();
    });

    function formatArmada(rowData) {
        let operasional = rowData.armada_operasional;
        let penyerahan = rowData.armada_penyerahan;

        if ((!operasional || operasional.length === 0) && (!penyerahan || penyerahan.length === 0)) {
            return `
                <div class="p-3">
                    <em class="text-muted">Tidak ada detail operasional armada</em>
                </div>
            `;
        }
        let total = 0;
        let hasOut = false;
        let hasOut1 = false;
        let rowsHtml = '';

        if (penyerahan && penyerahan.length > 0) {
            penyerahan.forEach((p) => {
                var details = Array.isArray(p.detail_armada) ? p.detail_armada : [];
                if (details.length > 0) {
                    details.forEach(function (line) {
                        var rendered = cashDetailLine(p.cr_date, line.crd_notes, line.crd_nominal, line.crd_type, false);
                        total += rendered.signed;
                        if (rendered.colKey === 'out') hasOut = true;
                        if (rendered.colKey === 'out1') hasOut1 = true;
                        rowsHtml += rendered.html;
                    });
                    return;
                }
                var nom = parseInt(p.cr_nominal, 10) || 0;
                total += nom;
                rowsHtml += cashChildRowHtml(
                    moment(p.cr_date).format('D MMM YYYY'),
                    cashNoteHtml(p.cr_notes),
                    'in',
                    '+ Rp ' + formatRupiahMinus(nom),
                    ''
                );
            });
        }

        if (operasional && operasional.length > 0) {
            operasional.forEach((d) => {
                var buktiBtn = d.cr_img
                    ? '<a class="btn-action-icon p-1 btn-lihat-bukti-armada" data-img=\'' + d.cr_img + '\' title="Lihat Bukti"><i class="fe fe-eye"></i></a>'
                    : '';

                // API Keluar 1: tiap baris detail jadi anakan (bukan 1 ringkasan + tombol list).
                var isApiKeluar1 = parseInt(rowData.cash_type, 10) === 3 && !!(d.ref_payment_id)
                    && Array.isArray(d.detail_armada) && d.detail_armada.length > 0;
                if (isApiKeluar1) {
                    d.detail_armada.forEach(function (line, idx) {
                        var n = parseInt(line.crd_nominal, 10) || 0;
                        total -= n;
                        hasOut1 = true;
                        rowsHtml += cashChildRowHtml(
                            moment(d.cr_date).format('D MMM YYYY'),
                            cashNoteHtml(line.crd_notes || 'Keluar 1'),
                            'out1',
                            '- Rp ' + formatRupiahMinus(n),
                            idx === 0 ? buktiBtn : ''
                        );
                    });
                    return;
                }

                var armadaDetails = Array.isArray(d.detail_armada) ? d.detail_armada : [];
                if (armadaDetails.length > 0) {
                    armadaDetails.forEach(function (line, idx) {
                        var rendered = cashDetailLine(
                            d.cr_date,
                            line.crd_notes,
                            line.crd_nominal,
                            line.crd_type,
                            parseInt(d.cr_type, 10) !== 1,
                            idx === 0 ? buktiBtn : ''
                        );
                        total += rendered.signed;
                        if (rendered.colKey === 'out') hasOut = true;
                        if (rendered.colKey === 'out1') hasOut1 = true;
                        rowsHtml += rendered.html;
                    });
                    return;
                }

                var crType = parseInt(d.cr_type, 10);
                var nom = parseInt(d.cr_nominal, 10) || 0;
                if (crType === 1) total += nom;
                else if (crType >= 2) total -= nom;

                try {
                    var img = JSON.parse(d.cr_img);
                    list_photo = img || null;
                } catch (e) { list_photo = null; }

                var colKey = crType === 1 ? 'in' : (crType === 3 ? 'out1' : 'out');
                if (colKey === 'out') hasOut = true;
                if (colKey === 'out1') hasOut1 = true;
                rowsHtml += cashChildRowHtml(
                    moment(d.cr_date).format('D MMM YYYY'),
                    cashNoteHtml(d.cr_notes),
                    colKey,
                    (crType === 1 ? '+ Rp ' : '- Rp ') + formatRupiahMinus(nom),
                    buktiBtn
                );
            });
        }

        rowsHtml += cashChildTotalRowHtml(total, hasOut, hasOut1);
        return cashChildWrapHtml(rowsHtml);
    }

    function formatSales(rowData) {
        let operasional = rowData.sales_operasional;
        let penyerahan = rowData.sales_penyerahan;

        if ((!operasional || operasional.length === 0) && (!penyerahan || penyerahan.length === 0)) {
            return `
                <div class="p-3">
                    <em class="text-muted">Tidak ada detail operasional sales</em>
                </div>
            `;
        }

        let total = 0;
        let hasOut = false;
        let hasOut1 = false;
        let rowsHtml = '';

        if (penyerahan && penyerahan.length > 0) {
            penyerahan.forEach((p) => {
                var details = Array.isArray(p.detail_armada) ? p.detail_armada : [];
                if (details.length > 0) {
                    details.forEach(function (line) {
                        var rendered = cashDetailLine(p.cs_date, line.csd_notes, line.csd_nominal, line.csd_type, false);
                        total += rendered.signed;
                        if (rendered.colKey === 'out') hasOut = true;
                        if (rendered.colKey === 'out1') hasOut1 = true;
                        rowsHtml += rendered.html;
                    });
                    return;
                }
                var nom = parseInt(p.cs_nominal, 10) || 0;
                total += nom;
                rowsHtml += cashChildRowHtml(
                    moment(p.cs_date).format('D MMM YYYY'),
                    cashNoteHtml(p.cs_notes),
                    'in',
                    '+ Rp ' + formatRupiahMinus(nom),
                    ''
                );
            });
        }

        if (operasional && operasional.length > 0) {
            operasional.forEach((d) => {
                var buktiBtn = d.cs_img
                    ? '<a class="btn-action-icon p-1 btn-lihat-bukti-sales" data-img=\'' + d.cs_img + '\' title="Lihat Bukti"><i class="fe fe-eye"></i></a>'
                    : '';

                // API Keluar 1: tiap baris detail jadi anakan (bukan 1 ringkasan + tombol list).
                var isApiKeluar1 = parseInt(rowData.cash_type, 10) === 3 && !!(d.ref_payment_id)
                    && Array.isArray(d.detail_armada) && d.detail_armada.length > 0;
                if (isApiKeluar1) {
                    d.detail_armada.forEach(function (line, idx) {
                        var n = parseInt(line.csd_nominal, 10) || 0;
                        total -= n;
                        hasOut1 = true;
                        rowsHtml += cashChildRowHtml(
                            moment(d.cs_date).format('D MMM YYYY'),
                            cashNoteHtml(line.csd_notes || 'Keluar 1'),
                            'out1',
                            '- Rp ' + formatRupiahMinus(n),
                            idx === 0 ? buktiBtn : ''
                        );
                    });
                    return;
                }

                var salesDetails = Array.isArray(d.detail_armada) ? d.detail_armada : [];
                if (salesDetails.length > 0) {
                    salesDetails.forEach(function (line, idx) {
                        var rendered = cashDetailLine(
                            d.cs_date,
                            line.csd_notes,
                            line.csd_nominal,
                            line.csd_type,
                            parseInt(d.cs_transaction, 10) !== 1,
                            idx === 0 ? buktiBtn : ''
                        );
                        total += rendered.signed;
                        if (rendered.colKey === 'out') hasOut = true;
                        if (rendered.colKey === 'out1') hasOut1 = true;
                        rowsHtml += rendered.html;
                    });
                    return;
                }

                var csTx = parseInt(d.cs_transaction, 10);
                var nom = parseInt(d.cs_nominal, 10) || 0;
                if (csTx === 1) total += nom;
                else if (csTx >= 2) total -= nom;

                try {
                    var img = JSON.parse(d.cs_img);
                    list_photo = img || null;
                } catch (e) { list_photo = null; }

                var colKey = csTx === 1 ? 'in' : (csTx === 3 ? 'out1' : 'out');
                if (colKey === 'out') hasOut = true;
                if (colKey === 'out1') hasOut1 = true;
                rowsHtml += cashChildRowHtml(
                    moment(d.cs_date).format('D MMM YYYY'),
                    cashNoteHtml(d.cs_notes),
                    colKey,
                    (csTx === 1 ? '+ Rp ' : '- Rp ') + formatRupiahMinus(nom),
                    buktiBtn
                );
            });
        }

        rowsHtml += cashChildTotalRowHtml(total, hasOut, hasOut1);
        return cashChildWrapHtml(rowsHtml);
    }

    function formatAdmin(rowData) {
        let operasional = rowData.admin_operasional;
        let penyerahan = rowData.admin_penyerahan;

        if ((!operasional || operasional.length === 0) && (!penyerahan || penyerahan.length === 0)) {
            return `
                <div class="p-3">
                    <em class="text-muted">Tidak ada detail operasional admin</em>
                </div>
            `;
        }

        let total = 0;
        let hasOut = false;
        let hasOut1 = false;
        let rowsHtml = '';

        if (penyerahan && penyerahan.length > 0) {
            penyerahan.forEach((p) => {
                var details = Array.isArray(p.detail_admin) ? p.detail_admin : [];
                if (details.length > 0) {
                    details.forEach(function (line) {
                        var rendered = cashDetailLine(p.ca_date, line.cad_notes, line.cad_nominal, 1, false);
                        total += rendered.signed;
                        rowsHtml += rendered.html;
                    });
                    return;
                }
                var nom = parseInt(p.ca_nominal, 10) || 0;
                total += nom;
                rowsHtml += cashChildRowHtml(
                    moment(p.ca_date).format('D MMM YYYY'),
                    cashNoteHtml(p.ca_notes),
                    'in',
                    '+ Rp ' + formatRupiahMinus(nom),
                    ''
                );
            });
        }

        if (operasional && operasional.length > 0) {
            operasional.forEach((d) => {
                var buktiBtn = d.ca_img
                    ? '<a class="btn-action-icon p-1 btn-lihat-bukti-admin" data-img=\'' + d.ca_img + '\' title="Lihat Bukti"><i class="fe fe-eye"></i></a>'
                    : '';

                var adminDetails = Array.isArray(d.detail_admin) ? d.detail_admin : [];
                if (adminDetails.length > 0) {
                    adminDetails.forEach(function (line, idx) {
                        var rendered = cashDetailLine(d.ca_date, line.cad_notes, line.cad_nominal, 2, true, idx === 0 ? buktiBtn : '');
                        total += rendered.signed;
                        hasOut = true;
                        rowsHtml += rendered.html;
                    });
                    return;
                }

                var caTx = parseInt(d.ca_transaction, 10);
                var nom = parseInt(d.ca_nominal, 10) || 0;
                total -= nom;
                var colKey = caTx === 1 ? 'in' : (caTx === 3 ? 'out1' : 'out');
                if (colKey === 'out') hasOut = true;
                if (colKey === 'out1') hasOut1 = true;

                rowsHtml += cashChildRowHtml(
                    moment(d.ca_date).format('D MMM YYYY'),
                    cashNoteHtml(d.ca_notes),
                    colKey,
                    (caTx === 1 ? '+ Rp ' : '- Rp ') + formatRupiahMinus(nom),
                    buktiBtn
                );
            });
        }

        rowsHtml += cashChildTotalRowHtml(total, hasOut, hasOut1);
        return cashChildWrapHtml(rowsHtml);
    }

    $(window).on('resize.cashChild', syncCashChildWidths);

    $(document).on('click', '.btn-detail-sales', function () {
        var detail = JSON.parse($(this).attr('data-detail'));
        var notes  = $(this).attr('data-notes');
        let rows = '';
        let total = 0;

        detail.forEach(item => {
            total += parseInt(item.csd_nominal);
            rows += `
                <tr>
                    <td>${item.csd_notes ?? '-'}</td>
                    <td class="text-end">Rp ${formatRupiahMinus(item.csd_nominal)}</td>
                </tr>
            `;
        });

        $('#modal-detail-sales .modal-title').text(notes ?? 'Detail Operasional');
        $('#detail-sales-body').html(rows);
        $('#detail-sales-total').html(`Rp ${formatRupiahMinus(total)}`);
        $('#modal-detail-sales').modal('show');
    });
    $(document).on('click', '.btn-detail-admin', function () {
        var detail = JSON.parse($(this).attr('data-detail'));
        var notes  = $(this).attr('data-notes');
        let rows = '';
        let total = 0;

        detail.forEach(item => {
            total += parseInt(item.cad_nominal);
            rows += `
                <tr>
                    <td>${item.cad_notes ?? '-'}</td>
                    <td class="text-end">Rp ${formatRupiahMinus(item.cad_nominal)}</td>
                </tr>
            `;
        });

        $('#modal-detail-sales .modal-title').text(notes ?? 'Detail Operasional');
        $('#detail-sales-body').html(rows);
        $('#detail-sales-total').html(`Rp ${formatRupiahMinus(total)}`);
        $('#modal-detail-sales').modal('show');
    });
    $(document).on('click', '.btn-detail-armada', function () {
        var detail = JSON.parse($(this).attr('data-detail'));
        var notes  = $(this).attr('data-notes');
        let rows = '';
        let total = 0;

        detail.forEach(item => {
            console.log(item)
            total += parseInt(item.crd_nominal);
            rows += `
                <tr>
                    <td>${item.crd_notes ?? '-'}</td>
                    <td class="text-end">Rp ${formatRupiahMinus(item.crd_nominal)}</td>
                </tr>
            `;
        });

        $('#modal-detail-sales .modal-title').text(notes ?? 'Detail Operasional');
        $('#detail-sales-body').html(rows);
        $('#detail-sales-total').html(`Rp ${formatRupiahMinus(total)}`);
        $('#modal-detail-sales').modal('show');
    });

    $(document).on("click",".btn-save",function(){
       LoadingButton(this);
        $('.is-invalid').removeClass('is-invalid');
        var url ="/insertCash";
        var valid=1;

        $("#add_cash .fill").each(function(){
            if ($(this).attr('id') == 'cash_tujuan' && $('#cash_select').val() != "credit1"){
                return true;
            }
            if ($(this).val()==null||$(this).val()=="null"||$(this).val()=="") {
                valid=-1;
                $(this).addClass('is-invalid');
            }
        });

        if(valid==-1){
            notifikasi('error', "Gagal Insert", 'Silahkan cek kembali inputan anda');
            ResetLoadingButton('.btn-save', mode == 1?"Tambah Pencatatan" : "Update Pencatatan");
            return false;
        };

        let type;
        if ($('#cash_select').val() == "debit"){
            type = 1;
        } else if ($('#cash_select').val() == "credit1") {
            type = 2;
        } else if ($('#cash_select').val() == "credit2") {
            type = 3;
        }

        param = {
            cash_date:$('#cash_date').val(),
            cash_description:$('#cash_description').val(),
            cash_type:type,
            cash_nominal:convertToAngkaMinus($('#cash_nominal').val()),
            // cash_tujuan: type == 2 ? $('#cash_tujuan').val() : null,
            _token:token
        };

        LoadingButton($(this));
        $.ajax({
            url:url,
            data: param,
            method:"post",
            headers: {
                'X-CSRF-TOKEN': token
            },
            success:function(e){      
                ResetLoadingButton(".btn-save", mode == 1?"Tambah Pencatatan" : "Update Pencatatan");      
                afterInsert();
            },
            error:function(e){
                ResetLoadingButton(".btn-save", mode == 1?"Tambah Pencatatan" : "Update Pencatatan");
                if (handlePermissionError(e)) return;
                console.log(e);
            }
        });
    });

    function afterInsert() {
        $(".modal").modal("hide");
        if(mode==1)notifikasi('success', "Berhasil Insert", "Berhasil Tambah Pencatatan Kas");
        else if(mode==2)notifikasi('success', "Berhasil Update", "Berhasil Update Pencatatan Kas");
        refreshCash();
    }

    $(document).on('change', '#cash_select', function(){
        if($(this).val() == "credit2"){
            $('#tujuan').show();
        } else {
            $('#tujuan').hide();
        }
    })

    function cashRowFromActionBtn($btn) {
        if (!table) return null;
        var $tr = $btn.closest("tr");
        if ($tr.hasClass("child")) {
            $tr = $tr.prev();
        }
        try {
            return table.row($tr).data() || null;
        } catch (e) {
            return null;
        }
    }

    function cashActionMeta($btn) {
        var row = cashRowFromActionBtn($btn) || {};
        var cashId = parseInt(row.cash_id || $btn.attr("cash_id") || 0, 10);
        var tujuan = parseInt(
            row.cash_tujuan != null ? row.cash_tujuan : $btn.attr("cash_tujuan"),
            10,
        );
        if (isNaN(tujuan)) tujuan = -1;
        return { cash_id: cashId, cash_tujuan: tujuan };
    }

    function cashAcceptUrl(tujuan) {
        if (tujuan === 1) return "/acceptCashAdmin";
        if (tujuan === 2) return "/acceptCashGudang";
        if (tujuan === 3) return "/acceptCashArmada";
        if (tujuan === 4) return "/acceptCashSales";
        if (tujuan === 0) return "/acceptCashBesar";
        return "";
    }

    function cashDeclineUrl(tujuan) {
        if (tujuan === 1) return "/declineCashAdmin";
        if (tujuan === 2) return "/declineCashGudang";
        if (tujuan === 3) return "/declineCashArmada";
        if (tujuan === 4) return "/declineCashSales";
        if (tujuan === 0) return "/declineCashBesar";
        return "";
    }

    function isCashApiError(resp) {
        return !!(
            resp &&
            typeof resp === "object" &&
            resp.status !== undefined &&
            parseInt(resp.status, 10) < 0
        );
    }

    $(document).on('click', '.btn_acc', function(){
        var meta = cashActionMeta($(this));
        if (!meta.cash_id) {
            notifikasi("error", "Gagal", "Data kas tidak ditemukan.");
            return;
        }
        showModalKonfirmasi(
            "Apakah yakin ingin Approve pencatatan kas ini?",
            "btn-accept-kas"
        );
        $('#btn-accept-kas')
            .attr("cash_id", meta.cash_id)
            .attr("cash_tujuan", meta.cash_tujuan);
        $('#btn-accept-kas').html("Konfirmasi");
    })

    $(document).on('click', '#btn-accept-kas', function(){
        LoadingButton(this);
        let tujuan = parseInt($('#btn-accept-kas').attr('cash_tujuan'), 10);
        let url = cashAcceptUrl(tujuan);
        if (!url) {
            ResetLoadingButton(".btn-konfirmasi", "Konfirmasi");
            notifikasi("error", "Gagal", "Tipe kas tidak dikenali (tujuan: " + tujuan + ").");
            return;
        }
        $.ajax({
            url:url,
            data:{
                cash_id:$('#btn-accept-kas').attr('cash_id'),
                _token:token
            },
            method:"post",
            success:function(e){
                if (isCashApiError(e)){
                    notifikasi('error', e.header || 'Gagal ACC', e.message || 'Konfirmasi gagal.');
                    ResetLoadingButton(".btn-konfirmasi", "Konfirmasi");   
                    return;
                }
                ResetLoadingButton('.btn-konfirmasi', "Konfirmasi");
                refreshCash();
                $('.modal').modal("hide");
                notifikasi('success', "Berhasil Terima", "Berhasil Terima Pencatatan Kas");
            },
            error:function(e){
                ResetLoadingButton('.btn-konfirmasi', "Konfirmasi");
                if (handlePermissionError(e)) return;
                console.log(e);
                notifikasi("error", "Gagal", "Konfirmasi kas gagal. Coba lagi.");
            }
        });
    })

    $(document).on('click', '.btn_decline', function(){
        var meta = cashActionMeta($(this));
        if (!meta.cash_id) {
            notifikasi("error", "Gagal", "Data kas tidak ditemukan.");
            return;
        }
        showModalDelete("Apakah yakin ingin tolak pencatatan kas ini?","btn-decline-kas");
        $('#btn-decline-kas')
            .attr("cash_id", meta.cash_id)
            .attr("cash_tujuan", meta.cash_tujuan);
        $('#btn-decline-kas').html("Konfirmasi");
    })

    $(document).on('click', '#btn-decline-kas', function(){
        LoadingButton(this);
        let tujuan = parseInt($('#btn-decline-kas').attr('cash_tujuan'), 10);
        let url = cashDeclineUrl(tujuan);
        if (!url) {
            ResetLoadingButton(".btn-konfirmasi", "Konfirmasi");
            notifikasi("error", "Gagal", "Tipe kas tidak dikenali (tujuan: " + tujuan + ").");
            return;
        }
        $.ajax({
            url:url,
            data:{
                cash_id:$('#btn-decline-kas').attr('cash_id'),
                _token:token
            },
            method:"post",
            success:function(e){
                if (isCashApiError(e)) {
                    notifikasi('error', e.header || 'Gagal Tolak', e.message || 'Penolakan gagal.');
                    ResetLoadingButton('.btn-konfirmasi', "Konfirmasi");
                    return;
                }
                ResetLoadingButton('.btn-konfirmasi', "Konfirmasi");
                refreshCash();
                $('.modal').modal("hide");
                notifikasi('success', "Berhasil Tolak", "Berhasil Tolak Pencatatan Kas");
            },
            error:function(e){
                ResetLoadingButton('.btn-konfirmasi', "Konfirmasi");
                if (handlePermissionError(e)) return;
                console.log(e);
                notifikasi("error", "Gagal", "Penolakan kas gagal. Coba lagi.");
            }
        });
    })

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
                        'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
                        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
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
            refreshCash();
        });
        $dr.on('cancel.daterangepicker', function () {
            $(this).val('');
            dates = null;
            refreshCash();
        });
        $dr.val('');
    }
    function formatCashStatusOption(opt) {
        if (!opt.id && opt.id !== '') return opt.text;
        var dotCls = opt.id === '1'
            ? 'cash-st-dot--wait'
            : (opt.id === '2' ? 'cash-st-dot--done' : 'cash-st-dot--all');
        return $('<span class="cash-st-opt"><span class="cash-st-dot ' + dotCls + '"></span><span></span></span>')
            .find('span:last').text(opt.text).end();
    }

    function initCashStatusFilter() {
        var $st = $('#filter_status');
        if (!$st.length || typeof $st.select2 !== 'function') return;
        if ($st.hasClass('select2-hidden-accessible')) $st.select2('destroy');
        $st.select2({
            width: '100%',
            minimumResultsForSearch: Infinity,
            dropdownCssClass: 'cash-status-dd',
            templateResult: formatCashStatusOption,
            templateSelection: formatCashStatusOption,
        });
    }

    $(function () {
        initCashDateRangePicker();
        initCashStatusFilter();
        if (typeof $.fn.select2 === 'function') {
            $('#filter_cash_creator').select2({
                width: '100%',
                placeholder: 'Pilih Pembuat',
                allowClear: true,
                dropdownCssClass: 'cash-status-dd',
            });
            $('#filter_cash_source').select2({
                width: '100%',
                placeholder: 'Pilih Sumber',
                allowClear: true,
                minimumResultsForSearch: Infinity,
                dropdownCssClass: 'cash-status-dd',
            });
            $(document).on('select2:open', '#filter_cash_creator', function () {
                $('.select2-container--open .select2-search__field').attr('placeholder', 'Cari pembuat...');
            });
        }
    });

    $(document).on('change', '#filter_status, #filter_cash_creator, #filter_cash_source', function () {
        refreshCash();
    });
    $(document).on('click', '.btn-clear', function(){
        dates = null;
        $('#filter_date_range').val('');
        $('#filter_status').val('').trigger('change.select2');
        $('#filter_cash_creator, #filter_cash_source').val(null).trigger('change.select2');
        refreshCash();
    })

    $(document).on("click", ".btn-lihat-bukti-armada", function () {
        var imgRaw = $(this).attr('data-img');
        
        try {
            list_photo = JSON.parse(imgRaw);
        } catch(e) {
            list_photo = [imgRaw];
        }

        if (!list_photo || list_photo.length === 0) return;
        $('#fotoProduksiImage').attr('src', public + "kas_admin/armada/" + list_photo[0]);
        $('#fotoProduksiImage').attr('index', 0);
        $('#btn_download_photo').attr('href', public + "kas_admin/armada/" + list_photo[0]);
        $('#jumlahFoto').html(list_photo.length);
        $('.btn-prev, .btn-next').show();
        $('#modalViewPhoto').modal("show");
    });
    $(document).on("click", ".btn-lihat-bukti-sales", function () {
        var imgRaw = $(this).attr('data-img');
        
        try {
            list_photo = JSON.parse(imgRaw);
        } catch(e) {
            list_photo = [imgRaw];
        }

        if (!list_photo || list_photo.length === 0) return;
        $('#fotoProduksiImage').attr('src', public + "kas_admin/sales/" + list_photo[0]);
        $('#fotoProduksiImage').attr('index', 0);
        $('#btn_download_photo').attr('href', public + "kas_admin/sales/" + list_photo[0]);
        $('#jumlahFoto').html(list_photo.length);
        $('.btn-prev, .btn-next').show();
        $('#modalViewPhoto').modal("show");
    });
    $(document).on("click", ".btn-lihat-bukti-admin", function () {
        var imgRaw = $(this).attr('data-img');
        
        try {
            list_photo = JSON.parse(imgRaw);
        } catch(e) {
            list_photo = [imgRaw];
        }

        if (!list_photo || list_photo.length === 0) return;
        $('#fotoProduksiImage').attr('src', public + "kas_admin/admin/" + list_photo[0]);
        $('#fotoProduksiImage').attr('index', 0);
        $('#btn_download_photo').attr('href', public + "kas_admin/admin/" + list_photo[0]);
        $('#jumlahFoto').html(list_photo.length);
        $('.btn-prev, .btn-next').show();
        $('#modalViewPhoto').modal("show");
    });

    $(document).on('click', '.btn-prev', function(){
        var index = parseInt($('#fotoProduksiImage').attr('index'));
        console.log("index : "+index);
        
        if(index > 0){
            index -= 1;
            $('#fotoProduksiImage').attr('src', public+"kas_admin/armada/"+list_photo[index]);
            $('#fotoProduksiImage').attr('index', index);
            $('#btn_download_photo').attr('href', public+"kas_admin/armada/"+list_photo[index]);
        }
    });
    $(document).on('click', '.btn-next', function(){
        var index = parseInt($('#fotoProduksiImage').attr('index'));
        console.log("index : "+index);
        if(index < list_photo.length - 1){
            index += 1;
            $('#fotoProduksiImage').attr('src', public+"kas_admin/armada/"+list_photo[index]);
            $('#fotoProduksiImage').attr('index', index);
            $('#btn_download_photo').attr('href', public+"kas_admin/armada/"+list_photo[index]);
        }
    });