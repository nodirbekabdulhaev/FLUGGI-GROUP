<?php

namespace App\Services\Accounting;

use App\Models\AccInvoice;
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

    /** Названия, у которых известен ИНН, для поиска по ИНН: [название, …]. @return list<string> */
    public static function namesByInn(string $inn): array
    {
        $out = AccInvoice::where('buyer_inn', 'like', '%'.$inn.'%')->whereNotNull('buyer_name')->distinct()->pluck('buyer_name')->all();
        foreach (Client::where('requisites->inn', 'like', '%'.$inn.'%')->pluck('name') as $n) {
            $out[] = $n;
        }

        return array_values(array_unique(array_filter($out)));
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
