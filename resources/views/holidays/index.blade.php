@extends('layouts.app')
@section('title', __('Праздники и выходные'))
@section('content')
<div class="grid gap-4 xl:grid-cols-3"><div class="space-y-4">
<form method="POST" action="{{ route('holidays.store') }}" class="card card-body space-y-3">@csrf
    <div><label class="label">{{ __('Дата') }}</label><input type="date" name="date" class="input" required></div>
    <div><label class="label">{{ __('Название') }}</label><input name="name" class="input" required maxlength="120"></div>
    <button class="btn-primary">{{ __('Добавить') }}</button>
    <p class="text-xs text-slate-500">{{ __('Запланированные занятия в этот день будут отменены, новые не создаются.') }}</p>
</form>
<form method="POST" action="{{ route('holidays.presets') }}" class="card card-body flex items-end gap-2">@csrf
    <div class="flex-1"><label class="label">{{ __('Праздники Узбекистана (год)') }}</label><input type="number" name="year" value="{{ now()->year }}" class="input"></div><button class="btn-secondary">{{ __('Добавить') }}</button></form></div>
<div class="card xl:col-span-2"><ul class="divide-y dark:divide-slate-800">@forelse($holidays as $h)
    <li class="flex items-center gap-3 p-3 text-sm"><b>{{ $h->date->format('d.m.Y') }}</b><span>{{ $h->name }}</span><form method="POST" action="{{ route('holidays.destroy', $h->id) }}" class="ml-auto" onsubmit="return confirm('{{ __('Удалить?') }}')">@csrf @method('DELETE')<button class="text-slate-400 hover:text-rose-600">✕</button></form></li>
    @empty<li class="p-10 text-center text-slate-400">{{ __('Нет праздников') }}</li>@endforelse</ul></div></div>
@endsection
