<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Log;

/** Default driver: nothing leaves the server, messages are only written to the log (dev / demo / tests). */
class LogGateway implements SmsGateway
{
    public function send(string $phone, string $text): array
    {
        Log::info('SMS (log driver)', ['phone' => $phone, 'text' => $text]);

        return [true, 'log-'.uniqid(), null];
    }

    public function name(): string
    {
        return 'log';
    }
}
