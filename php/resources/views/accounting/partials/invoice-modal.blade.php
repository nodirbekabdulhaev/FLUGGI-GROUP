<x-modal name="acc-op-invoice" :title="t('accounting.invoice.title')">
    <form method="POST" :action="'/accounting/operations/' + invId + '/invoice'" class="space-y-4">
        @csrf @method('PATCH')
        <p class="text-sm" x-text="invText"></p>
        <div>
            <label class="label" for="inv-number">{{ t('accounting.invoice.number') }}</label>
            <input id="inv-number" name="invoice_number" class="input" maxlength="64" required x-model="invNumber">
        </div>
        <div>
            <label class="label" for="inv-date">{{ t('accounting.invoice.date') }}</label>
            <input id="inv-date" type="date" name="invoice_date" class="input" required x-model="invDate">
        </div>
        <p class="hint">{{ t('accounting.invoice.hint') }}</p>
        <div class="flex flex-wrap justify-end gap-2">
            <button type="button" class="btn btn-outline" @click="$dispatch('close-modal', 'acc-op-invoice')">{{ t('common.cancel') }}</button>
            <button class="btn btn-primary">{{ t('accounting.invoice.save') }}</button>
        </div>
    </form>
    <form method="POST" :action="'/accounting/operations/' + invId + '/invoice'" x-show="invSet" x-cloak class="mt-3 border-t pt-3 text-right">
        @csrf @method('DELETE')
        <button class="btn btn-ghost btn-sm text-danger">{{ t('accounting.invoice.clear') }}</button>
    </form>
</x-modal>
