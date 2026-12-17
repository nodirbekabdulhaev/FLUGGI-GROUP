{{-- Окно связи счёт-фактур с оплатами; данные подгружает Alpine invLinker (app.js) --}}
<div x-data="invLinker" @open-link.window="open($event.detail)">
    <x-modal name="acc-link" :title="t('accounting.invoice.title')" size="max-w-2xl">
        <p x-show="loading" class="text-sm text-muted-foreground">{{ t('common.loading') }}</p>
        <p x-show="err" x-text="err" class="text-sm text-danger"></p>
        <template x-if="d">
            <div class="space-y-5">
                <div>
                    <p class="text-sm font-medium" x-text="d.title"></p>
                    <p class="mt-1 text-sm text-muted-foreground">
                        <span x-text="d.mode === 'tx' ? @js(t('accounting.invoice.paymentTotal')) : @js(t('accounting.invoice.invoiceTotal'))"></span>: <b x-text="d.total ? fmt(d.total) : '—'"></b>
                        · <span x-text="d.mode === 'tx' ? @js(t('accounting.invoice.freeLeft')) : @js(t('accounting.invoice.unpaidLeft'))"></span>: <b x-text="fmt(d.left)"></b>
                    </p>
                </div>

                <div x-show="d.links.length">
                    <p class="label">{{ t('accounting.invoice.attached') }}</p>
                    <ul class="divide-y rounded-xl border text-sm">
                        <template x-for="l in d.links" :key="l.id">
                            <li class="flex items-center justify-between gap-2 px-3 py-2">
                                <span x-text="l.label"></span>
                                <span class="flex items-center gap-2"><b class="tabular-nums" x-text="fmt(l.amount)"></b>
                                    <form method="POST" :action="'/accounting/invoice-links/' + l.id" onsubmit="return confirm(@js(t('accounting.invoice.unlinkConfirm')))">@csrf @method('DELETE')
                                        <button class="btn btn-ghost btn-sm text-danger">{{ t('accounting.invoice.unlink') }}</button></form></span>
                            </li>
                        </template>
                    </ul>
                </div>

                <form method="POST" action="/accounting/invoice-links" x-show="d.candidates.length" class="space-y-3">
                    @csrf
                    <input type="hidden" :name="d.mode === 'tx' ? 'transaction_id' : 'invoice_id'" :value="d.id">
                    <p class="label" x-text="d.mode === 'tx' ? @js(t('accounting.invoice.pickInvoices')) : @js(t('accounting.invoice.pickPayments'))"></p>
                    <p class="hint">{{ t('accounting.invoice.pickHint') }}</p>
                    <p x-show="! shown.length" class="text-sm text-muted-foreground">{{ t('accounting.invoice.noMatch') }}</p>
                    <label x-show="hidden > 0" class="flex items-center gap-2 text-sm"><input type="checkbox" x-model="all"> <span>{{ t('accounting.invoice.showAll') }} (<span x-text="hidden"></span>)</span></label>
                    <ul x-show="shown.length" class="max-h-72 divide-y overflow-y-auto rounded-xl border text-sm">
                        <template x-for="c in shown" :key="c.id">
                            <li class="flex items-center justify-between gap-3 px-3 py-2" :class="c.match ? 'bg-success-soft/40' : ''">
                                <span class="min-w-0"><span class="block truncate" x-text="c.label"></span>
                                    <span class="text-xs text-muted-foreground">{{ t('accounting.invoice.left') }}: <span x-text="fmt(c.left)"></span></span></span>
                                <input :name="'amounts[' + c.id + ']'" data-money inputmode="decimal" class="input w-36 text-right" placeholder="0" :value="amounts[c.id] ?? ''">
                            </li>
                        </template>
                    </ul>
                    <div class="flex justify-end" x-show="shown.length"><button class="btn btn-primary">{{ t('accounting.invoice.attach') }}</button></div>
                </form>
                <p x-show="! d.candidates.length && ! loading" class="text-sm text-muted-foreground" x-text="d.mode === 'tx' ? @js(t('accounting.invoice.noInvoices')) : @js(t('accounting.invoice.noPayments'))"></p>

                <form method="POST" :action="'/accounting/operations/' + d.id + '/invoice-manual'" x-show="d.mode === 'tx' && Number(d.left) > 0" class="space-y-3 border-t pt-4">
                    @csrf
                    <p class="label">{{ t('accounting.invoice.manualTitle') }}</p>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <div><label class="label" for="lk-n">{{ t('accounting.invoice.number') }}</label><input id="lk-n" name="invoice_number" class="input" maxlength="128" required></div>
                        <div><label class="label" for="lk-d">{{ t('accounting.invoice.date') }}</label><input id="lk-d" type="date" name="invoice_date" class="input" required :value="d.manualDate"></div>
                        <div><label class="label" for="lk-a">{{ t('accounting.invoice.amount') }}</label><input id="lk-a" name="amount" data-money inputmode="decimal" class="input text-right" :value="d.left"></div>
                    </div>
                    <p class="hint">{{ t('accounting.invoice.hint') }}</p>
                    <div class="flex justify-end"><button class="btn btn-outline">{{ t('accounting.invoice.save') }}</button></div>
                </form>
            </div>
        </template>
    </x-modal>
</div>
