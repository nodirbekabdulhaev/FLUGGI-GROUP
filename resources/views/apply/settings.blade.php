@extends('layouts.app')
@section('title', __('Форма заявки (Target)'))
@section('content')
<div class="grid gap-4 xl:grid-cols-3">
<form method="POST" action="{{ route('apply.save') }}" class="card card-body space-y-3 xl:col-span-1">@csrf
    <label class="flex items-center gap-2 text-sm"><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1" @checked($enabled) class="rounded border-slate-300 text-brand-600"> {{ __('Форма включена') }}</label>
    <label class="flex items-center gap-2 text-sm"><input type="hidden" name="ask_course" value="0"><input type="checkbox" name="ask_course" value="1" @checked($askCourse) class="rounded border-slate-300 text-brand-600"> {{ __('Спрашивать курс') }}</label>
    <div><label class="label">{{ __('Заголовок') }}</label><input name="title" value="{{ $title }}" class="input" maxlength="200"></div>
    <div><label class="label">{{ __('Текст после отправки') }}</label><input name="thanks" value="{{ $thanks }}" class="input" maxlength="300"></div>
    <button class="btn-primary">{{ __('Сохранить') }}</button>
    <div class="rounded-lg bg-slate-50 p-3 text-sm dark:bg-slate-800" x-data="{ok:false}"><div class="mb-1 font-medium">{{ __('Ссылка для рекламы') }}</div>
        <code class="block break-all text-xs">{{ $url }}</code>
        <button type="button" class="mt-2 text-xs text-brand-600" @click="navigator.clipboard.writeText('{{ $url }}'); ok=true"><span x-show="!ok">{{ __('Копировать') }}</span><span x-show="ok" x-cloak>✓</span></button>
        <p class="mt-2 text-xs text-slate-500">{{ __('Логотип берётся из «Система → Организация». UTM-метки (?utm_source=…) сохраняются в заявке.') }}</p></div>
</form>
<div class="card xl:col-span-2"><h2 class="border-b p-3 text-sm font-semibold dark:border-slate-800">{{ __('Заявки с формы') }}</h2>
    <ul class="divide-y dark:divide-slate-800">@forelse($leads as $l)<li class="flex flex-wrap items-center gap-2 p-3 text-sm"><a class="link font-medium" href="{{ route('leads.show', $l) }}">{{ $l->full_name }}</a><span>{{ $l->phone }}</span>
        @if($l->course)<x-badge>{{ $l->course->name }}</x-badge>@endif<x-badge :color="$l->status?->color ?? 'slate'">{{ $l->status?->name }}</x-badge><span class="ml-auto text-xs text-slate-400">{{ $l->created_at->format('d.m.Y H:i') }}</span></li>
    @empty<li class="p-10 text-center text-slate-400">{{ __('Пока заявок нет') }}</li>@endforelse</ul></div>
</div>
@endsection
