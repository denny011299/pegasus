(function () {
    var catalog = null;
    var createIds = {};
    var attachPick = {};
    var reviewPick = {};
    var absentIds = {};
    var groupOn = {};
    var groupName = {};

    var staged = !!(window.MANUAL_SYNC && window.MANUAL_SYNC.staged);

    function storedMap(key) {
        try { return JSON.parse(sessionStorage.getItem(key) || '{}') || {}; } catch (e) { return {}; }
    }

    function saveStoredMap(key, value) {
        sessionStorage.setItem(key, JSON.stringify(value));
    }

    function pendingReview() {
        var absent = storedMap('dmsAbsent');
        var kept = storedMap('dmsKept');
        return (catalog && catalog.review_pmo || []).filter(function (row) {
            return !absent[row.id] && !kept[row.id];
        });
    }

    function gapRows() {
        var rows = (catalog && catalog.unmatched_pmo || []).slice();
        var absent = storedMap('dmsAbsent');
        (catalog && catalog.review_pmo || []).forEach(function (row) {
            if (!absent[row.id]) return;
            rows.push({
                id: row.id,
                name: row.name,
                sku: row.sku,
                category: row.category,
                unit: row.unit,
                is_active: row.is_active,
                note: 'Ditandai tidak ada di Perlu Dicek',
                attach_candidates: [],
                group_key: null,
            });
        });
        return rows;
    }

    function mappings() {
        var rows = [];
        var seen = {};
        function pushMap(from, val) {
            from = parseInt(from, 10);
            if (!from || seen[from] || !val) return;
            seen[from] = true;
            if (val === 'unlink') rows.push({ from_variant_id: from, unlink: true });
            else if (String(val).indexOf('pmo:') === 0) rows.push({ from_variant_id: from, pmo_product_id: String(val).slice(4) });
            else rows.push({ from_variant_id: from, pmo_product_id: String(val) });
        }
        $('#dms-body select.dms-map').each(function () {
            pushMap($(this).closest('tr').data('variant'), String($(this).val() || ''));
        });
        Object.keys(reviewPick).forEach(function (pmoId) {
            if (reviewPick[pmoId]) pushMap(reviewPick[pmoId], pmoId);
        });
        return rows;
    }

    function groupedIds() {
        var ids = {};
        (catalog && catalog.unmatched_groups || []).forEach(function (g) {
            if (!groupOn[g.key]) return;
            (g.member_ids || []).forEach(function (id) { ids[String(id)] = true; });
        });
        return ids;
    }

    function creates() {
        var grouped = groupedIds();
        var ids = Object.keys(createIds).filter(function (id) {
            return createIds[id] && !attachPick[id] && !grouped[id] && !reviewPick[id];
        });
        Object.keys(absentIds).forEach(function (id) {
            if (absentIds[id] && !reviewPick[id] && ids.indexOf(id) === -1) ids.push(id);
        });
        return ids;
    }

    function confirmedAbsent() {
        return Object.keys(absentIds).filter(function (id) { return absentIds[id] && !reviewPick[id]; });
    }

    function attaches() {
        return Object.keys(attachPick).filter(function (id) {
            return attachPick[id];
        }).map(function (id) {
            return { pmo_product_id: id, product_id: parseInt(attachPick[id], 10) };
        });
    }

    function groups() {
        var rows = [];
        (catalog && catalog.unmatched_groups || []).forEach(function (g) {
            if (!groupOn[g.key]) return;
            rows.push({
                name: String(groupName[g.key] || g.label || '').trim(),
                pmo_product_ids: g.member_ids || [],
            });
        });
        return rows;
    }

    function payload() {
        return { mappings: mappings(), creates: creates(), attaches: attaches(), groups: groups(), confirmed_absent: confirmedAbsent() };
    }

    function hasWork() {
        return mappings().length || creates().length || attaches().length || groups().length;
    }

    function haystack() {
        return Array.prototype.slice.call(arguments).join(' ').toLowerCase();
    }

    function skuText(row) {
        return (row.skus && row.skus.length) ? row.skus.join(', ') : (row.sku || '-');
    }

    function variantRows(list, fallbackName) {
        if (list && list.length) return list;
        return [{ variant_name: fallbackName || '-', name: fallbackName || '-', sku: '' }];
    }

    function variantName(v) {
        return (v && (v.variant_name || v.name)) || '-';
    }

    function variantSearch(list) {
        return (list || []).map(function (v) {
            return variantName(v) + ' ' + (v.sku || '');
        }).join(' ');
    }

    function pmoLabel(row) {
        var variant = variantName((row.variants || [])[0] || {});
        return [row.name, variant !== '-' && variant !== row.name ? variant : null, skuText(row) !== '-' ? skuText(row) : null]
            .filter(Boolean).join(' · ') || row.id;
    }

    function esc(v) {
        return $('<div>').text(v == null ? '' : String(v)).html();
    }

    function skuChip(sku, isPmo) {
        var val = String(sku || '').trim();
        if (!val || val === '-') {
            return '<span class="dms-sku-chip dms-sku-chip--empty">SKU kosong</span>';
        }
        return '<span class="dms-sku-chip' + (isPmo ? ' dms-sku-chip--pmo' : '') + '">' + esc(val) + '</span>';
    }

    function updateStageFooters() {
        var matchChecked = $('#dms-match-body .dms-match-pick:checked').length;
        $('#dms-match-picked').text(matchChecked + ' pasangan dipilih');

        var revRows = staged ? pendingReview() : (catalog && catalog.review_pmo || []);
        var revDone = 0;
        var revLinks = 0;
        var revAbsent = 0;
        revRows.forEach(function (row) {
            if (reviewPick[row.id]) { revDone++; revLinks++; }
            else if (!row.create_locked && absentIds[row.id]) { revDone++; revAbsent++; }
        });
        $('#dms-review-progress').text(revDone + ' / ' + revRows.length + ' selesai');
        $('#dms-review-foot-hint').text(
            revDone === revRows.length && revRows.length
                ? revLinks + ' dihubungkan · ' + revAbsent + ' masuk tahap 3'
                : 'Sisa ' + (revRows.length - revDone) + ' baris belum dipilih'
        );

        var c = creates().length;
        var a = attaches().length;
        var g = groups().length;
        var gapParts = [];
        if (c) gapParts.push(c + ' buat baru');
        if (a) gapParts.push(a + ' tambah varian');
        if (g) gapParts.push(g + ' kelompok');
        $('#dms-gap-foot-hint').text(gapParts.length ? gapParts.join(' · ') + ' dipilih' : '0 produk dipilih');
    }

    function updatePendingBar() {
        updateStageFooters();
        var m = mappings().length;
        var c = creates().length;
        var a = attaches().length;
        var g = groups().length;
        var total = m + c + a + g;
        $('#dms-pending-dot').toggleClass('has-changes', total > 0);
        if (!total) {
            $('#dms-pending-text').text('Belum ada perubahan dipilih');
            return;
        }
        var parts = [];
        if (m) parts.push(m + ' mapping');
        if (c) parts.push(c + ' buat baru');
        if (a) parts.push(a + ' tambah varian');
        if (g) parts.push(g + ' kelompok');
        $('#dms-pending-text').text(parts.join(' · ') + ' siap disimpan');
    }

    function renderSnapshot(s) {
        if (!s) return;
        var c = matchCounts();
        var reviewCount = staged ? pendingReview().length : (catalog && catalog.review_pmo ? catalog.review_pmo.length : 0);
        var gapCount = staged ? gapRows().length : (catalog && catalog.unmatched_pmo ? catalog.unmatched_pmo.length : 0);
        $('[data-jump-count="match"]').text(c.total);
        $('[data-jump-count="review"]').text(reviewCount);
        $('[data-jump-count="gap"]').text(gapCount);
        $('[data-jump-count="map"]').text(s.products_active_no_ref || 0);

        var items = [
            { lbl: 'Produk Aktif', val: s.products_active, cls: 'dms-kpi--blue', ic: 'fe-package' },
            { lbl: 'Varian Tanpa Ref', val: s.products_active_no_ref, cls: 'dms-kpi--amber', ic: 'fe-alert-circle' },
            { lbl: 'Varian Terhubung', val: s.products_linked, cls: 'dms-kpi--green', ic: 'fe-link' },
            { lbl: 'Nama Sama', val: c.exact, cls: 'dms-kpi--emerald', ic: 'fe-check-circle' },
            { lbl: 'Perlu Dicek', val: reviewCount, cls: 'dms-kpi--orange', ic: 'fe-help-circle' },
            { lbl: 'Belum Ada di IPM', val: gapCount, cls: 'dms-kpi--indigo', ic: 'fe-plus-circle' },
        ];
        var isGrid = !$('#dms-snapshot').hasClass('row');
        var html = items.map(function (it) {
            if (isGrid) {
                return '<div class="dms-kpi ' + it.cls + '">' +
                    '<div class="dms-kpi-top"><span class="dms-kpi-lbl" title="' + it.lbl + '">' + it.lbl + '</span><span class="dms-kpi-ic"><i class="fe ' + it.ic + '"></i></span></div>' +
                    '<div class="dms-kpi-val">' + Number(it.val || 0).toLocaleString('id-ID') + '</div></div>';
            }
            return '<div class="col-md"><div class="card"><div class="card-body py-3"><div class="dms-note">' +
                it.lbl + '</div><div class="fs-5 fw-semibold">' + it.val + '</div></div></div></div>';
        }).join('');
        $('#dms-snapshot').html(html);
    }

    function optionHtml(variant) {
        var html = '<option value="">Tidak diubah</option>';
        var suggestId = String(variant.suggest_pmo_id || '');
        if (suggestId) {
            html += '<optgroup label="Usulan nama">';
            (catalog.pmo_products || []).forEach(function (u) {
                if (String(u.id) === suggestId) {
                    html += '<option value="pmo:' + u.id + '">PMO · ' + pmoLabel(u) + '</option>';
                }
            });
            html += '</optgroup>';
        }
        html += '<optgroup label="Hubungkan ke produk PMO">';
        (catalog.pmo_products || []).forEach(function (u) {
            if (suggestId && String(u.id) === suggestId) return;
            html += '<option value="pmo:' + u.id + '">PMO · ' + pmoLabel(u) + '</option>';
        });
        html += '</optgroup>';
        if (variant.ref_product_id) {
            html += '<optgroup label="Lepas hubungan"><option value="unlink">Lepas ref PMO sekarang</option></optgroup>';
        }
        return html;
    }

    function setMapValue($sel, val) {
        if (!$sel.length) return;
        initSelect($sel);
        $sel.val(val).trigger('change');
        $sel.closest('tr').toggleClass('dms-map-filled', !!val);
    }

    function initSelect($sel) {
        if ($sel.hasClass('select2-hidden-accessible')) return;
        $sel.select2({
            width: '100%',
            dropdownParent: $(document.body),
            placeholder: 'Tidak diubah',
        });
    }

    function destroySelects() {
        $('#dms-body select.dms-map').each(function () {
            if ($(this).hasClass('select2-hidden-accessible')) $(this).select2('destroy');
        });
    }

    function renderPmoTable() {
        var q = String($('#dms-search-pmo').val() || '').toLowerCase();
        var html = '';
        (catalog.pmo_products || []).forEach(function (u) {
            var ipm = (u.ipm_products || []).map(function (x) {
                return ipmNameLabel(x.product_name, x.variant_name) + ' #' + (x.variant_id || x.product_id);
            }).join(', ') || '-';
            if (q && haystack(u.name, variantSearch(u.variants), skuText(u), u.category, u.default_unit_name, u.id, ipm).indexOf(q) === -1) return;
            var grouped = groupedIds();
            var createCell = '-';
            if (u.bucket === 'create' && !grouped[u.id]) {
                createCell = '<input type="checkbox" class="form-check-input dms-create" data-pmo="' + u.id + '"' + (createIds[u.id] ? ' checked' : '') + '>';
            } else if (u.bucket === 'exact') {
                createCell = '<span class="dms-note">Nama sama, hubungkan</span>';
            } else if (u.bucket === 'review') {
                createCell = '<span class="dms-note">Perlu dicek</span>';
            } else if (grouped[u.id]) {
                createCell = '<span class="dms-note">Masuk kelompok</span>';
            }
            var variants = variantRows(u.variants, u.name);
            variants.forEach(function (v) {
                html += '<tr data-pmo="' + u.id + '">' +
                    '<td>' + (u.name || '-') + ' <span class="text-muted">' + u.id + '</span></td>' +
                    '<td>' + (v.sku || '-') + '</td>' +
                    '<td>' + (u.category || '-') + '</td>' +
                    '<td>' + (u.default_unit_name || '-') + '</td>' +
                    '<td>' + ipm + '</td>' +
                    '<td>' + createCell + '</td>' +
                    '</tr>';
            });
        });
        $('#dms-pmo-body').html(html || '<tr><td colspan="6" class="text-center text-muted">Tidak ada produk PMO.</td></tr>');
        var n = (catalog.pmo_products || []).length;
        $('#dms-pmo-note').text(n + ' produk dari /getProducts. Daftar disembunyikan; klik Tampilkan bila perlu.');
    }

    function candidateOptions(match) {
        var html = '<option value="">Pilih produk IPM</option>';
        (match.candidates || []).forEach(function (c) {
            var selected = String(match.suggested_variant_id || '') === String(c.variant_id) ? ' selected' : '';
            html += '<option value="' + c.variant_id + '"' + selected + '>' +
                candidateLabel(c) + '</option>';
        });
        return html;
    }

    function candsOne(match) {
        return (match.candidates || []).length === 1 ? match.candidates[0] : null;
    }

    function ipmNameLabel(productName, variantName) {
        var product = String(productName || '').trim() || '-';
        var variant = String(variantName || '').trim() || '-';
        return product + ' - ' + variant;
    }

    function candidateLabel(c) {
        var label = ipmNameLabel(c.product_name, c.variant_name) + ' · ' + (c.sku || '-') + ' #' + c.variant_id;
        if (Number(c.variant_status) !== 1) label += ' · nonaktif';
        return label;
    }

    function matchNote(match) {
        var cands = match.candidates || [];
        if (cands.length > 1) {
            var bits = cands.map(function (c) {
                return '#' + c.variant_id + (Number(c.variant_status) === 1 ? ' aktif' : ' nonaktif');
            });
            return 'Nama ini ada di ' + cands.length + ' varian IPM (' + bits.join(', ') + '). Pilih salah satu.';
        }
        if (cands[0] && Number(cands[0].variant_status) !== 1) {
            return 'Varian IPM ini nonaktif.';
        }
        return '';
    }

    function candidateByVariant(match, variantId) {
        var hit = null;
        (match.candidates || []).forEach(function (c) {
            if (String(c.variant_id) === String(variantId)) hit = c;
        });
        return hit;
    }

    function matchCounts() {
        var all = catalog.name_matches || catalog.sku_matches || [];
        var exact = 0;
        var similar = 0;
        var unique = 0;
        all.forEach(function (m) {
            if (m.match === 'exact') exact++;
            else similar++;
            if (m.unique) unique++;
        });
        return { total: all.length, exact: exact, similar: similar, unique: unique };
    }

    function renderMatchSummary() {
        var c = matchCounts();
        var items = [
            ['Nama sama', c.total],
            ['Unik', c.unique],
            ['Perlu dicek', (catalog.review_pmo || []).length],
            ['Belum ada', (catalog.unmatched_pmo || []).length],
        ];
        var isInline = $('#dms-match-summary').hasClass('dms-inline-summary');
        var html = items.map(function (it) {
            if (isInline) {
                return '<span>' + it[0] + ' <strong>' + it[1] + '</strong></span>';
            }
            return '<div class="col-md-3"><div class="card"><div class="card-body py-3"><div class="dms-note">' +
                it[0] + '</div><div class="fs-5 fw-semibold">' + it[1] + '</div></div></div></div>';
        }).join('');
        $('#dms-match-summary').removeClass('d-none').html(html);
    }

    function ipmPickHtml(match) {
        var cands = match.candidates || [];
        if (cands.length === 1) {
            var c = cands[0];
            var off = Number(c.variant_status) !== 1 ? ' <span class="dms-tag dms-tag--off">Nonaktif</span>' : '';
            return '<input type="hidden" class="dms-match-ipm" value="' + c.variant_id + '">' +
                '<div class="dms-prod-title">' + esc(c.product_name || '-') + off + '</div>' +
                '<div class="dms-prod-sub">' + esc(c.variant_name || '-') + '</div>';
        }
        return '<select class="form-select form-select-sm dms-match-ipm">' + candidateOptions(match) + '</select>';
    }

    function renderMatchTable() {
        var q = String($('#dms-search-match').val() || '').toLowerCase();
        var html = '';
        (catalog.name_matches || catalog.sku_matches || []).forEach(function (m, idx) {
            var candText = (m.candidates || []).map(function (c) {
                return c.product_name + ' ' + (c.variant_name || '') + ' ' + c.sku + ' ' + c.product_id;
            }).join(' ');
            if (q && haystack(m.pmo_name, m.pmo_variant_name, m.pmo_sku, m.pmo_product_id, candText).indexOf(q) === -1) return;
            var tags = m.remap
                ? '<span class="dms-tag dms-tag--similar"><i class="fe fe-alert-circle" style="font-size:11px;"></i>Ref beda</span>'
                : (m.match === 'exact'
                    ? '<span class="dms-tag dms-tag--exact"><i class="fe fe-check" style="font-size:11px;"></i>Sama</span>'
                    : '<span class="dms-tag dms-tag--similar"><i class="fe fe-alert-circle" style="font-size:11px;"></i>Mirip</span>');
            if (m.unique && !m.remap) {
                tags += '<span class="dms-tag dms-tag--unique">Unik</span>';
            }
            var badge = '<div class="dms-match-tags">' + tags + '</div>';
            if (m.shared_ipm) badge += '<div class="dms-note mt-1">Varian IPM juga cocok PMO lain</div>';
            var note = matchNote(m);
            if (m.remap && m.current_ref) {
                var swap = (catalog.name_matches || []).some(function (other) {
                    return other !== m && String(other.pmo_product_id) === String(m.current_ref);
                });
                if (swap) note = (note ? note + ' ' : '') + 'Ref ini dipakai pasangan lain. Simpan keduanya sekaligus.';
            }
            var suggested = candidateByVariant(m, m.suggested_variant_id) || candsOne(m);
            var pmoSku = m.pmo_sku || '-';
            var ipmSku = (suggested && suggested.sku) || '';
            html += '<tr data-match="' + idx + '" data-search="1">' +
                '<td class="text-center"><input type="checkbox" class="form-check-input dms-match-pick"' + (m.unique && !m.remap ? ' checked' : '') + '></td>' +
                '<td><div class="dms-prod-title">' + esc(m.pmo_name || '-') + '</div><div class="dms-prod-sub">ID ' + esc(m.pmo_product_id) + '</div></td>' +
                '<td>' + skuChip(pmoSku, true) + '</td>' +
                '<td>' + ipmPickHtml(m) + (m.remap && m.current_ref ? '<div class="dms-prod-sub text-warning">Ref sekarang ' + esc(m.current_ref) + '</div>' : '') + (note ? '<div class="dms-prod-sub text-warning">' + esc(note) + '</div>' : '') + '</td>' +
                '<td class="dms-match-ipm-sku">' + skuChip(ipmSku, false) + '</td>' +
                '<td class="text-center">' + badge + '</td>' +
                '</tr>';
        });
        $('#dms-match-body').html(html || '<tr><td colspan="6" class="text-center text-muted py-4">Tidak ada nama yang sama.</td></tr>');
        updateStageFooters();
    }

    function groupByKey(key) {
        var hit = null;
        (catalog.unmatched_groups || []).forEach(function (g) {
            if (g.key === key) hit = g;
        });
        return hit;
    }

    var vpickRow = null;
    var $vpickTrigger = null;

    function reviewRowById(pmoId) {
        var hit = null;
        (catalog && catalog.review_pmo || []).forEach(function (r) {
            if (String(r.id) === String(pmoId)) hit = r;
        });
        return hit;
    }

    function reviewCandById(row, variantId) {
        var hit = null;
        (row && row.candidates || []).forEach(function (c) {
            if (String(c.variant_id) === String(variantId)) hit = c;
        });
        return hit;
    }

    function vpickItemHtml(c) {
        var prod = String(c.product_name || '-').trim() || '-';
        var vari = String(c.variant_name || c.product_name || '-').trim() || '-';
        var isOff = Number(c.variant_status) !== 1;
        var sku = String(c.sku || '').trim();
        var ref = String(c.current_ref || '').trim();
        return '<div class="dms-vpick-prod">' + esc(prod) + '</div>' +
            '<div class="dms-vpick-var-row">' +
                '<span class="dms-vpick-var">' + esc(vari) + '</span>' +
                (sku ? '<span class="dms-vpick-sku">' + esc(sku) + '</span>' : '') +
                (ref ? '<span class="dms-vpick-sku">Ref ' + esc(ref) + '</span>' : '') +
                (c.remap ? '<span class="dms-tag dms-tag--similar">Ref beda</span>' : '') +
                (c.match === 'current' ? '<span class="dms-tag dms-tag--exact">Ref sekarang</span>' : '') +
                (isOff ? '<span class="dms-tag dms-tag--off">Nonaktif</span>' : '') +
            '</div>';
    }

    function vpickTriggerHtml(row, pickedId) {
        var c = pickedId ? reviewCandById(row, pickedId) : null;
        var isOff = !!(c && Number(c.variant_status) !== 1);
        var cls = 'dms-vpick-trigger' + (c ? ' is-picked' : '') + (isOff ? ' is-off' : '');
        var inner = c
            ? vpickItemHtml(c)
            : '<span class="dms-vpick-placeholder">Pilih varian IPM</span>';
        return '<button type="button" class="' + cls + '" data-pmo="' + esc(row.id) + '" aria-haspopup="listbox" aria-expanded="false">' +
            '<div class="dms-vpick-body">' + inner + '</div>' +
            '<i class="fe fe-chevron-down dms-vpick-chev"></i>' +
            '</button>';
    }

    function closeVpickMenu() {
        $('#dms-vpick-menu').remove();
        if ($vpickTrigger) {
            $vpickTrigger.removeClass('is-open').attr('aria-expanded', 'false');
            $vpickTrigger = null;
        }
        vpickRow = null;
    }

    function openVpickMenu($btn) {
        var pmoId = String($btn.data('pmo') || '');
        var wasSame = $vpickTrigger && $vpickTrigger[0] === $btn[0];
        closeVpickMenu();
        if (wasSame) return;

        var row = reviewRowById(pmoId);
        if (!row) return;
        vpickRow = row;
        $vpickTrigger = $btn;
        $btn.addClass('is-open').attr('aria-expanded', 'true');

        var currentId = String(reviewPick[row.id] || '');
        var menuHtml = '';
        if (currentId) {
            menuHtml += '<button type="button" class="dms-vpick-opt dms-vpick-opt--clear" data-variant=""><i class="fe fe-x me-1"></i>Kosongkan pilihan</button>';
        }
        (row.candidates || []).forEach(function (c) {
            var isOff = Number(c.variant_status) !== 1;
            var isSel = currentId && currentId === String(c.variant_id);
            var cls = 'dms-vpick-opt' + (isOff ? ' is-off' : '') + (isSel ? ' is-selected' : '');
            menuHtml += '<button type="button" class="' + cls + '" data-variant="' + esc(c.variant_id) + '">' + vpickItemHtml(c) + '</button>';
        });
        if (!(row.candidates || []).length) {
            menuHtml = '<div class="text-muted small px-2 py-2">Tidak ada kandidat varian IPM.</div>';
        }

        var $menu = $('<div id="dms-vpick-menu" role="listbox"></div>').html(menuHtml).appendTo(document.body);
        var rect = $btn[0].getBoundingClientRect();
        var width = Math.max(rect.width, 320);
        var maxLeft = Math.max(8, window.innerWidth - width - 8);
        var left = Math.min(rect.left, maxLeft);
        var menuHeight = Math.min($menu.outerHeight() || 240, 300);
        var spaceBelow = window.innerHeight - rect.bottom - 10;
        var top = spaceBelow >= menuHeight || spaceBelow >= rect.top
            ? rect.bottom + 4
            : Math.max(8, rect.top - menuHeight - 4);
        $menu.css({ left: left + 'px', top: top + 'px', width: width + 'px' });
    }

    function prefillReviewPicks() {
        var used = {};
        pendingReview().forEach(function (row) {
            var id = String(row.suggested_variant_id || '');
            if (!id) return;
            used[id] = used[id] ? 'clash' : String(row.id);
        });
        pendingReview().forEach(function (row) {
            if (reviewPick[row.id] || absentIds[row.id]) return;
            var id = String(row.suggested_variant_id || '');
            if (!id || used[id] === 'clash' || row.remap) return;
            reviewPick[row.id] = id;
        });
    }

    function renderReviewTable() {
        closeVpickMenu();
        var q = String($('#dms-search-review').val() || '').toLowerCase();
        var html = '';
        (staged ? pendingReview() : (catalog.review_pmo || [])).forEach(function (row) {
            var candText = (row.candidates || []).map(function (c) {
                return (c.product_name || '') + ' ' + (c.variant_name || '') + ' ' + (c.sku || '');
            }).join(' ');
            if (q && haystack(row.name, row.sku, row.id, row.note, candText).indexOf(q) === -1) return;
            var action = row.create_locked
                ? '<span class="dms-note">Wajib pilih varian</span>'
                : '<label class="dms-check-pill"><input type="checkbox" class="form-check-input dms-absent" data-pmo="' + esc(row.id) + '"' + (absentIds[row.id] ? ' checked' : '') + '><span>Tidak ada</span></label>';
            var picked = reviewCandById(row, reviewPick[row.id]);
            var refNote = picked && picked.current_ref
                ? '<div class="dms-prod-sub text-warning">Ref sekarang ' + esc(picked.current_ref) + '</div>'
                : '';
            var isDoneRow = !!(reviewPick[row.id] || (!row.create_locked && absentIds[row.id]));
            html += '<tr class="' + (isDoneRow ? 'dms-map-filled' : '') + '">' +
                '<td><div class="dms-prod-title">' + esc(row.name || '-') + '</div><div class="dms-prod-sub">ID ' + esc(row.id) + '</div>' +
                (row.remap ? '<div class="dms-match-tags mt-1"><span class="dms-tag dms-tag--similar">Ref beda</span></div>' : '') +
                '</td>' +
                '<td>' + skuChip(row.sku, true) + '</td>' +
                '<td><div class="dms-prod-sub m-0">' + esc(row.note || '-') + '</div></td>' +
                '<td>' + vpickTriggerHtml(row, reviewPick[row.id]) + refNote + '</td>' +
                '<td>' + action + '</td>' +
                '</tr>';
        });
        $('#dms-review-body').html(html || '<tr><td colspan="5" class="text-center text-muted py-4">Tidak ada produk yang perlu dicek.</td></tr>');
        updateStageFooters();
    }

    function renderGapGroups() {
        var groupsList = catalog.unmatched_groups || [];
        if (!groupsList.length) {
            $('#dms-gap-groups').html('');
            return;
        }
        var html = '<div class="dms-groups-wrap"><div class="dms-note mb-2">Kelompok PMO yang mirip dan belum punya induk di IPM. Centang kelompok untuk dibuat jadi satu produk; nama bisa diubah.</div>';
        groupsList.forEach(function (g) {
            var on = !!groupOn[g.key];
            var name = groupName[g.key] != null ? groupName[g.key] : (g.label || '');
            html += '<div class="dms-group' + (on ? ' dms-group-on' : '') + '" data-group="' + g.key + '">' +
                '<div class="d-flex justify-content-between gap-2 flex-wrap align-items-center">' +
                    '<label class="mb-0 fw-semibold"><input type="checkbox" class="form-check-input dms-group-pick me-1"' + (on ? ' checked' : '') + '> ' +
                    (g.label || g.key) + ' <span class="text-muted fw-normal">' + (g.member_ids || []).length + ' produk</span></label>' +
                    '<input type="text" class="form-control form-control-sm dms-group-name" style="max-width:280px" value="' + $('<div>').text(name).html() + '">' +
                '</div>' +
                '<div class="dms-note mt-1">' + (g.names || []).join(' · ') + '</div>' +
            '</div>';
        });
        html += '</div>';
        $('#dms-gap-groups').html(html);
    }

    function gapAction(row) {
        var cands = row.attach_candidates || [];
        if (cands.length) {
            var html = '<select class="form-select form-select-sm dms-attach" data-pmo="' + row.id + '">' +
                '<option value="">Jangan tambah</option>';
            cands.forEach(function (c) {
                var sel = String(attachPick[row.id] || '') === String(c.product_id) ? ' selected' : '';
                html += '<option value="' + c.product_id + '"' + sel + '>Tambah varian · ' + (c.product_name || '-') + ' #' + c.product_id + '</option>';
            });
            html += '</select>';
            return html;
        }
        if (row.group_key) {
            var g = groupByKey(row.group_key);
            return '<span class="dms-note">Kelompok ' + ((g && g.label) || row.group_key) + (groupOn[row.group_key] ? ' · dipakai' : '') + '</span>';
        }
        return '<label class="dms-check-pill"><input type="checkbox" class="form-check-input dms-create" data-pmo="' + esc(row.id) + '"' + (createIds[row.id] ? ' checked' : '') + '><span>Buat di IPM</span></label>';
    }

    function gapSuggest(row) {
        var cands = row.attach_candidates || [];
        if (cands.length) {
            return cands.map(function (c) {
                return (c.product_name || '-') + ' #' + c.product_id + ' · ' + (c.reason || '');
            }).join('<br>');
        }
        if (row.group_key) {
            var g = groupByKey(row.group_key);
            return 'Mirip sesama PMO: ' + ((g && g.label) || row.group_key);
        }
        return row.note || '-';
    }

    function renderGapTable() {
        renderGapGroups();
        var q = String($('#dms-search-gap').val() || '').toLowerCase();
        var mode = String($('#dms-gap-filter').val() || 'all');
        var html = '';
        var shown = 0;
        var source = staged ? gapRows() : (catalog.unmatched_pmo || []);
        var total = source.length;
        source.forEach(function (row) {
            if (mode === 'active' && Number(row.is_active) !== 1) return;
            if (mode === 'off' && Number(row.is_active) === 1) return;
            if (mode === 'note' && !row.note) return;
            if (mode === 'attach' && !(row.attach_candidates || []).length) return;
            if (mode === 'group' && !row.group_key) return;
            var candText = (row.attach_candidates || []).map(function (c) { return c.product_name + ' ' + c.product_id; }).join(' ');
            if (q && haystack(row.name, row.sku, row.category, row.unit, row.id, row.note, candText, row.group_key).indexOf(q) === -1) return;
            shown++;
            var statusTag = Number(row.is_active) === 1
                ? '<span class="dms-tag dms-tag--exact">Aktif</span>'
                : '<span class="dms-tag dms-tag--off">Nonaktif</span>';
            var isPicked = !!(createIds[row.id] || attachPick[row.id] || (row.group_key && groupOn[row.group_key]));
            if (staged) {
                html += '<tr class="' + (isPicked ? 'dms-map-filled' : '') + '">' +
                    '<td><div class="dms-prod-title">' + esc(row.name || '-') + '</div><div class="dms-prod-sub">ID ' + esc(row.id) + '</div></td>' +
                    '<td>' + skuChip(row.sku, true) + '</td>' +
                    '<td><div class="dms-prod-title" style="font-weight:500;">' + esc(row.category || '-') + '</div><div class="dms-prod-sub">' + esc(row.unit || '-') + '</div></td>' +
                    '<td class="text-center">' + statusTag + '</td>' +
                    '<td><div class="dms-prod-sub m-0">' + gapSuggest(row) + '</div></td>' +
                    '<td>' + gapAction(row) + '</td>' +
                    '</tr>';
            } else {
                html += '<tr>' +
                    '<td>' + esc(row.name || '-') + ' <span class="text-muted">' + esc(row.id) + '</span></td>' +
                    '<td>' + esc(row.sku || '-') + '</td>' +
                    '<td>' + esc(row.category || '-') + '</td>' +
                    '<td>' + esc(row.unit || '-') + '</td>' +
                    '<td>' + statusTag + '</td>' +
                    '<td>' + gapSuggest(row) + '</td>' +
                    '<td>' + gapAction(row) + '</td>' +
                    '</tr>';
            }
        });
        $('#dms-gap-body').html(html || '<tr><td colspan="' + (staged ? 6 : 7) + '" class="text-center text-muted py-4">Tidak ada produk PMO tanpa match.</td></tr>');
        $('#dms-gap-count').text(shown + ' / ' + total);
        updateStageFooters();
    }

    function showMatchPanel() {
        $('#dms-match-empty').addClass('d-none');
        $('#dms-match-wrap, #dms-match-unique, #dms-match-save-foot, #dms-search-match').removeClass('d-none');
        renderMatchSummary();
        renderMatchTable();
        var c = matchCounts();
        if (!c.total) {
            notifikasi('info', 'Nama sama', 'Tidak ada nama produk + varian yang sama.');
            return;
        }
        notifikasi('info', 'Nama sama', c.exact + ' pasangan unik bisa dihubungkan.');
    }

    function checkedExactMappings() {
        var rows = [];
        var usedIpm = {};
        var usedPmo = {};
        var missing = 0;
        var clash = '';
        $('#dms-match-body tr[data-match]').each(function () {
            if (!$(this).find('.dms-match-pick').is(':checked')) return;
            var match = (catalog.name_matches || catalog.sku_matches || [])[parseInt($(this).data('match'), 10)];
            var ipmId = parseInt($(this).find('.dms-match-ipm').val(), 10);
            if (!match || !ipmId) {
                missing++;
                return;
            }
            if (usedIpm[ipmId] || usedPmo[match.pmo_product_id]) {
                clash = 'Ada varian IPM atau produk PMO yang dicentang lebih dari sekali.';
                return;
            }
            usedIpm[ipmId] = true;
            usedPmo[match.pmo_product_id] = true;
            rows.push({ from_variant_id: ipmId, pmo_product_id: String(match.pmo_product_id) });
        });
        rows = releaseHeldRefs(rows);
        return { rows: rows, missing: missing, clash: clash };
    }

    function heldVariantIds(pmoId) {
        var ids = [];
        (catalog && catalog.ipm_products || []).forEach(function (product) {
            (product.variants || []).forEach(function (variant) {
                if (String(variant.ref_product_id || '') === String(pmoId)) ids.push(parseInt(variant.variant_id, 10));
            });
        });
        return ids;
    }

    function releaseHeldRefs(rows) {
        var moving = {};
        var seen = {};
        rows.forEach(function (row) {
            seen[row.from_variant_id] = true;
            if (row.pmo_product_id) moving[row.from_variant_id] = String(row.pmo_product_id);
        });
        var extra = [];
        rows.forEach(function (row) {
            if (!row.pmo_product_id) return;
            heldVariantIds(row.pmo_product_id).forEach(function (variantId) {
                if (!variantId || variantId === row.from_variant_id || seen[variantId] || moving[variantId]) return;
                seen[variantId] = true;
                extra.push({ from_variant_id: variantId, unlink: true });
            });
        });
        return extra.concat(rows);
    }

    function askSaveExact() {
        var picked = checkedExactMappings();
        if (picked.clash) {
            notifikasi('warning', 'Nama sama', picked.clash);
            return;
        }
        if (!picked.rows.length) {
            notifikasi('warning', 'Nama sama', picked.missing ? 'Pilih varian IPM dulu untuk baris yang dicentang.' : 'Belum ada pasangan yang dicentang.');
            return;
        }
        showModalKonfirmasi(
            'Simpan ' + picked.rows.length + ' pasangan nama sama? Ref yang beda diganti ke id PMO hasil cocok nama, lalu SKU varian IPM diganti SKU PMO. Nama, harga, dan stok IPM tidak diubah.',
            'dms-match-save-ok',
            false,
            'Simpan'
        );
    }

    function saveExactMappings() {
        var picked = checkedExactMappings();
        if (picked.clash || !picked.rows.length) {
            $('#modalKonfirmasi').modal('hide');
            notifikasi('warning', 'Nama sama', picked.clash || 'Belum ada pasangan yang dicentang.');
            return;
        }
        var $btn = $('#dms-match-save-ok');
        LoadingButton($btn);
        $.ajax({
            url: (window.MANUAL_SYNC && window.MANUAL_SYNC.apply) || '/dev/manual-sync/product/apply',
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': token },
            contentType: 'application/json',
            data: JSON.stringify({ mappings: picked.rows, creates: [], attaches: [], groups: [], confirmed_absent: [] }),
        }).done(function (res) {
            $('#modalKonfirmasi').modal('hide');
            if (res.status === 1) {
                var linked = picked.rows.filter(function (row) { return !row.unlink; }).length;
                notifikasi('success', 'Tersimpan', linked + ' produk nama sama sudah terhubung.');
                loadCatalog();
                return;
            }
            notifikasi('error', 'Gagal', res.message || 'Gagal menyimpan nama sama.');
        }).fail(function (xhr) {
            notifikasi('error', 'Gagal', (xhr.responseJSON && xhr.responseJSON.message) || 'Gagal menyimpan nama sama.');
        }).always(function () {
            ResetLoadingButton($btn, 'Simpan');
        });
    }

    function renderTable() {
        destroySelects();
        var html = '';
        var skuCount = {};
        (catalog.ipm_products || []).forEach(function (row) {
            (row.variants || []).forEach(function (v) {
                var key = String(v.sku || '').toLowerCase();
                if (!key) return;
                skuCount[key] = (skuCount[key] || 0) + 1;
            });
        });
        (catalog.ipm_products || []).forEach(function (row) {
            var off = row.status !== 1 ? ' <span class="badge dms-badge-off">nonaktif</span>' : '';
            var variants = variantRows(row.variants, row.product_name);
            variants.forEach(function (v) {
                var vOff = v.status === 0 ? ' <span class="badge dms-badge-off">nonaktif</span>' : '';
                var pmoNow = v.pmo_label
                    ? v.pmo_label + ' <span class="text-muted">' + v.ref_product_id + '</span>'
                    : (v.ref_product_id || '-');
                var skuKey = String(v.sku || '').toLowerCase();
                var uniqueSku = skuKey && skuCount[skuKey] === 1;
                var hint = '';
                if (v.ref_product_id) {
                    hint = '<div class="dms-map-meta">PMO sekarang: ' + pmoNow + '</div>';
                } else if (v.suggest_pmo_label) {
                    hint = '<div class="dms-map-meta">Usulan: ' + v.suggest_pmo_label + '</div>';
                }
                if (skuKey && skuCount[skuKey] > 1) {
                    hint += '<div class="dms-map-meta">SKU ini ada di ' + skuCount[skuKey] + ' varian IPM. Pilih salah satu di kanan.</div>';
                }
                var suggestBtn = (!v.ref_product_id && v.suggest_pmo_id)
                    ? '<button type="button" class="dms-btn dms-btn-soft dms-btn-sm dms-use-suggest" data-pmo="' + v.suggest_pmo_id + '"><i class="fe fe-zap"></i> Pakai usulan nama</button>'
                    : '';
                var linked = v.ref_product_id ? '1' : '0';
                var suggested = (!v.ref_product_id && v.suggest_pmo_id) ? '1' : '0';
                var search = haystack(row.product_name, variantName(v), v.sku, row.category_name, row.product_id, v.variant_id, v.ref_product_id, v.pmo_label, v.suggest_pmo_label);
                html += '<tr data-product="' + row.product_id + '" data-variant="' + (v.variant_id || '') + '" data-linked="' + linked + '" data-suggest="' + suggested + '" data-search="' + search + '">' +
                    '<td>' +
                        '<div class="dms-map-name">' + variantName(v) + vOff + '</div>' +
                        '<div class="dms-map-sku">' + (v.sku || 'SKU kosong') + '</div>' +
                        '<div class="dms-map-meta">' + (row.product_name || '-') + ' #' + row.product_id + off + (v.variant_id ? ' · varian #' + v.variant_id : '') + '</div>' +
                        hint +
                    '</td>' +
                    '<td class="dms-map-aksi"><div class="dms-map-pick">' + suggestBtn + '<select class="form-select form-select-sm dms-map">' + optionHtml(v) + '</select></div></td>' +
                    '</tr>';
            });
        });
        $('#dms-body').html(html || '<tr><td colspan="2" class="text-center text-muted">Tidak ada produk.</td></tr>');
        filterIpm();
    }

    function filterIpm() {
        var q = String($('#dms-search-ipm').val() || '').toLowerCase();
        var mode = String($('#dms-map-filter').val() || 'suggest');
        var shown = 0;
        var total = 0;
        $('#dms-body tr[data-product]').each(function () {
            var $tr = $(this);
            total++;
            var hit = !q || String($tr.data('search') || '').indexOf(q) !== -1;
            if (mode === 'open' && String($tr.data('linked')) === '1') hit = false;
            if (mode === 'suggest' && String($tr.data('suggest')) !== '1') hit = false;
            $tr.toggle(hit);
            if (hit) shown++;
        });
        $('#dms-map-count').text(shown + ' / ' + total + ' varian');
    }

    function setCatalogLoading(on, hasData) {
        $('#dms-load-skel').toggleClass('d-none', !on);
        if (on) $('#dms-load-error').addClass('d-none');
        if (!staged) return;
        if (on || hasData === false) {
            $('#dms-snapshot, #dms-jump-bar, #dms-match-card, #dms-review-card, #dms-gap-card, #dms-done-card').addClass('d-none');
            return;
        }
        $('#dms-snapshot, #dms-jump-bar').removeClass('d-none');
    }

    function loadCatalog() {
        createIds = {};
        attachPick = {};
        reviewPick = {};
        absentIds = {};
        groupOn = {};
        groupName = {};
        setCatalogLoading(true);
        $('#dms-pmo-body').html('<tr><td colspan="6" class="text-center py-4"><span class="spinner-border spinner-border-sm me-2"></span>Mengambil produk PMO...</td></tr>');
        $('#dms-body').html('<tr><td colspan="2" class="text-center py-4"><span class="spinner-border spinner-border-sm me-2"></span>Memuat produk...</td></tr>');
        $('#dms-gap-body').html('<tr><td colspan="7" class="text-center py-4"><span class="spinner-border spinner-border-sm me-2"></span>Memuat...</td></tr>');
        $('#dms-gap-groups').html('');
        $('#dms-review-body').html('<tr><td colspan="4" class="text-center py-4"><span class="spinner-border spinner-border-sm me-2"></span>Memuat...</td></tr>');
        $('#dms-match-empty').removeClass('d-none').text('Memuat nama yang sama...');
        $('#dms-match-wrap, #dms-match-unique, #dms-match-save-foot, #dms-search-match, #dms-search-match-wrap, #dms-match-summary').addClass('d-none');
        $.ajax({
            url: (window.MANUAL_SYNC && window.MANUAL_SYNC.data) || '/dev/manual-sync/product/data',
            method: 'GET',
            dataType: 'json',
            timeout: 60000,
        }).done(function (res) {
            try {
                catalog = res;
                prefillReviewPicks();
                renderSnapshot(res.snapshot);
                renderMatchSummary();
                $('#dms-match-summary').removeClass('d-none');
                if (res.pmo_error) {
                    $('#dms-pmo-error').removeClass('d-none').text('PMO: ' + res.pmo_error + ' — mapping lokal tetap bisa dilihat.');
                } else {
                    $('#dms-pmo-error').addClass('d-none');
                }
                renderPmoTable();
                renderReviewTable();
                renderGapTable();
                renderTable();
                $('#dms-match-empty').addClass('d-none');
                $('#dms-match-wrap, #dms-match-unique, #dms-match-save-foot, #dms-search-match, #dms-search-match-wrap').removeClass('d-none');
                renderMatchSummary();
                renderMatchTable();
                if (staged) {
                    var absent = storedMap('dmsAbsent');
                    Object.keys(absent).forEach(function (id) { createIds[id] = true; });
                    renderReviewTable();
                    renderGapTable();
                    setCatalogLoading(false);
                    showStep();
                } else {
                    setCatalogLoading(false);
                }
                updatePendingBar();
            } catch (err) {
                setCatalogLoading(false, false);
                $('#dms-load-error').removeClass('d-none').text('Data sudah diterima, tapi tampilan gagal disusun.');
                notifikasi('error', 'Gagal', 'Tampilan sinkron gagal disusun.');
            }
        }).fail(function (xhr) {
            setCatalogLoading(false, false);
            var msg = (xhr.responseJSON && xhr.responseJSON.message) || (xhr.statusText === 'timeout' ? 'Memuat data terlalu lama.' : 'Tidak bisa memuat data.');
            $('#dms-load-error').removeClass('d-none').text(msg);
            notifikasi('error', 'Gagal', msg);
        });
    }

    function showStep() {
        if (!staged || !catalog) return;
        var matchLeft = (catalog.name_matches || []).length;
        var reviewLeft = pendingReview().length;
        var gapLeft = gapRows().length;
        var step = matchLeft ? 1 : (reviewLeft ? 2 : (gapLeft ? 3 : 4));
        $('#dms-match-card').toggleClass('d-none', step !== 1);
        $('#dms-review-card').toggleClass('d-none', step !== 2);
        $('#dms-gap-card').toggleClass('d-none', step !== 3);
        $('#dms-done-card').toggleClass('d-none', step !== 4);
        $('[data-step-pill]').each(function () {
            var n = Number($(this).data('step-pill'));
            var isDone = n < step;
            var isActive = n === step;
            var isWait = n > step;
            $(this)
                .toggleClass('is-done', isDone)
                .toggleClass('is-active', isActive)
                .toggleClass('is-wait', isWait);
            var $badge = $(this).find('[data-step-badge]');
            if ($badge.length) {
                $badge.html(isDone ? '<i class="fe fe-check"></i>' : String(n));
            }
            var $state = $(this).find('[data-step-state]');
            if ($state.length) {
                $state.text(isDone ? 'Selesai' : (isActive ? 'Sedang dikerjakan' : 'Menunggu'));
            }
        });
        $('[data-jump-count="match"]').text(matchLeft ? matchLeft + ' sisa' : '0');
        $('[data-jump-count="review"]').text(reviewLeft ? reviewLeft + ' sisa' : '0');
        $('[data-jump-count="gap"]').text(gapLeft ? gapLeft + ' sisa' : '0');
        updateStageFooters();
    }

    function reviewMappings() {
        var rows = [];
        Object.keys(reviewPick).forEach(function (pmoId) {
            var variantId = parseInt(reviewPick[pmoId], 10);
            if (!variantId) return;
            var cand = reviewCandById(reviewRowById(pmoId), variantId);
            if (cand && String(cand.current_ref || '') === String(pmoId)) return;
            rows.push({ from_variant_id: variantId, pmo_product_id: String(pmoId) });
        });
        return releaseHeldRefs(rows);
    }

    function reviewConfirmCount() {
        var n = 0;
        Object.keys(reviewPick).forEach(function (pmoId) {
            var cand = reviewCandById(reviewRowById(pmoId), reviewPick[pmoId]);
            if (cand && String(cand.current_ref || '') === String(pmoId)) n++;
        });
        return n;
    }

    function askSaveReview() {
        var missing = [];
        pendingReview().forEach(function (row) {
            if (reviewPick[row.id]) return;
            if (!row.create_locked && absentIds[row.id]) return;
            missing.push(row.name || row.id);
        });
        if (missing.length) {
            notifikasi('warning', 'Perlu dicek', 'Selesaikan semua baris dulu. Pilih varian IPM, atau tandai tidak ada.');
            return;
        }
        var links = reviewMappings().filter(function (row) { return !row.unlink; }).length;
        var kept = reviewConfirmCount();
        var absent = pendingReview().filter(function (row) { return absentIds[row.id]; }).length;
        showModalKonfirmasi(
            'Simpan perlu dicek? ' + links + ' dihubungkan dan langsung tersinkron. ' + kept + ' ref yang sudah benar dibiarkan. ' + absent + ' ditandai tidak ada dan masuk tahap Belum ada di IPM.',
            'dms-review-save-ok',
            false,
            'Simpan'
        );
    }

    function saveReview() {
        var $btn = $('#dms-review-save-ok');
        LoadingButton($btn);
        var absent = storedMap('dmsAbsent');
        pendingReview().forEach(function (row) {
            if (absentIds[row.id] && !reviewPick[row.id]) absent[row.id] = true;
        });
        var maps = reviewMappings();
        var kept = storedMap('dmsKept');
        Object.keys(reviewPick).forEach(function (pmoId) {
            var cand = reviewCandById(reviewRowById(pmoId), reviewPick[pmoId]);
            if (cand && String(cand.current_ref || '') === String(pmoId)) kept[pmoId] = true;
        });
        if (!maps.length) {
            saveStoredMap('dmsAbsent', absent);
            saveStoredMap('dmsKept', kept);
            $('#modalKonfirmasi').modal('hide');
            ResetLoadingButton($btn, 'Simpan');
            notifikasi('success', 'Tersimpan', reviewConfirmCount()
                ? 'Ref yang sudah benar dibiarkan. Baris tidak ada masuk tahap Belum ada di IPM.'
                : 'Baris yang ditandai tidak ada masuk tahap Belum ada di IPM.');
            loadCatalog();
            return;
        }
        $.ajax({
            url: (window.MANUAL_SYNC && window.MANUAL_SYNC.apply) || '/dev/manual-sync/product/apply',
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': token },
            contentType: 'application/json',
            data: JSON.stringify({ mappings: maps, creates: [], attaches: [], groups: [], confirmed_absent: [] }),
        }).done(function (res) {
            $('#modalKonfirmasi').modal('hide');
            if (res.status === 1) {
                saveStoredMap('dmsAbsent', absent);
                saveStoredMap('dmsKept', kept);
                var linked = maps.filter(function (row) { return !row.unlink; }).length;
                notifikasi('success', 'Tersimpan', linked + ' produk perlu dicek sudah terhubung.');
                loadCatalog();
                return;
            }
            notifikasi('error', 'Gagal', res.message || 'Gagal menyimpan perlu dicek.');
        }).fail(function (xhr) {
            notifikasi('error', 'Gagal', (xhr.responseJSON && xhr.responseJSON.message) || 'Gagal menyimpan perlu dicek.');
        }).always(function () {
            ResetLoadingButton($btn, 'Simpan');
        });
    }

    function askSaveGap() {
        if (!hasWork()) {
            notifikasi('warning', 'Belum ada', 'Centang produk yang mau dibuat, atau pilih tambah varian / kelompok.');
            return;
        }
        showModalKonfirmasi(
            'Simpan produk yang belum ada? Produk dan varian baru masuk dengan stok 0. Produk lama tidak diubah.',
            'dms-gap-save-ok',
            false,
            'Simpan'
        );
    }

    function saveGap() {
        var $btn = $('#dms-gap-save-ok');
        LoadingButton($btn);
        var body = payload();
        var absent = storedMap('dmsAbsent');
        Object.keys(absent).forEach(function (id) {
            if (body.confirmed_absent.indexOf(id) === -1) body.confirmed_absent.push(id);
        });
        $.ajax({
            url: (window.MANUAL_SYNC && window.MANUAL_SYNC.apply) || '/dev/manual-sync/product/apply',
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': token },
            contentType: 'application/json',
            data: JSON.stringify(body),
        }).done(function (res) {
            $('#modalKonfirmasi').modal('hide');
            if (res.status === 1) {
                (body.creates || []).forEach(function (id) { delete absent[id]; });
                saveStoredMap('dmsAbsent', absent);
                notifikasi('success', 'Tersimpan', 'Produk yang belum ada sudah disimpan.');
                loadCatalog();
                return;
            }
            notifikasi('error', 'Gagal', res.message || 'Gagal menyimpan.');
        }).fail(function (xhr) {
            notifikasi('error', 'Gagal', (xhr.responseJSON && xhr.responseJSON.message) || 'Gagal menyimpan.');
        }).always(function () {
            ResetLoadingButton($btn, 'Simpan');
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

        if (!$('#dms-match-body').length && !$('#dms-body').length) return;

        loadCatalog();

        $('#dms-search-pmo').on('input', renderPmoTable);
        $(document).on('change', '.dms-create', function () {
            var id = String($(this).data('pmo'));
            createIds[id] = $(this).is(':checked');
            if (createIds[id]) {
                delete attachPick[id];
            }
            renderGapTable();
            renderPmoTable();
            updatePendingBar();
        });
        $(document).on('change', '.dms-attach', function () {
            var id = String($(this).data('pmo'));
            var val = String($(this).val() || '');
            if (val) {
                attachPick[id] = val;
                createIds[id] = false;
            } else {
                delete attachPick[id];
            }
            renderPmoTable();
            updatePendingBar();
        });
        $(document).on('change', '.dms-group-pick', function () {
            var key = String($(this).closest('.dms-group').data('group') || '');
            groupOn[key] = $(this).is(':checked');
            if (groupOn[key]) {
                var g = groupByKey(key);
                (g && g.member_ids || []).forEach(function (id) {
                    createIds[id] = false;
                    delete attachPick[id];
                });
            }
            renderGapTable();
            renderPmoTable();
            updatePendingBar();
        });
        $(document).on('input', '.dms-group-name', function () {
            var key = String($(this).closest('.dms-group').data('group') || '');
            groupName[key] = $(this).val();
        });
        $('#dms-check-missing').on('click', function () {
            (catalog.pmo_products || []).forEach(function (u) {
                if (u.bucket === 'create') createIds[u.id] = true;
            });
            renderPmoTable();
            updatePendingBar();
        });
        $(document).on('focus', '#dms-body select.dms-map', function () {
            initSelect($(this));
            $(this).select2('open');
        });
        $('#dms-search-ipm').on('input', filterIpm);
        $('#dms-map-filter').on('change', filterIpm);
        $(document).on('click', '.dms-use-suggest', function () {
            var $sel = $(this).closest('td').find('select.dms-map');
            setMapValue($sel, 'pmo:' + $(this).data('pmo'));
        });
        $('#dms-map-suggest').on('click', function () {
            var n = 0;
            $('#dms-body tr[data-suggest="1"]:visible').each(function () {
                var $btn = $(this).find('.dms-use-suggest');
                if (!$btn.length) return;
                setMapValue($(this).find('select.dms-map'), 'pmo:' + $btn.data('pmo'));
                n++;
            });
            notifikasi(n ? 'success' : 'info', 'Usulan nama', n ? n + ' baris diisi. Preview dulu, belum disimpan.' : 'Tidak ada usulan nama yang tampil.');
        });
        $(document).on('change', '#dms-body select.dms-map', function () {
            $(this).closest('tr').toggleClass('dms-map-filled', !!$(this).val());
            updatePendingBar();
        });
        $(document).on('change', '.dms-match-ipm', function () {
            var $tr = $(this).closest('tr');
            var match = (catalog.name_matches || catalog.sku_matches || [])[parseInt($tr.data('match'), 10)];
            var cand = match ? candidateByVariant(match, $(this).val()) : null;
            $tr.find('.dms-match-variant').text((cand && cand.variant_name) || '-');
            $tr.find('.dms-match-sku').text(cand ? ipmNameLabel(cand.product_name, cand.variant_name) : '-');
            $tr.find('.dms-match-ipm-sku').html(skuChip(cand && cand.sku, false));
        });
        $(document).on('change', '.dms-match-pick', updateStageFooters);
        $('#dms-search-match').on('input', renderMatchTable);
        $('#dms-search-review').on('input', renderReviewTable);
        $(document).on('click', '.dms-vpick-trigger', function (e) {
            e.preventDefault();
            e.stopPropagation();
            openVpickMenu($(this));
        });
        $(document).on('click', '#dms-vpick-menu .dms-vpick-opt', function (e) {
            e.preventDefault();
            e.stopPropagation();
            if (!vpickRow || !$vpickTrigger) return;
            var id = String(vpickRow.id);
            var val = String($(this).attr('data-variant') || '');
            var $tr = $vpickTrigger.closest('tr');
            if (val) {
                reviewPick[id] = val;
                absentIds[id] = false;
                $tr.find('.dms-absent').prop('checked', false);
                var $sel = $('#dms-body tr[data-variant="' + val + '"] select.dms-map');
                if ($sel.length) setMapValue($sel, 'pmo:' + id);
            } else {
                delete reviewPick[id];
            }
            $vpickTrigger.replaceWith(vpickTriggerHtml(vpickRow, reviewPick[id]));
            $tr.toggleClass('dms-map-filled', !!(reviewPick[id] || absentIds[id]));
            closeVpickMenu();
            updatePendingBar();
        });
        $(document).on('click', function (e) {
            if (!$(e.target).closest('#dms-vpick-menu, .dms-vpick-trigger').length) closeVpickMenu();
        });
        $(document).on('keydown', function (e) {
            if (e.key === 'Escape') closeVpickMenu();
        });
        $(window).on('resize scroll', closeVpickMenu);
        $('.dms-table-scroll').on('scroll', closeVpickMenu);

        $(document).on('change', '.dms-review-pick', function () {
            var id = String($(this).data('pmo'));
            var val = String($(this).val() || '');
            var $tr = $(this).closest('tr');
            if (val) {
                reviewPick[id] = val;
                absentIds[id] = false;
                $tr.find('.dms-absent').prop('checked', false);
                var $sel = $('#dms-body tr[data-variant="' + val + '"] select.dms-map');
                if ($sel.length) setMapValue($sel, 'pmo:' + id);
            } else {
                delete reviewPick[id];
            }
            $tr.toggleClass('dms-map-filled', !!(reviewPick[id] || absentIds[id]));
            updatePendingBar();
        });
        $(document).on('change', '.dms-absent', function () {
            var id = String($(this).data('pmo'));
            absentIds[id] = $(this).is(':checked');
            if (absentIds[id]) delete reviewPick[id];
            renderReviewTable();
            updatePendingBar();
        });
        $('#dms-search-gap').on('input', renderGapTable);
        $('#dms-gap-filter').on('change', renderGapTable);
        $('#dms-pmo-toggle').on('click', function () {
            var open = $('#dms-pmo-panel').hasClass('d-none');
            $('#dms-pmo-panel').toggleClass('d-none', !open);
            $('#dms-check-missing, #dms-search-pmo, #dms-search-pmo-wrap').toggleClass('d-none', !open);
            $(this).html(open ? '<i class="fe fe-chevron-up"></i> Sembunyikan' : '<i class="fe fe-chevron-down"></i> Tampilkan');
        });
        $('#dms-match-unique').on('click', function () {
            $('#dms-match-body tr[data-match]').each(function () {
                var match = (catalog.name_matches || catalog.sku_matches || [])[parseInt($(this).data('match'), 10)];
                $(this).find('.dms-match-pick').prop('checked', !!(match && match.unique && !match.remap));
            });
            updateStageFooters();
        });
        $('#dms-match-save-bottom').on('click', askSaveExact);
        $(document).on('click', '#dms-match-save-ok', saveExactMappings);
        $('#dms-review-save').on('click', askSaveReview);
        $(document).on('click', '#dms-review-save-ok', saveReview);
        $('#dms-gap-save').on('click', askSaveGap);
        $(document).on('click', '#dms-gap-save-ok', saveGap);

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
                url: (window.MANUAL_SYNC && window.MANUAL_SYNC.preview) || '/dev/manual-sync/product/preview',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': token },
                contentType: 'application/json',
                data: JSON.stringify(payload()),
            }).done(showPreview).fail(function (xhr) {
                notifikasi('error', 'Preview gagal', (xhr.responseJSON && xhr.responseJSON.message) || 'Gagal preview.');
            }).always(function () {
                ResetLoadingButton($btn, 'Preview');
            });
        });

        $('#dms-apply').on('click', function () {
            if (!hasWork()) {
                notifikasi('warning', 'Mapping kosong', 'Pilih mapping, varian baru, kelompok, atau produk PMO yang belum ada.');
                return;
            }
            showModalKonfirmasi(
                'Simpan sekarang? Mapping existing menulis ref PMO dan mengganti SKU varian dengan SKU PMO. Varian baru dan produk baru masuk dengan stok 0. Qty stok produk lama tidak diubah.',
                'dms-apply-ok',
                false,
                'Simpan'
            );
        });

        $(document).on('click', '#dms-apply-ok', function () {
            var $btn = $(this);
            LoadingButton($btn);
            $.ajax({
                url: (window.MANUAL_SYNC && window.MANUAL_SYNC.apply) || '/dev/manual-sync/product/apply',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': token },
                contentType: 'application/json',
                data: JSON.stringify(payload()),
            }).done(function (res) {
                $('#modalKonfirmasi').modal('hide');
                if (res.status === 1) {
                    notifikasi('success', 'Tersimpan', 'Mapping produk sudah disimpan. Halaman tetap terbuka.');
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
