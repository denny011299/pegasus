<?php $page = 'manual-sync-product'; ?>
@extends('layout.mainlayout')

@section('custom_css')
    @include('Backoffice.Integrasi.ManualSyncProductStyles')
@endsection

@section('content')
    <div class="page-wrapper">
        <div class="content container-fluid pb-4">
            @component('components.page-header')
                @slot('title')
                    Sinkronisasi Manual Produk
                @endslot
            @endcomponent

            <div class="dms-callout">
                <span class="dms-callout-ic"><i class="fe fe-info"></i></span>
                <div>
                    <strong>Alur 3 tahap:</strong> Nama sama → Perlu dicek → Belum ada di IPM. Tautan memperbarui ref PMO &amp; SKU IPM (nama, harga, stok tetap); produk baru stok awal 0.
                </div>
            </div>

            <div id="dms-load-skel" aria-busy="true" aria-label="Memuat data sinkronisasi produk">
                <div class="dms-skel-kpis">
                    @for ($k = 0; $k < 6; $k++)
                    <div class="dms-skel-kpi">
                        <div class="dms-skel-kpi-top">
                            <span class="dms-shimmer" style="height:12px;width:62%;"></span>
                            <span class="dms-shimmer" style="height:28px;width:28px;border-radius:7px;flex-shrink:0;"></span>
                        </div>
                        <span class="dms-shimmer" style="height:24px;width:44%;"></span>
                    </div>
                    @endfor
                </div>

                <div class="dms-skel-steps">
                    @for ($s = 0; $s < 3; $s++)
                    <div class="dms-skel-step">
                        <div class="dms-skel-step-left">
                            <span class="dms-shimmer" style="height:26px;width:26px;border-radius:8px;flex-shrink:0;"></span>
                            <div class="dms-skel-stack" style="flex:1;">
                                <span class="dms-shimmer" style="height:13px;width:54%;"></span>
                                <span class="dms-shimmer" style="height:10px;width:38%;"></span>
                            </div>
                        </div>
                        <span class="dms-shimmer" style="height:22px;width:56px;border-radius:999px;flex-shrink:0;"></span>
                    </div>
                    @endfor
                </div>

                <div class="dms-card">
                    <div class="dms-card-head border-bottom-0">
                        <div class="dms-skel-stack" style="width:280px;max-width:100%;">
                            <span class="dms-shimmer" style="height:18px;width:52%;"></span>
                            <span class="dms-shimmer" style="height:12px;width:92%;"></span>
                        </div>
                        <div class="dms-toolbar-group">
                            <span class="dms-shimmer" style="height:34px;width:124px;border-radius:8px;"></span>
                            <span class="dms-shimmer" style="height:34px;width:220px;border-radius:8px;"></span>
                        </div>
                    </div>
                    <div class="dms-skel-table-head">
                        <span class="dms-shimmer" style="height:11px;width:34px;margin:0 auto;"></span>
                        <span class="dms-shimmer" style="height:11px;width:96px;"></span>
                        <span class="dms-shimmer" style="height:11px;width:64px;"></span>
                        <span class="dms-shimmer" style="height:11px;width:136px;"></span>
                        <span class="dms-shimmer" style="height:11px;width:60px;"></span>
                        <span class="dms-shimmer" style="height:11px;width:54px;margin:0 auto;"></span>
                    </div>
                    <div>
                        @for ($r = 0; $r < 6; $r++)
                        <div class="dms-skel-table-row">
                            <span class="dms-shimmer" style="height:20px;width:20px;border-radius:6px;margin:0 auto;"></span>
                            <div class="dms-skel-stack">
                                <span class="dms-shimmer" style="height:13px;width:78%;"></span>
                                <span class="dms-shimmer" style="height:10px;width:48%;"></span>
                            </div>
                            <span class="dms-shimmer" style="height:24px;width:84px;border-radius:6px;"></span>
                            <div class="dms-skel-stack">
                                <span class="dms-shimmer" style="height:13px;width:74%;"></span>
                                <span class="dms-shimmer" style="height:10px;width:44%;"></span>
                            </div>
                            <span class="dms-shimmer" style="height:24px;width:84px;border-radius:6px;"></span>
                            <div class="d-flex justify-content-center gap-1">
                                <span class="dms-shimmer" style="height:22px;width:54px;border-radius:6px;"></span>
                                <span class="dms-shimmer" style="height:22px;width:44px;border-radius:6px;"></span>
                            </div>
                        </div>
                        @endfor
                    </div>
                    <div class="dms-card-foot">
                        <span class="dms-shimmer" style="height:14px;width:130px;"></span>
                        <span class="dms-shimmer" style="height:36px;width:160px;border-radius:8px;"></span>
                    </div>
                </div>
            </div>
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <span id="dms-fetch-summary" class="dms-note" role="status"></span>
                <div class="d-flex gap-2 flex-wrap">
                    <a href="{{ route('manualSyncProductReferences') }}" class="dms-btn dms-btn-soft">Kelola relasi produk</a>
                    <button type="button" id="dms-refresh" class="dms-btn dms-btn-soft">Ambil ulang dari PMO</button>
                </div>
            </div>
            <div id="dms-load-error" class="alert alert-warning d-none"></div>
            <details id="dms-new-products" class="mb-3 d-none">
                <summary>Produk baru dari PMO</summary>
                <ul class="mt-2"></ul>
            </details>

            <div id="dms-snapshot" class="d-none"></div>

            <div class="dms-stepper d-none" id="dms-jump-bar" aria-label="Tahap sinkronisasi">
                <div class="dms-step-pill" data-step-pill="1">
                    <div class="dms-step-pill-left">
                        <span class="dms-step-badge" data-step-badge="1">1</span>
                        <div class="dms-step-meta">
                            <span class="dms-step-name">Nama Sama</span>
                            <span class="dms-step-state" data-step-state="1">Menunggu</span>
                        </div>
                    </div>
                    <span class="dms-jump-count" data-jump-count="match">0</span>
                </div>
                <div class="dms-step-pill" data-step-pill="2">
                    <div class="dms-step-pill-left">
                        <span class="dms-step-badge" data-step-badge="2">2</span>
                        <div class="dms-step-meta">
                            <span class="dms-step-name">Perlu Dicek</span>
                            <span class="dms-step-state" data-step-state="2">Menunggu</span>
                        </div>
                    </div>
                    <span class="dms-jump-count" data-jump-count="review">0</span>
                </div>
                <div class="dms-step-pill" data-step-pill="3">
                    <div class="dms-step-pill-left">
                        <span class="dms-step-badge" data-step-badge="3">3</span>
                        <div class="dms-step-meta">
                            <span class="dms-step-name">Belum Ada di IPM</span>
                            <span class="dms-step-state" data-step-state="3">Menunggu</span>
                        </div>
                    </div>
                    <span class="dms-jump-count" data-jump-count="gap">0</span>
                </div>
            </div>

            <!-- Referensi: Produk dari PMO (collapsible) -->
            <div class="dms-card d-none" id="dms-pmo-card">
                <div class="dms-card-head">
                    <div>
                        <h5 class="dms-card-title">
                            <span class="dms-step-num dms-step-num--muted"><i class="fe fe-database" style="font-size:12px;"></i></span>
                            Produk dari PMO
                        </h5>
                        <div class="dms-note" id="dms-pmo-note">Diambil langsung dari PMO.</div>
                    </div>
                    <div class="dms-toolbar-group">
                        <button type="button" class="dms-btn dms-btn-soft d-none" id="dms-check-missing">
                            <i class="fe fe-check-square"></i> Centang belum ada
                        </button>
                        <div class="dms-search-wrap d-none" id="dms-search-pmo-wrap">
                            <i class="fe fe-search"></i>
                            <input type="search" id="dms-search-pmo" placeholder="Cari produk / SKU PMO...">
                        </div>
                        <button type="button" class="dms-btn dms-btn-ghost" id="dms-pmo-toggle">
                            <i class="fe fe-chevron-down"></i> Tampilkan
                        </button>
                    </div>
                </div>
                <div id="dms-pmo-panel" class="d-none">
                    <div id="dms-pmo-error" class="alert alert-warning mx-3 mt-3 mb-0 d-none"></div>
                    <div class="table-responsive dms-table-scroll">
                        <table class="table dms-table">
                            <thead>
                                <tr>
                                    <th>Produk PMO</th>
                                    <th>SKU</th>
                                    <th>Kategori</th>
                                    <th>Satuan</th>
                                    <th>Terhubung di IPM</th>
                                    <th>Buat di IPM</th>
                                </tr>
                            </thead>
                            <tbody id="dms-pmo-body">
                                <tr><td colspan="6" class="text-center text-muted py-4">Memuat dari PMO...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Step 1: Nama Sama -->
            <div class="dms-card d-none" id="dms-match-card">
                <div class="dms-card-head border-bottom-0">
                    <div>
                        <h5 class="dms-card-title">
                            <span class="dms-step-num">1</span> Nama Sama
                        </h5>
                        <div class="dms-note">Nama dicek ulang. Kalau ref PMO yang sudah ada beda dari hasil cocok nama, baris tetap muncul. Centang hanya yang sudah dipastikan, lalu simpan.</div>
                    </div>
                    <div class="dms-toolbar-group">
                        <button type="button" class="dms-btn dms-btn-soft d-none" id="dms-match-unique">
                            <i class="fe fe-check-square"></i> Centang unik
                        </button>
                        <div class="dms-search-wrap d-none" id="dms-search-match-wrap">
                            <i class="fe fe-search"></i>
                            <input type="search" id="dms-search-match" placeholder="Cari produk / SKU...">
                        </div>
                    </div>
                </div>
                <div id="dms-match-empty" class="dms-empty-pad d-none"></div>
                <div class="table-responsive dms-table-scroll d-none" id="dms-match-wrap">
                    <table class="table dms-table">
                        <thead>
                            <tr>
                                <th style="width:54px;" class="text-center">Pakai</th>
                                <th style="width:28%;">Produk PMO</th>
                                <th style="width:130px;">SKU PMO</th>
                                <th style="width:28%;">Produk &amp; Varian IPM</th>
                                <th style="width:130px;">SKU IPM</th>
                                <th style="width:142px;" class="text-center">Jenis</th>
                            </tr>
                        </thead>
                        <tbody id="dms-match-body"></tbody>
                    </table>
                </div>
                @roleCan('Sinkronisasi', 'others')
                    <div class="dms-card-foot d-none" id="dms-match-save-foot">
                        <span class="dms-foot-hint" id="dms-match-picked">0 pasangan dipilih</span>
                        <button type="button" class="dms-btn dms-btn-primary" id="dms-match-save-bottom">
                            <i class="fe fe-save"></i> Simpan Nama Sama
                        </button>
                    </div>
                @endroleCan
            </div>

            <!-- Step 2: Perlu Dicek -->
            <div class="dms-card d-none" id="dms-review-card">
                <div class="dms-card-head border-bottom-0">
                    <div>
                        <h5 class="dms-card-title">
                            <span class="dms-step-num">2</span> Perlu Dicek
                        </h5>
                        <div class="dms-note">Kandidat mencakup nama sama, nama mirip, SKU sama, dan SKU mirip. Kalau ref sudah ada, centang Pertahankan atau pilih varian lain. Baris yang belum diisi tetap di daftar, dan yang sudah diisi bisa disimpan dulu.</div>
                    </div>
                    <div class="dms-toolbar-group">
                        <button type="button" class="dms-btn dms-btn-soft" id="dms-review-pick-ref">
                            <i class="fe fe-check-square"></i> Pilih semua ref sekarang
                        </button>
                        <button type="button" class="dms-btn dms-btn-soft" id="dms-review-sort-filled">
                            <i class="fe fe-list"></i> Urutkan yang sudah diisi
                        </button>
                        <span class="dms-count-chip" id="dms-review-progress">0 / 0 selesai</span>
                        <div class="dms-search-wrap">
                            <i class="fe fe-search"></i>
                            <input type="search" id="dms-search-review" placeholder="Cari produk / SKU PMO / IPM...">
                        </div>
                    </div>
                </div>
                <div class="table-responsive dms-table-scroll">
                    <table class="table dms-table">
                        <thead>
                            <tr>
                                <th style="width:25%;">Produk PMO</th>
                                <th style="width:128px;">SKU PMO</th>
                                <th style="width:17%;">Catatan</th>
                                <th>Kandidat IPM (Nama · SKU)</th>
                                <th style="width:150px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="dms-review-body"></tbody>
                    </table>
                </div>
                @roleCan('Sinkronisasi', 'others')
                    <div class="dms-card-foot">
                        <span class="dms-foot-hint" id="dms-review-foot-hint">Isi baris yang sudah diputuskan, lalu simpan. Sisanya tetap di daftar.</span>
                        <button type="button" class="dms-btn dms-btn-primary" id="dms-review-save">
                            <i class="fe fe-save"></i> Simpan Perlu Dicek
                        </button>
                    </div>
                @endroleCan
            </div>

            <!-- Step 3: Belum Ada di IPM -->
            <div class="dms-card d-none" id="dms-gap-card">
                <div class="dms-card-head border-bottom-0">
                    <div>
                        <h5 class="dms-card-title">
                            <span class="dms-step-num">3</span> Belum Ada di IPM
                        </h5>
                        <div class="dms-note">Centang produk yang ingin dibuat dan pilih kategori IPM. Setiap produk dibuat dengan varian sendiri dan stok awal 0.</div>
                    </div>
                    <div class="dms-toolbar-group">
                        <select id="dms-gap-filter" class="form-select dms-filter-select">
                            <option value="all">Semua Status</option>
                            <option value="active">Aktif</option>
                            <option value="off">Nonaktif</option>
                        </select>
                        <span class="dms-count-chip" id="dms-gap-count">0 / 0</span>
                        <div class="dms-search-wrap">
                            <i class="fe fe-search"></i>
                            <input type="search" id="dms-search-gap" placeholder="Cari produk / SKU / kategori...">
                        </div>
                    </div>
                </div>
                <div class="table-responsive dms-table-scroll">
                    <table class="table dms-table">
                        <thead>
                            <tr>
                                <th style="width:24%;">Produk PMO</th>
                                <th style="width:128px;">SKU PMO</th>
                                <th style="width:15%;">Kategori &amp; Satuan</th>
                                <th style="width:86px;" class="text-center">Status</th>
                                <th>Usulan</th>
                                <th style="width:170px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="dms-gap-body"></tbody>
                    </table>
                </div>
                @roleCan('Sinkronisasi', 'others')
                    <div class="dms-card-foot">
                        <span class="dms-foot-hint" id="dms-gap-foot-hint">0 produk dipilih</span>
                        <button type="button" class="dms-btn dms-btn-primary" id="dms-gap-save">
                            <i class="fe fe-save"></i> Simpan Belum Ada
                        </button>
                    </div>
                @endroleCan
            </div>

            <div class="dms-card d-none" id="dms-done-card">
                <div class="dms-done-box">
                    <span class="dms-done-ic"><i class="fe fe-check-circle"></i></span>
                    <div>
                        <h5 class="dms-card-title mb-1">Semua Tahap Selesai</h5>
                        <div class="dms-note m-0">Tidak ada lagi produk PMO yang menunggu sinkronisasi di ketiga tahap ini.</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('custom_js')
    <script>
        window.MANUAL_SYNC = {
            data: @json(url('/manualSyncProduct/data')),
            refresh: @json(url('/manualSyncProduct/refresh')),
            preview: @json(url('/manualSyncProduct/preview')),
            apply: @json(url('/manualSyncProduct/apply')),
            staged: true,
        };
    </script>
    <script src="{{ asset('Custom_js/Dev/ManualSyncProduct.js') }}?v={{ filemtime(public_path('Custom_js/Dev/ManualSyncProduct.js')) }}"></script>
@endsection
