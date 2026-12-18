<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Satu pos anggaran IT (Aplikasi atau Infrastructure) untuk satu tahun
class BudgetItem extends Model
{
    public const DIVISIONS = ['aplikasi' => 'Aplikasi', 'infrastructure' => 'Infrastructure'];

    // OPEX = biaya langganan / rutin setahun, CAPEX = investasi (beli di awal)
    public const KINDS = ['opex' => 'OPEX', 'capex' => 'CAPEX'];

    public const KIND_HINTS = ['opex' => 'Langganan / rutin', 'capex' => 'Investasi'];

    public const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    protected $fillable = ['year', 'division', 'kind', 'group_name', 'name', 'description', 'plan', 'total', 'sort', 'created_by'];

    protected $casts = ['plan' => 'array', 'total' => 'float'];

    public function expenses()
    {
        return $this->hasMany(BudgetExpense::class)->orderByDesc('spent_at')->orderByDesc('id');
    }

    // Realisasi: pakai hasil withSum bila sudah dimuat, kalau belum hitung dari tabel
    public function getSpentAttribute(): float
    {
        return (float) ($this->attributes['expenses_sum_amount'] ?? $this->expenses()->sum('amount'));
    }

    public function getBalanceAttribute(): float
    {
        return $this->total - $this->spent;
    }

    public function getUsedPercentAttribute(): float
    {
        return $this->total > 0 ? round($this->spent / $this->total * 100, 1) : ($this->spent > 0 ? 100 : 0);
    }

    // Anggaran per bulan, selalu 12 angka
    public function planMonths(): array
    {
        $plan = array_values($this->plan ?? []);

        return array_map(fn ($i) => (float) ($plan[$i] ?? 0), range(0, 11));
    }
}
