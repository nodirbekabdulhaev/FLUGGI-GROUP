{{-- Кнопка ✓ «Счёт-фактура» у банковского прихода от клиента (у наличных и карт счёт-фактур нет) --}}
@if ($op->direction === 'IN' && $op->category === 'CLIENT_PAYMENT' && $op->account?->kind === 'BANK')
    <button type="button" @class(['btn btn-icon', 'btn-ghost' => $op->invoiceLinks->isEmpty(), 'btn-outline text-success' => $op->invoiceLinks->isNotEmpty()]) aria-label="{{ t('accounting.invoice.button') }}" title="{{ t('accounting.invoice.button') }}"
            x-data @click="$dispatch('open-link', { mode: 'tx', id: @js($op->id) })"><x-icon name="check" /></button>
@endif
