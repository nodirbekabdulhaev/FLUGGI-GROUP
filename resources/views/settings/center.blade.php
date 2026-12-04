@extends('layouts.app')
@section('title', __('Параметры центра'))
@section('content')
<form method="POST" action="{{ route('center.update') }}" class="max-w-2xl space-y-4">@csrf @method('PUT')
@foreach($schema as $group => $fields)
<div class="card card-body space-y-3"><h2 class="text-sm font-semibold">{{ __($group) }}</h2>
    @foreach($fields as $key => $def)
        @php $f = str_replace('.', '_', $key); @endphp
        <div>
        @if($def[1] === 'bool')
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="{{ $f }}" value="0"><input type="checkbox" name="{{ $f }}" value="1" @checked($values[$key] === '1' || $values[$key] === true) class="rounded border-slate-300 text-brand-600"> {{ __($def[0]) }}</label>
        @else
            <label class="label">{{ __($def[0]) }}</label>
            @if($def[1] === 'multi')@php $sel = array_filter(explode(',', (string) $values[$key])); $opts = is_callable($def[2]) ? ($def[2])() : $def[2]; @endphp<select name="{{ $f }}[]" multiple class="input h-32">@foreach($opts as $v => $l)<option value="{{ $v }}" @selected(in_array((string) $v, $sel, true))>{{ $l }}</option>@endforeach</select>
            @elseif($def[1] === 'select')<select name="{{ $f }}" class="input">@foreach($def[2] as $v => $l)<option value="{{ $v }}" @selected($values[$key] == $v)>{{ __($l) }}</option>@endforeach</select>
            @else<input name="{{ $f }}" value="{{ $values[$key] }}" type="{{ $def[1] === 'number' ? 'number' : 'text' }}" class="input">@endif
        @endif
        @if(! empty($def[4]))<p class="mt-1 text-xs text-slate-500">{{ __($def[4]) }}</p>@endif
        </div>
    @endforeach
</div>
@endforeach
<button class="btn-primary">{{ __('Сохранить') }}</button>
</form>
@endsection
