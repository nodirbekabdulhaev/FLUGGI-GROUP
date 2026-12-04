@extends('layouts.app')
@section('title', __('Календарь занятий'))
@section('actions')<a href="{{ route('schedule.index') }}" class="btn-secondary">{{ __('Недельный шаблон') }}</a>@endsection
@section('content')
@php $q = request()->only('room_id', 'teacher_id'); $chip = fn($l) => ['planned' => 'bg-sky-50 text-sky-700 dark:bg-sky-950 dark:text-sky-300', 'held' => 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300', 'cancelled' => 'bg-slate-100 text-slate-400 line-through dark:bg-slate-800'][$l->status] ?? 'bg-slate-100'; @endphp
<div class="mb-4 flex flex-wrap items-center gap-2">
    <div class="flex gap-1">@foreach(['day' => 'День', 'week' => 'Неделя', 'month' => 'Месяц'] as $k => $l)<a href="{{ route('calendar.index', $q + ['view' => $k, 'date' => $date->toDateString()]) }}" class="{{ $view === $k ? 'btn-primary' : 'btn-secondary' }} btn-sm">{{ __($l) }}</a>@endforeach</div>
    <a class="btn-secondary btn-sm" href="{{ route('calendar.index', $q + ['view' => $view, 'date' => $prev->toDateString()]) }}">←</a>
    <a class="btn-secondary btn-sm" href="{{ route('calendar.index', $q + ['view' => $view]) }}">{{ __('Сегодня') }}</a>
    <a class="btn-secondary btn-sm" href="{{ route('calendar.index', $q + ['view' => $view, 'date' => $next->toDateString()]) }}">→</a>
    <b class="text-sm">{{ $view === 'month' ? $date->translatedFormat('F Y') : $from->format('d.m.Y').($from->ne($to) ? ' — '.$to->format('d.m.Y') : '') }}</b>
    <form method="GET" class="ml-auto flex gap-2"><input type="hidden" name="view" value="{{ $view }}"><input type="hidden" name="date" value="{{ $date->toDateString() }}">
        <select name="room_id" class="input !py-1" onchange="this.form.submit()"><option value="">{{ __('Все аудитории') }}</option>@foreach($rooms as $id => $n)<option value="{{ $id }}" @selected(request('room_id') == $id)>{{ $n }}</option>@endforeach</select>
        <select name="teacher_id" class="input !py-1" onchange="this.form.submit()"><option value="">{{ __('Все преподаватели') }}</option>@foreach($teachers as $id => $n)<option value="{{ $id }}" @selected(request('teacher_id') == $id)>{{ $n }}</option>@endforeach</select></form>
</div>

@if($view === 'day')
@php $day = $lessons[$date->toDateString()] ?? collect(); $byRoom = $day->groupBy(fn($l) => $l->room?->name ?? '—'); @endphp
@if($holidays->has($date->toDateString()))<div class="mb-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-800">🎉 {{ $holidays[$date->toDateString()]->name }}</div>@endif
<div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">@forelse($byRoom as $room => $ls)
    <div class="card"><h2 class="border-b p-3 text-sm font-semibold dark:border-slate-800">{{ $room }}</h2><ul class="divide-y dark:divide-slate-800">@foreach($ls as $l)
        <li class="p-3 text-sm"><a href="{{ route('lessons.show', $l) }}" class="link font-medium">{{ substr($l->start_time,0,5) }}–{{ substr($l->end_time,0,5) }} · {{ $l->group?->name }}</a><div class="text-xs text-slate-500">{{ $l->teacher?->full_name }}</div></li>@endforeach</ul></div>
    @empty<div class="card card-body text-center text-slate-400 md:col-span-3">{{ __('Занятий нет') }}</div>@endforelse</div>

@elseif($view === 'week')
<div class="grid gap-2 md:grid-cols-7">@for($d = $from->copy(); $d->lte($to); $d->addDay())
    @php $ls = $lessons[$d->toDateString()] ?? collect(); @endphp
    <div class="card min-h-[8rem] p-2 {{ $d->isToday() ? 'ring-2 ring-brand-500' : '' }}"><div class="mb-1 flex justify-between text-xs"><b>{{ $d->translatedFormat('D d.m') }}</b>@if($holidays->has($d->toDateString()))<span title="{{ $holidays[$d->toDateString()]->name }}">🎉</span>@endif</div>
        @foreach($ls as $l)<a href="{{ route('lessons.show', $l) }}" class="mb-1 block rounded px-1.5 py-1 text-xs {{ $chip($l) }}">{{ substr($l->start_time,0,5) }} {{ $l->group?->name }}<br><span class="opacity-70">{{ $l->room?->name }}</span></a>@endforeach</div>@endfor</div>

@else
<div class="grid grid-cols-7 gap-1 text-xs"><div class="hidden grid-cols-7 md:contents">@foreach(['Пн','Вт','Ср','Чт','Пт','Сб','Вс'] as $w)<div class="p-1 text-center font-semibold text-slate-500">{{ $w }}</div>@endforeach</div>
@for($d = $from->copy(); $d->lte($to); $d->addDay())
    @php $ls = $lessons[$d->toDateString()] ?? collect(); @endphp
    <a href="{{ route('calendar.index', $q + ['view' => 'day', 'date' => $d->toDateString()]) }}" class="card min-h-[4.5rem] p-1.5 {{ $d->month !== $date->month ? 'opacity-40' : '' }} {{ $d->isToday() ? 'ring-2 ring-brand-500' : '' }}">
        <div class="flex justify-between"><b>{{ $d->day }}</b>@if($holidays->has($d->toDateString()))<span>🎉</span>@endif</div>
        @if($ls->count())<div class="mt-1 rounded bg-sky-50 px-1 text-sky-700 dark:bg-sky-950 dark:text-sky-300">{{ $ls->count() }} {{ __('зан.') }}</div>@endif</a>@endfor</div>
@endif
@endsection
