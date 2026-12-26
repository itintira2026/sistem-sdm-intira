<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('e_learning_modules', function (Blueprint $table): void {
            if (! Schema::hasColumn('e_learning_modules', 'last_video_error_at')) {
                $table->timestamp('last_video_error_at')->nullable()->after('is_active');
            }
            if (! Schema::hasColumn('e_learning_modules', 'last_video_error_code')) {
                $table->string('last_video_error_code', 20)->nullable()->after('last_video_error_at');
            }
        });

        Schema::table('e_learning_assignments', function (Blueprint $table): void {
            if (! Schema::hasColumn('e_learning_assignments', 'last_video_error_at')) {
                $table->timestamp('last_video_error_at')->nullable()->after('certificate_code');
            }
            if (! Schema::hasColumn('e_learning_assignments', 'last_video_error_code')) {
                $table->string('last_video_error_code', 20)->nullable()->after('last_video_error_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('e_learning_modules', function (Blueprint $table): void {
            if (Schema::hasColumn('e_learning_modules', 'last_video_error_code')) {
                $table->dropColumn('last_video_error_code');
            }
            if (Schema::hasColumn('e_learning_modules', 'last_video_error_at')) {
                $table->dropColumn('last_video_error_at');
            }
        });

        Schema::table('e_learning_assignments', function (Blueprint $table): void {
            if (Schema::hasColumn('e_learning_assignments', 'last_video_error_code')) {
                $table->dropColumn('last_video_error_code');
            }
            if (Schema::hasColumn('e_learning_assignments', 'last_video_error_at')) {
                $table->dropColumn('last_video_error_at');
            }
        });
    }
};
