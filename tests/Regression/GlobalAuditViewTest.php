<?php
namespace Tests\Regression;

use App\Models\DashboardChangeLog;
use Tests\Support\ActingAsStaff;
use Tests\TestCase;

class GlobalAuditViewTest extends TestCase
{
    use ActingAsStaff;

    public function test_view_access_is_required_and_details_are_escaped(): void
    {
        $this->actingAsStaffWithNoAccess();
        $this->get('/auditLog')->assertForbidden();
        $this->actingAsStaffWithOnlyPermission('Peran & Perizinan', ['view']);
        $this->get('/auditLog')->assertForbidden();
        $staff = $this->actingAsStaffWithOnlyPermission('Audit Log', ['view']);
        $page = '67cd217d-d333-46ef-a24b-fc63a26e7562';
        DashboardChangeLog::create([
            'module_key' => 'role', 'module_label' => 'Peran & Perizinan',
            'activity_type' => 'open', 'what_changed' => 'Membuka menu', 'created_by' => $staff->staff_id,
            'meta' => ['client_token' => $page, 'session_id' => 'audit-test-session', 'tab_id' => $page],
        ]);
        DashboardChangeLog::create([
            'module_key' => 'audit-test',
            'module_label' => 'Audit Fixture',
            'activity_type' => 'request',
            'what_changed' => 'Test audit',
            'created_by' => $staff->staff_id,
            'meta' => ['ip_address' => '192.0.2.36', 'outcome' => 'failed', 'page_id' => $page, 'session_id' => 'audit-test-session', 'location' => ['latitude' => -7.4, 'longitude' => 112.7, 'accuracy' => 50, 'recorded_at' => now()->timestamp], 'staff_name' => '<script>alert(1)</script>'],
        ]);
        $this->get('/auditLog')->assertOk()->assertSee('audit-table', false)->assertSee('>Audit Log</span>', false);
        $response = $this->getJson('/getAuditLogs?type=request&outcome=failed&staff='.$staff->staff_id.'&search[value]=192.0.2.36&draw=7&start=0&length=1');
        $response->assertOk()->assertJsonPath('draw', 7)->assertJsonPath('recordsFiltered', 1)
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.module', 'Audit Fixture')
            ->assertJsonPath('data.0.detail.Tab browser', 'Tab 67CD217D')
            ->assertJsonPath('data.0.detail.Halaman asal', 'Peran & Perizinan')
            ->assertJsonPath('data.0.detail.Lokasi perangkat', '-7.4, 112.7');
        $this->getJson('/getAuditLogs?type=auth&search[value]=192.0.2.36')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/getAuditLogs?type=request&outcome=failed&search[value]=192.0.2.36&start=1&length=1')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAsStaffWithNoAccess();
        $this->getJson('/getAuditLogs')->assertForbidden();
    }
}
