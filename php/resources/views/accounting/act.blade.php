@extends('layouts.app')
@section('title', t('accounting.act.title'))
@section('content')
    <x-page-header :title="t('accounting.act.title')" :subtitle="$act['name'].($act['inn'] ? ' · '.$act['inn'] : '')">
        <button type="button" class="btn btn-outline print:hidden" onclick="window.print()">{{ t('accounting.act.print') }}</button>
    </x-page-header>
    <form method="GET" class="mb-4 flex flex-wrap items-end gap-2 print:hidden">
        <input type="hidden" name="c" value="{{ $key }}">
        <div><label class="label" for="a-from">{{ t('accounting.act.from') }}</label><input id="a-from" type="date" name="from" value="{{ $from }}" class="input"></div>
        <div><label class="label" for="a-to">{{ t('accounting.act.to') }}</label><input id="a-to" type="date" name="to" value="{{ $to }}" class="input"></div>
        <button class="btn btn-outline">{{ t('common.filter') }}</button>
        <a href="/accounting/debtors?date={{ $to }}" class="btn btn-ghost">{{ t('common.back') }}</a>
    </form>
    <p class="mb-3 hidden text-sm print:block">{{ t('accounting.act.period', ['from' => $from ? d($from) : '—', 'to' => d($to)]) }}</p>

    <x-table>
        <thead><tr>
            <th>{{ t('accounting.fields.date') }}</th><th>{{ t('accounting.act.doc') }}</th>
            <th class="text-right">{{ t('accounting.act.debit') }}</th><th class="text-right">{{ t('accounting.act.credit') }}</th><th class="text-right">{{ t('accounting.act.balance') }}</th>
        </tr></thead>
        <tbody>
            <tr class="bg-muted/40"><td colspan="4" class="font-medium">{{ t('accounting.act.opening') }}</td><td class="whitespace-nowrap text-right font-medium tabular-nums">{{ money((string) $act['opening']->toScale(2)) }}</td></tr>
            @foreach ($act['rows'] as $r)
                <tr>
                    <td class="whitespace-nowrap">{{ d($r['date']) }}</td><td>{{ $r['doc'] }}</td>
                    <td class="whitespace-nowrap text-right tabular-nums">{{ $r['debit']->isZero() ? '' : money((string) $r['debit']->toScale(2)) }}</td>
                    <td class="whitespace-nowrap text-right tabular-nums">{{ $r['credit']->isZero() ? '' : money((string) $r['credit']->toScale(2)) }}</td>
                    <td class="whitespace-nowrap text-right tabular-nums">{{ money((string) $r['balance']->toScale(2)) }}</td>
                </tr>
            @endforeach
            <tr class="bg-muted/40"><td colspan="4" class="font-semibold">{{ t('accounting.act.closing') }}</td>
                <td @class(['whitespace-nowrap text-right font-semibold tabular-nums', 'text-danger' => $act['closing']->isPositive(), 'text-success' => $act['closing']->isNegative()])>{{ money((string) $act['closing']->toScale(2)) }}</td></tr>
        </tbody>
    </x-table>
    <p class="mt-3 text-sm text-muted-foreground">{{ $act['closing']->isPositive() ? t('accounting.act.owesUs') : ($act['closing']->isNegative() ? t('accounting.act.weOwe') : t('accounting.act.settled')) }}</p>
@endsection
