{{-- Кнопка ✓ «Принят счёт-фактура» у прихода от клиента (нужен Alpine-контекст invId/invNumber/invDate/invText/invSet) --}}
@if ($op->direction === 'IN' && $op->category === 'CLIENT_PAYMENT')
    <button type="button" @class(['btn btn-icon', 'btn-ghost' => ! $op->invoice_date, 'btn-outline text-success' => $op->invoice_date]) aria-label="{{ t('accounting.invoice.button') }}" title="{{ t('accounting.invoice.button') }}"
            @click="invId = @js($op->id); invNumber = @js($op->invoice_number ?? ''); invDate = @js($op->invoice_date?->toDateString() ?? $op->date->toDateString()); invSet = @js((bool) $op->invoice_date); invText = @js(d($op->date).' · '.money($op->amount, $op->account?->currency ?? 'UZS')); $dispatch('open-modal', 'acc-op-invoice')"><x-icon name="check" /></button>
@endif
