<?php

namespace Tests\Feature;

use App\Services\AiAssistant\ReadOnlyDb;
use App\Services\AiAssistant\Tools\AuditLogTool;
use App\Services\AiAssistant\Vocabulary;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;

/** audit_log: wajib izin Audit Log, filter status, detail tanpa koordinat/ID sesi. */
class AiAssistantAuditLogToolTest extends BaseTestCase
{
    private AuditLogTool $tool;

    private int $deniedId;

    protected function setUp(): void
    {
        try {
            parent::setUp();
            DB::connection()->getPdo();
        } catch (\Throwable $e) {
            $this->markTestSkipped('DB unavailable: '.$e->getMessage());
        }

        config(['database.connections.ai_readonly' => config('database.connections.'.config('database.default'))]);
        DB::purge('ai_readonly');
        DB::beginTransaction();
        DB::connection('ai_readonly')->setPdo(DB::connection()->getPdo());
        $db = new ReadOnlyDb();
        $this->tool = new AuditLogTool($db, new Vocabulary($db));

        $at = '2031-01-15 09:00:00';
        $row = fn (string $type, string $label, array $meta) => [
            'module_key' => 'zzaudit', 'activity_type' => $type, 'module_label' => $label,
            'what_changed' => $label, 'created_by' => 999001, 'meta' => json_encode($meta),
            'created_at' => $at, 'updated_at' => $at,
        ];
        DB::table('dashboard_change_logs')->insert($row('auth', 'Login', [
            'outcome' => 'success', 'staff_name' => 'ZZ Auditor', 'browser' => 'Chrome',
        ]));
        $this->deniedId = DB::table('dashboard_change_logs')->insertGetId($row('request', 'ZZ Menu Rahasia', [
            'outcome' => 'failed', 'http_status' => 403, 'staff_name' => 'ZZ Auditor', 'session_id' => 'ZZSESSIONSECRET',
            'tab_id' => 'abcdef1234567890', 'location' => ['latitude' => -7.4, 'longitude' => 112.7, 'recorded_at' => 1],
        ]));
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function actAs(array $access): void
    {
        Session::put('user', (object) ['staff_id' => 999001, 'role_id' => 99, 'role_access' => json_encode($access)]);
    }

    public function test_without_audit_log_permission_tool_refuses(): void
    {
        $this->actAs([['name' => 'Produksi', 'akses' => ['view']]]);

        $result = $this->tool->execute(['date_from' => '2031-01-15']);

        $this->assertArrayHasKey('pesan', $result);
        $this->assertArrayNotHasKey('catatan_terbaru', $result);
    }

    public function test_lists_failed_requests_and_explains_terms(): void
    {
        $this->actAs([['name' => 'Audit Log', 'akses' => ['view']]]);

        $result = $this->tool->execute(['date_from' => '2031-01-15', 'date_to' => '2031-01-15', 'outcome' => 'failed']);

        $this->assertSame(1, $result['jumlah_catatan']);
        $this->assertSame('ZZ Menu Rahasia', $result['catatan_terbaru'][0]['Menu']);
        $this->assertSame(['Gagal' => 1], $result['per_status']);
        $this->assertArrayHasKey('Gagal', $result['arti_istilah']);
    }

    public function test_detail_hides_coordinates_and_session_id(): void
    {
        $this->actAs([['name' => 'Audit Log', 'akses' => ['view']]]);

        $result = $this->tool->execute(['id' => $this->deniedId]);
        $json = json_encode($result);

        $this->assertSame(403, $result['Kode HTTP']);
        $this->assertSame('Ya', $result['Lokasi perangkat dibagikan']);
        $this->assertSame('ABCDEF12', $result['Tab']);
        $this->assertStringNotContainsString('ZZSESSIONSECRET', $json);
        $this->assertStringNotContainsString('112.7', $json);
    }
}
