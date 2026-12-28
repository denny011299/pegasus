<?php

namespace App\Support;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

/**
 * Opsi Select2 filter "Dibuat Oleh" (Pengiriman / Pengembalian).
 * Diambil lazy saat dropdown dibuka, di-cache per gudang supaya pencarian tidak query ulang.
 */
class CreatorFilterOptions
{
    private const TTL_SECONDS = 300;

    /**
     * @param  Closure(): array<int, string>  $loader  staff_id => staff_name
     */
    public static function response(string $scope, int $warehouseId, ?string $term, Closure $loader): JsonResponse
    {
        $staff = $warehouseId > 0
            ? Cache::remember("filter-creators:{$scope}:{$warehouseId}", self::TTL_SECONDS, $loader)
            : [];

        $results = [['id' => 'pmo', 'text' => 'Sinkronisasi PMO']];
        foreach ($staff as $id => $name) {
            $results[] = ['id' => (string) $id, 'text' => trim((string) $name)];
        }

        $term = mb_strtolower(trim((string) $term));
        if ($term !== '') {
            $results = array_values(array_filter(
                $results,
                fn ($row) => str_contains(mb_strtolower($row['text']), $term)
            ));
        }

        return response()->json(['results' => $results]);
    }
}
