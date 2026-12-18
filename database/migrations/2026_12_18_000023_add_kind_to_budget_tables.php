<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Jenis anggaran: opex (langganan / rutin setahun) atau capex (investasi di awal)
    public function up(): void
    {
        foreach (['budget_items', 'budget_expenses'] as $t) {
            if (!Schema::hasColumn($t, 'kind')) {
                Schema::table($t, function (Blueprint $table) {
                    $table->string('kind', 5)->default('opex')->index();
                });
            }
        }

        if (!Schema::hasColumn('budget_limits', 'kind')) {
            Schema::table('budget_limits', function (Blueprint $table) {
                $table->string('kind', 5)->default('opex');
                $table->dropUnique(['year', 'division']);
                $table->unique(['year', 'division', 'kind']);
            });
        }

        // hasil impor Excel: sheet Fixed Asset (kelompok "Investasi IT - ...") adalah capex
        DB::table('budget_items')->where('group_name', 'like', 'Investasi IT%')->update(['kind' => 'capex']);
        DB::table('budget_expenses')->whereNotNull('budget_item_id')->orderBy('id')->each(function ($e) {
            $kind = DB::table('budget_items')->where('id', $e->budget_item_id)->value('kind');
            if ($kind) {
                DB::table('budget_expenses')->where('id', $e->id)->update(['kind' => $kind]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('budget_limits', function (Blueprint $table) {
            $table->dropUnique(['year', 'division', 'kind']);
            $table->dropColumn('kind');
            $table->unique(['year', 'division']);
        });
        foreach (['budget_expenses', 'budget_items'] as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->dropIndex(['kind']);
                $table->dropColumn('kind');
            });
        }
    }
};
