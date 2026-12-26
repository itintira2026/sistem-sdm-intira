<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('e_learning_assignments', 'best_post_test_score')) {
            Schema::table('e_learning_assignments', function (Blueprint $table): void {
                $table->decimal('best_post_test_score', 5, 2)->nullable()->after('pg_score');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('e_learning_assignments', 'best_post_test_score')) {
            Schema::table('e_learning_assignments', function (Blueprint $table): void {
                $table->dropColumn('best_post_test_score');
            });
        }
    }
};
