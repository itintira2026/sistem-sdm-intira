<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE e_learning_assignments MODIFY status ENUM('assigned','pre_test_pending','in_progress','post_test_pending','waiting_essay_review','remedial','passed','failed','excused') NOT NULL DEFAULT 'assigned'");
        } else {
            Schema::table('e_learning_assignments', function (Blueprint $table): void {
                $table->enum('status', [
                    'assigned',
                    'pre_test_pending',
                    'in_progress',
                    'post_test_pending',
                    'waiting_essay_review',
                    'remedial',
                    'passed',
                    'failed',
                    'excused',
                ])->default('assigned')->change();
            });
        }

        Schema::table('e_learning_assignments', function (Blueprint $table): void {
            if (! Schema::hasColumn('e_learning_assignments', 'excused_reason')) {
                $table->text('excused_reason')->nullable()->after('status');
            }
            if (! Schema::hasColumn('e_learning_assignments', 'excused_by_user_id')) {
                $table->foreignId('excused_by_user_id')->nullable()->after('excused_reason')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('e_learning_assignments', 'excused_by_name_snapshot')) {
                $table->string('excused_by_name_snapshot')->nullable()->after('excused_by_user_id');
            }
            if (! Schema::hasColumn('e_learning_assignments', 'excused_at')) {
                $table->timestamp('excused_at')->nullable()->after('excused_by_name_snapshot');
            }
            if (! Schema::hasColumn('e_learning_assignments', 'replaced_by_assignment_id')) {
                $table->foreignId('replaced_by_assignment_id')->nullable()->after('excused_at')->constrained('e_learning_assignments')->nullOnDelete();
            }
            if (! Schema::hasColumn('e_learning_assignments', 'is_replacement')) {
                $table->boolean('is_replacement')->default(false)->after('replaced_by_assignment_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('e_learning_assignments', function (Blueprint $table): void {
            if (Schema::hasColumn('e_learning_assignments', 'is_replacement')) {
                $table->dropColumn('is_replacement');
            }
            if (Schema::hasColumn('e_learning_assignments', 'replaced_by_assignment_id')) {
                $table->dropConstrainedForeignId('replaced_by_assignment_id');
            }
            if (Schema::hasColumn('e_learning_assignments', 'excused_at')) {
                $table->dropColumn('excused_at');
            }
            if (Schema::hasColumn('e_learning_assignments', 'excused_by_name_snapshot')) {
                $table->dropColumn('excused_by_name_snapshot');
            }
            if (Schema::hasColumn('e_learning_assignments', 'excused_by_user_id')) {
                $table->dropConstrainedForeignId('excused_by_user_id');
            }
            if (Schema::hasColumn('e_learning_assignments', 'excused_reason')) {
                $table->dropColumn('excused_reason');
            }
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE e_learning_assignments MODIFY status ENUM('assigned','pre_test_pending','in_progress','post_test_pending','waiting_essay_review','remedial','passed','failed') NOT NULL DEFAULT 'assigned'");
        }
    }
};
