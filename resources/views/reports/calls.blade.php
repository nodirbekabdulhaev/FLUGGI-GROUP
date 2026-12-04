@extends('layouts.app')
@section('title', __('Звонки операторов'))
@section('content')
@include('partials.period')
<div class="card overflow-x-auto"><table class="min-w-full text-sm">
    <thead class="bg-slate-50 dark:bg-slate-800/50"><tr><th class="th">{{ __('Оператор') }}</th><th class="th text-right">{{ __('Звонков') }}</th><th class="th text-right">{{ __('Заметок') }}</th><th class="th text-right">{{ __('Лидов обработано') }}</th><th class="th text-right">{{ __('Назначено лидов') }}</th></tr></thead>
    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
    @forelse($rows as $r)<tr><td class="td font-medium">{{ $r['name'] }}</td><td class="td text-right font-semibold">{{ $r['calls'] }}</td><td class="td text-right">{{ $r['notes'] }}</td><td class="td text-right">{{ $r['leads_touched'] }}</td><td class="td text-right">{{ $r['assigned'] }}</td></tr>
    @empty<tr><td colspan="5" class="px-3 py-8 text-center text-slate-400">—</td></tr>@endforelse
    </tbody></table></div>
@endsection
