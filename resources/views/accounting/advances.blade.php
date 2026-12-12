@extends('layouts.app')
@section('title', t('accounting.advances.title'))
@section('content')
    <x-page-header :title="t('accounting.advances.title')" :subtitle="t('accounting.advances.subtitle')" />
    @include('accounting.partials.tabs', ['active' => '/accounting/advances'])

    <form method="GET" class="mb-4 flex items-end gap-2">
        <div>
            <label class="label" for="adv-year">{{ t('accounting.advances.year') }}</label>
            <input id="adv-year" type="number" name="year" min="2000" max="2100" value="{{ $year }}" class="input w-28">
        </div>
        <button class="btn btn-outline">{{ t('common.filter') }}</button>
    </form>

    @if (! $rows)
        <div class="card"><x-empty icon="wallet" :title="t('accounting.advances.empty')">{{ t('accounting.advances.emptyText') }}</x-empty></div>
    @else
        <div class="mb-4 flex flex-wrap gap-x-6 gap-y-1 text-sm">
            <span>{{ t('accounting.advances.total') }}: <span class="font-semibold tabular-nums">{{ money($total) }}</span></span>
            <span class="text-xs text-muted-foreground sm:self-center">{{ t('accounting.advances.hint') }}</span>
        </div>
        <x-table>
            <thead><tr>
                <th>{{ t('accounting.advances.date') }}</th><th>{{ t('accounting.advances.client') }}</th><th>{{ t('accounting.advances.account') }}</th>
                <th class="text-right">{{ t('accounting.fields.amount') }}</th><th class="text-right">{{ t('accounting.advances.covered') }}</th><th class="text-right">{{ t('accounting.advances.remaining') }}</th>@if ($canManage)<th></th>@endif
            </tr></thead>
            <tbody>
            @foreach ($rows as $r)
                @php($op = $r['tx'])
                <tr>
                    <td class="whitespace-nowrap">{{ d($op->date) }}</td>
                    <td class="max-w-xs">{{ $op->counterparty ?: '—' }}
                        <span class="block text-xs text-muted-foreground">@include('crm.partials.inn', ['inn' => \App\Services\Accounting\PartyInn::for($op->counterparty, $op->description), 'quiet' => true])</span>
                        @if ($op->description)<span class="block truncate text-xs text-muted-foreground" title="{{ $op->description }}">{{ $op->description }}</span>@endif</td>
                    <td class="whitespace-nowrap">{{ $op->account?->name }}</td>
                    <td class="whitespace-nowrap text-right tabular-nums">{{ money((string) $r['total']) }}</td>
                    <td class="whitespace-nowrap text-right tabular-nums text-muted-foreground">{{ money((string) $r['covered']) }}</td>
                    <td class="whitespace-nowrap text-right font-medium tabular-nums">{{ money((string) $r['remaining']) }}</td>
                    @if ($canManage)<td class="text-right">@include('accounting.partials.invoice-btn', ['op' => $op])</td>@endif
                </tr>
            @endforeach
            </tbody>
        </x-table>
    @endif

    @if ($canManage)@include('accounting.partials.invoice-modal')@endif
@endsection
