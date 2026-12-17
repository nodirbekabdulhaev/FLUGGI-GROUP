@extends('layouts.app')
@section('title', t('partner.invest.title'))
@section('content')
    <div x-data="{ sid: null, f: { kind: 'PURCHASE', title: '', quantity: 1, amount: '', currency: 'UZS', date: @js(\App\Support\Format::today()->toDateString()), note: '', account_id: '', period: '' }, newSpending() { this.sid = null; this.f = { kind: 'PURCHASE', title: '', quantity: 1, amount: '', currency: 'UZS', date: @js(\App\Support\Format::today()->toDateString()), note: '', account_id: '', period: '' }; this.$dispatch('open-modal', 'inv-spending'); } }">
    @php $kindColor = ['PURCHASE' => 'blue', 'SALARY' => 'green', 'OTHER' => 'gray']; @endphp
    <x-page-header :title="t('partner.invest.title')" :subtitle="t('partner.invest.subtitle', ['name' => $partner?->full_name ?? '—'])">
        @if ($canAddContribution)<button type="button" class="btn btn-outline" x-data @click="$dispatch('open-modal', 'inv-repayment')"><x-icon name="arrow-right" /> {{ t('partner.invest.addRepayment') }}</button>
        <button type="button" class="btn btn-outline" x-data @click="$dispatch('open-modal', 'inv-contribution')"><x-icon name="plus" /> {{ t('partner.invest.addContribution') }}</button>@endif
        <button type="button" class="btn btn-primary" @click="newSpending()"><x-icon name="plus" /> {{ t('partner.invest.addSpending') }}</button>
    </x-page-header>
    @include('finance.partials.partner-tabs', ['active' => '/finance/partner/investments'])

    <div class="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        <x-stat :label="t('partner.invest.debt')" :value="money((string) $totals['debt'])" :tone="$totals['debt']->isPositive() ? 'bad' : null" :hint="$totals['debt']->isNegative() ? t('partner.invest.overpaid') : t('partner.invest.debtHint')" class="lg:col-span-1 border-danger/30" />
        <x-stat :label="t('partner.invest.received')" :value="money((string) $totals['received'])" :hint="t('partner.invest.receivedHint')" />
        <x-stat :label="t('partner.invest.repaid')" :value="money((string) $totals['repaid'])" tone="good" :hint="t('partner.invest.repaidHint')" />
        <x-stat :label="t('partner.invest.spent')" :value="money((string) $totals['spent'])" />
        <x-stat :label="t('partner.invest.purchases')" :value="money((string) $totals['byKind']['PURCHASE'])" :hint="t('partner.invest.salary').': '.money((string) $totals['byKind']['SALARY'])" />
        <x-stat :label="t('partner.invest.left')" :value="money((string) $totals['left'])" :tone="$totals['left']->isNegative() ? 'warn' : null" :hint="t('partner.invest.leftHint')" />
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <x-card :title="t('partner.invest.contributions')" :subtitle="t('partner.invest.contributionsHint')" :padding="false">
            @if ($contributions->isEmpty())
                <x-empty icon="wallet" :title="t('partner.invest.noContributions')" />
            @else
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>{{ t('partner.invest.date') }}</th><th>{{ t('partner.invest.account') }}</th><th class="text-right">{{ t('partner.invest.amount') }}</th><th>{{ t('partner.invest.comment') }}</th></tr></thead>
                    <tbody>@foreach ($contributions as $c)
                        <tr><td class="whitespace-nowrap">{{ d($c->date) }}</td><td>{{ $c->account?->name ?? '—' }}<span class="block text-xs text-muted-foreground">{{ t('accounting.kind.'.($c->account?->kind ?? 'BANK')) }}</span></td>
                            <td class="whitespace-nowrap text-right font-medium tabular-nums">{{ money((string) $c->amount, $c->account?->currency ?? 'UZS') }}</td>
                            <td class="max-w-xs text-sm text-muted-foreground">{{ $c->description ?: '—' }}</td></tr>
                    @endforeach</tbody>
                </table></div>
            @endif
        </x-card>

        <x-card :title="t('partner.invest.repayments')" :subtitle="t('partner.invest.repaymentsHint')" :padding="false" class="lg:col-start-1">
            @if ($repayments->isEmpty())
                <x-empty icon="wallet" :title="t('partner.invest.noRepayments')" />
            @else
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>{{ t('partner.invest.date') }}</th><th>{{ t('partner.invest.account') }}</th><th class="text-right">{{ t('partner.invest.amount') }}</th><th></th></tr></thead>
                    <tbody>@foreach ($repayments as $r)
                        <tr><td class="whitespace-nowrap">{{ d($r->date) }}</td><td>{{ $r->account?->name ?? '—' }}@if ($r->description)<span class="block text-xs text-muted-foreground">{{ $r->description }}</span>@endif</td>
                            <td class="whitespace-nowrap text-right font-medium tabular-nums text-success">−{{ money((string) $r->amount, $r->account?->currency ?? 'UZS') }}</td>
                            <td class="text-right">@if ($canAddContribution)<form method="POST" action="/finance/partner/repayments/{{ $r->id }}" data-confirm="{{ t('partner.invest.deleteConfirm') }}">@csrf @method('DELETE')<button class="btn btn-ghost btn-icon" aria-label="{{ t('common.delete') }}"><x-icon name="trash" /></button></form>@endif</td></tr>
                    @endforeach</tbody>
                </table></div>
            @endif
        </x-card>

        <x-card :title="t('partner.invest.spendings')" :subtitle="t('partner.invest.spendingsHint')" :padding="false">
            @if ($spendings->isEmpty())
                <x-empty icon="file" :title="t('partner.invest.noSpendings')" />
            @else
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>{{ t('partner.invest.date') }}</th><th>{{ t('partner.invest.what') }}</th><th class="text-right">{{ t('partner.invest.amount') }}</th><th></th></tr></thead>
                    <tbody>@foreach ($spendings as $s)
                        <tr><td class="whitespace-nowrap">{{ d($s->date) }}</td>
                            <td><span class="font-medium">{{ $s->title }}@if ((float) $s->quantity !== 1.0) <span class="text-muted-foreground">× {{ rtrim(rtrim((string) $s->quantity, '0'), '.') }}</span>@endif</span>
                                <x-badge :color="$kindColor[$s->kind]">{{ t('partner.invest.kind.'.$s->kind) }}@if ($s->period) · {{ t('partner.invest.salaryFor', ['month' => substr($s->period, 5, 2).'.'.substr($s->period, 0, 4)]) }}@endif</x-badge>
                                @if ($s->note)<span class="block text-xs text-muted-foreground">{{ $s->note }}</span>@endif
                                <span class="block text-xs text-muted-foreground">{{ $s->account ? '💳 '.$s->account->name : t('partner.invest.noWallet') }}</span></td>
                            <td class="whitespace-nowrap text-right font-medium tabular-nums">{{ money((string) $s->amount, $s->currency) }}</td>
                            <td class="whitespace-nowrap text-right"><button type="button" class="btn btn-ghost btn-icon" aria-label="{{ t('common.edit') }}" @click="sid = @js($s->id); f = @js(['kind' => $s->kind, 'title' => $s->title, 'quantity' => (float) $s->quantity, 'amount' => (string) $s->amount, 'currency' => $s->currency, 'date' => $s->date->toDateString(), 'note' => $s->note ?? '', 'account_id' => $s->account_id ?? '', 'period' => $s->period ?? '']); $dispatch('open-modal', 'inv-spending')"><x-icon name="edit" /></button>
                                <form method="POST" action="/finance/partner/spendings/{{ $s->id }}" class="inline" data-confirm="{{ t('partner.invest.deleteConfirm') }}">@csrf @method('DELETE')<button class="btn btn-ghost btn-icon" aria-label="{{ t('common.delete') }}"><x-icon name="trash" /></button></form></td></tr>
                    @endforeach</tbody>
                </table></div>
            @endif
            @php $unassigned = $spendings->whereNull('account_id')->count(); @endphp
            @if ($canAddContribution && $unassigned > 0)
                <form method="POST" action="/finance/partner/spendings/assign-account" class="flex flex-wrap items-end gap-2 border-t p-3 text-sm">@csrf
                    <div class="min-w-0 flex-1"><p class="font-medium">{{ t('partner.invest.unassigned', ['n' => $unassigned]) }}</p><p class="text-xs text-muted-foreground">{{ t('partner.invest.assignText') }}</p></div>
                    <select name="account_id" class="input w-56" required aria-label="{{ t('partner.invest.wallet') }}"><option value="">—</option>@foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }} · {{ $a->currency }}</option>@endforeach</select>
                    <button class="btn btn-outline btn-sm">{{ t('partner.invest.assignBtn') }}</button>
                </form>
            @endif
        </x-card>
    </div>

    <x-modal name="inv-spending" :title="t('partner.invest.addSpending')" :open="old('_form') === 'spending' && $errors->any()">
        <form method="POST" :action="sid ? '/finance/partner/spendings/' + sid : '/finance/partner/spendings'" class="space-y-4">@csrf
            <template x-if="sid"><input type="hidden" name="_method" value="PUT"></template>
            <input type="hidden" name="_form" value="spending">
            <div><label class="label" for="sp-kind">{{ t('partner.invest.kindLabel') }}</label>
                <select id="sp-kind" name="kind" class="input" x-model="f.kind">@foreach (\App\Services\Finance\PartnerInvestments::KINDS as $k)<option value="{{ $k }}">{{ t('partner.invest.kind.'.$k) }}</option>@endforeach</select></div>
            <div x-show="f.kind === 'SALARY'" x-cloak><label class="label" for="sp-period">{{ t('partner.invest.salaryMonth') }}<span class="text-danger"> *</span></label>
                <input id="sp-period" name="period" type="month" class="input" x-model="f.period" :required="f.kind === 'SALARY'" :disabled="f.kind !== 'SALARY'">@error('period')<p class="error">{{ $message }}</p>@enderror</div>
            <div><label class="label" for="sp-title">{{ t('partner.invest.what') }}<span class="text-danger"> *</span></label><input id="sp-title" name="title" class="input" maxlength="191" required x-model="f.title"><p class="hint">{{ t('partner.invest.whatHint') }}</p>@error('title')<p class="error">{{ $message }}</p>@enderror</div>
            <div class="grid gap-4 sm:grid-cols-3">
                <div><label class="label" for="sp-qty">{{ t('partner.invest.quantity') }}</label><input id="sp-qty" name="quantity" type="number" step="any" min="0.01" class="input" x-model="f.quantity"></div>
                <div><label class="label" for="sp-amount">{{ t('partner.invest.amountTotal') }}<span class="text-danger"> *</span></label><input id="sp-amount" name="amount" inputmode="decimal" data-money class="input" required x-model="f.amount">@error('amount')<p class="error">{{ $message }}</p>@enderror</div>
                <div><label class="label" for="sp-cur">{{ t('accounting.fields.currency') }}</label><select id="sp-cur" name="currency" class="input" x-model="f.currency" :disabled="f.account_id !== ''"><option value="UZS">UZS</option><option value="USD">USD</option></select>
                    <input type="hidden" name="currency" :value="f.currency" x-bind:disabled="f.account_id === ''"></div>
            </div>
            <div><label class="label" for="sp-date">{{ t('partner.invest.date') }}<span class="text-danger"> *</span></label><input id="sp-date" name="date" type="date" class="input" required x-model="f.date">@error('date')<p class="error">{{ $message }}</p>@enderror</div>
            @if ($canAddContribution)
                <div><label class="label" for="sp-acc">{{ t('partner.invest.wallet') }}</label>
                    <select id="sp-acc" name="account_id" class="input" x-model="f.account_id"><option value="">{{ t('partner.invest.walletNone') }}</option>@foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }} · {{ t('accounting.kind.'.$a->kind) }} · {{ $a->currency }}</option>@endforeach</select>
                    <p class="hint">{{ t('partner.invest.walletHint') }}</p>@error('account_id')<p class="error">{{ $message }}</p>@enderror</div>
            @endif
            <div><label class="label" for="sp-note">{{ t('partner.invest.comment') }}</label><textarea id="sp-note" name="note" rows="2" class="input" maxlength="2000" x-model="f.note"></textarea></div>
            <div class="flex justify-end gap-2"><button type="button" class="btn btn-outline" @click="$dispatch('close-modal', 'inv-spending')">{{ t('common.cancel') }}</button><button class="btn btn-primary">{{ t('common.save') }}</button></div>
        </form>
    </x-modal>

    @if ($canAddContribution)
        <x-modal name="inv-repayment" :title="t('partner.invest.addRepayment')" :open="old('_form') === 'repayment' && $errors->any()">
            <form method="POST" action="/finance/partner/repayments" class="space-y-4">@csrf
                <input type="hidden" name="_form" value="repayment">
                <p class="text-sm text-muted-foreground">{{ t('partner.invest.repaymentText') }}</p>
                <x-select name="account_id" :label="t('partner.invest.account')" :options="$accounts->mapWithKeys(fn ($a) => [$a->id => $a->name.' · '.t('accounting.kind.'.$a->kind).' · '.$a->currency])->all()" :value="old('account_id')" required />
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-field name="amount" inputmode="decimal" data-money :label="t('partner.invest.amount')" :value="old('amount')" required />
                    <x-field name="date" type="date" :label="t('partner.invest.date')" :value="old('date', \App\Support\Format::today()->toDateString())" required />
                </div>
                <x-field name="comment" type="textarea" rows="2" :label="t('partner.invest.comment')" :value="old('comment')" />
                <div class="flex justify-end gap-2"><button type="button" class="btn btn-outline" @click="$dispatch('close-modal', 'inv-repayment')">{{ t('common.cancel') }}</button><button class="btn btn-primary">{{ t('common.save') }}</button></div>
            </form>
        </x-modal>
    @endif

    @if ($canAddContribution)
        <x-modal name="inv-contribution" :title="t('partner.invest.addContribution')" :open="old('_form') === 'contribution' && $errors->any()">
            <form method="POST" action="/finance/partner/contributions" class="space-y-4">@csrf
                <input type="hidden" name="_form" value="contribution">
                <p class="text-sm text-muted-foreground">{{ t('partner.invest.contributionText') }}</p>
                <x-select name="account_id" :label="t('partner.invest.account')" :options="$accounts->mapWithKeys(fn ($a) => [$a->id => $a->name.' · '.t('accounting.kind.'.$a->kind).' · '.$a->currency])->all()" :value="old('account_id')" required />
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-field name="amount" inputmode="decimal" data-money :label="t('partner.invest.amount')" :value="old('amount')" required />
                    <x-field name="date" type="date" :label="t('partner.invest.date')" :value="old('date', \App\Support\Format::today()->toDateString())" required />
                </div>
                <x-field name="comment" type="textarea" rows="2" :label="t('partner.invest.comment')" :value="old('comment')" />
                <div class="flex justify-end gap-2"><button type="button" class="btn btn-outline" @click="$dispatch('close-modal', 'inv-contribution')">{{ t('common.cancel') }}</button><button class="btn btn-primary">{{ t('common.save') }}</button></div>
            </form>
        </x-modal>
    @endif
    </div>
@endsection
