@extends('layouts.app')
@section('title', __('Правила скидок'))
@section('content')
<div class="grid gap-4 xl:grid-cols-3">
<form method="POST" action="{{ route('discounts.store') }}" class="card card-body space-y-3" x-data="{ scope: 'all' }">@csrf
    <div><label class="label">{{ __('Название') }}</label><input name="name" class="input" required maxlength="120"></div>
    <div><label class="label">{{ __('Кому') }}</label><select name="scope" x-model="scope" class="input">@foreach(\App\Models\DiscountRule::SCOPES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
    <div x-show="scope==='group'" x-cloak><label class="label">{{ __('Группы') }}</label><select name="group_ids[]" multiple class="input h-28">@foreach($groups as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></div>
    <div x-show="scope==='students'" x-cloak><label class="label">{{ __('ID учеников через запятую') }}</label><input name="student_ids" class="input"></div>
    <div class="grid grid-cols-2 gap-2"><div><label class="label">{{ __('Тип') }}</label><select name="type" class="input"><option value="percent">%</option><option value="amount">{{ __('Сумма') }}</option></select></div><div><label class="label">{{ __('Размер') }}</label><input name="value" type="number" step="0.01" min="0.01" class="input" required></div></div>
    <div class="grid grid-cols-2 gap-2"><div><label class="label">{{ __('С') }}</label><input type="date" name="active_from" class="input"></div><div><label class="label">{{ __('По') }}</label><input type="date" name="active_to" class="input"></div></div>
    @error('value')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
    <button class="btn-primary">{{ __('Добавить') }}</button>
    <p class="text-xs text-slate-500">{{ __('Применяется при записи ученика в группу. Из подходящих правил берётся наибольшая скидка; прошлые начисления не пересчитываются.') }}</p>
</form>
<div class="card xl:col-span-2"><ul class="divide-y dark:divide-slate-800">@forelse($rules as $r)
    <li class="flex flex-wrap items-center gap-2 p-3 text-sm"><b>{{ $r->name }}</b><x-badge>{{ $r->type === 'percent' ? $r->value.'%' : money($r->value) }}</x-badge><x-badge>{{ __(\App\Models\DiscountRule::SCOPES[$r->scope]) }}</x-badge>
        <span class="text-xs text-slate-500">{{ $r->active_from?->format('d.m.Y') }} {{ $r->active_to ? '— '.$r->active_to->format('d.m.Y') : '' }}</span>
        <form method="POST" action="{{ route('discounts.toggle', $r->id) }}" class="ml-auto">@csrf<button class="btn-secondary btn-sm">{{ $r->is_active ? __('Выключить') : __('Включить') }}</button></form>
        <form method="POST" action="{{ route('discounts.destroy', $r->id) }}" onsubmit="return confirm('{{ __('Удалить?') }}')">@csrf @method('DELETE')<button class="btn-danger btn-sm">✕</button></form></li>
    @empty<li class="p-10 text-center text-slate-400">{{ __('Правил нет') }}</li>@endforelse</ul></div>
</div>
@endsection
