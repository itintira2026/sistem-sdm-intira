<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_delegations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('korwil_id')->constrained('users');
            $table->foreignId('granted_by')->constrained('users');
            $table->foreignId('division_id')->constrained('divisions');
            $table->date('period_month');
            $table->unsignedInteger('revision')->default(1);
            $table->string('recipient_role', 20)->default('fo');
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->unique(['korwil_id', 'division_id', 'period_month'], 'task_delegation_scope');
        });
        Schema::table('tasks', fn (Blueprint $table) => $table->foreignId('task_delegation_id')->nullable()->constrained('task_delegations'));
    }

    public function down(): void
    {
        Schema::table('tasks', fn (Blueprint $table) => $table->dropConstrainedForeignId('task_delegation_id'));
        Schema::dropIfExists('task_delegations');
    }
};
