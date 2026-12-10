<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Часть счёт-фактуры, оплаченная конкретным приходом (сумма в UZS). */
class AccInvoiceLink extends Model
{
    protected $table = 'acc_invoice_links';

    protected $casts = ['amount' => 'decimal:2', 'created_at' => 'datetime', 'updated_at' => 'datetime'];

    /** Привязки к удалённым (мягко) операциям не считаются: оплата удалена — счёт-фактура снова не оплачена. */
    protected static function booted(): void
    {
        static::addGlobalScope('liveTransaction', fn ($q) => $q->whereIn($q->getModel()->getTable().'.transaction_id', AccTransaction::query()->select('id')));
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(AccInvoice::class, 'invoice_id');
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(AccTransaction::class, 'transaction_id')->with('account');
    }
}
