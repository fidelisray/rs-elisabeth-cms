<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('audit_logs')) {
            return;
        }

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('actor_type', 30)->default('system');
            $table->string('actor_email')->nullable();
            $table->string('action', 100);
            $table->string('subject_type')->nullable();
            $table->string('subject_id')->nullable();
            $table->string('subject_email')->nullable();
            $table->jsonb('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('actor_user_id')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
            $table->index('actor_user_id', 'audit_logs_actor_user_id_idx');
            $table->index('created_at', 'audit_logs_created_at_idx');
            $table->index(['actor_type', 'created_at'], 'audit_logs_actor_type_created_idx');
            $table->index(['action', 'created_at']);
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
