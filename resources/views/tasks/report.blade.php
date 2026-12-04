@extends('layouts.app')
@section('title', __('Отчёт по задачам'))
@section('content')
<div class="card overflow-x-auto"><table class="min-w-full text-sm">
    <thead class="bg-slate-50 dark:bg-slate-800/50"><tr><th class="th">{{ __('Исполнитель') }}</th><th class="th text-right">{{ __('Всего') }}</th><th class="th text-right">{{ __('Выполнено') }}</th><th class="th text-right">{{ __('Открыто') }}</th><th class="th text-right">{{ __('Просрочено') }}</th></tr></thead>
    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">@forelse($rows as $r)<tr><td class="td font-medium">{{ $r['name'] }}</td><td class="td text-right">{{ $r['total'] }}</td><td class="td text-right text-emerald-600">{{ $r['done'] }}</td><td class="td text-right">{{ $r['open'] }}</td><td class="td text-right {{ $r['overdue'] ? 'font-semibold text-rose-600' : '' }}">{{ $r['overdue'] }}</td></tr>
    @empty<tr><td colspan="5" class="px-3 py-8 text-center text-slate-400">—</td></tr>@endforelse</tbody></table></div>
@endsection
