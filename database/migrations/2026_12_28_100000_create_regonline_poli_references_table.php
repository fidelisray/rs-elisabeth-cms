<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('regonline_poli_references', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 255);
            $table->boolean('is_active')->default(false);
            $table->string('source', 64)->default('dbo.ref_poli_online');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->index(['is_active', 'name', 'code'], 'rpr_active_name_code_idx');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE regonline_poli_references ADD CONSTRAINT rpr_code_not_blank CHECK (btrim(code) <> '')");
            DB::statement("ALTER TABLE regonline_poli_references ADD CONSTRAINT rpr_name_not_blank CHECK (btrim(name) <> '')");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('regonline_poli_references');
    }
};
