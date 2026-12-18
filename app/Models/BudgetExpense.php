<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Realisasi (pengeluaran) yang mengurangi saldo sebuah pos anggaran
class BudgetExpense extends Model
{
    protected $fillable = ['budget_item_id', 'division', 'kind', 'year', 'spent_at', 'amount', 'ref_no', 'description', 'created_by'];

    protected $casts = ['spent_at' => 'date', 'amount' => 'float'];

    public function item()
    {
        return $this->belongsTo(BudgetItem::class, 'budget_item_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
