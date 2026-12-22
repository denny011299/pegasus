(function () {
    var catalog = null;
    var matchCheckedById = {};
    var createIds = {};
    var categoryPick = {};
    var attachPick = {};
    var reviewPick = {};
    var absentIds = {};
    var keepIds = {};
    var reviewFilledOrder = null;
    var reviewErrorIds = {};
    var groupOn = {};
    var groupName = {};

    var staged = !!(window.MANUAL_SYNC && window.MANUAL_SYNC.staged);

    function storedMap(key) {
        if (staged) return key === 'dmsAbsent' ? Object.assign({}, catalog && catalog.confirmed_absent) : {};
        try { return JSON.parse(sessionStorage.getItem(key) || '{}') || {}; } catch (e) { return {}; }
    }

    function saveStoredMap(key, value) {
        if (staged) return;
        sessionStorage.setItem(key, JSON.stringify(value));
    }

    function pendingReview() {
        var absent = storedMap('dmsAbsent');
        var kept = storedMap('dmsKept');
        return (catalog && catalog.review_pmo || []).filter(function (row) {
            var current = currentRefCandidate(row);
            return !(absent[row.id] && !row.create_locked) &&
                !(current && !reviewNeedsSync(current, row) && String(kept[row.id]) === String(current.variant_id));
        });
    }

    function gapRows() {
        var rows = (catalog && catalog.unmatched_pmo || []).slice();
        var absent = storedMap('dmsAbsent');
        (catalog && catalog.review_pmo || []).forEach(function (row) {
            if (!absent[row.id] || row.create_locked) return;
            rows.push({
                id: row.id,
                name: row.name,
                sku: row.sku,
                category: row.category,
                unit: row.unit,
                is_active: row.is_active,
                note: row.inactive_conflict
                    ? 'SKU atau ref masih dipakai di IPM. Periksa kembali sebelum membuat produk.'
                    : (row.reusable_sku ? 'SKU hanya dipakai varian nonaktif. Produk baru bisa dibuat.' : 'Ditandai tidak ada di Perlu Dicek'),
                inactive_conflict: row.inactive_conflict,
                reusable_sku: row.reusable_sku,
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
        if (staged) {
            return gapRows().filter(function (row) {
                return !row.inactive_conflict && createIds[row.id] === true;
            }).map(function (row) { return String(row.id); });
        }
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
        var revKept = 0;
        revRows.forEach(function (row) {
            if (reviewKeepsCurrent(row)) { revDone++; revKept++; }
            else if (reviewPick[row.id]) { revDone++; revLinks++; }
            else if (!row.create_locked && absentIds[row.id]) { revDone++; revAbsent++; }
        });
        $('#dms-review-progress').text(revDone + ' / ' + revRows.length + ' selesai');
        $('#dms-review-foot-hint').text(
            revDone
                ? revLinks + ' dihubungkan · ' + revKept + ' dipertahankan · ' + revAbsent + ' masuk tahap 3 · sisa ' + (revRows.length - revDone) + ' belum diisi'
                : 'Isi baris yang sudah diputuskan, lalu simpan. Sisanya tetap di daftar.'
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
            ['Perlu dicek', staged ? pendingReview().length : (catalog.review_pmo || []).length],
            ['Belum ada', staged ? gapRows().length : (catalog.unmatched_pmo || []).length],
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
            var checked = matchCheckedById[m.pmo_product_id];
            if (checked === undefined) checked = m.unique && !m.remap;
            var pmoSku = m.pmo_sku || '-';
            var ipmSku = (suggested && suggested.sku) || '';
            html += '<tr data-match="' + idx + '" data-search="1">' +
                '<td class="text-center"><input type="checkbox" class="form-check-input dms-match-pick"' + (checked ? ' checked' : '') + '></td>' +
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

    function inactiveCandidate(c) {
        return Number(c.product_status) !== 1 || Number(c.variant_status) !== 1;
    }

    function vpickItemHtml(c) {
        var prod = String(c.product_name || '-').trim() || '-';
        var vari = String(c.variant_name || c.product_name || '-').trim() || '-';
        var isOff = inactiveCandidate(c);
        var sku = String(c.sku || '').trim();
        var ref = String(c.current_ref || '').trim();
        return '<div class="dms-vpick-prod">' + esc(prod) + '</div>' +
            '<div class="dms-vpick-var-row">' +
                '<span class="dms-vpick-var">' + esc(vari) + '</span>' +
                (sku ? '<span class="dms-vpick-sku">' + esc(sku) + '</span>' : '') +
                (ref ? '<span class="dms-vpick-sku">Ref ' + esc(ref) + '</span>' : '') +
                (c.remap ? '<span class="dms-tag dms-tag--similar">Ref beda</span>' : '') +
                (c.match === 'current' ? '<span class="dms-tag dms-tag--exact">Ref sekarang</span>' : '') +
                (c.sku_match === 'exact' ? '<span class="dms-tag dms-tag--exact">SKU sama</span>' : '') +
                (c.sku_match === 'similar' ? '<span class="dms-tag dms-tag--similar">SKU mirip</span>' : '') +
                (isOff ? '<span class="dms-tag dms-tag--off">Nonaktif</span>' : '') +
            '</div>';
    }

    function vpickTriggerHtml(row, pickedId) {
        var c = pickedId ? reviewCandById(row, pickedId) : null;
        var isOff = !!(c && inactiveCandidate(c));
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
            var isOff = inactiveCandidate(c);
            var isSel = currentId && currentId === String(c.variant_id);
            var cls = 'dms-vpick-opt' + (isOff ? ' is-off' : '') + (isSel ? ' is-selected' : '');
            var suggested = String(c.variant_id) === String(row.suggested_variant_id);
            menuHtml += '<button type="button" class="' + cls + '" data-variant="' + esc(c.variant_id) + '">' + vpickItemHtml(c) +
                (suggested ? '<span class="dms-note">Saran</span>' : '') + '</button>';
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

    function currentRefCandidate(row) {
        var hit = null;
        (row && row.candidates || []).forEach(function (c) {
            var isCurrent = c.match === 'current' || String(c.current_ref || '') === String(row.id);
            if (!isCurrent) return;
            if (!hit || c.match === 'current') hit = c;
        });
        return hit;
    }

    function pickAllCurrentRefs() {
        var n = 0;
        pendingReview().forEach(function (row) {
            if (!row.remap) return;
            var cand = currentRefCandidate(row);
            if (!cand) return;
            reviewPick[row.id] = String(cand.variant_id);
            absentIds[row.id] = false;
            keepIds[row.id] = true;
            n++;
        });
        renderReviewTable();
        if (typeof updatePendingBar === 'function') updatePendingBar();
        notifikasi(
            n ? 'success' : 'info',
            'Ref sekarang',
            n ? n + ' baris diisi dengan varian yang sudah terhubung.' : 'Tidak ada baris yang sudah punya ref sekarang.'
        );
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
        var rows = (staged ? pendingReview() : (catalog.review_pmo || [])).slice();
        if (reviewFilledOrder) {
            var rank = {};
            reviewFilledOrder.forEach(function (id, i) { rank[String(id)] = i; });
            rows.sort(function (a, b) {
                var ra = Object.prototype.hasOwnProperty.call(rank, String(a.id)) ? rank[String(a.id)] : 9999;
                var rb = Object.prototype.hasOwnProperty.call(rank, String(b.id)) ? rank[String(b.id)] : 9999;
                return ra - rb;
            });
        }
        rows.forEach(function (row) {
            var candText = (row.candidates || []).map(function (c) {
                return (c.product_name || '') + ' ' + (c.variant_name || '') + ' ' + (c.sku || '');
            }).join(' ');
            if (q && haystack(row.name, row.sku, row.id, row.note, candText).indexOf(q) === -1) return;
            var action = '';
            if (row.remap && currentRefCandidate(row)) {
                action = '<label class="dms-check-pill"><input type="checkbox" class="form-check-input dms-keep" data-pmo="' + esc(row.id) + '"' + (reviewKeepsCurrent(row) ? ' checked' : '') + '><span>Pertahankan</span></label>';
            }
            if (!row.create_locked && (!action || row.inactive_candidates_only)) {
                action += '<label class="dms-check-pill"><input type="checkbox" class="form-check-input dms-absent" data-pmo="' + esc(row.id) + '"' + (absentIds[row.id] ? ' checked' : '') + '><span>Tidak ada</span></label>';
            }
            if (!action) action = '<span class="dms-note">Wajib pilih varian</span>';
            var picked = reviewCandById(row, reviewPick[row.id]);
            var refNote = picked && picked.current_ref
                ? '<div class="dms-prod-sub text-warning">Ref sekarang ' + esc(picked.current_ref) + '</div>'
                : '';
            var isDoneRow = reviewRowDone(row);
            var isErrorRow = !!reviewErrorIds[String(row.id)];
            html += '<tr data-pmo="' + esc(row.id) + '" class="' + (isErrorRow ? 'dms-row-error' : (isDoneRow ? 'dms-map-filled' : '')) + '">' +
                '<td><div class="dms-prod-title">' + esc(row.name || '-') + (isErrorRow ? '<span class="dms-error-badge" title="Baris ini ikut bentrok saat simpan">!</span>' : '') + '</div><div class="dms-prod-sub">ID ' + esc(row.id) + '</div>' +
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
        var reviewButton = '<button type="button" class="btn btn-sm btn-outline-primary dms-review-again" data-pmo="' + esc(row.id) + '">Cek ulang</button>';
        if (row.inactive_conflict) {
            return reviewButton;
        }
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
        if (row.group_key && groupOn[row.group_key]) {
            var g = groupByKey(row.group_key);
            return '<span class="dms-note">Kelompok ' + esc((g && g.label) || row.group_key) + ' · dipakai</span>';
        }
        var create = '<label class="dms-check-pill"><input type="checkbox" class="form-check-input dms-create" data-pmo="' + esc(row.id) + '"' + (createIds[row.id] ? ' checked' : '') + '><span>Buat di IPM</span></label>';
        return row.reusable_sku ? '<div class="d-flex flex-wrap align-items-center gap-2">' + create + reviewButton + '</div>' : create;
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
            return 'Mirip sesama PMO: ' + esc((g && g.label) || row.group_key);
        }
        return esc(row.note || '-');
    }

    function gapCategoryId(id) {
        return Object.prototype.hasOwnProperty.call(categoryPick, id)
            ? categoryPick[id]
            : String((catalog.suggested_categories || {})[id] || '');
    }

    function gapCategoryHtml(row) {
        var selected = gapCategoryId(row.id);
        var html = '<select class="form-select form-select-sm dms-gap-category" aria-label="Kategori IPM" data-pmo="' + esc(row.id) + '">' +
            '<option value="">Pilih kategori IPM</option>';
        (catalog.ipm_categories || []).forEach(function (category) {
            var id = String(category.category_id);
            html += '<option value="' + esc(id) + '"' + (id === selected ? ' selected' : '') + '>' + esc(category.category_name) + '</option>';
        });
        return html + '</select><div class="dms-prod-sub mt-1">PMO · ' + esc(row.category || '-') + ' · ' + esc(row.unit || '-') + '</div>';
    }

    function renderGapTable() {
        if (!staged) renderGapGroups();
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
                    '<td>' + gapCategoryHtml(row) + '</td>' +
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
            data: JSON.stringify({ catalog_version: catalog.catalog_version, mappings: picked.rows }),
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

    function loadCatalog(refresh) {
        var fetchPmo = staged && refresh === true;
        $('#dms-refresh').prop('disabled', true);
        matchCheckedById = {};
        createIds = {};
        categoryPick = {};
        attachPick = {};
        reviewPick = {};
        absentIds = {};
        keepIds = {};
        reviewErrorIds = {};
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
            url: fetchPmo ? window.MANUAL_SYNC.refresh : (window.MANUAL_SYNC && window.MANUAL_SYNC.data) || '/dev/manual-sync/product/data',
            method: fetchPmo ? 'POST' : 'GET',
            headers: { 'X-CSRF-TOKEN': token },
            dataType: 'json',
            timeout: 60000,
        }).done(function (res) {
            try {
                catalog = res;
                if (staged) {
                    var stats = res.refresh;
                    var newNames = stats ? stats.newNames : [];
                    $('#dms-new-products').toggleClass('d-none', !newNames.length)
                        .find('ul').html(newNames.map(function (name) { return '<li>' + esc(name) + '</li>'; }).join(''));
                    $('#dms-fetch-summary').text('Terakhir diambil ' + res.fetched_at +
                        ' · ' + res.pmo_products.length + ' produk aktif' +
                        ' · ' + res.flow_counts.linked + ' sudah sinkron' +
                        (stats ? ' · ' + stats.new + ' baru · ' + stats.changed + ' berubah' : ''));
                }
                if (!staged) prefillReviewPicks();
                renderSnapshot(res.snapshot);
                renderMatchSummary();
                $('#dms-match-summary').removeClass('d-none');
                if (res.pmo_error) {
                    console.error('PMO error', res.pmo_error, res);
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
            console.error('Sync produk gagal', {
                url: fetchPmo ? window.MANUAL_SYNC.refresh : window.MANUAL_SYNC.data,
                status: xhr.status,
                message: msg,
                response: xhr.responseJSON || xhr.responseText
            });
            $('#dms-load-error').removeClass('d-none').text(msg);
            notifikasi('error', 'Gagal', msg);
        }).always(function () {
            $('#dms-refresh').prop('disabled', false);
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

    function reviewKeepsCurrent(row) {
        if (!row || !row.remap) return false;
        if (keepIds[row.id] && !reviewPick[row.id]) return !!currentRefCandidate(row);
        var cand = reviewCandById(row, reviewPick[row.id]);
        return !!(cand && String(cand.current_ref || '') === String(row.id));
    }

    function reviewNeedsSync(candidate, row) {
        if (!candidate) return false;
        return String(candidate.variant_ref || '') !== String(row.id) ||
            (!!candidate.target_sku && String(candidate.sku || '') !== String(candidate.target_sku));
    }

    function reviewRowDone(row) {
        if (reviewKeepsCurrent(row) || reviewPick[row.id]) return true;
        return !!(!row.create_locked && absentIds[row.id]);
    }

    function reviewMappings() {
        var pending = {};
        pendingReview().forEach(function (row) { pending[String(row.id)] = row; });
        var rows = [];
        Object.keys(reviewPick).forEach(function (pmoId) {
            if (!pending[String(pmoId)]) return;
            var variantId = parseInt(reviewPick[pmoId], 10);
            if (!variantId) return;
            var cand = reviewCandById(reviewRowById(pmoId), variantId);
            if (cand && String(cand.current_ref || '') === String(pmoId) &&
                !reviewNeedsSync(cand, pending[String(pmoId)])) return;
            rows.push({ from_variant_id: variantId, pmo_product_id: String(pmoId) });
        });
        return releaseHeldRefs(rows);
    }

    function reviewConfirmCount() {
        var n = 0;
        pendingReview().forEach(function (row) {
            if (reviewKeepsCurrent(row)) n++;
        });
        return n;
    }

    function reviewVariantId(row) {
        if (reviewKeepsCurrent(row)) {
            var held = currentRefCandidate(row);
            return held ? parseInt(held.variant_id, 10) || 0 : 0;
        }
        return parseInt(reviewPick[row.id], 10) || 0;
    }

    function markReviewErrors(ids) {
        reviewErrorIds = {};
        (ids || []).forEach(function (id) {
            if (id) reviewErrorIds[String(id)] = true;
        });
    }

    function clearReviewError(id) {
        delete reviewErrorIds[String(id)];
    }

    function reviewRowsForError(message, payload) {
        var ids = {};
        var msg = String(message || '');
        ((payload && payload.pmo_ids) || []).forEach(function (id) {
            if (id) ids[String(id)] = true;
        });
        var variantIds = {};
        ((payload && payload.variant_ids) || []).forEach(function (id) {
            variantIds[String(id)] = true;
        });
        msg.replace(/#(\d+)/g, function (_, id) {
            variantIds[String(id)] = true;
            return _;
        });
        var sku = String((payload && payload.sku) || '').trim().toLowerCase();
        if (!sku) {
            var skuHit = msg.match(/SKU\s+([^\s,.;:'"()]+)/i);
            if (skuHit) sku = skuHit[1].trim().toLowerCase();
        }
        var rows = (catalog && catalog.review_pmo) || [];
        rows.forEach(function (row) {
            var id = String(row.id);
            if (msg.indexOf(id) !== -1) ids[id] = true;
            var rowSku = String(row.sku || '').trim().toLowerCase();
            if (sku && rowSku && rowSku === sku) ids[id] = true;
            if (sku && Array.isArray(row.skus)) {
                row.skus.forEach(function (s) {
                    if (String(s || '').trim().toLowerCase() === sku) ids[id] = true;
                });
            }
            var variantId = reviewVariantId(row);
            if (variantId && variantIds[String(variantId)]) ids[id] = true;
            if (reviewPick[id] && variantIds[String(reviewPick[id])]) ids[id] = true;
            (row.candidates || []).forEach(function (cand) {
                var cid = String(cand.variant_id || '');
                var pickedThis = (variantId && String(variantId) === cid) || (reviewPick[id] && String(reviewPick[id]) === cid);
                if (!pickedThis) return;
                if (variantIds[cid]) ids[id] = true;
                if (sku && String(cand.sku || '').trim().toLowerCase() === sku) ids[id] = true;
            });
        });
        return Object.keys(ids);
    }

    function scrollReviewErrorIntoView() {
        var $row = $('#dms-review-body tr.dms-row-error').first();
        if (!$row.length) return;
        var $wrap = $row.closest('.dms-table-scroll, .dms-gap-table');
        if ($wrap.length) {
            var wrapEl = $wrap[0];
            var rowRect = $row[0].getBoundingClientRect();
            var wrapRect = wrapEl.getBoundingClientRect();
            var targetTop = wrapEl.scrollTop + (rowRect.top - wrapRect.top) - (wrapEl.clientHeight / 2) + (rowRect.height / 2);
            wrapEl.scrollTop = Math.max(0, targetTop);
        } else if (typeof $row[0].scrollIntoView === 'function') {
            $row[0].scrollIntoView({ behavior: 'auto', block: 'center' });
        }
        var card = document.getElementById('dms-review-card');
        if (card) {
            var cardRect = card.getBoundingClientRect();
            if (cardRect.top < 0 || cardRect.top > window.innerHeight - 120) {
                card.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        }
    }

    function focusReviewErrors(message, payload) {
        var ids = reviewRowsForError(message, payload);
        markReviewErrors(ids);
        if (ids.length && String($('#dms-search-review').val() || '') !== '') {
            $('#dms-search-review').val('');
        }
        renderReviewTable();
        scrollReviewErrorIntoView();
        if (typeof window.requestAnimationFrame === 'function') {
            window.requestAnimationFrame(scrollReviewErrorIntoView);
        }
        setTimeout(scrollReviewErrorIntoView, 250);
        var text = message || 'Simpan dibatalkan.';
        if (ids.length) text += ' Baris yang bentrok ditandai seru.';
        notifikasi('error', 'Gagal', text);
    }

    function reviewSaveClash() {
        var variantOwner = {};
        var skuOwner = {};
        var clash = '';
        var clashIds = [];
        var chosen = [];
        pendingReview().forEach(function (row) {
            if (!reviewRowDone(row) || (!row.create_locked && absentIds[row.id] && !reviewPick[row.id])) return;
            var variantId = 0;
            if (reviewKeepsCurrent(row)) {
                var held = currentRefCandidate(row);
                variantId = held ? parseInt(held.variant_id, 10) : 0;
            } else if (reviewPick[row.id]) {
                variantId = parseInt(reviewPick[row.id], 10) || 0;
            }
            if (!variantId) return;
            if (variantOwner[variantId]) {
                clash = 'Varian IPM #' + variantId + ' dipilih untuk dua produk: ' + variantOwner[variantId].name + ' dan ' + (row.name || row.id) + '. Simpan dibatalkan.';
                clashIds = [variantOwner[variantId].id, String(row.id)];
                return;
            }
            variantOwner[variantId] = { id: String(row.id), name: row.name || row.id };
            chosen.push({ row: row, variantId: variantId, keep: reviewKeepsCurrent(row) });
        });
        if (clash) return { message: clash, ids: clashIds };

        chosen.forEach(function (item) {
            if (clash || (item.keep && !reviewNeedsSync(currentRefCandidate(item.row), item.row))) return;
            var sku = String(item.row.sku || '').trim().toLowerCase();
            if (!sku) return;
            if (skuOwner[sku]) {
                clash = 'SKU ' + item.row.sku + ' dipakai dua baris: ' + skuOwner[sku].name + ' dan ' + (item.row.name || item.row.id) + '. Simpan dibatalkan.';
                clashIds = [skuOwner[sku].id, String(item.row.id)];
                return;
            }
            skuOwner[sku] = { id: String(item.row.id), name: item.row.name || item.row.id };
            var picked = reviewCandById(item.row, item.variantId);
            var keepsOwnSku = staged && picked && !inactiveCandidate(picked) &&
                String(picked.sku || '').trim().toLowerCase() === sku;
            (catalog && catalog.ipm_products || []).forEach(function (product) {
                (product.variants || []).forEach(function (variant) {
                    if (clash || parseInt(variant.variant_id, 10) === item.variantId) return;
                    if (String(variant.sku || '').trim().toLowerCase() !== sku) return;
                    var ownerId = parseInt(variant.variant_id, 10);
                    if (keepsOwnSku && !variantOwner[ownerId] &&
                        (Number(product.status) === 0 || Number(variant.status) === 0)) return;
                    var ownerMove = chosen.some(function (other) {
                        if (other.variantId !== ownerId || other.keep) return false;
                        var next = String(other.row.sku || '').trim().toLowerCase();
                        return next !== '' && next !== sku;
                    });
                    if (!ownerMove) {
                        clash = 'SKU ' + item.row.sku + ' sudah dipakai ' + (product.product_name || 'varian IPM') + ' #' + ownerId + '. Simpan dibatalkan, tidak ada yang ditimpa.';
                        clashIds = [String(item.row.id)];
                        chosen.forEach(function (other) {
                            if (other.variantId === ownerId) clashIds.push(String(other.row.id));
                        });
                    }
                });
            });
        });
        return clash ? { message: clash, ids: clashIds } : null;
    }

    function askSaveReview() {
        var done = pendingReview().filter(reviewRowDone);
        if (!done.length) {
            notifikasi('warning', 'Perlu dicek', 'Belum ada baris yang diisi. Centang Pertahankan, pilih varian, atau tandai tidak ada.');
            return;
        }
        var clash = reviewSaveClash();
        if (clash) {
            focusReviewErrors(clash.message, { pmo_ids: clash.ids });
            return;
        }
        var links = reviewMappings().filter(function (row) { return !row.unlink; }).length;
        var kept = reviewConfirmCount();
        var absent = done.filter(function (row) { return !row.create_locked && absentIds[row.id] && !reviewPick[row.id]; }).length;
        var left = pendingReview().length - done.length;
        showModalKonfirmasi(
            'Simpan ' + done.length + ' baris yang sudah diisi? ' + links + ' dihubungkan, ' + kept + ' ref dipertahankan, ' + absent + ' ditandai tidak ada. ' + left + ' baris belum diisi tetap di daftar.',
            'dms-review-save-ok',
            false,
            'Simpan'
        );
    }

    function saveReview() {
        var clash = reviewSaveClash();
        if (clash) {
            $('#modalKonfirmasi').modal('hide');
            focusReviewErrors(clash.message, { pmo_ids: clash.ids });
            return;
        }
        var $btn = $('#dms-review-save-ok');
        LoadingButton($btn);
        var absent = storedMap('dmsAbsent');
        var kept = storedMap('dmsKept');
        pendingReview().forEach(function (row) {
            if (!reviewRowDone(row)) return;
            if (reviewKeepsCurrent(row)) kept[row.id] = currentRefCandidate(row).variant_id;
            else if (absentIds[row.id] && !reviewPick[row.id]) absent[row.id] = true;
        });
        var maps = reviewMappings();
        if (!staged && !maps.length) {
            saveStoredMap('dmsAbsent', absent);
            saveStoredMap('dmsKept', kept);
            $('#modalKonfirmasi').modal('hide');
            ResetLoadingButton($btn, 'Simpan');
            notifikasi('success', 'Tersimpan', reviewConfirmCount()
                ? 'Ref yang dipilih dipertahankan. Baris yang belum diisi tetap di daftar.'
                : 'Baris yang ditandai tidak ada masuk tahap Belum ada di IPM.');
            loadCatalog();
            return;
        }
        $.ajax({
            url: (window.MANUAL_SYNC && window.MANUAL_SYNC.apply) || '/dev/manual-sync/product/apply',
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': token },
            contentType: 'application/json',
            data: JSON.stringify({
                catalog_version: catalog.catalog_version, mappings: maps,
                keep: kept,
                mark_absent: pendingReview().filter(function (row) {
                    return !row.create_locked && absentIds[row.id] && !reviewPick[row.id];
                }).map(function (row) { return row.id; })
            }),
        }).done(function (res) {
            $('#modalKonfirmasi').modal('hide');
            if (res.status === 1) {
                saveStoredMap('dmsAbsent', absent);
                saveStoredMap('dmsKept', kept);
                notifikasi('success', 'Tersimpan', 'Keputusan review sudah disimpan. Baris yang belum diisi tetap di daftar.');
                loadCatalog();
                return;
            }
            $('#modalKonfirmasi').modal('hide');
            focusReviewErrors(res.message || 'Gagal menyimpan perlu dicek.', res);
        }).fail(function (xhr) {
            var res = xhr.responseJSON || {};
            $('#modalKonfirmasi').modal('hide');
            focusReviewErrors(res.message || 'Gagal menyimpan perlu dicek.', res);
        }).always(function () {
            ResetLoadingButton($btn, 'Simpan');
        });
    }

    function gapPayload() {
        var allowed = new Set(gapRows().filter(function (row) {
            return !row.inactive_conflict;
        }).map(function (row) { return String(row.id); }));
        var absent = storedMap('dmsAbsent');
        var selected = creates().filter(function (id) { return allowed.has(id); });
        var attach = attaches().filter(function (item) { return allowed.has(item.pmo_product_id); });
        var selectedGroups = groups().filter(function (group) {
            return group.pmo_product_ids.every(function (id) { return allowed.has(String(id)); });
        });
        var ids = selected.concat(attach.map(function (item) { return item.pmo_product_id; }));
        selectedGroups.forEach(function (group) { ids = ids.concat(group.pmo_product_ids); });
        if (!ids.length) return null;
        var categoryIds = {};
        selected.forEach(function (id) { categoryIds[id] = gapCategoryId(id); });
        return {
            catalog_version: catalog.catalog_version,
            mappings: [], creates: selected, attaches: attach, groups: selectedGroups,
            category_ids: categoryIds,
            confirmed_absent: ids.filter(function (id) { return absent[id]; })
        };
    }

    function askSaveGap() {
        var body = gapPayload();
        if (!body) {
            notifikasi('warning', 'Belum ada', 'Centang produk yang mau dibuat di IPM.');
            return;
        }
        var missing = body.creates.find(function (id) { return !body.category_ids[id]; });
        if (missing) {
            var row = gapRows().find(function (item) { return String(item.id) === missing; });
            notifikasi('warning', 'Kategori IPM', 'Pilih kategori IPM untuk ' + (row ? row.name : missing) + '.');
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
        var body = gapPayload();
        if (!body) {
            $('#modalKonfirmasi').modal('hide');
            return;
        }
        var $btn = $('#dms-gap-save-ok');
        LoadingButton($btn);
        var absent = storedMap('dmsAbsent');
        $.ajax({
            url: (window.MANUAL_SYNC && window.MANUAL_SYNC.apply) || '/dev/manual-sync/product/apply',
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': token },
            contentType: 'application/json',
            data: JSON.stringify(body),
        }).done(function (res) {
            $('#modalKonfirmasi').modal('hide');
            if (res.status === 1) {
                body.confirmed_absent.forEach(function (id) { delete absent[id]; });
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

        $('#dms-refresh').on('click', function () {
            if (catalog && !window.confirm('Ambil ulang produk PMO? Pilihan yang belum disimpan akan direset.')) return;
            loadCatalog(true);
        });
        loadCatalog(true);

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
        $(document).on('change', '.dms-gap-category', function () {
            categoryPick[String($(this).data('pmo'))] = String($(this).val() || '');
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
        $(document).on('change', '.dms-match-pick', function () {
            var match = catalog.name_matches[$(this).closest('tr').data('match')];
            if (match) matchCheckedById[match.pmo_product_id] = this.checked;
            updateStageFooters();
        });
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
            clearReviewError(id);
            if (val) {
                reviewPick[id] = val;
                absentIds[id] = false;
                var picked = reviewCandById(vpickRow, val);
                keepIds[id] = !!(vpickRow.remap && picked && String(picked.current_ref || '') === String(id));
                var $sel = $('#dms-body tr[data-variant="' + val + '"] select.dms-map');
                if ($sel.length) setMapValue($sel, 'pmo:' + id);
            } else {
                delete reviewPick[id];
                keepIds[id] = false;
            }
            closeVpickMenu();
            renderReviewTable();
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
            clearReviewError(id);
            $tr.removeClass('dms-row-error');
            $tr.find('.dms-error-badge').remove();
            if (val) {
                reviewPick[id] = val;
                absentIds[id] = false;
                var row = reviewRowById(id);
                var picked = reviewCandById(row, val);
                keepIds[id] = !!(row && row.remap && picked && String(picked.current_ref || '') === String(id));
                $tr.find('.dms-absent').prop('checked', false);
                $tr.find('.dms-keep').prop('checked', !!keepIds[id]);
                var $sel = $('#dms-body tr[data-variant="' + val + '"] select.dms-map');
                if ($sel.length) setMapValue($sel, 'pmo:' + id);
            } else {
                delete reviewPick[id];
                keepIds[id] = false;
                $tr.find('.dms-keep').prop('checked', false);
            }
            $tr.toggleClass('dms-map-filled', !!(reviewPick[id] || absentIds[id] || keepIds[id]));
            updatePendingBar();
        });
        $(document).on('change', '.dms-keep', function () {
            var id = String($(this).data('pmo'));
            var row = reviewRowById(id);
            clearReviewError(id);
            keepIds[id] = $(this).is(':checked');
            if (keepIds[id]) {
                absentIds[id] = false;
                var cand = row ? currentRefCandidate(row) : null;
                if (cand) reviewPick[id] = String(cand.variant_id);
                else delete reviewPick[id];
            } else {
                delete reviewPick[id];
            }
            renderReviewTable();
            updatePendingBar();
        });
        $(document).on('click', '.dms-review-again', function () {
            var id = $(this).attr('data-pmo');
            if (staged) {
                $.ajax({
                    url: window.MANUAL_SYNC.apply, method: 'POST', contentType: 'application/json',
                    headers: { 'X-CSRF-TOKEN': token },
                    data: JSON.stringify({ catalog_version: catalog.catalog_version, reopen: [id] })
                }).done(function (res) {
                    if (res.status !== 1) return notifikasi('error', 'Gagal', res.message);
                    $('#dms-search-review').val(id);
                    loadCatalog();
                }).fail(function () { notifikasi('error', 'Gagal', 'Gagal membuka kembali produk.'); });
                return;
            }
            var absent = storedMap('dmsAbsent');
            delete absent[id];
            saveStoredMap('dmsAbsent', absent);
            $('#dms-search-review').val(id);
            renderReviewTable();
            showStep();
        });
        $(document).on('change', '.dms-absent', function () {
            var id = String($(this).data('pmo'));
            clearReviewError(id);
            absentIds[id] = $(this).is(':checked');
            if (absentIds[id]) {
                delete reviewPick[id];
                keepIds[id] = false;
            }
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
                if (match) matchCheckedById[match.pmo_product_id] = !!(match.unique && !match.remap);
            });
            updateStageFooters();
        });
        $('#dms-match-save-bottom').on('click', askSaveExact);
        $(document).on('click', '#dms-match-save-ok', saveExactMappings);
        $('#dms-review-pick-ref').on('click', pickAllCurrentRefs);
        $('#dms-review-sort-filled').on('click', function () {
            if (reviewFilledOrder) {
                reviewFilledOrder = null;
            } else {
                var rows = (staged ? pendingReview() : (catalog && catalog.review_pmo || [])).slice();
                rows.sort(function (a, b) {
                    return (reviewRowDone(a) ? 0 : 1) - (reviewRowDone(b) ? 0 : 1);
                });
                reviewFilledOrder = rows.map(function (row) { return String(row.id); });
            }
            $(this).html(reviewFilledOrder
                ? '<i class="fe fe-list"></i> Urutan awal'
                : '<i class="fe fe-list"></i> Urutkan yang sudah diisi');
            renderReviewTable();
        });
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
