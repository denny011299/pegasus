(function () {
    var catalog = null;
    var createIds = {};

    function mappings() {
        var rows = [];
        var seen = {};
        $('#dms-body select.dms-map').each(function () {
            var from = parseInt($(this).closest('tr').data('variant'), 10);
            if (!from || seen[from]) return;
            seen[from] = true;
            var val = String($(this).val() || '');
            if (!val) return;
            if (val === 'unlink') {
                rows.push({ from_variant_id: from, unlink: true });
            } else if (val.indexOf('pmo:') === 0) {
                rows.push({ from_variant_id: from, pmo_product_id: val.slice(4) });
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

    function renderSnapshot(s) {
        if (!s) return;
        var c = matchCounts();
        var items = [
            ['Produk aktif', s.products_active],
            ['Varian aktif tanpa ref', s.products_active_no_ref],
            ['Varian terhubung PMO', s.products_linked],
            ['Total match', c.total],
            ['Exact SKU', c.exact],
            ['Mirip', c.similar],
            ['PMO tanpa match', (catalog && catalog.unmatched_pmo ? catalog.unmatched_pmo.length : 0)],
        ];
        var html = items.map(function (it) {
            return '<div class="col-md"><div class="card"><div class="card-body py-3"><div class="dms-note">' +
                it[0] + '</div><div class="fs-5 fw-semibold">' + it[1] + '</div></div></div></div>';
        }).join('');
        $('#dms-snapshot').html(html);
    }

    function optionHtml(variant) {
        var html = '<option value="">Tidak diubah</option>';
        var suggestId = String(variant.suggest_pmo_id || '');
        if (suggestId) {
            html += '<optgroup label="Usulan SKU">';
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
                return (x.product_name || '-') + ' / ' + (x.variant_name || '-') + ' #' + (x.variant_id || x.product_id);
            }).join(', ') || '-';
            if (q && haystack(u.name, variantSearch(u.variants), skuText(u), u.category, u.default_unit_name, u.id, ipm).indexOf(q) === -1) return;
            var missing = !(u.ipm_products || []).length;
            var owners = u.sku_owners || [];
            var createCell = '-';
            if (missing && !owners.length) {
                createCell = '<input type="checkbox" class="form-check-input dms-create" data-pmo="' + u.id + '"' + (createIds[u.id] ? ' checked' : '') + '>';
            } else if (missing && owners.length) {
                createCell = '<span class="dms-note">SKU sudah di IPM</span>';
            }
            var variants = variantRows(u.variants, u.name);
            variants.forEach(function (v) {
                var owner = owners.filter(function (o) {
                    return String(o.sku || '').toLowerCase() === String(v.sku || '').toLowerCase();
                }).map(function (o) {
                    return (o.product_name || '-') + ' / ' + (o.variant_name || '-') + ' #' + o.product_id;
                }).join(', ');
                html += '<tr data-pmo="' + u.id + '">' +
                    '<td>' + (u.name || '-') + ' <span class="text-muted">' + u.id + '</span></td>' +
                    '<td>' + (v.sku || '-') + (owner ? '<div class="dms-note">IPM: ' + owner + '</div>' : '') + '</td>' +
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

    function candidateLabel(c) {
        var label = (c.product_name || '-') + ' · ' + (c.variant_name || '-') + ' · ' + (c.sku || '-') + ' #' + c.variant_id;
        if (Number(c.variant_status) !== 1) label += ' · nonaktif';
        return label;
    }

    function matchNote(match) {
        var cands = match.candidates || [];
        if (cands.length > 1) {
            var bits = cands.map(function (c) {
                return '#' + c.variant_id + (Number(c.variant_status) === 1 ? ' aktif' : ' nonaktif');
            });
            return 'SKU ini ada di ' + cands.length + ' varian IPM (' + bits.join(', ') + '). Pilih salah satu.';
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
        var all = catalog.sku_matches || [];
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
            ['Total match', c.total],
            ['Exact SKU', c.exact],
            ['Mirip', c.similar],
            ['Exact unik', c.unique],
        ];
        var html = items.map(function (it) {
            return '<div class="col-md-3"><div class="card"><div class="card-body py-3"><div class="dms-note">' +
                it[0] + '</div><div class="fs-5 fw-semibold">' + it[1] + '</div></div></div></div>';
        }).join('');
        $('#dms-match-summary').removeClass('d-none').html(html);
    }

    function ipmPickHtml(match) {
        var cands = match.candidates || [];
        if (cands.length === 1) {
            var c = cands[0];
            return '<input type="hidden" class="dms-match-ipm" value="' + c.variant_id + '">' +
                (c.product_name || '-') + ' <span class="text-muted">#' + c.product_id + '</span>' +
                (Number(c.variant_status) !== 1 ? ' <span class="badge dms-badge-off">nonaktif</span>' : '');
        }
        return '<select class="form-select form-select-sm dms-match-ipm">' + candidateOptions(match) + '</select>';
    }

    function renderMatchTable() {
        var q = String($('#dms-search-match').val() || '').toLowerCase();
        var html = '';
        (catalog.sku_matches || []).forEach(function (m, idx) {
            var candText = (m.candidates || []).map(function (c) {
                return c.product_name + ' ' + (c.variant_name || '') + ' ' + c.sku + ' ' + c.product_id;
            }).join(' ');
            if (q && haystack(m.pmo_name, m.pmo_variant_name, m.pmo_sku, m.pmo_product_id, candText).indexOf(q) === -1) return;
            var badge = m.match === 'exact'
                ? '<span class="badge dms-badge-exact">sama</span>'
                : '<span class="badge dms-badge-similar">mirip</span>';
            if (m.unique) badge += ' <span class="dms-note">unik</span>';
            if (m.shared_ipm) badge += ' <div class="dms-note">varian IPM ini juga cocok dengan PMO lain</div>';
            var note = matchNote(m);
            if (note) badge += ' <div class="dms-note">' + note + '</div>';
            var suggested = candidateByVariant(m, m.suggested_variant_id) || candsOne(m);
            html += '<tr data-match="' + idx + '" data-search="1">' +
                '<td><input type="checkbox" class="form-check-input dms-match-pick"' + (m.unique ? ' checked' : '') + '></td>' +
                '<td>' + (m.pmo_name || '-') + ' <span class="text-muted">' + m.pmo_product_id + '</span></td>' +
                '<td>' + (m.pmo_sku || '-') + '</td>' +
                '<td class="dms-match-sku">' + ((suggested && suggested.sku) || '-') + '</td>' +
                '<td>' + badge + '</td>' +
                '<td>' + ipmPickHtml(m) + (note ? '<div class="dms-note">' + note + '</div>' : '') + '</td>' +
                '<td class="dms-match-variant">' + ((suggested && suggested.variant_name) || '-') + '</td>' +
                '</tr>';
        });
        $('#dms-match-body').html(html || '<tr><td colspan="7" class="text-center text-muted">Tidak ada SKU yang sama atau mirip.</td></tr>');
    }

    function renderGapTable() {
        var q = String($('#dms-search-gap').val() || '').toLowerCase();
        var mode = String($('#dms-gap-filter').val() || 'all');
        var html = '';
        var shown = 0;
        var total = (catalog.unmatched_pmo || []).length;
        (catalog.unmatched_pmo || []).forEach(function (row) {
            if (mode === 'active' && Number(row.is_active) !== 1) return;
            if (mode === 'off' && Number(row.is_active) === 1) return;
            if (mode === 'note' && !row.note) return;
            if (q && haystack(row.name, row.sku, row.category, row.unit, row.id, row.note).indexOf(q) === -1) return;
            shown++;
            html += '<tr>' +
                '<td>' + (row.name || '-') + ' <span class="text-muted">' + row.id + '</span></td>' +
                '<td>' + (row.sku || '-') + '</td>' +
                '<td>' + (row.category || '-') + '</td>' +
                '<td>' + (row.unit || '-') + '</td>' +
                '<td>' + (Number(row.is_active) === 1 ? 'aktif' : '<span class="badge dms-badge-off">nonaktif</span>') + '</td>' +
                '<td>' + (row.note || '-') + '</td>' +
                '</tr>';
        });
        $('#dms-gap-body').html(html || '<tr><td colspan="6" class="text-center text-muted">Tidak ada produk PMO tanpa match.</td></tr>');
        $('#dms-gap-count').text(shown + ' / ' + total);
    }

    function showMatchPanel() {
        $('#dms-match-empty').addClass('d-none');
        $('#dms-match-wrap, #dms-match-unique, #dms-match-apply, #dms-search-match').removeClass('d-none');
        renderMatchSummary();
        renderMatchTable();
        var c = matchCounts();
        if (!c.total) {
            notifikasi('info', 'Match by SKU', 'Tidak ada SKU yang sama atau mirip.');
            return;
        }
        notifikasi('info', 'Match by SKU', 'Total ' + c.total + ' · exact ' + c.exact + ' · mirip ' + c.similar + '.');
    }

    function applyMatchPicks() {
        var usedIpm = {};
        var usedPmo = {};
        var applied = 0;
        var skipped = 0;
        $('#dms-match-body tr[data-match]').each(function () {
            if (!$(this).find('.dms-match-pick').is(':checked')) return;
            var idx = parseInt($(this).data('match'), 10);
            var match = (catalog.sku_matches || [])[idx];
            var ipmId = String($(this).find('.dms-match-ipm').val() || '');
            if (!match || !ipmId) {
                skipped++;
                return;
            }
            if (usedIpm[ipmId] || usedPmo[match.pmo_product_id]) {
                skipped++;
                return;
            }
            var $row = $('#dms-body tr[data-variant="' + ipmId + '"]');
            var $sel = $row.find('select.dms-map');
            if (!$sel.length) {
                skipped++;
                return;
            }
            setMapValue($sel, 'pmo:' + match.pmo_product_id);
            usedIpm[ipmId] = true;
            usedPmo[match.pmo_product_id] = true;
            if (createIds[match.pmo_product_id]) {
                createIds[match.pmo_product_id] = false;
            }
            applied++;
        });
        renderPmoTable();
        if (!applied) {
            notifikasi('warning', 'Match by SKU', skipped ? 'Pilih produk IPM dulu untuk baris yang dicentang.' : 'Belum ada pasangan yang dicentang.');
            return;
        }
        notifikasi('success', 'Match by SKU', applied + ' mapping diisi. Preview dulu, belum disimpan.' + (skipped ? ' ' + skipped + ' baris dilewati.' : ''));
        var card = document.getElementById('dms-map-card');
        if (card) card.scrollIntoView({ behavior: 'smooth', block: 'start' });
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
                var suggestBtn = (!v.ref_product_id && v.suggest_pmo_id && uniqueSku)
                    ? '<button type="button" class="btn btn-primary btn-sm dms-use-suggest" data-pmo="' + v.suggest_pmo_id + '">Pakai usulan SKU</button>'
                    : '';
                var linked = v.ref_product_id ? '1' : '0';
                var suggested = (!v.ref_product_id && v.suggest_pmo_id && uniqueSku) ? '1' : '0';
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

    function loadCatalog() {
        createIds = {};
        $('#dms-pmo-body').html('<tr><td colspan="6" class="text-center py-4"><span class="spinner-border spinner-border-sm me-2"></span>Mengambil produk PMO...</td></tr>');
        $('#dms-body').html('<tr><td colspan="2" class="text-center py-4"><span class="spinner-border spinner-border-sm me-2"></span>Memuat produk...</td></tr>');
        $('#dms-gap-body').html('<tr><td colspan="6" class="text-center py-4"><span class="spinner-border spinner-border-sm me-2"></span>Memuat...</td></tr>');
        $('#dms-match-empty').removeClass('d-none').text('Klik Match by SKU untuk melihat usulan. Belum ada yang disimpan.');
        $('#dms-match-wrap, #dms-match-unique, #dms-match-apply, #dms-search-match, #dms-match-summary').addClass('d-none');
        $.getJSON('/dev/manual-sync/product/data').done(function (res) {
            catalog = res;
            renderSnapshot(res.snapshot);
            renderMatchSummary();
            $('#dms-match-summary').removeClass('d-none');
            if (res.pmo_error) {
                $('#dms-pmo-error').removeClass('d-none').text('PMO: ' + res.pmo_error + ' — mapping lokal tetap bisa dilihat.');
            } else {
                $('#dms-pmo-error').addClass('d-none');
            }
            renderPmoTable();
            renderGapTable();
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
            (catalog.pmo_products || []).forEach(function (u) {
                if (!(u.ipm_products || []).length && !(u.sku_owners || []).length) createIds[u.id] = true;
            });
            renderPmoTable();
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
            notifikasi(n ? 'success' : 'info', 'Usulan SKU', n ? n + ' baris diisi. Preview dulu, belum disimpan.' : 'Tidak ada usulan SKU yang tampil.');
        });
        $(document).on('change', '#dms-body select.dms-map', function () {
            $(this).closest('tr').toggleClass('dms-map-filled', !!$(this).val());
        });
        $(document).on('change', '.dms-match-ipm', function () {
            var $tr = $(this).closest('tr');
            var match = (catalog.sku_matches || [])[parseInt($tr.data('match'), 10)];
            var cand = match ? candidateByVariant(match, $(this).val()) : null;
            $tr.find('.dms-match-variant').text((cand && cand.variant_name) || '-');
            $tr.find('.dms-match-sku').text((cand && cand.sku) || '-');
        });
        $('#dms-search-match').on('input', renderMatchTable);
        $('#dms-search-gap').on('input', renderGapTable);
        $('#dms-gap-filter').on('change', renderGapTable);
        $('#dms-pmo-toggle').on('click', function () {
            var open = $('#dms-pmo-panel').hasClass('d-none');
            $('#dms-pmo-panel').toggleClass('d-none', !open);
            $('#dms-check-missing, #dms-search-pmo').toggleClass('d-none', !open);
            $(this).text(open ? 'Sembunyikan' : 'Tampilkan');
        });
        $('#dms-match-sku').on('click', showMatchPanel);
        $('#dms-match-unique').on('click', function () {
            $('#dms-match-body tr[data-match]').each(function () {
                var match = (catalog.sku_matches || [])[parseInt($(this).data('match'), 10)];
                $(this).find('.dms-match-pick').prop('checked', !!(match && match.unique));
            });
        });
        $('#dms-match-apply').on('click', applyMatchPicks);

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
                url: '/dev/manual-sync/product/preview',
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
                notifikasi('warning', 'Mapping kosong', 'Pilih mapping atau centang produk PMO yang belum ada.');
                return;
            }
            showModalKonfirmasi(
                'Simpan sekarang? Mapping existing hanya menulis ref PMO. Produk baru di-insert dari data PMO. Qty stok produk lama tidak diubah.',
                'dms-apply-ok',
                false,
                'Simpan'
            );
        });

        $(document).on('click', '#dms-apply-ok', function () {
            var $btn = $(this);
            LoadingButton($btn);
            $.ajax({
                url: '/dev/manual-sync/product/apply',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': token },
                contentType: 'application/json',
                data: JSON.stringify({ mappings: mappings(), creates: creates() }),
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
