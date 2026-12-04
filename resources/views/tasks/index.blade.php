@extends('layouts.app')
@section('title', __('Задачи'))
@section('actions')@can('tasks.manage')<a href="{{ route('tasks.report') }}" class="btn-secondary">{{ __('Отчёт') }}</a>@endcan @endsection
@section('content')
<div class="grid gap-4 xl:grid-cols-3">
@can('tasks.manage')
<form method="POST" action="{{ route('tasks.store') }}" class="card card-body space-y-3">@csrf
    <div><label class="label">{{ __('Задача') }}</label><input name="title" class="input" required maxlength="200"></div>
    <div><label class="label">{{ __('Описание') }}</label><textarea name="body" rows="2" class="input" maxlength="2000"></textarea></div>
    <div class="grid grid-cols-2 gap-2"><div><label class="label">{{ __('Исполнитель') }}</label><select name="assignee_id" class="input"><option value="">—</option>@foreach($users as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></div>
    <div><label class="label">{{ __('Срок') }}</label><input type="date" name="due_date" class="input"></div></div>
    <button class="btn-primary">{{ __('Создать') }}</button>
</form>
@endcan
<div class="card @can('tasks.manage') xl:col-span-2 @else xl:col-span-3 @endcan"><ul class="divide-y dark:divide-slate-800">
@forelse($tasks as $t)
    <li class="flex flex-wrap items-center gap-2 p-3 text-sm {{ $t->status === 'done' ? 'opacity-60' : '' }}">
        <form method="POST" action="{{ route('tasks.status', $t->id) }}">@csrf<input type="hidden" name="status" value="{{ $t->status === 'done' ? 'open' : 'done' }}"><button title="{{ __('Отметить') }}">{{ $t->status === 'done' ? '✅' : '⬜' }}</button></form>
        <div class="min-w-0 flex-1"><div class="font-medium {{ $t->status === 'done' ? 'line-through' : '' }}">{{ $t->title }}</div>@if($t->body)<div class="text-xs text-slate-500">{{ $t->body }}</div>@endif</div>
        <span class="text-xs text-slate-500">{{ $t->assignee?->name }}</span>
        @if($t->due_date)<x-badge :color="$t->isOverdue() ? 'rose' : 'slate'">{{ $t->due_date->format('d.m.Y') }}</x-badge>@endif
        @can('tasks.manage')<form method="POST" action="{{ route('tasks.destroy', $t->id) }}" onsubmit="return confirm('{{ __('Удалить?') }}')">@csrf @method('DELETE')<button class="text-slate-400 hover:text-rose-600">✕</button></form>@endcan
    </li>
@empty<li class="p-10 text-center text-slate-400">{{ __('Задач нет') }}</li>@endforelse</ul>
<div class="p-3">{{ $tasks->links() }}</div></div>
</div>
@endsection
