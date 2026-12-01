<?php

use App\Support\AuditUserColumns;
use App\Support\BilingualJsonConstraints;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('doctors', function (Blueprint $table): void {
            $table->id();
            $table->string('paramedic_code')->unique();
            $table->string('name');
            $table->string('specialty_code')->nullable()->index();
            $table->string('specialty_name')->nullable();
            $table->string('service_unit_name')->nullable();
            $table->jsonb('bio')->nullable();
            $table->jsonb('location')->nullable();
            $table->jsonb('experience')->nullable();
            $table->jsonb('education')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();
            AuditUserColumns::add($table);

            $table->index(['is_active', 'specialty_code'], 'doctors_active_specialty_idx');
        });

        BilingualJsonConstraints::add('doctors', [], ['bio', 'location', 'experience', 'education']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('doctors');
    }
};
