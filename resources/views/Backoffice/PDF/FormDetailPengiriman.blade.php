{{-- Skeleton PDF detail pengiriman (FORM-OPS-DETAIL). Desain polish: Antigravity. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Form Detail Pengiriman &mdash; {{ $doc_number }}</title>
    <style>
        @page {
            size: 148mm 210mm;
            margin: 8mm 9mm 7mm 9mm;
        }
        * { box-sizing: border-box; }
        body {
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            font-size: 8.5px;
            color: #1e293b;
            line-height: 1.3;
            margin: 0;
            padding: 0;
            background: #ffffff;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .header-table { width: 100%; border-collapse: collapse; }
        .header-table td { vertical-align: middle; padding: 0; }
        .company-logo {
            max-height: 38px;
            max-width: 90px;
            display: block;
            filter: grayscale(100%);
            -webkit-filter: grayscale(100%);
        }
        .company-name {
            font-size: 12px;
            font-weight: 800;
            color: #0f172a;
            letter-spacing: 0.3px;
            text-transform: uppercase;
            margin-bottom: 1px;
        }
        .company-address, .company-contact {
            font-size: 7.5px;
            color: #64748b;
            line-height: 1.35;
        }
        .header-right { text-align: right; }
        .doc-code {
            display: inline-block;
            font-size: 8px;
            font-weight: 700;
            letter-spacing: 0.6px;
            color: #1e40af;
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            padding: 2px 6px;
            border-radius: 3px;
            margin-bottom: 3px;
        }
        .doc-title {
            font-size: 11px;
            font-weight: 800;
            color: #0f172a;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }
        .doc-no { font-size: 7.5px; color: #64748b; margin-top: 2px; }
        .doc-no span { font-weight: 700; color: #0f172a; }
        .header-divider-thick { height: 2px; background: #0f172a; margin: 6px 0 1px; }
        .header-divider-thin { height: 1px; background: #94a3b8; margin-bottom: 8px; }
        .meta-card {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid #cbd5e1;
            margin-bottom: 8px;
        }
        .meta-col { width: 50%; padding: 6px 8px; vertical-align: top; }
        .meta-list { width: 100%; border-collapse: collapse; }
        .meta-label { width: 42%; color: #64748b; padding: 1px 0; }
        .meta-separator { width: 8px; color: #94a3b8; }
        .meta-value { font-weight: 600; color: #0f172a; }
        .meta-value.highlight { color: #1e40af; }
        .meta-value.mono { font-family: Consolas, monospace; font-size: 7.5px; }
        .notice-banner {
            border: 1px solid #bfdbfe;
            background: #eff6ff;
            padding: 5px 8px;
            margin-bottom: 8px;
            font-size: 7.5px;
            color: #1e3a8a;
        }
        .notice-title { font-weight: 800; text-transform: uppercase; margin-right: 4px; }
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }
        .items-table th {
            background: #0f172a;
            color: #fff;
            font-size: 7px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            padding: 4px 5px;
            text-align: left;
        }
        .items-table td {
            border-bottom: 1px solid #e2e8f0;
            padding: 4px 5px;
            vertical-align: top;
        }
        .items-table tfoot td {
            border-top: 1.5px solid #0f172a;
            font-weight: 700;
            background: #f8fafc;
        }
        .col-no { width: 22px; text-align: center; }
        .col-sku { width: 70px; }
        .col-unit { width: 55px; }
        .col-qty { width: 45px; text-align: right; }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .sign-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 14px;
        }
        .sign-table td {
            width: 33.33%;
            text-align: center;
            vertical-align: top;
            padding: 0 6px;
        }
        .sign-label {
            font-size: 7px;
            font-weight: 700;
            text-transform: uppercase;
            color: #64748b;
            margin-bottom: 28px;
        }
        .sign-line {
            border-top: 1px solid #94a3b8;
            margin: 0 10px 3px;
        }
        .sign-name { font-size: 7.5px; font-weight: 600; color: #0f172a; }
        .sign-role { font-size: 6.5px; color: #64748b; }
        .doc-footer {
            margin-top: 12px;
            border-top: 1px solid #cbd5e1;
            padding-top: 4px;
            font-size: 6.5px;
            color: #64748b;
        }
        .doc-footer table { width: 100%; border-collapse: collapse; }
        .doc-footer .footer-right { text-align: right; font-weight: 600; }
    </style>
</head>
<body>
    <table class="header-table">
        <tr>
            <td style="width: 32px; vertical-align: middle; text-align: left; padding: 0;">
                @if (!empty($logo_base64))
                    <img src="{{ $logo_base64 }}" class="company-logo" alt="Logo">
                @endif
            </td>
            <td style="vertical-align: middle; padding-left: 6px; text-align: left;">
                <div class="company-name">{{ $company_name ?? 'PEGASUS HIKARI INDONESIA' }}</div>
                <div class="company-address">{{ $company_address ?? '' }}</div>
                <div class="company-contact">{{ $company_contact ?? 'Sidoarjo, Jawa Timur • Sistem ERP Pegasus' }}</div>
            </td>
            <td class="header-right" style="width: 220px; vertical-align: middle;">
                <div class="doc-code">FORM-OPS-DETAIL</div>
                <div class="doc-title">FORM DETAIL PENGIRIMAN</div>
                <div class="doc-no">No. Dokumen: <span>{{ $doc_number }}</span></div>
            </td>
        </tr>
    </table>

    <div class="header-divider-thick"></div>
    <div class="header-divider-thin"></div>

    <table class="meta-card">
        <tr>
            <td class="meta-col" style="border-right: 1px dashed #cbd5e1;">
                <table class="meta-list">
                    <tr>
                        <td class="meta-label">No. Dokumen</td>
                        <td class="meta-separator">:</td>
                        <td class="meta-value highlight">{{ $doc_number }}</td>
                    </tr>
                    <tr>
                        <td class="meta-label">Tanggal Cetak</td>
                        <td class="meta-separator">:</td>
                        <td class="meta-value">{{ $doc_date }} @if(!empty($doc_time)) &bull; {{ $doc_time }} WIB @endif</td>
                    </tr>
                    <tr>
                        <td class="meta-label">Gudang Pengeluaran</td>
                        <td class="meta-separator">:</td>
                        <td class="meta-value">{{ $warehouse_name ?? 'Gudang Pusat / Utama' }}</td>
                    </tr>
                    <tr>
                        <td class="meta-label">No. Invoice</td>
                        <td class="meta-separator">:</td>
                        <td class="meta-value">{{ $so_invoice_no ?? '—' }}</td>
                    </tr>
                </table>
            </td>
            <td class="meta-col">
                <table class="meta-list">
                    <tr>
                        <td class="meta-label">No. Pengiriman (SO)</td>
                        <td class="meta-separator">:</td>
                        <td class="meta-value highlight">{{ $so_number ?? '—' }}</td>
                    </tr>
                    <tr>
                        <td class="meta-label">Tanggal Kirim</td>
                        <td class="meta-separator">:</td>
                        <td class="meta-value">{{ $so_date ?? '—' }}</td>
                    </tr>
                    <tr>
                        <td class="meta-label">No. Referensi</td>
                        <td class="meta-separator">:</td>
                        <td class="meta-value">{{ $so_ref_number ?? '—' }}</td>
                    </tr>
                    <tr>
                        <td class="meta-label">Armada / Pengemudi</td>
                        <td class="meta-separator">:</td>
                        <td class="meta-value">
                            {{ $armada_name ?? '—' }}
                            @if (!empty($armada_code))
                                <span style="font-weight: normal; color: #64748b;">({{ $armada_code }})</span>
                            @endif
                        </td>
                    </tr>
                    @if (!empty($ref_shipment_id) && $ref_shipment_id !== '—')
                    <tr>
                        <td class="meta-label">Ref. Pengiriman ID</td>
                        <td class="meta-separator">:</td>
                        <td class="meta-value mono">{{ $ref_shipment_id }}</td>
                    </tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>

    <div class="notice-banner">
        <span class="notice-title">Catatan:</span>
        Dokumen ringkasan detail pengiriman. Daftar di bawah memuat <strong>semua item</strong> pada pengiriman ini (bukan hanya item yang kekurangan stok).
    </div>

    <table class="items-table">
        <thead>
            <tr>
                <th class="col-no">No</th>
                <th class="col-sku">SKU</th>
                <th>Nama Produk / Barang</th>
                <th class="col-unit">Satuan</th>
                <th class="col-qty">Qty</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($items as $i => $item)
                <tr>
                    <td class="text-center">{{ $i + 1 }}</td>
                    <td>{{ $item['sku'] }}</td>
                    <td>{{ $item['nama'] }}</td>
                    <td>{{ $item['unit'] }}</td>
                    <td class="text-right">{{ number_format((float) $item['qty'], 0, ',', '.') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="text-center" style="color:#64748b; padding:10px;">Tidak ada item pada pengiriman ini.</td>
                </tr>
            @endforelse
        </tbody>
        @if (count($items) > 0)
        <tfoot>
            <tr>
                <td colspan="3">TOTAL ({{ count($items) }} ITEM PRODUK)</td>
                <td></td>
                <td class="text-right">{{ number_format((float) ($total_qty ?? 0), 0, ',', '.') }}</td>
            </tr>
        </tfoot>
        @endif
    </table>

    <table class="sign-table">
        <tr>
            <td>
                <div class="sign-label">Dibuat Oleh<br>Admin Operasional / PPIC</div>
                <div class="sign-line"></div>
                <div class="sign-name">{{ $printed_by ?? '—' }}</div>
                <div class="sign-role">{{ $company_city ?? 'Sidoarjo' }}, {{ $doc_date ?? '' }}</div>
            </td>
            <td>
                <div class="sign-label">Diketahui Oleh<br>Kepala / Staf Gudang</div>
                <div class="sign-line"></div>
                <div class="sign-name">{{ $kepala_gudang_name ?: 'Kepala Operasional' }}</div>
                <div class="sign-role">Gudang</div>
            </td>
            <td>
                <div class="sign-label">Diterima Oleh<br>Pengemudi / Sopir Armada</div>
                <div class="sign-line"></div>
                <div class="sign-name">{{ $armada_pic ?: ($armada_name ?? '—') }}</div>
                <div class="sign-role">Armada</div>
            </td>
        </tr>
    </table>

    <div class="doc-footer">
        <table>
            <tr>
                <td>
                    Dicetak oleh: {{ $printed_by ?? '-' }} • {{ $printed_at ?? '' }} • Sistem ERP Pegasus
                </td>
                <td class="footer-right">
                    FORM-OPS-DETAIL • Dokumen Sah {{ $company_name ?? 'Pegasus' }}
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
