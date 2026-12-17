@extends('layouts.guest')
@section('title', t('auth.title', ['app' => brand()->name()]))
@section('content')
    <div class="card relative overflow-hidden p-6 sm:p-8">
        {{-- Мягкие пастельные пятна за формой --}}
        <div class="pointer-events-none absolute -right-16 -top-20 size-48 rounded-full bg-periwinkle-soft blur-2xl" aria-hidden="true"></div>
        <div class="pointer-events-none absolute -bottom-24 -left-16 size-48 rounded-full bg-sky-soft blur-2xl" aria-hidden="true"></div>
        <div class="relative">
            <div class="mb-6 flex flex-col items-center text-center">
                <img src="{{ brand()->logo() }}" alt="" class="mb-4 size-14 rounded-2xl shadow-soft ring-4 ring-white">
                <h1 class="text-xl font-semibold tracking-tight">{{ t('auth.title', ['app' => brand()->name()]) }}</h1>
                <p class="mt-1 text-sm text-muted-foreground">{{ t('auth.subtitle') }}</p>
            </div>
            <form method="POST" action="{{ route('login') }}" class="space-y-4 login-form" x-data="loginAnim()" x-on:submit.prevent="submit($el)" :class="{ 'is-busy': phase !== 'idle' }" novalidate>
                @csrf
                <x-field name="email" type="email" :label="t('auth.email')" autocomplete="username" autofocus required />
                <x-field name="password" type="password" :label="t('auth.password')" autocomplete="current-password" required />
                <p class="error" x-show="error" x-text="error" x-cloak></p>
                <button type="submit" class="btn btn-primary h-11 w-full" :disabled="phase !== 'idle'">{{ t('auth.submit') }}</button>
                <p class="text-center text-xs text-muted-foreground">{{ t('auth.forgot') }}</p>
                {{-- Анимация проверки: точки пароля пульсируют, после успеха собираются в галочку --}}
                <div class="login-anim" x-show="phase !== 'idle'" x-cloak aria-hidden="true">
                    <div class="login-dots" :class="phase">
                        <template x-for="i in dots" :key="i"><span class="login-dot" :style="`--i:${i}; --n:${dots}`"></span></template>
                    </div>
                    <svg class="login-check" :class="{ on: phase === 'ok' }" viewBox="0 0 52 52"><path d="M14 27l8 8 16-18" fill="none" stroke="currentColor" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </div>
            </form>
        </div>
    </div>
    <nav class="mt-5 flex justify-center" aria-label="{{ t('auth.language') }}">
        <div class="segmented">
            @foreach (\App\Support\Lang::LOCALES as $loc)
                <a href="?lang={{ $loc }}" @if (app()->getLocale() === $loc) aria-current="page" @endif>{{ t('common.languages.'.$loc) }}</a>
            @endforeach
        </div>
    </nav>
@endsection
@push('scripts')
<script>
    function loginAnim() {
        return {
            phase: 'idle', dots: 8, error: '',
            async submit(form) {
                const data = new FormData(form);
                this.error = '';
                this.dots = Math.min(12, Math.max(6, String(data.get('password') || '').length));
                this.phase = 'wait';
                const started = Date.now();
                let res;
                try {
                    res = await fetch(form.action, { method: 'POST', body: data, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
                } catch (e) { return form.submit(); }
                if (res.ok) {
                    const { redirect } = await res.json();
                    // дать анимации ожидания отыграть хотя бы один цикл
                    await new Promise(r => setTimeout(r, Math.max(0, 700 - (Date.now() - started))));
                    this.phase = 'ok';
                    setTimeout(() => form.closest('.card').classList.add('login-leave'), 900);
                    setTimeout(() => { window.location.href = redirect; }, 1250);
                    return;
                }
                if (res.status === 422) {
                    const j = await res.json();
                    this.error = Object.values(j.errors || {})[0]?.[0] || j.message || '';
                } else if (res.status === 419) { return window.location.reload(); }
                else { this.error = res.statusText || 'Error'; }
                this.phase = 'idle';
                const card = form.closest('.card');
                card.classList.remove('login-shake'); void card.offsetWidth; card.classList.add('login-shake');
            },
        };
    }
</script>
@endpush
