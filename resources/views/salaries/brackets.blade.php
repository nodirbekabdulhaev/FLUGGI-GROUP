@extends('layouts.app')
@section('title', __('Бонусная сетка').': '.$teacher->full_name)
@section('content')
<form method="POST" action="{{ route('salaries.brackets.save', $teacher->id) }}" class="card card-body max-w-xl space-y-3" x-data="{ rows: {{ Js::from($brackets->map(fn($b) => ['from' => $b->from_count, 'to' => $b->to_count, 'amount' => $b->amount])->values()) }} }">@csrf
    <p class="text-sm text-slate-600">{{ __('Фиксированный бонус к зарплате за количество активных учеников преподавателя в диапазоне.') }}</p>
    <template x-for="(r, i) in rows" :key="i"><div class="grid grid-cols-7 items-end gap-2">
        <div class="col-span-2"><label class="label" x-show="i===0">{{ __('От') }}</label><input type="number" min="0" :name="`rows[${i}][from]`" x-model="r.from" class="input" required></div>
        <div class="col-span-2"><label class="label" x-show="i===0">{{ __('До') }}</label><input type="number" min="0" :name="`rows[${i}][to]`" x-model="r.to" class="input" placeholder="∞"></div>
        <div class="col-span-2"><label class="label" x-show="i===0">{{ __('Бонус') }}</label><input type="number" min="0" step="1" :name="`rows[${i}][amount]`" x-model="r.amount" class="input" required></div>
        <button type="button" class="text-slate-400 hover:text-rose-600" @click="rows.splice(i,1)">✕</button></div></template>
    @error('rows')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
    <div class="flex gap-2"><button type="button" class="btn-secondary btn-sm" @click="rows.push({from:'',to:'',amount:''})">+ {{ __('Диапазон') }}</button><button class="btn-primary">{{ __('Сохранить') }}</button></div>
</form>
@endsection
