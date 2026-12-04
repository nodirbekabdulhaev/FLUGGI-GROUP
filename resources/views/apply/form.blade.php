<!doctype html>
<html lang="{{ app()->getLocale() }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $org->name }}</title><link rel="icon" href="{{ asset('img/logo-64.png') }}"><link rel="stylesheet" href="{{ asset_v('css/app.css') }}"></head>
<body class="min-h-screen bg-slate-50"><div class="mx-auto flex min-h-screen max-w-md flex-col justify-center px-4 py-8">
<div class="mb-5 text-center">@if($hasLogo)<img src="{{ route('apply.logo', $org->slug) }}" alt="" class="mx-auto mb-3 h-16 w-16 rounded-2xl object-contain">@endif<h1 class="text-xl font-semibold">{{ $org->name }}</h1><p class="mt-1 text-sm text-slate-600">{{ $title }}</p></div>
<form method="POST" action="{{ route('apply.submit', $org->slug) }}" class="card card-body space-y-3">@csrf
    <div><label class="label">{{ __('Ваше имя') }}</label><input name="name" value="{{ old('name') }}" class="input" required maxlength="100" autocomplete="name">@error('name')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror</div>
    <div><label class="label">{{ __('Телефон') }}</label><input name="phone" value="{{ old('phone') }}" class="input" type="tel" placeholder="+998 90 123 45 67" required maxlength="32" autocomplete="tel">@error('phone')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror</div>
    @if($askCourse && $courses->isNotEmpty())<div><label class="label">{{ __('Курс') }}</label><select name="course_id" class="input"><option value="">—</option>@foreach($courses as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></div>@endif
    <div><label class="label">{{ __('Комментарий') }} <span class="text-slate-400">· {{ __('необязательно') }}</span></label><textarea name="comment" rows="2" class="input" maxlength="1000">{{ old('comment') }}</textarea></div>
    <div class="hidden" aria-hidden="true"><input name="website" tabindex="-1" autocomplete="off"></div>
    @foreach(['utm_source','utm_medium','utm_campaign','utm_content','utm_term'] as $u)<input type="hidden" name="{{ $u }}" value="{{ request($u) }}">@endforeach
    <button class="btn-primary w-full">{{ __('Отправить') }}</button>
    <p class="text-center text-xs text-slate-500">{{ __('Ваши данные получит только') }} {{ $org->name }}</p>
</form></div></body></html>
