@extends('layouts.app')
@section('title', 'SMS')
@section('content')
<div class="mb-4 grid grid-cols-2 gap-3 md:grid-cols-4">
    <x-stat :label="__('SMS баланс')" :value="$balance.' '.__('шт')" :tone="$balance > 0 ? 'good' : 'bad'" />
    <x-stat :label="__('Шлюз')" :value="$gateway === 'eskiz' ? 'Eskiz.uz' : __('Тестовый (лог)')" :tone="$gateway === 'eskiz' ? 'good' : null" :hint="$gateway === 'eskiz' ? '' : 'SMS_DRIVER=eskiz'" />
    <x-stat :label="__('Шаблонов')" :value="$templates->count()" />
    <x-stat :label="__('Отправлено')" :value="$messages->where('status', 'sent')->count().' / '.$messages->count()" :hint="__('последние 30')" />
</div>
<div class="grid gap-4 xl:grid-cols-3">
 <div class="space-y-4 xl:col-span-2">
  @can('sms.send')
  <form method="POST" action="{{ route('sms.send') }}" class="card card-body space-y-3" x-data="smsForm()" x-init="est()">@csrf
    <h2 class="text-sm font-semibold">{{ __('Новое сообщение') }}</h2>
    <div class="grid gap-3 sm:grid-cols-2">
        <div><label class="label">{{ __('Шаблон') }}</label>
            <select name="template_id" class="input" x-model="tpl" @change="est()"><option value="">{{ __('Свободный текст') }}</option>@foreach($templates->where('status','approved') as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select></div>
        <div><label class="label">{{ __('Кому') }}</label>
            <select name="type" class="input" x-model="type" @change="est()">@foreach(\App\Services\SmsService::RECIPIENT_TYPES as $k => $v)<option value="{{ $k }}">{{ __($v) }}</option>@endforeach</select></div>
    </div>
    <div x-show="!tpl"><label class="label">{{ __('Текст') }}</label>
        <textarea name="body" rows="4" class="input" x-model="body" @input.debounce.400ms="est()" placeholder="{{ __('Здравствуйте, {ism}! …') }}"></textarea>
        <p class="mt-1 text-xs text-slate-500">{{ __('Переменные: {ism} — имя, {markaz} — центр, {qarz} — долг ученика.') }}</p></div>
    <div class="grid gap-3 sm:grid-cols-3">
        <div><label class="label">{{ __('Группа') }}</label><select name="group_id" class="input" x-model="group" @change="est()"><option value="">{{ __('Все группы') }}</option>@foreach($groups as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></div>
        <label class="mt-6 inline-flex items-center gap-2 text-sm"><input type="hidden" name="debtors" value="0"><input type="checkbox" name="debtors" value="1" x-model="debtors" @change="est()" class="rounded border-slate-300 text-brand-600"> {{ __('Только должники') }}</label>
        <div><label class="label">{{ __('Получатели') }}</label><select name="mode" class="input" x-model="mode" @change="est()"><option value="all">{{ __('Все') }}</option></select></div>
    </div>
    <div class="flex items-center justify-between rounded-lg bg-slate-50 p-3 text-sm dark:bg-slate-800/50">
        <span>{{ __('Получателей') }}: <b x-text="r"></b> · {{ __('SMS') }}: <b x-text="n"></b></span>
        <span :class="n > bal ? 'text-rose-600' : 'text-slate-500'">{{ __('Баланс') }}: <span x-text="bal"></span></span>
    </div>
    <button class="btn-primary" :disabled="!r || n > bal">{{ __('Отправить') }}</button>
  </form>
  @endcan
  <div class="card"><h2 class="border-b p-3 text-sm font-semibold dark:border-slate-800">{{ __('Последние отправленные') }}</h2>
    <ul class="divide-y dark:divide-slate-800">@forelse($messages as $m)
        <li class="p-3 text-sm"><div class="flex flex-wrap items-center gap-2"><span class="text-xs text-slate-500">{{ $m->created_at->format('d.m H:i') }}</span><span class="text-xs">{{ $m->phone }}</span>
            <x-badge :color="['pending'=>'amber','sent'=>'emerald','failed'=>'rose'][$m->status]">{{ $m->status }}</x-badge><span class="text-xs text-slate-400">{{ $m->parts }} SMS</span></div>
            <div class="mt-1 whitespace-pre-line text-slate-700 dark:text-slate-300">{{ $m->body }}</div>@if($m->error)<div class="mt-1 text-xs text-rose-600">{{ $m->error }}</div>@endif</li>
    @empty<li class="p-10 text-center text-slate-400">{{ __('SMS ещё не отправлялись') }}</li>@endforelse</ul></div>
 </div>
 <div class="space-y-4">
  @can('sms.templates')
  <div class="card card-body"><h2 class="mb-2 text-sm font-semibold">{{ __('Автоматизация') }}</h2>
    <form method="POST" action="{{ route('sms.auto') }}" class="space-y-2">@csrf
        <label class="label">{{ __('«Не пришёл» → SMS родителю') }}</label>
        <select name="absence" class="input"><option value="">{{ __('Выключено') }}</option>@foreach($templates as $t)<option value="{{ $t->id }}" @selected($auto['absence'] == $t->id)>{{ $t->name }}</option>@endforeach</select>
        <label class="label">{{ __('Долг → SMS-напоминание (ежедневно 20:00)') }}</label>
        <select name="payment" class="input"><option value="">{{ __('Выключено') }}</option>@foreach($templates as $t)<option value="{{ $t->id }}" @selected($auto['payment'] == $t->id)>{{ $t->name }}</option>@endforeach</select>
        <button class="btn-secondary w-full">{{ __('Сохранить') }}</button></form></div>
  <div class="card card-body"><h2 class="mb-2 text-sm font-semibold">{{ __('Мои шаблоны') }}</h2>
    <ul class="mb-3 divide-y text-sm dark:divide-slate-800">@forelse($templates as $t)<li class="flex items-start justify-between gap-2 py-2"><div><div class="font-medium">{{ $t->name }}</div><div class="text-xs text-slate-500">{{ $t->body }}</div></div>
        <form method="POST" action="{{ route('sms.templates.destroy', $t->id) }}" onsubmit="return confirm('{{ __('Удалить?') }}')">@csrf @method('DELETE')<button class="text-xs text-rose-600">{{ __('удалить') }}</button></form></li>@empty<li class="py-2 text-slate-400">—</li>@endforelse</ul>
    <form method="POST" action="{{ route('sms.templates.store') }}" class="space-y-2">@csrf
        <input name="name" class="input" placeholder="{{ __('Название') }}" required><textarea name="body" rows="3" class="input" placeholder="{{ __('Текст, например: Hurmatli {ism}! …') }}" required></textarea>
        <button class="btn-secondary w-full">{{ __('Добавить шаблон') }}</button></form></div>
  <div class="card card-body"><h2 class="mb-2 text-sm font-semibold">{{ __('Пополнить SMS-баланс') }}</h2>
    <form method="POST" action="{{ route('sms.buy') }}" enctype="multipart/form-data" class="space-y-2">@csrf
        <select name="quantity" class="input">@foreach($packages as $q => $price)<option value="{{ $q }}">{{ $q }} SMS — {{ number_format($price, 0, '.', ' ') }} {{ __('сум') }}</option>@endforeach</select>
        <input type="file" name="receipt" accept=".jpg,.jpeg,.png,.webp,.pdf" class="input"><input name="note" class="input" placeholder="{{ __('Комментарий (необязательно)') }}">
        <button class="btn-secondary w-full">{{ __('Отправить заявку') }}</button></form>
    <ul class="mt-3 space-y-1 text-xs">@foreach($requests as $r)<li class="flex items-center justify-between"><span>{{ $r->created_at->format('d.m') }} · {{ $r->quantity }} SMS · {{ number_format($r->amount, 0, '.', ' ') }}</span>
        <span class="flex items-center gap-2"><x-badge :color="['pending'=>'amber','approved'=>'emerald','rejected'=>'rose'][$r->status]">{{ $r->status }}</x-badge>
        @if($r->status === 'pending' && config('services.sms.self_approve'))<form method="POST" action="{{ route('sms.approve', $r->id) }}">@csrf<button class="text-brand-600">{{ __('подтвердить') }}</button></form>@endif</span></li>@endforeach</ul></div>
  @endcan
 </div>
</div>
<script>
function smsForm(){return{tpl:'',type:'students',mode:'all',group:'',debtors:false,body:'',r:0,n:0,bal:{{ $balance }},
 est(){const f=new FormData();f.append('_token','{{ csrf_token() }}');f.append('type',this.type);f.append('mode',this.mode);if(this.tpl)f.append('template_id',this.tpl);else f.append('body',this.body);if(this.group)f.append('group_id',this.group);f.append('debtors',this.debtors?1:0);
  fetch('{{ route('sms.estimate') }}',{method:'POST',body:f,headers:{'Accept':'application/json'}}).then(r=>r.json()).then(d=>{this.r=d.recipients||0;this.n=d.sms||0;this.bal=d.balance}).catch(()=>{})}}}
</script>
@endsection
