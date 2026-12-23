<?php

namespace App\Services\AiAssistant\Tools\Concerns;

/** Nama/username staf → id. Requires $this->db and FuzzySuggest. */
trait ResolvesStaff
{
    /** @return array{id: int, nama: string}|array{pesan: string, pilihan?: list<string>} */
    protected function resolveStaff(string $name): array
    {
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $name).'%';
        $rows = $this->db->table('staffs')
            ->where(fn ($q) => $q->where('staff_name', 'like', $like)->orWhere('staff_username', 'like', $like)->orWhere('staff_code', $name))
            ->limit(10)
            ->get(['staff_id', 'staff_name', 'status']);

        $exact = $rows->first(fn ($r) => strcasecmp(trim((string) $r->staff_name), $name) === 0);
        if ($exact) {
            return ['id' => (int) $exact->staff_id, 'nama' => (string) $exact->staff_name];
        }
        // Utamakan kata utuh: "ika" → "admin 2 (IKA)", bukan "Dika".
        $word = $rows->filter(fn ($r) => preg_match('/\b'.preg_quote($name, '/').'\b/i', (string) $r->staff_name))->values();
        if ($word->count() === 1) {
            return ['id' => (int) $word[0]->staff_id, 'nama' => (string) $word[0]->staff_name];
        }
        if ($rows->count() === 1) {
            return ['id' => (int) $rows[0]->staff_id, 'nama' => (string) $rows[0]->staff_name];
        }
        if ($rows->isEmpty()) {
            $all = $this->db->table('staffs')->pluck('staff_name', 'staff_id')->all();

            return $this->notFoundWithSuggestions('Staf', $name, array_column($this->fuzzyRank($name, $all), 'label'));
        }

        return [
            'pesan' => 'Ada beberapa staf cocok dengan "'.$name.'". Tanyakan ke user yang mana.',
            'pilihan' => $rows->pluck('staff_name')->map(fn ($n) => (string) $n)->all(),
        ];
    }
}
