@extends('layouts.app')
@section('title', __('Импорт учеников'))
@section('content')
<div class="grid gap-4 lg:grid-cols-3">
<form method="POST" action="{{ route('students.import.preview') }}" enctype="multipart/form-data" class="card card-body space-y-3">@csrf
    <p class="text-sm text-slate-600">{{ __('Файл CSV (UTF-8). Из Excel: «Сохранить как → CSV UTF-8». До 2000 строк.') }}</p>
    <a href="{{ route('students.import.template') }}" class="link text-sm">⬇ {{ __('Скачать шаблон') }}</a>
    <div><label class="label">{{ __('Филиал') }}</label><select name="branch_id" class="input">@foreach($branches as $id => $n)<option value="{{ $id }}" @selected(($branchId ?? null) == $id)>{{ $n }}</option>@endforeach</select></div>
    <div><label class="label">{{ __('Файл') }}</label><input type="file" name="file" accept=".csv,.txt" class="input" required>@error('file')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror</div>
    <button class="btn-primary">{{ __('Проверить') }}</button>
</form>
@if($preview)
<div class="card lg:col-span-2">
    <div class="flex flex-wrap items-center gap-3 border-b p-3 text-sm dark:border-slate-800">
        <span>✅ {{ __('Готово к импорту') }}: <b>{{ $preview['valid'] }}</b></span><span>⚠ {{ __('С ошибками') }}: <b>{{ count($preview['errors']) }}</b></span><span>{{ __('Дублей') }}: <b>{{ $preview['duplicates'] }}</b></span>
        @if($preview['valid'] > 0)<form method="POST" action="{{ route('students.import.commit') }}" class="ml-auto">@csrf<input type="hidden" name="token" value="{{ $token }}"><input type="hidden" name="branch_id" value="{{ $branchId }}"><button class="btn-primary btn-sm">{{ __('Импортировать') }} ({{ $preview['valid'] }})</button></form>@endif
    </div>
    <div class="overflow-x-auto"><table class="w-full text-sm"><thead><tr class="text-left text-xs text-slate-500"><th class="p-2">#</th><th class="p-2">{{ __('Имя') }}</th><th class="p-2">{{ __('Телефон') }}</th><th class="p-2">{{ __('Статус') }}</th></tr></thead><tbody>
    @foreach($preview['rows'] as $n => $r)<tr class="border-t dark:border-slate-800"><td class="p-2">{{ $n }}</td><td class="p-2">{{ $r['first_name'] }} {{ $r['last_name'] ?? '' }}</td><td class="p-2">{{ $r['phone'] ?? '' }}</td>
        <td class="p-2">@if(isset($preview['errors'][$n]))<span class="text-rose-600">{{ implode('; ', $preview['errors'][$n]) }}</span>@else<span class="text-emerald-600">OK</span>@endif</td></tr>@endforeach
    @if(isset($preview['errors'][0]))<tr><td colspan="4" class="p-3 text-rose-600">{{ implode('; ', $preview['errors'][0]) }}</td></tr>@endif
    </tbody></table></div>
</div>
@endif
</div>
@endsection
