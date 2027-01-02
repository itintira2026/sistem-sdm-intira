<?php

namespace Tests\Feature;

use App\Models\Division;
use App\Models\PeriodWorkingDay;
use App\Models\Task;
use App\Models\TaskAssignee;
use App\Models\TaskEntry;
use App\Models\User;
use App\Services\TaskEditService;
use App\Services\TaskEntrySubmissionService;
use App\Services\TaskProgressService;
use App\Services\TaskValidationService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TaskTextTrackingModeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->withoutVite();
        Carbon::setTestNow('2027-01-02 10:00:00');

        foreach ([
            '0001_01_01_000000_create_users_table.php',
            '2026_01_12_042648_create_permission_tables.php',
            '2026_09_21_100910_create_divisions_table.php',
            '2026_09_21_100939_add_division_id_to_users_table.php',
            '2026_09_22_102528_create_tasks_table.php',
            '2026_09_22_102802_create_task_assignees_table.php',
            '2026_09_22_102820_create_task_entries_table.php',
            '2026_09_22_103006_create_task_attachments_table.php',
            '2026_09_22_103426_create_task_status_logs_table.php',
            '2026_09_22_103912_add_final_percentage_to_task_assignees_table.php',
            '2026_09_22_103959_create_user_monthly_kpi_table.php',
            '2026_09_27_171356_add_task_assignee_id_to_task_status_logs.php',
            '2026_09_28_155446_add_unit_type_to_tasks_table.php',
            '2026_09_29_070902_add_removal_fields_to_task_assignees_table.php',
            '2026_10_08_123418_add_file_size_to_task_attachments_table.php',
            '2026_11_02_142306_create_kpi_result_snapshots_table.php',
            '2026_11_13_000001_add_kpi_compositions_and_task_input_policy.php',
            '2026_11_19_000001_add_numeric_scoring_to_tasks.php',
            '2026_11_21_000001_add_task_delegations.php',
            '2027_01_02_000001_add_text_tracking_mode_to_tasks_and_task_entries.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }

        if (! Schema::hasTable('period_working_days')) {
            Schema::create('period_working_days', function (Blueprint $t): void {
                $t->id();
                $t->date('tanggal')->unique();
                $t->foreignId('set_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('branches')) {
            Schema::create('branches', function (Blueprint $t): void {
                $t->id();
                $t->string('name');
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('branch_users')) {
            Schema::create('branch_users', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $t->boolean('is_manager')->default(false);
                $t->boolean('is_active')->default(true);
                $t->timestamps();
            });
        }

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['superadmin', 'kadiv', 'staff', 'fo'] as $role) {
            Role::findOrCreate($role, 'web');
        }
    }

    private function makeUser(string $username, string $role, ?Division $div = null): User
    {
        $u = User::create([
            'name' => ucwords(str_replace('_', ' ', $username)),
            'username' => $username,
            'email' => $username.'@example.test',
            'password' => bcrypt('password'),
            'is_active' => true,
            'division_id' => $div?->id,
        ]);
        $u->assignRole($role);

        return $u;
    }

    public function test_text_mode_submission_scoring_locking_and_cumulative_rejection(): void
    {
        $div = Division::create(['name' => 'Operasional', 'code' => 'ops']);
        $superadmin = $this->makeUser('super_text', 'superadmin', $div);
        $staff = $this->makeUser('staff_text', 'staff', $div);

        $task = Task::create([
            'title' => 'Laporan Harian Teks',
            'tracking_mode' => 'text',
            'repeat_mode' => 'once',
            'unit_type' => 'number',
            'input_by' => 'self',
            'attachment_policy' => 'optional',
            'has_weight' => true,
            'period_start' => '2027-01-01',
            'period_end' => '2027-01-31',
            'division_scope' => $div->id,
            'created_by' => $superadmin->id,
            'status' => 'active',
        ]);

        // Cumulative rejected by TaskEditService
        try {
            app(TaskEditService::class)->update($task, ['repeat_mode' => 'cumulative']);
            $this->fail('Expected ValidationException for text + cumulative');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('repeat_mode', $e->errors());
        }

        $assignee = TaskAssignee::create([
            'task_id' => $task->id,
            'user_id' => $staff->id,
            'weight_percent' => 10,
        ]);
        $entry = TaskEntry::create([
            'task_assignee_id' => $assignee->id,
            'entry_date' => null,
            'validation_status' => 'pending',
        ]);

        // Submitting blank value_text fails validation
        try {
            app(TaskEntrySubmissionService::class)->submit($staff, $entry, ['value_text' => '   '], null);
            $this->fail('Expected ValidationException for empty value_text');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('value_text', $e->errors());
        }

        // Submit valid text
        app(TaskEntrySubmissionService::class)->submit($staff, $entry, [
            'value_text' => 'Sudah koordinasi dengan 3 cabang terkait jadwal audit.',
        ], null);

        $entry->refresh();
        $this->assertTrue($entry->hasSubmittedValue());
        $this->assertSame('Sudah koordinasi dengan 3 cabang terkait jadwal audit.', $entry->value_text);

        // Core edit is now locked because value_text is filled
        $this->assertNotNull(app(TaskEditService::class)->lockReason($task));

        // Approve -> 100%, value_text preserved
        app(TaskValidationService::class)->decide($superadmin, $entry, 'approved', null);
        $entry->refresh();
        $this->assertSame('Sudah koordinasi dengan 3 cabang terkait jadwal audit.', $entry->value_text);
        $this->assertSame(100.0, app(TaskProgressService::class)->entryPercentage($entry, $assignee));

        // Reject -> 0%, value_text preserved
        $entry->update(['validation_status' => 'pending']);
        app(TaskValidationService::class)->decide($superadmin, $entry, 'rejected', 'Kurang detail');
        $entry->refresh();
        $this->assertSame('Sudah koordinasi dengan 3 cabang terkait jadwal audit.', $entry->value_text);
        $this->assertSame(0.0, app(TaskProgressService::class)->entryPercentage($entry, $assignee));
    }

    public function test_self_record_supports_text_mode(): void
    {
        $staff = $this->makeUser('staff_sr_text', 'staff');

        $this->actingAs($staff)->post(route('tasks.self-record.store'), [
            'title' => 'Catatan Tambahan',
            'tracking_mode' => 'text',
            'value_text' => 'Membantu rekap arsip cabang.',
        ])->assertRedirect();

        $task = Task::where('title', 'Catatan Tambahan')->firstOrFail();
        $this->assertSame('text', $task->tracking_mode);
        $entry = TaskEntry::firstOrFail();
        $this->assertSame('Membantu rekap arsip cabang.', $entry->value_text);
        $this->assertNull($entry->validation_status);
    }

    public function test_migration_down_converts_text_tasks_to_checklist_safely(): void
    {
        $div = Division::create(['name' => 'IT', 'code' => 'it']);
        $u = $this->makeUser('sa_mig', 'superadmin', $div);

        $task = Task::create([
            'title' => 'Tugas Teks Migrasi',
            'tracking_mode' => 'text',
            'repeat_mode' => 'once',
            'has_weight' => true,
            'period_start' => '2027-01-01',
            'period_end' => '2027-01-31',
            'division_scope' => $div->id,
            'created_by' => $u->id,
            'status' => 'active',
        ]);

        $migration = require database_path('migrations/2027_01_02_000001_add_text_tracking_mode_to_tasks_and_task_entries.php');
        $migration->down();

        $this->assertSame('checklist', DB::table('tasks')->where('id', $task->id)->value('tracking_mode'));
        $this->assertFalse(Schema::hasColumn('task_entries', 'value_text'));
    }
}
