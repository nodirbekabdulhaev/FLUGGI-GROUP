<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Бухгалтерия: электронная счёт-фактура из выгрузки; принятая привязывается к приходу от клиента. */
class AccInvoice extends Model
{
    public const ACCEPTED = 'ACCEPTED';

    public const PENDING = 'PENDING';

    public const CANCELLED = 'CANCELLED';

    protected $table = 'acc_invoices';

    protected $casts = [
        'invoice_date' => 'date',
        'amount' => 'decimal:2',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(AccTransaction::class, 'transaction_id')->with('account');
    }
}
