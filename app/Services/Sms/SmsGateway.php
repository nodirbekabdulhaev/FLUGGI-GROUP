<?php

namespace App\Services\Sms;

interface SmsGateway
{
    /** @return array{0:bool,1:?string,2:?string} [ok, provider message id, error] */
    public function send(string $phone, string $text): array;

    public function name(): string;
}
