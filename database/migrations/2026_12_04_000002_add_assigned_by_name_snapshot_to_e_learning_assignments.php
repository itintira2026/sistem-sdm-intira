<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('e_learning_assignments', 'assigned_by_name_snapshot')) {
            Schema::table('e_learning_assignments', function (Blueprint $table): void {
                $table->string('assigned_by_name_snapshot')->nullable()->after('assigned_by_user_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('e_learning_assignments', 'assigned_by_name_snapshot')) {
            Schema::table('e_learning_assignments', function (Blueprint $table): void {
                $table->dropColumn('assigned_by_name_snapshot');
            });
        }
    }
};
