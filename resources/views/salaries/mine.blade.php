@extends('layouts.app')
@section('title', __('Моя зарплата'))
@section('content')
<div class="grid grid-cols-3 gap-3"><x-stat :label="__('Начислено')" :value="money($balance['accrued'])" /><x-stat :label="__('Выплачено')" :value="money($balance['paid'])" /><x-stat :label="__('К выплате')" :value="money($balance['accrued'] - $balance['paid'])" /></div>
<div class="mt-4 grid gap-4 lg:grid-cols-2">
<div class="card"><h2 class="border-b p-3 text-sm font-semibold dark:border-slate-800">{{ __('Начисления') }}</h2><ul class="divide-y dark:divide-slate-800">@forelse($accruals as $a)<li class="flex justify-between gap-2 p-3 text-sm"><span><b>{{ $a->period }}</b> <span class="text-xs text-slate-500">{{ $a->note }}</span></span><span class="font-semibold">{{ money($a->amount) }}</span></li>@empty<li class="p-8 text-center text-slate-400">—</li>@endforelse</ul></div>
<div class="card"><h2 class="border-b p-3 text-sm font-semibold dark:border-slate-800">{{ __('Выплаты') }}</h2><ul class="divide-y dark:divide-slate-800">@forelse($payments as $p)<li class="flex justify-between gap-2 p-3 text-sm"><span>{{ $p->paid_at->format('d.m.Y') }}</span><span class="font-semibold">{{ money($p->amount) }}</span></li>@empty<li class="p-8 text-center text-slate-400">—</li>@endforelse</ul></div>
</div>
@endsection
