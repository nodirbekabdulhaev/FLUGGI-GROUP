<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** Eskiz.uz SMS provider (https://documenter.getpostman.com/view/663428/RzfmES4z). Credentials come from .env only. */
class EskizGateway implements SmsGateway
{
    protected const BASE = 'https://notify.eskiz.uz/api';

    public function name(): string
    {
        return 'eskiz';
    }

    protected function token(bool $fresh = false): ?string
    {
        if (! $fresh && ($t = Cache::get('eskiz.token'))) {
            return $t;
        }
        $res = Http::timeout(10)->asForm()->post(self::BASE.'/auth/login', [
            'email' => config('services.eskiz.email'),
            'password' => config('services.eskiz.password'),
        ]);
        $token = $res->json('data.token');
        if ($token) {
            Cache::put('eskiz.token', $token, now()->addDays(25));
        }

        return $token;
    }

    public function send(string $phone, string $text): array
    {
        try {
            $token = $this->token();
            if (! $token) {
                return [false, null, 'Eskiz: не удалось авторизоваться (проверьте ESKIZ_EMAIL / ESKIZ_PASSWORD)'];
            }
            $post = fn (string $t) => Http::timeout(15)->withToken($t)->asForm()->post(self::BASE.'/message/sms/send', [
                'mobile_phone' => ltrim($phone, '+'),
                'message' => $text,
                'from' => config('services.eskiz.from', '4546'),
            ]);
            $res = $post($token);
            if ($res->status() === 401) {
                $res = $post($this->token(true) ?? '');
            }
            if ($res->successful()) {
                return [true, (string) ($res->json('id') ?? $res->json('data.id') ?? ''), null];
            }

            return [false, null, 'Eskiz: '.($res->json('message') ?? 'HTTP '.$res->status())];
        } catch (\Throwable $e) {
            return [false, null, 'Eskiz: '.$e->getMessage()];
        }
    }
}
