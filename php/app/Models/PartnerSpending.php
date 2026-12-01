<?php

namespace App\Models;

use Illuminate\Database\Eloquent\SoftDeletes;

/** Расход из денег партнёра: вещь в офис, зарплата и т. п. */
class PartnerSpending extends Model
{
    use SoftDeletes;

    protected $table = 'partner_spendings';

    protected $casts = ['quantity' => 'decimal:2', 'amount' => 'decimal:2', 'date' => 'date', 'created_at' => 'datetime', 'updated_at' => 'datetime', 'deleted_at' => 'datetime'];
}
