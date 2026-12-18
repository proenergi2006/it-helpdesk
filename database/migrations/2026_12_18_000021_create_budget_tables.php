<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('budget_items')) {
            Schema::create('budget_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedSmallInteger('year')->index();
                $table->string('division', 20)->index(); // aplikasi | infrastructure
                $table->string('group_name')->nullable();
                $table->string('name');
                $table->text('description')->nullable();
                $table->json('plan')->nullable(); // 12 nilai anggaran per bulan, Jan..Des
                $table->decimal('total', 15, 2)->default(0);
                $table->unsignedInteger('sort')->default(0);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('budget_expenses')) {
            Schema::create('budget_expenses', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('budget_item_id')->index();
                $table->date('spent_at');
                $table->decimal('amount', 15, 2);
                $table->string('ref_no', 100)->nullable();
                $table->string('description')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_expenses');
        Schema::dropIfExists('budget_items');
    }
};
