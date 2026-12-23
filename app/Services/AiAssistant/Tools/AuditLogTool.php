<?php

namespace App\Services\AiAssistant\Tools;

use App\Services\AiAssistant\ReadOnlyDb;
use App\Services\AiAssistant\Tools\Concerns\FuzzySuggest;
use App\Services\AiAssistant\Tools\Concerns\ResolvesStaff;
use App\Services\AiAssistant\Tools\Concerns\TrackingHelpers;
use App\Services\AiAssistant\Vocabulary;
use App\Support\RoleAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Session;

/**
 * Isi halaman Audit Log untuk asisten: ringkasan + daftar + detail satu catatan.
 * Hanya untuk user dengan izin "Audit Log | view". Koordinat lokasi, ID sesi dan
 * User-Agent mentah tidak pernah dikirim ke AI.
 */
class AuditLogTool implements ToolInterface
{
    use FuzzySuggest;
    use ResolvesStaff;
    use TrackingHelpers;

    private const TABLE = 'dashboard_change_logs';

    private const TYPES = ['open' => 'Buka halaman', 'change' => 'Perubahan', 'request' => 'Request', 'auth' => 'Login / Logout'];

    private const OUTCOMES = ['success' => 'Berhasil', 'failed' => 'Gagal', 'redirect' => 'Dialihkan'];

    private const GLOSSARY = [
        'Buka halaman' => 'Staf membuka sebuah menu/halaman.',
        'Perubahan' => 'Aksi simpan yang berhasil (tambah, ubah, hapus, ACC, tolak).',
        'Request' => 'Permintaan data/aksi yang ditolak atau gagal (mis. tidak punya akses, validasi gagal).',
        'Login / Logout' => 'Masuk atau keluar aplikasi, termasuk percobaan login yang gagal.',
        'Berhasil' => 'Server memproses permintaan dengan normal.',
        'Gagal' => 'Ditolak atau error (HTTP 4xx/5xx), contohnya akses ditolak 403 atau validasi 422.',
        'Dialihkan' => 'Diarahkan ke halaman lain, biasanya karena sesi habis lalu ke halaman login.',
        'Tab' => 'Kode pendek tab browser; aktivitas dengan kode tab sama berasal dari tab yang sama.',
    ];

    public function __construct(protected ReadOnlyDb $db, protected Vocabulary $vocab) {}

    public function name(): string
    {
        return 'audit_log';
    }

