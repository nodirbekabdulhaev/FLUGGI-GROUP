@extends('layouts.app')
@section('title', __('Корзина'))
@section('content')
<p class="mb-3 text-sm text-slate-500">{{ __('Удалённые записи можно восстановить в течение :d дней.', ['d' => $days]) }}</p>
<div class="grid gap-4 lg:grid-cols-2">
@foreach($groups as $key => $g)
<div class="card"><h2 class="border-b p-3 text-sm font-semibold dark:border-slate-800">{{ __($g['label']) }} <span class="text-slate-400">({{ $g['items']->count() }})</span></h2>
    <ul class="divide-y dark:divide-slate-800">@forelse($g['items'] as $it)
        <li class="flex items-center gap-2 p-3 text-sm"><span class="flex-1">{{ $it['name'] }}</span><span class="text-xs text-slate-400">{{ $it['at']->format('d.m.Y H:i') }}</span>
            <form method="POST" action="{{ route('trash.restore', [$key, $it['id']]) }}">@csrf<button class="btn-secondary btn-sm">{{ __('Восстановить') }}</button></form></li>
    @empty<li class="p-6 text-center text-slate-400">—</li>@endforelse</ul></div>
@endforeach
</div>
@endsection
