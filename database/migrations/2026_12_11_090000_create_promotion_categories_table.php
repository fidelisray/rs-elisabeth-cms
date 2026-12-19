<?php

use App\Support\AuditUserColumns;
use App\Support\BilingualJsonConstraints;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promotion_categories', function (Blueprint $table): void {
            $table->id();
            $table->jsonb('name');
            $table->string('slug', 120)->unique();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            AuditUserColumns::add($table);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'sort_order'], 'promotion_categories_active_order_idx');
        });

        BilingualJsonConstraints::add('promotion_categories', ['name']);
    }

    public function down(): void
    {
        Schema::dropIfExists('promotion_categories');
    }
};
