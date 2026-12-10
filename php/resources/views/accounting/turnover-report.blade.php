@extends('layouts.app')
@section('title', t('accounting.taxReport.title'))
@section('content')
    <x-page-header :title="t('accounting.taxReport.title')" :subtitle="t('accounting.report.kind.'.$kind)">
        <form method="GET"><input type="hidden" name="type" value="{{ $kind }}"><input type="month" name="period" value="{{ $period }}" class="input w-44" aria-label="{{ t('accounting.fields.month') }}" onchange="this.form.submit()"></form>
    </x-page-header>
    @include('accounting.partials.tabs', ['active' => '/accounting/tax-report'])
    @include('accounting.partials.report-kinds')

    <div class="mb-4 grid gap-3 sm:grid-cols-4">
        <x-stat :label="t('accounting.report.count')" :value="$rows->count()" />
        <x-stat :label="t('accounting.report.base')" :value="money($total)" />
        <x-stat :label="t('accounting.report.rate')" :value="$rate.' %'" />
        <x-stat :label="t('accounting.report.charge')" :value="money($tax)" />
    </div>

    <x-card class="mb-4">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <p class="text-sm text-muted-foreground">{{ t('accounting.report.how') }}</p>
            @if ($canDownload)
                <a href="/accounting/tax-report/download?type={{ $kind }}&period={{ $period }}" @class(['btn btn-primary h-12 shrink-0 px-6 text-base', 'pointer-events-none opacity-50' => $rows->isEmpty()]) @if ($rows->isEmpty()) aria-disabled="true" @endif>
                    <x-icon name="download" /> {{ t('accounting.report.download') }}</a>
            @endif
        </div>
    </x-card>

    @if ($rows->isEmpty())
        <div class="card mb-4"><x-empty icon="file" :title="t('accounting.report.empty')">{{ t('accounting.report.emptyText') }} <a class="link" href="/accounting/invoices">{{ t('accounting.tabs.invoices') }}</a></x-empty></div>
    @else
        <h2 class="mb-2 text-sm font-semibold">{{ t('accounting.report.invoices') }}</h2>
        <x-table class="mb-6">
            <thead><tr>
                <th>{{ t('accounting.einvoice.number') }}</th><th>{{ t('accounting.fields.date') }}</th><th>{{ t('accounting.einvoice.buyer') }}</th><th>ИНН</th>
                <th>{{ t('accounting.report.contract') }}</th><th class="text-right">{{ t('accounting.fields.amount') }}</th>
            </tr></thead>
            <tbody>
            <tr class="bg-muted/40 font-semibold"><td colspan="5" class="text-right">{{ t('accounting.taxReport.total') }}</td><td class="whitespace-nowrap text-right tabular-nums">{{ money($total) }}</td></tr>
            @foreach ($rows as $r)
                <tr>
                    <td class="whitespace-nowrap">{{ $r->number }}</td>
                    <td class="whitespace-nowrap tabular-nums">{{ $r->date->format('d.m.Y') }}</td>
                    <td>{{ $r->counterparty }}</td>
                    <td class="tabular-nums">{{ $r->inn ?: '—' }}</td>
                    <td>{{ $r->contract ?: '—' }}</td>
                    <td class="whitespace-nowrap text-right tabular-nums">{{ money($r->uzs) }}</td>
                </tr>
            @endforeach
            </tbody>
        </x-table>
    @endif

    @if ($kind === 'itpark')
        <h2 class="mb-1 text-sm font-semibold">{{ t('accounting.report.ledger') }}</h2>
        <p class="mb-2 text-xs text-muted-foreground">{{ t('accounting.report.ledgerHint') }}</p>
        <x-table>
            <thead><tr>
                <th>{{ t('accounting.fields.month') }}</th><th class="text-right">{{ t('accounting.report.turnover') }}</th><th class="text-right">{{ t('accounting.report.opening') }}</th>
                <th class="text-right">{{ t('accounting.report.debit') }}</th><th class="text-right">{{ t('accounting.report.credit') }}</th><th class="text-right">{{ t('accounting.report.balance') }}</th>
            </tr></thead>
            <tbody>
            @foreach ($ledger as $l)
                <tr @class(['bg-muted/40' => $l['month'] === $period])>
                    <td class="tabular-nums"><a class="link" href="/accounting/tax-report?type=itpark&period={{ $l['month'] }}">{{ $l['month'] }}</a></td>
                    <td class="whitespace-nowrap text-right tabular-nums">{{ money($l['turnover']) }}</td>
                    <td class="whitespace-nowrap text-right tabular-nums">{{ money($l['opening']) }}</td>
                    <td class="whitespace-nowrap text-right tabular-nums">{{ money($l['debit']) }}</td>
                    <td class="whitespace-nowrap text-right tabular-nums">{{ money($l['credit']) }}</td>
                    <td class="whitespace-nowrap text-right font-medium tabular-nums">{{ money($l['balance']) }}</td>
                </tr>
            @endforeach
            <tr class="font-semibold"><td colspan="3" class="text-right">{{ t('accounting.taxReport.total') }}</td>
                <td class="whitespace-nowrap text-right tabular-nums">{{ money($ledgerTotals['debit']) }}</td>
                <td class="whitespace-nowrap text-right tabular-nums">{{ money($ledgerTotals['credit']) }}</td>
                <td class="whitespace-nowrap text-right tabular-nums">{{ money($ledgerTotals['balance']) }}</td></tr>
            </tbody>
        </x-table>
    @endif
@endsection
