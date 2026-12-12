@extends('layouts.app')
@section('title', t('accounting.einvoice.title'))
@section('content')
    <x-page-header :title="t('accounting.einvoice.title')" :subtitle="t('accounting.einvoice.subtitle')">
        @if ($canManage)
            <form method="POST" action="/accounting/invoices/match" class="inline">@csrf<button class="btn btn-outline">{{ t('accounting.einvoice.match') }}</button></form>
            <button type="button" class="btn btn-primary" x-data @click="$dispatch('open-modal', 'inv-import')"><x-icon name="upload" /> {{ t('accounting.einvoice.import') }}</button>
        @endif
    </x-page-header>
    @include('accounting.partials.tabs', ['active' => '/accounting/invoices'])

    <div class="mb-4 grid gap-3 sm:grid-cols-3">
        @foreach (['ACCEPTED' => 'accepted', 'PENDING' => 'pending', 'CANCELLED' => 'cancelled'] as $st => $k)
            <x-stat :label="t('accounting.einvoice.state.'.$k)" :value="money($stats[$st]['sum'])" :hint="t('accounting.einvoice.count', ['n' => $stats[$st]['count']]).' · '.t('accounting.einvoice.hint.'.$k)" />
        @endforeach
    </div>

    <div class="card">
        <form method="GET" class="flex flex-wrap items-end gap-2 border-b p-3">
            <div>
                <label class="label" for="inv-st">{{ t('accounting.einvoice.status') }}</label>
                <select id="inv-st" name="state" class="input">
                    <option value="">{{ t('common.all') }}</option>
                    @foreach (['ACCEPTED' => 'accepted', 'PENDING' => 'pending', 'CANCELLED' => 'cancelled'] as $st => $k)<option value="{{ $st }}" @selected($f['state'] === $st)>{{ t('accounting.einvoice.state.'.$k) }}</option>@endforeach
                </select>
            </div>
            <div><label class="label" for="inv-y">{{ t('accounting.advances.year') }}</label><input id="inv-y" type="number" name="year" min="2000" max="2100" value="{{ $f['year'] }}" class="input w-28"></div>
            <div><label class="label" for="inv-q">{{ t('common.search') }}</label><input id="inv-q" name="q" value="{{ $f['q'] }}" class="input" placeholder="{{ t('accounting.einvoice.searchPh') }}"></div>
            <button class="btn btn-outline">{{ t('common.filter') }}</button>
            @if ($f['state'] || $f['year'] || $f['q'])<a href="/accounting/invoices" class="btn btn-ghost">{{ t('common.reset') }}</a>@endif
        </form>
        @if ($items->isEmpty())
            <x-empty icon="wallet" :title="t('accounting.einvoice.empty')">{{ t('accounting.einvoice.emptyText') }}</x-empty>
        @else
            <x-table>
                <thead><tr>
                    <th>{{ t('accounting.einvoice.date') }}</th><th>{{ t('accounting.einvoice.number') }}</th><th>{{ t('accounting.einvoice.buyer') }}</th>
                    <th class="text-right">{{ t('accounting.fields.amount') }}</th><th>{{ t('accounting.einvoice.status') }}</th><th class="text-right">{{ t('accounting.einvoice.unpaid') }}</th>@if ($canManage)<th></th>@endif
                </tr></thead>
                <tbody>
                @foreach ($items as $i)
                    <tr @class(['opacity-60' => $i->state === 'CANCELLED'])>
                        <td class="whitespace-nowrap">{{ $i->invoice_date ? d($i->invoice_date) : '—' }}</td>
                        <td class="whitespace-nowrap font-medium">{{ $i->number }}@if ($i->kind)<span class="block text-xs font-normal text-muted-foreground">{{ $i->kind }}</span>@endif</td>
                        <td class="max-w-xs">{{ $i->buyer_name ?: '—' }}@if ($i->buyer_inn)<span class="block text-xs text-muted-foreground">@include('crm.partials.inn', ['inn' => $i->buyer_inn])</span>@endif</td>
                        <td class="whitespace-nowrap text-right tabular-nums">{{ money($i->amount) }}</td>
                        <td><x-badge :color="['ACCEPTED' => 'green', 'PENDING' => 'yellow', 'CANCELLED' => 'red'][$i->state] ?? 'gray'">{{ $i->status }}</x-badge></td>
                        @php
                            $left = max(0, (float) $i->amount - (float) $i->links->sum('amount'));
                        @endphp
                        <td class="whitespace-nowrap text-right text-xs tabular-nums">
                            @if ($i->state === 'ACCEPTED')
                                @if ($left > 0.004)<span class="text-warning">{{ money((string) round($left, 2)) }}</span>@else<span class="text-success">{{ t('accounting.einvoice.paid') }}</span>@endif
                                @if ($i->links->isNotEmpty())<span class="block text-muted-foreground">{{ t('accounting.einvoice.payments', ['n' => $i->links->count()]) }}</span>@endif
                            @else —@endif
                        </td>
                        @if ($canManage)
                            <td class="whitespace-nowrap text-right">
                                @if ($i->state === 'ACCEPTED')<button type="button" class="btn btn-ghost btn-sm" x-data @click="$dispatch('open-link', { mode: 'inv', id: @js($i->id) })">{{ t('accounting.einvoice.attach') }}</button>@endif
                                @if (str_starts_with($i->external_id, 'manual:'))
                                    <form method="POST" action="/accounting/invoices/{{ $i->id }}" class="inline" onsubmit="return confirm(@js(t('accounting.einvoice.deleteConfirm')))">@csrf @method('DELETE')
                                        <button class="btn btn-ghost btn-icon" aria-label="{{ t('common.delete') }}"><x-icon name="trash" /></button></form>
                                @else
                                    <form method="POST" action="/accounting/invoices/{{ $i->id }}/state" class="inline">@csrf
                                        <select name="state" class="input h-8 w-auto py-0 text-xs" aria-label="{{ t('accounting.einvoice.setState') }}" onchange="this.form.submit()">
                                            @foreach (['ACCEPTED' => 'accepted', 'PENDING' => 'pending', 'CANCELLED' => 'cancelled'] as $st => $k)<option value="{{ $st }}" @selected($i->state === $st)>{{ t('accounting.einvoice.state.'.$k) }}</option>@endforeach
                                        </select></form>
                                @endif
                            </td>
                        @endif
                    </tr>
                @endforeach
                </tbody>
            </x-table>
            <div class="border-t px-3 py-2">{{ $items->links('vendor.pagination.fluggi') }}</div>
        @endif
    </div>

    @if ($canManage)
        @include('accounting.partials.invoice-modal')
        <x-modal name="inv-import" :title="t('accounting.einvoice.import')">
            <form method="POST" action="/accounting/invoices/import" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <div>
                    <label class="label" for="inv-file">{{ t('accounting.einvoice.file') }}</label>
                    <input id="inv-file" type="file" name="file" accept=".csv,.txt" class="input" required>
                </div>
                <p class="hint">{{ t('accounting.einvoice.importHint') }}</p>
                <div class="flex justify-end gap-2">
                    <button type="button" class="btn btn-outline" @click="$dispatch('close-modal', 'inv-import')">{{ t('common.cancel') }}</button>
                    <button class="btn btn-primary">{{ t('accounting.einvoice.import') }}</button>
                </div>
            </form>
        </x-modal>
    @endif
@endsection
