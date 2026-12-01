@extends('layouts.app')
@section('title', t('partner.invest.title'))
@section('content')
    @php $kindColor = ['PURCHASE' => 'blue', 'SALARY' => 'green', 'OTHER' => 'gray']; @endphp
    <x-page-header :title="t('partner.invest.title')" :subtitle="t('partner.invest.subtitle', ['name' => $partner?->full_name ?? '—'])">
        @if ($canAddContribution)<button type="button" class="btn btn-outline" x-data @click="$dispatch('open-modal', 'inv-contribution')"><x-icon name="plus" /> {{ t('partner.invest.addContribution') }}</button>@endif
        <button type="button" class="btn btn-primary" x-data @click="$dispatch('open-modal', 'inv-spending')"><x-icon name="plus" /> {{ t('partner.invest.addSpending') }}</button>
    </x-page-header>
    @include('finance.partials.partner-tabs', ['active' => '/finance/partner/investments'])

    <div class="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <x-stat :label="t('partner.invest.received')" :value="money((string) $totals['received'])" tone="good" :hint="t('partner.invest.receivedHint')" />
        <x-stat :label="t('partner.invest.spent')" :value="money((string) $totals['spent'])" />
        <x-stat :label="t('partner.invest.purchases')" :value="money((string) $totals['byKind']['PURCHASE'])" :hint="t('partner.invest.salary').': '.money((string) $totals['byKind']['SALARY'])" />
        <x-stat :label="t('partner.invest.left')" :value="money((string) $totals['left'])" :tone="$totals['left']->isNegative() ? 'warn' : null" />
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

        <x-card :title="t('partner.invest.spendings')" :subtitle="t('partner.invest.spendingsHint')" :padding="false">
            @if ($spendings->isEmpty())
                <x-empty icon="file" :title="t('partner.invest.noSpendings')" />
            @else
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>{{ t('partner.invest.date') }}</th><th>{{ t('partner.invest.what') }}</th><th class="text-right">{{ t('partner.invest.amount') }}</th><th></th></tr></thead>
                    <tbody>@foreach ($spendings as $s)
                        <tr><td class="whitespace-nowrap">{{ d($s->date) }}</td>
                            <td><span class="font-medium">{{ $s->title }}@if ((float) $s->quantity !== 1.0) <span class="text-muted-foreground">× {{ rtrim(rtrim((string) $s->quantity, '0'), '.') }}</span>@endif</span>
                                <x-badge :color="$kindColor[$s->kind]">{{ t('partner.invest.kind.'.$s->kind) }}</x-badge>
                                @if ($s->note)<span class="block text-xs text-muted-foreground">{{ $s->note }}</span>@endif</td>
                            <td class="whitespace-nowrap text-right font-medium tabular-nums">{{ money((string) $s->amount, $s->currency) }}</td>
                            <td class="text-right"><form method="POST" action="/finance/partner/spendings/{{ $s->id }}" data-confirm="{{ t('partner.invest.deleteConfirm') }}">@csrf @method('DELETE')<button class="btn btn-ghost btn-icon" aria-label="{{ t('common.delete') }}"><x-icon name="trash" /></button></form></td></tr>
                    @endforeach</tbody>
                </table></div>
            @endif
        </x-card>
    </div>

    <x-modal name="inv-spending" :title="t('partner.invest.addSpending')" :open="old('_form') === 'spending' && $errors->any()">
        <form method="POST" action="/finance/partner/spendings" class="space-y-4">@csrf
            <input type="hidden" name="_form" value="spending">
            <x-select name="kind" :label="t('partner.invest.kindLabel')" :options="collect(\App\Services\Finance\PartnerInvestments::KINDS)->mapWithKeys(fn ($k) => [$k => t('partner.invest.kind.'.$k)])->all()" :value="old('kind', 'PURCHASE')" required />
            <x-field name="title" :label="t('partner.invest.what')" :hint="t('partner.invest.whatHint')" :value="old('title')" required />
            <div class="grid gap-4 sm:grid-cols-3">
                <x-field name="quantity" type="number" step="any" min="0.01" :label="t('partner.invest.quantity')" :value="old('quantity', 1)" />
                <x-field name="amount" inputmode="decimal" data-money :label="t('partner.invest.amountTotal')" :value="old('amount')" required />
                <x-select name="currency" :label="t('accounting.fields.currency')" :options="['UZS' => 'UZS', 'USD' => 'USD']" :value="old('currency', 'UZS')" />
            </div>
            <x-field name="date" type="date" :label="t('partner.invest.date')" :value="old('date', \App\Support\Format::today()->toDateString())" required />
            <x-field name="note" type="textarea" rows="2" :label="t('partner.invest.comment')" :value="old('note')" />
            <div class="flex justify-end gap-2"><button type="button" class="btn btn-outline" @click="$dispatch('close-modal', 'inv-spending')">{{ t('common.cancel') }}</button><button class="btn btn-primary">{{ t('common.save') }}</button></div>
        </form>
    </x-modal>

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
@endsection
