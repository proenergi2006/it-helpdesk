<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Anggaran setahun untuk satu divisi (Aplikasi atau Infrastructure)
class BudgetLimit extends Model
{
    protected $fillable = ['year', 'division', 'kind', 'amount', 'updated_by'];

    protected $casts = ['amount' => 'float'];
}
