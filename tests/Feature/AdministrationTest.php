<?php

namespace Tests\Feature;

use App\Livewire\Admin\ActivityLogs;
use App\Livewire\Admin\DatabaseBackups as BackupPage;
use App\Livewire\Admin\SystemSettings;
use App\Models\ActivityLog;
use App\Models\DatabaseBackup;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Audit;
use App\Services\DatabaseBackups;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class AdministrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('backups');
    }

    private function administrator(): User
    {
        $user = User::factory()->create(['role' => 'admin']);
        $this->actingAs($user);

        return $user;
    }

    private function artifact(int $daysAgo = 0): DatabaseBackup
    {
        $backup = DatabaseBackup::create(['status' => 'completed', 'completed_at' => now()->subDays($daysAgo)]);
        $path = 'backup-'.$backup->id.'-'.Str::uuid().'.sql.gz';
        $contents = gzencode('-- synthetic test database');
        Storage::disk('backups')->put($path, $contents);
        $backup->update(['path' => $path, 'size' => strlen($contents), 'sha256' => hash('sha256', $contents)]);

        return $backup;
    }

    public function test_administration_pages_require_an_administrator(): void
    {
        foreach (['admin.settings', 'admin.activity-logs', 'admin.backup'] as $route) {
            $this->get(route($route))->assertRedirect(route('login'));
        }
        foreach (['manager', 'cashier', 'warehouse_staff'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            foreach (['admin.settings', 'admin.activity-logs', 'admin.backup'] as $route) {
                $this->get(route($route))->assertForbidden();
            }
        }
    }

    public function test_administrator_pages_render(): void
    {
        $this->administrator();
        $this->get(route('admin.settings'))->assertOk()->assertSee('Data retention');
        $this->get(route('admin.activity-logs'))->assertOk()->assertSee('Export filtered CSV');
        $this->get(route('admin.backup'))->assertOk()->assertSee('Create backup');
    }

    public function test_direct_livewire_actions_require_an_administrator(): void
    {
        Livewire::actingAs(User::factory()->create(['role' => 'manager']))
            ->test(SystemSettings::class)->assertForbidden();
        Livewire::test(BackupPage::class)->assertForbidden();
        Livewire::test(ActivityLogs::class)->assertForbidden();
    }

    public function test_settings_defaults_and_typed_values(): void
    {
        $settings = app(Settings::class);
        $this->assertSame(2, $settings->get('activity_retention_months'));
        $this->assertSame(14, $settings->get('backup_keep_count'));
        $this->assertSame(0.0, (float) $settings->get('pos_tax_percent'));
        $this->assertFalse((new SystemSetting(['type' => 'boolean', 'value' => 'false']))->typed_value);
        $this->assertFalse((new SystemSetting(['type' => 'boolean', 'value' => '0']))->typed_value);
    }

    public function test_settings_save_and_refresh_cached_values(): void
    {
        $this->administrator();
        app(Settings::class)->all();
        Livewire::test(SystemSettings::class)->set('values.business_name', 'Farmview Test Shop')->call('save', 'business')->assertHasNoErrors();
        $this->assertSame('Farmview Test Shop', app(Settings::class)->get('business_name'));
        $this->assertDatabaseHas('activity_logs', ['action' => 'settings.updated']);
        $this->get(route('admin.settings'))->assertSee('Farmview Test Shop');
    }

    public function test_invalid_settings_do_not_persist(): void
    {
        $this->administrator();
        Livewire::test(SystemSettings::class)->set('values.pos_tax_percent', 101)->call('save', 'sales')
            ->assertHasErrors(['values.pos_tax_percent']);
        $this->assertSame(0.0, (float) app(Settings::class)->get('pos_tax_percent'));
    }

    public function test_unknown_settings_are_rejected(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(Settings::class)->saveSection('business', ['database_password' => 'not-a-setting']);
    }

    public function test_retention_reduction_requires_confirmation(): void
    {
        $this->administrator();
        $component = Livewire::test(SystemSettings::class)->set('values.activity_retention_months', 1)
            ->set('values.backup_keep_count', 2)->call('save', 'retention')->assertSet('showRetentionConfirmation', true);
        $this->assertSame(2, app(Settings::class)->get('activity_retention_months'));
        $component->call('confirmRetention')->assertSet('showRetentionConfirmation', false);
        $this->assertSame(1, app(Settings::class)->get('activity_retention_months'));
        $this->assertSame(2, app(Settings::class)->get('backup_keep_count'));
    }

    public function test_model_changes_are_audited_without_secrets(): void
    {
        $admin = $this->administrator();
        $admin->update(['name' => 'Renamed Admin', 'password' => bcrypt('sensitive-test-password')]);
        $entry = ActivityLog::where('action', 'user.updated')->latest('id')->firstOrFail();
        $this->assertSame('Renamed Admin', $entry->new_values['name']);
        $this->assertArrayNotHasKey('password', $entry->new_values);
        $this->assertStringNotContainsString('sensitive-test-password', $entry->toJson());
        $admin->update(['password' => bcrypt('another-password')]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'user.security_updated']);
    }

    public function test_rollback_removes_both_the_write_and_the_audit_record(): void
    {
        $before = ActivityLog::count();
        try {
            DB::transaction(function () {
                User::factory()->create(['email' => 'rolled-back@example.test']);
                throw new \RuntimeException('Rollback test');
            });
        } catch (\RuntimeException $exception) {
            $this->assertSame('Rollback test', $exception->getMessage());
        }
        $this->assertDatabaseMissing('users', ['email' => 'rolled-back@example.test']);
        $this->assertSame($before, ActivityLog::count());
    }

    public function test_audit_failure_rolls_back_the_model_write(): void
    {
        $this->mock(Audit::class)->shouldReceive('modelChanged')->andThrow(new \RuntimeException('Audit unavailable'));
        try {
            User::factory()->create(['email' => 'audit-failed@example.test']);
            $this->fail('The write should have failed.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Audit unavailable', $exception->getMessage());
        }
        $this->assertDatabaseMissing('users', ['email' => 'audit-failed@example.test']);
    }

    public function test_retention_uses_calendar_months_and_preserves_the_boundary(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-03-31 10:00:00'));
        $old = ActivityLog::forceCreate(['action' => 'test.old', 'description' => 'Old', 'created_at' => '2026-01-31 09:59:59']);
        $boundary = ActivityLog::forceCreate(['action' => 'test.boundary', 'description' => 'Boundary', 'created_at' => '2026-01-31 10:00:00']);
        $this->assertSame(1, app(Audit::class)->prune());
        $this->assertModelMissing($old);
        $this->assertModelExists($boundary);
        $this->assertDatabaseHas('activity_logs', ['action' => 'logs.pruned']);
    }

    public function test_log_filters_and_export_formula_sanitization(): void
    {
        $this->administrator();
        app(Audit::class)->record('test.export', null, '=1+1');
        Livewire::test(ActivityLogs::class)->set('action', 'test.export')->assertSee('=1+1')
            ->call('export')->assertFileDownloaded();
        foreach (['=1+1', '+SUM(A1)', "\t@formula", '-1'] as $value) {
            $this->assertSame("'".$value, ActivityLogs::csvCell($value));
        }
        $this->assertSame('Ordinary text', ActivityLogs::csvCell('Ordinary text'));
    }

    public function test_backup_retention_preserves_the_newest_successful_artifacts(): void
    {
        $this->administrator();
        app(Settings::class)->saveSection('retention', ['activity_retention_months' => 2, 'backup_keep_count' => 2]);
        $old = $this->artifact(3);
        $middle = $this->artifact(2);
        $new = $this->artifact(1);
        $this->assertSame(1, app(DatabaseBackups::class)->prune());
        $this->assertSame('deleted', $old->fresh()->status);
        Storage::disk('backups')->assertMissing($old->path);
        Storage::disk('backups')->assertExists($middle->path);
        Storage::disk('backups')->assertExists($new->path);
    }

    public function test_backup_download_authorization_and_checksum(): void
    {
        $backup = $this->artifact();
        $this->actingAs(User::factory()->create(['role' => 'cashier']))
            ->get(route('admin.backup.download', $backup))->assertForbidden();
        $this->administrator();
        $this->get(route('admin.backup.download', $backup))->assertDownload($backup->path);
        $this->assertDatabaseHas('activity_logs', ['action' => 'backup.downloaded']);
        Storage::disk('backups')->put($backup->path, 'corrupted');
        $this->get(route('admin.backup.download', $backup))->assertStatus(409);
    }

    public function test_missing_recent_files_do_not_displace_a_retained_good_backup(): void
    {
        $this->administrator();
        app(Settings::class)->saveSection('retention', ['activity_retention_months' => 2, 'backup_keep_count' => 1]);
        $good = $this->artifact(2);
        $missing = $this->artifact(1);
        Storage::disk('backups')->delete($missing->path);
        $this->assertSame(0, app(DatabaseBackups::class)->prune());
        $this->assertSame('missing', $missing->fresh()->status);
        Storage::disk('backups')->assertExists($good->path);
    }

    public function test_artifact_path_traversal_and_missing_files_are_rejected(): void
    {
        $backup = $this->artifact();
        $backup->path = '../../.env';
        $this->expectException(\RuntimeException::class);
        app(DatabaseBackups::class)->verify($backup);
    }

    public function test_failed_backup_does_not_prune_existing_artifacts(): void
    {
        $old = $this->artifact(3);
        $service = \Mockery::mock(DatabaseBackups::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $service->shouldReceive('readiness')->andReturn([]);
        $service->shouldReceive('assertTransactionalTables')->andReturnNull();
        // PHP rejects MySQL flags and exits unsuccessfully; no real database is accessed.
        $service->shouldReceive('binary')->with('dump')->andReturn(PHP_BINARY);
        $pending = DatabaseBackup::create(['status' => 'pending']);
        try {
            $service->processNext();
            $this->fail('The export must fail.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('export failed', $exception->getMessage());
        }
        $this->assertSame('failed', $pending->fresh()->status);
        $this->assertSame('completed', $old->fresh()->status);
        Storage::disk('backups')->assertExists($old->path);
        $this->assertSame([], glob($service->root().'*.credentials'));
        $this->assertSame([], glob($service->root().'*.partial'));
    }

    public function test_parallel_backup_lock_is_enforced(): void
    {
        $service = app(DatabaseBackups::class);
        $this->expectException(\RuntimeException::class);
        $service->locked(fn () => $service->locked(fn () => null));
    }

    public function test_restore_requires_exact_database_confirmation(): void
    {
        $this->artisan('backup:restore', ['backup' => 1])->assertFailed();
        $this->artisan('backup:restore', ['backup' => 1, '--force' => true, '--confirm-database' => 'wrong-database'])->assertFailed();
    }
}
