<?php

namespace App\Http\Middleware;

use App\Models\DashboardChangeLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class LogDashboardActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        $started = hrtime(true);
        $before = $request->session()->get('user');
        $warehouse = $request->session()->get('active_warehouse_id');
        $marker = $before ? $this->sessionMarker($request) : null;
        $response = $next($request);

        try {
            $login = $request->routeIs('loginUser');
            $logout = $request->routeIs('logout');
            $user = $logout ? $before : $request->session()->get('user');
            if ((!$user && !$login) || $request->routeIs('closeDashboardSession', 'attachDashboardTab')) {
                return $response;
            }

            $outcome = $this->outcome($request, $response);
            // Polling rutin tidak menghasilkan aktivitas staf baru.
            if ($outcome === 'success' && $request->routeIs(
                'getOpenOpnameStatus', 'opnamePageLock.status', 'opnamePageLock.heartbeat', 'getOpnameLiveStatus'
            )) {
                return $response;
            }

            if ($login && $outcome !== 'success') {
                $user = null;
            }
            $agent = mb_substr(mb_scrub((string) $request->userAgent()), 0, 512);
            $meta = [
                'request_id' => (string) Str::uuid(),
                'session_id' => $logout ? $marker : ($user ? $this->sessionMarker($request) : null),
                'staff_name' => $user->staff_name ?? null,
                'role_id' => $user->role_id ?? null,
                'role_name' => $user->role_name ?? null,
                'warehouse_id' => $logout ? $warehouse : ($user ? session('active_warehouse_id') : null),
                'ip_address' => $request->ip(),
                'user_agent' => $agent,
                'browser' => match (true) {
                    str_contains($agent, 'Edg/') => 'Edge',
                    str_contains($agent, 'OPR/') => 'Opera',
                    preg_match('/Firefox|FxiOS/', $agent) === 1 => 'Firefox',
                    preg_match('/Chrome|CriOS/', $agent) === 1 => 'Chrome',
                    str_contains($agent, 'Safari/') => 'Safari',
                    default => null,
                },
                'device_type' => match (true) {
                    preg_match('/iPad|Tablet/i', $agent) === 1 => 'tablet',
                    preg_match('/Mobile|iPhone/i', $agent) === 1 => 'mobile',
                    str_contains($agent, 'Android') => 'tablet',
                    preg_match('/Windows|Macintosh|Linux/', $agent) === 1 => 'desktop',
                    default => null,
                },
                'os' => match (true) {
                    str_contains($agent, 'Windows') => 'Windows',
                    str_contains($agent, 'Android') => 'Android',
                    preg_match('/iPhone|iPad/', $agent) === 1 => 'iOS',
                    str_contains($agent, 'Macintosh') => 'macOS',
                    str_contains($agent, 'Linux') => 'Linux',
                    default => null,
                },
                'method' => $request->method(),
                'route' => $request->route()?->getName(),
                'path' => $request->route()?->uri(),
                'ajax' => $request->ajax(),
                'http_status' => $response->getStatusCode(),
                'outcome' => $outcome,
                'response_ms' => round((hrtime(true) - $started) / 1e6, 2),
            ];
            if (!$login && !$logout && $warehouse !== $meta['warehouse_id']) {
                $meta['previous_warehouse_id'] = $warehouse;
            }
            foreach (['page_id' => 'X-Pegasus-Page', 'tab_id' => 'X-Pegasus-Tab'] as $key => $header) {
                $id = $request->header($header);
                if (is_string($id) && Str::isUuid($id)) {
                    $meta[$key] = $id;
                }
            }
            $location = session('_dashboard_activity_location');
            if (is_array($location) && isset($meta['tab_id']) && $location['tab_id'] === $meta['tab_id']
                && now()->timestamp - $location['recorded_at'] <= 900) {
                $meta['location'] = $location;
            }
            foreach ($request->route()?->parameters() ?? [] as $key => $value) {
                if (is_scalar($value) && preg_match('/^(id|.*_id)$/i', $key) && preg_match('/^-?[0-9]{1,20}$/D', (string) $value)) {
                    $meta['route_ids'][$key] = (string) $value;
                }
            }

            if (!$login && !$logout && $this->shouldLogOpen($request, $response)) {
                $this->logOpen($request, $response, $meta);
            } else {
                $action = match (true) {
                    $login => 'login',
                    $logout => 'logout',
                    default => $this->detectAction($request),
                };
                $type = $login || $logout ? 'auth' : 'request';
                if ($outcome === 'success' && $action && $this->shouldLogChange($request, $response) && $type !== 'auth') {
                    $type = 'change';
                }
                $this->logRequest($request, $meta, $user->staff_id ?? null, $type, $action ?? $request->method());
            }
        } catch (\Throwable $error) {
            // Jangan tulis detail exception SQL yang dapat memuat data staf.
            logger()->warning('dashboard.activity_write_failed', ['exception' => $error::class]);
        }

        return $response;
    }

    private function outcome(Request $request, Response $response): string
    {
        if ($response->getStatusCode() >= 400) {
            return 'failed';
        }
        if ($request->routeIs('loginUser')) {
            return $request->attributes->get('pegasus_login_ok') ? 'success' : 'failed';
        }
        if ($response->isRedirection() && !$request->routeIs('logout')) {
            return session()->has('errors') ? 'failed' : 'redirect';
        }
        $body = $response->original ?? null;
        if (is_array($body) && (($body['success'] ?? null) === false || in_array($body['ok'] ?? null, [false, 0], true))) {
            return 'failed';
        }
        $status = is_array($body) ? ($body['status'] ?? null) : $body;
        if (in_array($status, [-1, '-1', false, 'failed', 'error'], true)) {
            return 'failed';
        }
        return 'success';
    }

    private function logRequest(Request $request, array $meta, ?int $staffId, string $type, string $action): void
    {
        $moduleKey = $this->detectModuleKey($request);
        $moduleLabel = $this->formatModuleLabel($moduleKey);
        $reference = $type === 'auth' ? null : $this->detectReference($request);

        DashboardChangeLog::create([
            'module_key' => $moduleKey,
            'activity_type' => $type,
            'module_label' => $moduleLabel,
            'reference' => $reference,
            'what_changed' => ucfirst($action).' pada '.$moduleLabel,
            'summary' => ($reference ? $reference.' · ' : '').'Aksi '.$action.' · '.$meta['outcome'],
            'url' => $type === 'change' ? $this->detectSafeUrl($request) : null,
            'url_label' => 'Buka menu',
            'created_by' => $staffId > 0 ? $staffId : null,
            'meta' => $meta + ['action' => $action],
        ]);
    }

    /**
     * Catat "staf X membuka menu Y" + isi durasi baris 'open' sebelumnya milik staf yang sama.
     * Ini estimasi pasif (jarak waktu ke request berikutnya), bukan sinyal tab-ditutup yang
     * sesungguhnya — lihat catatan cap 4 jam di bawah.
     */
    private function logOpen(Request $request, Response $response, array $meta): void
    {
        $staffId = (int) (session('user')->staff_id ?? 0);
        if ($staffId <= 0) {
            return;
        }

        $moduleKey = $this->detectModuleKey($request);
        $moduleLabel = $this->formatModuleLabel($moduleKey);
        $now = now();
        // Navigasi browser memakai beacon per halaman. Klien lama tanpa Fetch Metadata
        // tetap mendapat estimasi durasi dari kunjungan berikutnya.
        if (!$request->headers->has('Sec-Fetch-Dest')) {
            DashboardChangeLog::closeOpenSession($staffId, $now, 4 * 3600, $meta['session_id']);
        }

        $staffName = session('user')->staff_name ?? '-';

        // Token unik per-pageview, ditanam ke HTML di bawah supaya close-beacon (lihat
        // mainlayout.blade.php) menutup baris 'open' INI secara spesifik lewat
        // whereJson('meta->client_token', ...), bukan cuma "baris open terakhir milik staf
        // ini yang durasinya masih kosong". Tanpa token itu ada race: beacon pagehide milik
        // halaman A bisa sampai ke server SETELAH request GET halaman B (navigasi berikutnya)
        // sudah lebih dulu bikin baris 'open' baru untuk B -- akibatnya beacon A malah menutup
        // baris B yang baru berumur 0 detik (durasi jadi 0, bukan durasi A yang sebenarnya).
        $clientToken = (string) Str::uuid();

        $entry = DashboardChangeLog::create([
            'module_key' => $moduleKey,
            'activity_type' => 'open',
            'module_label' => $moduleLabel,
            'reference' => null,
            'what_changed' => 'Membuka menu '.$moduleLabel,
            'summary' => $staffName.' membuka '.$moduleLabel,
            // Beda dari logChange(): request GET ini SENDIRI adalah halaman yang dibuka, jadi
            // link-nya ke path saat ini -- bukan detectSafeUrl() (referer) yang dipakai untuk
            // baris mutasi karena POST tidak punya halaman sendiri untuk dituju.
            'url' => url(trim($request->path(), '/')),
            'url_label' => 'Buka menu',
            'created_by' => $staffId,
            'meta' => ['client_token' => $clientToken, 'page_id' => $clientToken] + $meta,
            'duration_seconds' => null,
        ]);

        $this->injectClientToken($response, $clientToken, $entry->id, $moduleLabel);
    }

    /**
     * Identitas SESI LOGIN saat ini (per browser/device), beda dari staff_id yang cuma
     * identitas akunnya. Dua sesi login staf yang sama (2 device/tab login bersamaan) dapat
     * marker berbeda -- inilah kunci supaya baris 'open' masing-masing tidak saling menutup
     * (lihat DashboardChangeLog::closeOpenSession()).
     *
     * SENGAJA bukan $request->session()->getId() -- Laravel session ID tidak stabil untuk
     * dipakai sebagai penanda ini: bisa berbeda tiap request (mis. StartSession meregenerasi
     * ID dari cookie tiap kali) walau isi sesinya sendiri tetap sama. Marker kustom ini
     * disimpan di DALAM data sesi (bukan ID-nya) sekali per sesi lalu dipakai ulang, jadi
     * tetap sama selama sesi login yang sama berlangsung.
     */
    private function sessionMarker(Request $request): string
    {
        $marker = $request->session()->get('_dashboard_activity_sid');
        if (!is_string($marker) || $marker === '') {
            $marker = (string) Str::uuid();
            $request->session()->put('_dashboard_activity_sid', $marker);
        }

        return $marker;
    }

    /**
     * Suntik token pageview ke HTML yang SUDAH di-render ($next($request) di handle() sudah
     * jalan) -- tidak bisa lewat View::share() karena blade-nya sudah selesai dieksekusi.
     * str_replace ke penutup </body> yang terakhir supaya window.__dashboardActivityToken
     * selalu ada saat beacon di mainlayout.blade.php butuh dikirim.
     */
    private function injectClientToken(Response $response, string $token, int $id, string $label): void
    {
        $content = $response->getContent();
        if ($content === false || !str_contains($content, '</body>')) {
            return;
        }

        $script = '<script>window.__dashboardActivityToken='.json_encode($token).';window.__dashboardActivityId='.$id.';window.__dashboardActivityLabel='.json_encode($label, JSON_HEX_TAG).';</script></body>';
        $pos = strrpos($content, '</body>');
        $content = substr_replace($content, $script, $pos, strlen('</body>'));
        $response->setContent($content);
    }

    private function shouldLogChange(Request $request, Response $response): bool
    {
        if (!in_array(strtoupper($request->method()), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return false;
        }
        if ($response->getStatusCode() >= 400) {
            return false;
        }
        if (!session()->has('user')) {
            return false;
        }

        $path = strtolower(trim($request->path(), '/'));
        if ($path === '' || str_starts_with($path, 'get')) {
            return false;
        }
        if (in_array($path, ['dismissdashboardqueueitem', 'updatedashboardwidgets', 'updatepermission', 'closedashboardsession'], true)) {
            return false;
        }

        return true;
    }

    /**
     * Hanya GET yang benar-benar me-render sebuah halaman (bukan endpoint AJAX/data) yang
     * dihitung sebagai "buka menu" — dibedakan lewat $response->original instanceof View,
     * karena response()->json(...)/JsonResponse tidak punya properti itu sama sekali.
     */
    private function shouldLogOpen(Request $request, Response $response): bool
    {
        if (strtoupper($request->method()) !== 'GET') {
            return false;
        }
        if ($response->getStatusCode() >= 400) {
            return false;
        }
        if (!session()->has('user')) {
            return false;
        }
        if (!($response instanceof HttpResponse) || !(($response->original ?? null) instanceof View)) {
            return false;
        }

        // Ditambahkan (2026-08-15): '' (root '/') SEBELUMNYA ikut dikecualikan di sini, disalin
        // dari daftar exclude shouldLogChange() -- tapi routes/web.php me-render dashboard
        // langsung di GET '/' (bukan redirect ke '/admin'), jadi itu JUSTRU rute yang paling
        // sering dipakai user untuk "kembali ke dashboard". Mengecualikannya berarti baris 'open'
        // sebelumnya (menu apa pun yang masih terbuka) tidak pernah ditutup saat user balik ke
        // dashboard lewat '/' -- selalu nyangkut di "Sedang dibuka". session()->has('user') di
        // atas sudah cukup menyaring pengunjung yang belum login, jadi '' aman untuk dicatat.
        $path = strtolower(trim($request->path(), '/'));
        if (in_array($path, ['up', 'login', 'logout'], true)) {
            return false;
        }

        return true;
    }

    private function detectAction(Request $request): ?string
    {
        $operation = $request->route('action');
        if (is_string($operation) && preg_match('/^[a-z_]{1,40}$/D', $operation)) {
            return $operation;
        }
        $txt = strtolower($request->path().' '.($request->route()?->getName() ?? ''));
        $map = [
            'insert' => ['insert', 'create', 'store', 'tambah'],
            'update' => ['update', 'edit', 'perbarui'],
            'delete' => ['delete', 'remove', 'hapus'],
            'acc' => ['acc', 'accept', 'approve', 'konfirmasi'],
            'tolak' => ['decline', 'reject', 'tolak'],
        ];
        foreach ($map as $label => $keys) {
            foreach ($keys as $k) {
                if (str_contains($txt, $k)) {
                    return $label;
                }
            }
        }

        return null;
    }

    private function detectModuleKey(Request $request): string
    {
        $path = trim($request->route()?->uri() ?? '', '/');
        $seg = $path === '' ? 'dashboard' : explode('/', $path)[0];
        $seg = strtolower(preg_replace('/[^a-z0-9_]+/i', '_', $seg) ?? 'dashboard');
        return $seg !== '' ? substr($seg, 0, 60) : 'dashboard';
    }

    /**
     * module_key adalah segmen pertama URL apa adanya (mis. "detailstockopname",
     * "insertstockopname") -- Str::title() begitu saja menghasilkan label yang teknis dan
     * membingungkan (user melaporkan: "Insertstockopname" dikira halaman untuk MEMBUKA form,
     * padahal itu baris mutasi AJAX; halaman form aslinya berlabel "Detailstockopname"). Basis
     * data ini menerjemahkan awalan aksi (insert/update/delete/detail/acc/dst.) + nama modul
     * dasar jadi label Indonesia yang jelas, mis. "detailstockopname" -> "Input Stok Opname",
     * "insertstockopname" -> "Tambah Stok Opname". module_key yang tidak dikenal tetap jatuh ke
     * fallback Str::title() lama, jadi modul yang belum dipetakan tidak pernah rusak/kosong --
     * cuma tetap teknis seperti sebelumnya. Hanya memengaruhi baris yang BARU dibuat setelah ini
     * (module_label disimpan permanen saat insert, bukan dihitung ulang saat ditampilkan).
     */
    private const MODULE_BASE_LABELS = [
        'dashboard' => 'Dashboard',
        'admin' => 'Dashboard',
        'stockopnamebahan' => 'Stok Opname Bahan Mentah',
        'stockopname' => 'Stok Opname',
        'stockalertsupplies' => 'Stock Alert Bahan',
        'stockalert' => 'Stock Alert',
        'customer' => 'Customer',
        'supplier' => 'Supplier',
        'product' => 'Produk',
        'supplies' => 'Bahan Mentah',
        'staff' => 'Staff',
        'purchaseorder' => 'Purchase Order',
        'salesorder' => 'Sales Order',
        'production' => 'Produksi',
        'productissues' => 'Retur Produk',
        'returnsupplies' => 'Retur Bahan Mentah',
        'role' => 'Peran & Perizinan',
        'permission' => 'Peran & Perizinan',
        'auditlog' => 'Audit Log',
        'area' => 'Area',
        'bank' => 'Bank',
        'category' => 'Kategori',
        'unit' => 'Satuan',
        'variant' => 'Variasi',
        'bom' => 'BOM (Resep Produksi)',
        'cashadmin' => 'Kas Operasional',
        'cashgudang' => 'Kas Gudang',
        'casharmada' => 'Kas Armada',
        'cashsales' => 'Kas Sales',
        'tt' => 'Tanda Terima',
        'sodelivery' => 'Pengiriman SO',
        'podelivery' => 'Pengiriman PO',
        'invoicepo' => 'Invoice PO',
        'invoiceso' => 'Invoice SO',
    ];

    // Diperiksa berurutan sesuai array ini -- "accept" HARUS sebelum "acc", kalau tidak
    // "acceptcashadmin" akan salah terpotong jadi "acc" + "eptcashadmin".
    private const MODULE_ACTION_PREFIXES = [
        'accept' => 'Terima',
        'decline' => 'Tolak',
        'insert' => 'Tambah',
        'update' => 'Ubah',
        'delete' => 'Hapus',
        'detail' => 'Input',
        'tolak' => 'Tolak',
        'acc' => 'ACC',
    ];

    private function formatModuleLabel(string $moduleKey): string
    {
        $key = strtolower($moduleKey);

        if (isset(self::MODULE_BASE_LABELS[$key])) {
            return self::MODULE_BASE_LABELS[$key];
        }

        foreach (self::MODULE_ACTION_PREFIXES as $prefix => $verb) {
            if (str_starts_with($key, $prefix)) {
                $base = substr($key, strlen($prefix));
                if (isset(self::MODULE_BASE_LABELS[$base])) {
                    return $verb.' '.self::MODULE_BASE_LABELS[$base];
                }
            }
        }

        return Str::title(str_replace('_', ' ', $moduleKey));
    }

    private function detectReference(Request $request): ?string
    {
        $candidates = [
            'so_invoice_no',
            'so_number',
            'po_number',
            'production_code',
            'pi_code',
            'ref_num',
            'reference',
            'barcode',
            'role_name',
            'staff_name',
        ];

        foreach ($candidates as $key) {
            $value = $request->input($key);
            $val = is_scalar($value) ? trim((string) $value) : '';
            if ($val !== '') {
                return Str::limit($val, 191, '');
            }
        }

        $idCandidates = ['so_id', 'po_id', 'production_id', 'pi_id', 'product_id', 'supplies_id', 'role_id', 'staff_id', 'id'];
        foreach ($idCandidates as $key) {
            $val = $request->input($key);
            if (is_scalar($val) && preg_match('/^[0-9]{1,20}$/D', (string) $val)) {
                return strtoupper($key).'#'.$val;
            }
        }

        return null;
    }

    private function detectSafeUrl(Request $request): string
    {
        $ref = (string) $request->headers->get('referer', '');
        if ($ref !== '') {
            $parts = parse_url($ref);
            $host = strtolower((string) ($parts['host'] ?? ''));
            $currentHost = strtolower((string) $request->getHost());
            $path = (string) ($parts['path'] ?? '');
            if ($host !== '' && $host === $currentHost && $path !== '') {
                return url(trim($path, '/'));
            }
        }

        return url('admin');
    }
}
