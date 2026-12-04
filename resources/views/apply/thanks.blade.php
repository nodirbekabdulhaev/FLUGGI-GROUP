<!doctype html>
<html lang="{{ app()->getLocale() }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $org->name }}</title><link rel="stylesheet" href="{{ asset_v('css/app.css') }}"></head>
<body class="min-h-screen bg-slate-50"><div class="mx-auto flex min-h-screen max-w-md flex-col justify-center px-4 text-center">
<div class="card card-body"><div class="mb-2 text-4xl">✅</div><h1 class="text-lg font-semibold">{{ $org->name }}</h1><p class="mt-2 text-slate-600">{{ $text }}</p></div></div></body></html>
