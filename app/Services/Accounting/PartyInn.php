<?php

namespace App\Services\Accounting;

use App\Models\AccInvoice;
use App\Models\AccTransaction;
use App\Models\Client;

/**
 * ИНН контрагента операции: из назначения платежа («ИНН: 123456789»), иначе по названию — из счёт-фактур и карточек клиентов CRM.
 * Названия сравниваются без кавычек и «MCHJ/OOO/…» (EInvoices::nameKey), карта строится один раз за запрос.
 */
final class PartyInn
{
    /** @var array<string,string>|null */
    private static ?array $map = null;

    public static function forget(): void
    {
        self::$map = null;
    }

    public static function for(?string $name, ?string $description = null): ?string
    {
        if (preg_match('/(?:ИНН|INN|STIR)\s*[:№]?\s*(\d{9}|\d{14})/ui', (string) $description, $m)) {
            return $m[1];
        }
        $key = EInvoices::nameKey((string) $name);

        return $key === '' ? null : (self::map()[$key] ?? null);
    }

    /**
     * Написания контрагентов в операциях, чей ИНН (по счёт-фактурам и карточкам клиентов) содержит $inn: названия сравниваются без кавычек и «MCHJ/OOO».
     *
     * @return list<string>
     */
    public static function counterpartiesByInn(string $inn): array
    {
        $keys = [];
        foreach (AccInvoice::where('buyer_inn', 'like', '%'.$inn.'%')->whereNotNull('buyer_name')->pluck('buyer_name')->merge(Client::where('requisites->inn', 'like', '%'.$inn.'%')->pluck('name')) as $n) {
            $keys[EInvoices::nameKey((string) $n)] = true;
        }
        unset($keys['']);
        if (! $keys) {
            return [];
        }

        return AccTransaction::query()->whereNotNull('counterparty')->distinct()->pluck('counterparty')
            ->filter(fn ($c) => isset($keys[EInvoices::nameKey((string) $c)]))->values()->all();
    }

    private static function map(): array
    {
        if (self::$map === null) {
            self::$map = [];
            foreach (Client::query()->whereNotNull('requisites->inn')->get(['name', 'requisites']) as $c) {
                if (! empty($c->requisites['inn'])) {
                    self::$map[EInvoices::nameKey($c->name)] = (string) $c->requisites['inn'];
                }
            }
            foreach (AccInvoice::query()->whereNotNull('buyer_inn')->where('buyer_inn', '!=', '')->get(['buyer_name', 'buyer_inn']) as $i) {
                self::$map[EInvoices::nameKey((string) $i->buyer_name)] = $i->buyer_inn;
            }
            unset(self::$map['']);
        }

        return self::$map;
    }
}
