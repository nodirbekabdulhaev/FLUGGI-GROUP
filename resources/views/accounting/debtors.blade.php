@extends('layouts.app')
@section('title', t('accounting.debtors.title'))
@section('content')
    <x-page-header :title="t('accounting.debtors.title')" :subtitle="t('accounting.debtors.subtitle')" />
    @include('accounting.partials.tabs', ['active' => '/accounting/debtors'])

    <div class="mb-4 grid gap-3 sm:grid-cols-2">
        <x-stat :label="t('accounting.debtors.debt')" :value="money($debt)" :hint="t('accounting.debtors.debtHint')" />
        <x-stat :label="t('accounting.debtors.advance')" :value="money($advance)" :hint="t('accounting.debtors.advanceHint')" />
    </div>

    <form method="GET" class="mb-4 flex items-end gap-2">
        <div><label class="label" for="d-date">{{ t('accounting.debtors.asOf') }}</label><input id="d-date" type="date" name="date" value="{{ $date }}" class="input"></div>
        <button class="btn btn-outline">{{ t('common.filter') }}</button>
    </form>

    @if (! $rows)
        <div class="card"><x-empty icon="wallet" :title="t('accounting.debtors.empty')">{{ t('accounting.debtors.emptyText') }}</x-empty></div>
    @else
        <x-table>
            <thead><tr>
                <th>{{ t('accounting.debtors.client') }}</th><th class="text-right">{{ t('accounting.debtors.invoiced') }}</th><th class="text-right">{{ t('accounting.debtors.paid') }}</th>
                <th class="text-right">{{ t('accounting.debtors.balance') }}</th><th></th>
            </tr></thead>
            <tbody>
            @foreach ($rows as $r)
                <tr>
                    <td class="max-w-xs font-medium">{{ $r['name'] }}<span class="block text-xs font-normal text-muted-foreground">@include('crm.partials.inn', ['inn' => $r['inn']]) · {{ t('accounting.einvoice.count', ['n' => $r['count']]) }}</span></td>
                    <td class="whitespace-nowrap text-right tabular-nums">{{ money((string) $r['invoiced']->toScale(2)) }}</td>
                    <td class="whitespace-nowrap text-right tabular-nums">{{ money((string) $r['paid']->toScale(2)) }}</td>
                    <td @class(['whitespace-nowrap text-right font-semibold tabular-nums', 'text-danger' => $r['balance']->isPositive(), 'text-success' => $r['balance']->isNegative()])>{{ money((string) $r['balance']->toScale(2)) }}</td>
                    <td class="text-right"><a class="btn btn-ghost btn-sm" href="/accounting/debtors/act?c={{ urlencode($r['key']) }}&to={{ $date }}">{{ t('accounting.debtors.act') }}</a></td>
                </tr>
            @endforeach
            </tbody>
        </x-table>
    @endif
@endsection