    public function description(): string
    {
        return 'Audit Log: who opened which page, saved/ACC/deleted, logged in/out, or got rejected (403/422) — with time, warehouse, status, browser/device and tab. '
            .'Use for "siapa login jam berapa", "ada akses ditolak?", "si X buka apa saja", "jelaskan catatan audit #ID", "kenapa status gagal". '
            .'Pass id to explain one entry. Default today. Only for users with Audit Log access. Read-only.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer', 'description' => 'ID satu catatan audit (LOG #ID) untuk dijelaskan detail'],
                'staff' => ['type' => 'string', 'description' => 'Nama / username staf'],
                'date_from' => ['type' => 'string', 'description' => 'YYYY-MM-DD, default hari ini'],
                'date_to' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                'type' => ['type' => 'string', 'enum' => array_keys(self::TYPES), 'description' => 'open=buka halaman, change=perubahan, request=request ditolak/gagal, auth=login/logout'],
                'outcome' => ['type' => 'string', 'enum' => array_keys(self::OUTCOMES), 'description' => 'success=berhasil, failed=gagal, redirect=dialihkan'],
                'warehouse' => ['type' => 'string', 'description' => 'Nama gudang'],
                'keyword' => ['type' => 'string', 'description' => 'Cari di nama menu, aktivitas, atau referensi'],
                'limit' => ['type' => 'integer', 'description' => 'Jumlah catatan terbaru, default 15, max 50'],
            ],
        ];
    }

    public function execute(array $args): array
    {
        if (!RoleAccess::can(Session::get('user'), 'Audit Log', 'view')) {
            return ['pesan' => 'User ini belum punya akses Audit Log. Minta admin memberi izin "Audit Log | view" di menu Peran & Perizinan.'];
        }

        if (!empty($args['id'])) {
            return $this->detail((int) $args['id']);
        }

        [$from, $to] = $this->period($args, 1);
        $limit = max(1, min((int) ($args['limit'] ?? 15), 50));
        $base = $this->whereDay($this->db->table(self::TABLE), 'created_at', $from, $to)
            ->whereIn('activity_type', array_keys(self::TYPES));
        $applied = [];

        if (($name = trim((string) ($args['staff'] ?? ''))) !== '') {
            $staff = $this->resolveStaff($name);
            if (isset($staff['pesan'])) {
                return $staff;
            }
            $base->where('created_by', $staff['id']);
            $applied['Staf'] = $staff['nama'];
        }
        if (isset(self::TYPES[$args['type'] ?? ''])) {
            $base->where('activity_type', $args['type']);
            $applied['Jenis'] = self::TYPES[$args['type']];
        }
        if (isset(self::OUTCOMES[$args['outcome'] ?? ''])) {
            $base->where('meta->outcome', $args['outcome']);
            $applied['Status'] = self::OUTCOMES[$args['outcome']];
        }
        if (($wh = trim((string) ($args['warehouse'] ?? ''))) !== '') {
            $match = $this->db->table('warehouses')->where('warehouse_name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $wh).'%')
                ->limit(5)->pluck('warehouse_name', 'id');
            if ($match->isEmpty()) {
                return ['pesan' => 'Gudang "'.$wh.'" tidak ditemukan.'];
            }
            $base->whereIn('meta->warehouse_id', $match->keys()->all());
            $applied['Gudang'] = $match->values()->implode(', ');
        }
        if (($kw = trim((string) ($args['keyword'] ?? ''))) !== '') {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $kw).'%';
            $base->where(fn (Builder $q) => $q->where('module_label', 'like', $like)
                ->orWhere('what_changed', 'like', $like)->orWhere('reference', 'like', $like));
            $applied['Kata kunci'] = $kw;
        }

        $q = fn () => clone $base;
        $total = $q()->count();

        return array_filter([
            'periode' => $this->periodLabel($from, $to),
            'filter' => $applied ?: null,
            'jumlah_catatan' => $total,
            'per_jenis' => $this->countBy($q(), 'activity_type', self::TYPES),
            'per_status' => $this->countBy($q(), 'meta->outcome', self::OUTCOMES),
            'staf_teraktif' => isset($applied['Staf']) ? null : $q()->selectRaw('created_by, COUNT(*) n')->groupBy('created_by')
                ->orderByDesc('n')->limit(5)->get()->map(fn ($r) => $this->nameOf('staff', $r->created_by).': '.$r->n.'x')->all(),
            'menu_terbanyak' => $q()->selectRaw('module_label, COUNT(*) n')->groupBy('module_label')
                ->orderByDesc('n')->limit(8)->get()->map(fn ($r) => $r->module_label.': '.$r->n.'x')->all(),
            'catatan_terbaru' => $total ? $q()->orderByDesc('created_at')->orderByDesc('id')->limit($limit)
                ->get(['id', 'created_at', 'created_by', 'activity_type', 'module_label', 'what_changed', 'reference', 'meta'])
                ->map(fn ($r) => $this->row($r))->all() : 'Tidak ada catatan audit sesuai filter.',
            'arti_istilah' => self::GLOSSARY,
        ], fn ($v) => $v !== null);
    }

    private function detail(int $id): array
    {
        $r = $this->db->table(self::TABLE)->where('id', $id)->whereIn('activity_type', array_keys(self::TYPES))
            ->first(['id', 'created_at', 'created_by', 'activity_type', 'module_label', 'what_changed', 'reference', 'duration_seconds', 'meta']);
        if (!$r) {
            return ['pesan' => 'Catatan audit LOG #'.$id.' tidak ditemukan.'];
        }
        $meta = $this->meta($r);

        return array_filter($this->row($r) + [
            'Role' => $meta['role_name'] ?? null,
            'Gudang sebelumnya' => isset($meta['previous_warehouse_id']) ? $this->nameOf('gudang', $meta['previous_warehouse_id']) : null,
            'Metode' => $meta['method'] ?? null,
            'Rute' => $meta['route'] ?? $meta['path'] ?? null,
            'Kode HTTP' => $meta['http_status'] ?? null,
            'Waktu respons (ms)' => $meta['response_ms'] ?? null,
            'Lama halaman dibuka (detik)' => $r->duration_seconds,
            'Lokasi perangkat dibagikan' => isset($meta['location']) ? 'Ya' : 'Tidak',
            'arti_istilah' => self::GLOSSARY,
        ], fn ($v) => $v !== null && $v !== '');
    }

    private function row(object $r): array
    {
        $meta = $this->meta($r);

        return array_filter([
            'Log' => 'LOG #'.$r->id,
            'Waktu' => $r->created_at,
            'Staf' => $meta['staff_name'] ?? $this->nameOf('staff', $r->created_by),
            'Jenis' => self::TYPES[$r->activity_type] ?? $r->activity_type,
            'Status' => self::OUTCOMES[$meta['outcome'] ?? ''] ?? null,
            'Menu' => $r->module_label,
            'Aktivitas' => $r->what_changed,
            'Referensi' => $r->reference,
            'Gudang' => isset($meta['warehouse_id']) ? $this->nameOf('gudang', $meta['warehouse_id']) : null,
            'Perangkat' => implode(' · ', array_filter([$meta['browser'] ?? null, $meta['os'] ?? null, $meta['device_type'] ?? null])) ?: null,
            'IP' => $meta['ip_address'] ?? null,
            'Tab' => isset($meta['tab_id']) ? strtoupper(substr((string) $meta['tab_id'], 0, 8)) : null,
        ], fn ($v) => $v !== null && $v !== '' && $v !== '-');
    }

    private function meta(object $r): array
    {
        $meta = is_string($r->meta ?? null) ? json_decode($r->meta, true) : ($r->meta ?? []);

        return is_array($meta) ? $meta : [];
    }

    /** @param array<string, string> $labels */
    private function countBy(Builder $q, string $column, array $labels): array
    {
        return $q->selectRaw($this->columnSql($column).' as k, COUNT(*) as n')->groupBy('k')->orderByDesc('n')->get()
            ->mapWithKeys(fn ($r) => [($labels[$r->k] ?? ($r->k ?: 'Tidak tercatat')) => (int) $r->n])->all();
    }

    private function columnSql(string $column): string
    {
        return str_starts_with($column, 'meta->')
            ? "JSON_UNQUOTE(JSON_EXTRACT(meta, '$.".substr($column, 6)."'))"
            : $column;
    }
}
