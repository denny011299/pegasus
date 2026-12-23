<?php

namespace App\Http\Controllers;

use App\Models\DashboardChangeLog;
use App\Models\Warehouse;
use App\Models\Staff;
use App\Support\DataTableParams;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        $warehouses = Warehouse::orderBy('warehouse_name')->pluck('warehouse_name', 'id');
        $staff = Staff::orderBy('staff_name')->pluck('staff_name', 'staff_id');
        return view('Backoffice.System.AuditLog', compact('warehouses', 'staff'));
    }

    public function data(Request $request)
    {
        $dt = DataTableParams::from($request->all());
        $filters = $request->validate([
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
            'type' => 'nullable|in:open,change,request,auth',
            'outcome' => 'nullable|in:success,failed,redirect',
            'warehouse' => 'nullable|integer|min:1',
            'staff' => 'nullable|integer|min:1',
            'search.value' => 'nullable|string|max:100',
        ]);
        $query = DashboardChangeLog::query()
            ->whereIn('activity_type', ['open', 'change', 'request', 'auth']);
        if (!empty($filters['from'])) {
            $query->where('created_at', '>=', $filters['from'].' 00:00:00');
        }
        if (!empty($filters['to'])) {
            $query->where('created_at', '<=', $filters['to'].' 23:59:59');
        }
        $total = (clone $query)->count();
        foreach (['staff' => 'created_by', 'type' => 'activity_type', 'outcome' => 'meta->outcome', 'warehouse' => 'meta->warehouse_id'] as $filter => $column) {
            if (!empty($filters[$filter])) {
                $query->where($column, $filters[$filter]);
            }
        }
        if ($dt['search'] !== '') {
            $needle = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $dt['search']).'%';
            $query->where(function ($q) use ($needle) {
                $q->orWhereIn('created_by', Staff::query()->select('staff_id')->where('staff_name', 'like', $needle));
                foreach (['module_label', 'what_changed', 'reference', 'meta->staff_name', 'meta->ip_address', 'meta->tab_id'] as $field) {
                    $q->orWhere($field, 'like', $needle);
                }
            });
        }
        $filtered = $dt['search'] !== '' || array_filter(\Illuminate\Support\Arr::only($filters, ['staff', 'type', 'outcome', 'warehouse']))
            ? (clone $query)->count() : $total;
        $direction = $request->input('order.0.dir') === 'asc' ? 'asc' : 'desc';
        $entries = $query->orderBy('created_at', $direction)->orderBy('id', $direction)
            ->offset($dt['start'])->limit($dt['length'])->get();
        $pageIds = $entries->map(fn ($entry) => $entry->meta['page_id'] ?? null)
            ->filter()->unique()->values();
        $pages = DashboardChangeLog::where('activity_type', 'open')
            ->whereIn('meta->client_token', $pageIds)->get(['created_by', 'module_label', 'meta'])
            ->keyBy(fn ($page) => $page->meta['client_token']);
        $staffIds = $entries->pluck('created_by')->filter()->unique();
        $staffNames = \App\Models\Staff::whereIn('staff_id', $staffIds)->pluck('staff_name', 'staff_id');
        $warehouses = Warehouse::orderBy('warehouse_name')->pluck('warehouse_name', 'id');

        return response()->json([
            'draw' => $dt['draw'],
            'recordsTotal' => $total,
            'recordsFiltered' => $filtered,
            'data' => $entries->map(fn ($entry) => $this->row($entry, $pages, $staffNames, $warehouses))->values(),
        ]);
    }

    private function row(DashboardChangeLog $entry, $pages, $staffNames, $warehouses): array
    {
        $types = ['open' => 'Buka halaman', 'change' => 'Perubahan', 'request' => 'Request', 'auth' => 'Login / Logout'];
        $outcomes = ['success' => 'Berhasil', 'failed' => 'Gagal', 'redirect' => 'Dialihkan'];
        $meta = $entry->meta ?? [];
        $userName = $meta['staff_name'] ?? $staffNames[$entry->created_by] ?? '—';
        $warehouseName = $warehouses[$meta['warehouse_id'] ?? 0] ?? '—';
        $status = $meta['outcome'] ?? '';
        $page = $pages[$meta['page_id'] ?? ''] ?? null;
        $sameSession = $page && $page->created_by === $entry->created_by
            && ($page->meta['session_id'] ?? null) === ($meta['session_id'] ?? null);
        $pageName = $entry->activity_type === 'open' ? $entry->module_label : ($sameSession ? $page->module_label : null);
        $tabId = $meta['tab_id'] ?? ($sameSession ? ($page->meta['tab_id'] ?? null) : null);
        $tabLabel = $tabId ? 'Tab '.strtoupper(substr($tabId, 0, 8)) : 'Belum diketahui';
        $ip = $meta['ip_address'] ?? null;
        $network = $ip === '127.0.0.1' || $ip === '::1' ? 'Komputer lokal (localhost)'
            : ($ip && !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) ? 'Jaringan lokal / khusus' : 'Lokasi dari IP belum tersedia');
        $location = $meta['location'] ?? [];
        $hasLocation = isset($location['latitude'], $location['longitude'], $location['recorded_at']);
        $detail = [
            'Halaman asal' => $pageName ?? 'Belum diketahui',
            'Tab browser' => $tabLabel,
            'Lokasi jaringan' => $network,
            'Lokasi perangkat' => $hasLocation ? $location['latitude'].', '.$location['longitude'] : 'Belum dibagikan',
            'Akurasi lokasi (meter)' => $location['accuracy'] ?? null,
            'Lokasi diambil' => $hasLocation ? \Illuminate\Support\Carbon::createFromTimestamp($location['recorded_at'], config('app.timezone'))->format('d/m/Y H:i:s') : null,
            'Waktu' => $entry->created_at?->format('d/m/Y H:i:s'),
            'Staf' => $userName,
            'ID staf' => $entry->created_by,
            'Role' => $meta['role_name'] ?? $meta['role_id'] ?? null,
            'Gudang' => $warehouseName,
            'Aktivitas' => $entry->what_changed,
            'Referensi' => $entry->reference,
            'Jenis' => $types[$entry->activity_type] ?? $entry->activity_type,
            'Status' => $outcomes[$status] ?? '—',
            'IP Address' => $meta['ip_address'] ?? null,
            'Browser' => $meta['browser'] ?? null,
            'Sistem operasi' => $meta['os'] ?? null,
            'Perangkat' => $meta['device_type'] ?? null,
        ];
        $technical = [
            'User-Agent' => $meta['user_agent'] ?? null,
            'ID sesi audit' => $meta['session_id'] ?? null,
            'ID tab' => $tabId,
            'ID halaman' => $meta['page_id'] ?? null,
            'ID request' => $meta['request_id'] ?? null,
            'Metode HTTP' => $meta['method'] ?? null,
            'Rute' => $meta['route'] ?? $meta['path'] ?? null,
            'HTTP status' => $meta['http_status'] ?? null,
            'Respons (ms)' => $meta['response_ms'] ?? null,
            'Durasi halaman (detik)' => $entry->duration_seconds,
        ];

        return [
            'id' => $entry->id,
            'time' => $entry->created_at?->format('d/m/Y H:i:s'),
            'staff' => $userName,
            'type' => $types[$entry->activity_type] ?? $entry->activity_type,
            'module' => $entry->module_label,
            'activity' => $entry->what_changed,
            'warehouse' => $warehouseName,
            'ip' => $ip ?? '—',
            'status' => $outcomes[$status] ?? '—',
            'outcome' => $status,
            'detail' => $detail,
            'technical' => $technical,
        ];
    }
}
