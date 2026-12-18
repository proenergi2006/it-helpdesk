<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Anggaran setahun per divisi (pagu) yang diisi manual
        if (!Schema::hasTable('budget_limits')) {
            Schema::create('budget_limits', function (Blueprint $table) {
                $table->id();
                $table->unsignedSmallInteger('year');
                $table->string('division', 20);
                $table->decimal('amount', 15, 2)->default(0);
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->unique(['year', 'division']);
            });
        }

        // Realisasi bisa dicatat langsung ke divisi, tanpa memilih pos
        Schema::table('budget_expenses', function (Blueprint $table) {
            if (!Schema::hasColumn('budget_expenses', 'division')) {
                $table->string('division', 20)->nullable()->index();
                $table->unsignedSmallInteger('year')->nullable()->index();
            }
            $table->unsignedBigInteger('budget_item_id')->nullable()->change();
        });

        // data lama: divisi dan tahun diambil dari pos
        DB::table('budget_expenses')->whereNull('division')->orderBy('id')->each(function ($e) {
            $item = DB::table('budget_items')->find($e->budget_item_id);
            if ($item) {
                DB::table('budget_expenses')->where('id', $e->id)->update(['division' => $item->division, 'year' => $item->year]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_limits');
        Schema::table('budget_expenses', function (Blueprint $table) {
            $table->dropColumn(['division', 'year']);
        });
    }
};
