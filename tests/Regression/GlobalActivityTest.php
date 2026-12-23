<?php

namespace Tests\Regression;

use App\Models\DashboardChangeLog;
use App\Models\Staff;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Support\ActingAsStaff;
use Tests\TestCase;

class GlobalActivityTest extends TestCase
{
    use ActingAsStaff;

    public function test_auth_records_the_correct_actor_without_credentials(): void
    {
        $staff = Staff::where('status', 1)->firstOrFail();
        $name = 'audit-'.Str::random(10);
        Staff::whereKey($staff->staff_id)->update([
            'staff_username' => $name,
            'staff_password' => Hash::make('test-secret-value'),
        ]);
        $this->post('/loginUser', ['staff_username' => $name, 'staff_password' => 'incorrect'])->assertOk();
        $failed = DashboardChangeLog::where('activity_type', 'auth')->latest('id')->firstOrFail();
        $this->assertSame('failed', $failed->meta['outcome']);
        $this->assertNull($failed->created_by);
        $this->post('/loginUser', ['staff_username' => $name, 'staff_password' => 'test-secret-value'])->assertOk();
        $login = DashboardChangeLog::where('activity_type', 'auth')->latest('id')->firstOrFail();
        $this->assertSame('success', $login->meta['outcome']);
        $this->assertSame($staff->staff_id, $login->created_by);
        $this->assertStringNotContainsString('test-secret-value', $login->toJson());
        $this->get('/logout')->assertRedirect('/login');
        $logout = DashboardChangeLog::where('activity_type', 'auth')->latest('id')->firstOrFail();
        $this->assertSame('logout', $logout->meta['action']);
        $this->assertSame($login->meta['session_id'], $logout->meta['session_id']);
        $this->assertSame($staff->staff_id, $logout->created_by);
    }

    public function test_denied_access_is_logged_and_successful_polling_is_skipped(): void
    {
        $this->actingAsSuperAdminStaff();
        Route::post('/deleteAuditDenied', fn () => abort(403))->middleware('web');
        $this->postJson('/deleteAuditDenied')->assertForbidden();
        $entry = DashboardChangeLog::where('module_key', 'deleteauditdenied')->latest('id')->firstOrFail();
        $this->assertSame('request', $entry->activity_type);
        $this->assertSame('failed', $entry->meta['outcome']);
        $this->assertSame(403, $entry->meta['http_status']);
        $this->withActiveWarehouse(1);
        $count = DashboardChangeLog::where('module_key', 'getopenopnamestatus')->count();
        $this->getJson('/getOpenOpnameStatus')->assertOk();
        $this->assertSame($count, DashboardChangeLog::where('module_key', 'getopenopnamestatus')->count());
    }

    public function test_location_is_recorded_only_after_sharing_and_for_the_same_tab(): void
    {
        $this->actingAsSuperAdminStaff();
        $tab = (string) Str::uuid();
        $headers = ['X-Pegasus-Tab' => $tab];
        $this->postJson('/shareActivityLocation', ['tab' => $tab, 'latitude' => -7.4, 'longitude' => 112.7, 'accuracy' => 50], $headers)->assertNoContent();
        $entry = DashboardChangeLog::where('module_key', 'shareactivitylocation')->latest('id')->firstOrFail();
        $this->assertEquals(-7.4, $entry->meta['location']['latitude']);
        Route::get('/auditLocationCheck', fn () => response()->json(['ok' => true]))->middleware('web');
        $this->getJson('/auditLocationCheck', ['X-Pegasus-Tab' => (string) Str::uuid()])->assertOk();
        $entry = DashboardChangeLog::where('module_key', 'auditlocationcheck')->latest('id')->firstOrFail();
        $this->assertArrayNotHasKey('location', $entry->meta);
        $this->travel(16)->minutes();
        $this->getJson('/auditLocationCheck', $headers)->assertOk();
        $entry = DashboardChangeLog::where('module_key', 'auditlocationcheck')->latest('id')->firstOrFail();
        $this->assertArrayNotHasKey('location', $entry->meta);
        $this->travelBack();
    }

    public function test_browser_tabs_and_rejected_ajax_are_tracked_independently(): void
    {
        $staff = $this->actingAsSuperAdminStaff();
        $this->withActiveWarehouse(1);
        $this->withHeaders(['Sec-Fetch-Dest' => 'document', 'User-Agent' => 'Windows Chrome/120']);
        $this->get('/stockOpname')->assertOk()->assertSee('__dashboardActivityId', false);
        $open = fn () => DashboardChangeLog::where('created_by', $staff->staff_id)
            ->where('activity_type', 'open')->latest('id')->firstOrFail();
        $first = $open();
        $tab = (string) Str::uuid();
        $this->postJson('/attachDashboardTab', [
            'id' => $first->id, 'page' => $first->meta['page_id'], 'tab' => $tab,
        ])->assertNoContent();
        $this->assertSame($tab, $first->refresh()->meta['tab_id']);
        $this->get('/stockOpname')->assertOk();
        $second = $open();
        $this->assertNotEquals($first->id, $second->id);
        $this->assertNull($first->refresh()->duration_seconds);
        Route::post('/updateAuditCheck/{id}', fn () => response()->json(['status' => -1]))->middleware('web');
        $this->postJson('/updateAuditCheck/42?token=private-query', ['password' => 'private-body'], [
            'X-Pegasus-Page' => $first->meta['page_id'], 'X-Pegasus-Tab' => $tab,
        ])->assertOk();
        $entry = DashboardChangeLog::where('module_key', 'updateauditcheck')->latest('id')->firstOrFail();
        $this->assertSame('request', $entry->activity_type);
        $this->assertSame('failed', $entry->meta['outcome']);
        $this->assertSame('42', $entry->meta['route_ids']['id']);
        $this->assertSame('Chrome', $entry->meta['browser']);
        $this->assertSame('127.0.0.1', $entry->meta['ip_address']);
        $this->assertSame(1, $entry->meta['warehouse_id']);
        $this->assertSame($tab, $entry->meta['tab_id']);
        $this->assertStringNotContainsString('private-', $entry->toJson());
        $this->post('/closeDashboardSession', ['token' => $first->meta['client_token']])->assertNoContent();
        $this->assertNotNull($first->refresh()->duration_seconds);
        $this->assertNull($second->refresh()->duration_seconds);
    }
}
