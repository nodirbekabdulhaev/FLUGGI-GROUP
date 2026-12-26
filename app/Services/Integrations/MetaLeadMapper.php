<?php

namespace App\Services\Integrations;

/**
 * Превращает лид из лид-формы Meta (field_data) в заявку CRM. Поля сопоставляются по ключу, а не по порядку.
 * Форма акции «−100$» (ключи telefon_raqami, whatsapp_number, ответы о сайте): название лида — компания, имя контакта, телефон —
 * номер, введённый вручную (+998XXXXXXXXX), WhatsApp отдельно, ответы о сайте — в комментарий. Прочие формы — как раньше.
 */
final class MetaLeadMapper
{
    public const PROMO_CODE = 'PROMO_100';

    public const PROMO_NAME_RU = 'акция −100$';

    /** Поля, которые не попадают в комментарий отдельной строкой. */
    private const SKIP = ['company_name', 'full_name', 'first_name', 'last_name', 'phone_number', 'email', 'telefon_raqami', 'whatsapp_number'];

    /** @return array<string,string> ключ поля → значение (несколько ответов — через запятую) */
    public static function fields(array $lead): array
    {
        $f = [];
        foreach ((array) ($lead['field_data'] ?? []) as $x) {
            if (is_array($x) && isset($x['name'])) {
                $f[(string) $x['name']] = trim(implode(', ', array_map('strval', (array) ($x['values'] ?? []))));
            }
        }

        return $f;
    }

    public static function isPromo(array $lead, array $f): bool
    {
        $text = mb_strtolower((string) ($lead['campaign_name'] ?? '').' '.(string) ($lead['ad_name'] ?? ''));

        return isset($f['telefon_raqami']) || isset($f['whatsapp_number']) || (bool) preg_match('/chegirma|акци[яи]\s*[-−–]?\s*100/u', $text);
    }

    /** +998XXXXXXXXX или null, если номер не похож на узбекский. */
    public static function phone(?string $raw): ?string
    {
        $d = preg_replace('/\D+/', '', (string) $raw);
        if (strlen($d) === 9) {
            $d = '998'.$d;
        }

        return strlen($d) === 12 && str_starts_with($d, '998') ? '+'.$d : null;
    }

    /** Ответ Meta без служебных подчёркиваний: «ha,_bor» → «Ha, bor». */
    private static function clean(string $v): string
    {
        $v = trim((string) preg_replace('/\s+/u', ' ', str_replace('_', ' ', $v)));

        return $v === '' ? '' : mb_strtoupper(mb_substr($v, 0, 1)).mb_substr($v, 1);
    }

    /** Подпись строки комментария по ключу вопроса формы (ключи сверены по смыслу, а не по точному написанию). */
    private static function label(string $key): ?string
    {
        $k = mb_strtolower($key);
        if (str_contains($k, 'havola') || str_contains($k, 'link') || str_contains($k, 'url')) {
            return 'Ссылка на сайт';
        }
        if (str_contains($k, 'bormi')) {
            return 'Есть сайт';
        }
        if (str_contains($k, 'hozirgi')) {
            return 'Тип текущего сайта';
        }
        if (str_contains($k, 'kerak') || str_contains($k, 'qanday_sayt')) {
            return 'Какой сайт нужен';
        }

        return null;
    }

    /**
     * Заявка для IntakeService::intake().
     *
     * @return array<string,mixed>
     */
    public static function map(array $lead, string $leadgenId): array
    {
        $f = self::fields($lead);
        $pick = function (string ...$keys) use ($f) {
            foreach ($keys as $k) {
                if (($f[$k] ?? '') !== '') {
                    return $f[$k];
                }
            }

            return null;
        };
        $name = $pick('full_name') ?? (trim(implode(' ', array_filter([$pick('first_name'), $pick('last_name')]))) ?: null);
        $company = $pick('company_name');
        $s = IntakeService::settings();
        $platform = ($lead['platform'] ?? null) === 'ig' ? 'Instagram' : 'Facebook';
        $base = ['sourceCode' => 'TARGET', 'serviceId' => $s['serviceId'], 'ownerId' => $s['ownerId'], 'teamId' => $s['teamId'], 'channel' => 'Таргет (лид-форма)'];

        if (! self::isPromo($lead, $f)) {
            $extra = [];
            foreach ($f as $k => $val) {
                if (! in_array($k, ['full_name', 'first_name', 'last_name', 'phone_number', 'email', 'company_name'], true) && $val !== '') {
                    $extra[] = $k.': '.$val;
                }
            }

            return $base + [
                'title' => ($company ?? $name ?? 'Лид таргета').' — '.($lead['campaign_name'] ?? 'таргет'), 'contactName' => $name, 'companyName' => $company,
                'phone' => $pick('phone_number'), 'email' => $pick('email'),
                'comment' => implode("\n", array_filter(['Таргет '.$platform, ! empty($lead['campaign_name']) ? 'Кампания: '.$lead['campaign_name'] : null,
                    ! empty($lead['ad_name']) ? 'Объявление: '.$lead['ad_name'] : null, ...$extra, 'Meta leadgen: '.$leadgenId])),
            ];
        }

        // Акция «−100$»: телефон — введённый вручную; неверный — в комментарий, а в телефон идёт WhatsApp, лид помечается на проверку
        $rawPhone = $pick('telefon_raqami', 'phone_number');
        $wa = $pick('whatsapp_number');
        $phone = self::phone($rawPhone);
        $whatsapp = self::phone($wa) ?? $wa;
        $needsCheck = $rawPhone !== null && $phone === null;
        $lines = ['Заявка Meta: '.self::PROMO_NAME_RU];
        $other = [];
        foreach ($f as $k => $val) {
            if (in_array($k, self::SKIP, true) || $val === '') {
                continue;
            }
            $label = self::label($k);
            if ($label) {
                $lines[] = $label.': '.($label === 'Ссылка на сайт' ? $val : self::clean($val));
            } else {
                $other[] = $k.': '.$val;   // новое неизвестное поле — в комментарий как есть
            }
        }
        if ($needsCheck) {
            $lines[] = 'Введён номер: '.$rawPhone;
            $lines[] = '⚠ Номер указан неверно — проверьте перед звонком';
        }
        $lines = [...$lines, ...$other, 'Таргет '.$platform.(! empty($lead['campaign_name']) ? ', кампания: '.$lead['campaign_name'] : '').(! empty($lead['ad_name']) ? ', объявление: '.$lead['ad_name'] : ''), 'Meta leadgen: '.$leadgenId];

        return array_merge($base, [
            'sourceCode' => self::PROMO_CODE, 'channel' => 'Таргет (акция −100$)',
            'title' => $company ?? $name ?? 'Лид Meta — '.self::PROMO_NAME_RU, 'contactName' => $name, 'companyName' => $company,
            'phone' => $phone ?? ($needsCheck ? self::phone($wa) ?? $wa : $whatsapp), 'whatsapp' => $whatsapp, 'email' => $pick('email'),
            'comment' => implode("\n", $lines), 'callWithinMinutes' => 15, 'needsCheck' => $needsCheck,
        ]);
    }
}
