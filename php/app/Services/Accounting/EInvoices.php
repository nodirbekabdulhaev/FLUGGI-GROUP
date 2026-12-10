<?php

namespace App\Services\Accounting;

use App\Exceptions\BusinessRule;
use App\Models\AccInvoice;
use App\Models\AccTransaction;
use App\Support\Audit;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Загрузка выгрузки счёт-фактур из платформы электронных документов (CSV, «;», cp1251 или UTF-8) и привязка принятых к приходам клиентов.
 * Принимаются только подтверждённые; «ожидает подписи» — не считается принятой, пока статус не изменится (повторная загрузка обновляет статусы);
 * отменённые, отказанные и недействительные не засчитываются, а привязка к операции снимается.
 */
final class EInvoices
{
    /** За сколько дней от даты прихода ищем счёт-фактуру (в обе стороны: аванс до счёта и счёт до оплаты). */
    private const WINDOW_DAYS = 366;

    private const LEGAL = ['MCHJ', 'OOO', 'XK', 'NTM', 'QK', 'AJ', 'YATT', 'LLC', 'ООО', 'ЧП', 'МЧЖ', 'ХК', 'АЖ', 'ИП', 'QOSHMA', 'KORXONASI'];

    /** Статус из платформы → ACCEPTED / PENDING / CANCELLED. */
    public static function state(string $status): string
    {
        $s = mb_strtolower($status);
        foreach (['отмен', 'отказ', 'недейств', 'отозв', 'аннул', 'bekor', 'rad'] as $w) {
            if (str_contains($s, $w)) {
                return AccInvoice::CANCELLED;
            }
        }
        if (str_contains($s, 'подтвержд') || str_contains($s, 'tasdiqlan') || str_contains($s, 'принят')) {
            return AccInvoice::ACCEPTED;
        }

        return AccInvoice::PENDING;
    }

    /** «FK-11/26-4 от 27.11.2026» → [номер, дата Y-m-d|null]. */
    public static function splitNumber(string $raw): array
    {
        $raw = trim(preg_replace('/\s+/u', ' ', $raw));
        if (preg_match('/^(.*?)\s*от\s*(\d{2})\.(\d{2})\.(\d{4})$/u', $raw, $m) && checkdate((int) $m[3], (int) $m[2], (int) $m[4])) {
            return [trim($m[1]), $m[4].'-'.$m[3].'-'.$m[2]];
        }

        return [$raw, null];
    }

    /** Название контрагента без кавычек и форм собственности — для сравнения. */
    public static function nameKey(?string $name): string
    {
        $s = mb_strtoupper((string) $name);
        $s = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $s);
        $words = array_filter(explode(' ', $s), fn ($w) => $w !== '' && ! in_array($w, self::LEGAL, true));

        return implode('', $words);
    }

    private static function money(string $v): string
    {
        $v = str_replace([' ', "\u{a0}"], '', trim($v));
        $v = str_replace(',', '.', $v);

        return preg_match('/^-?\d+(\.\d+)?$/', $v) ? (string) BigDecimal::of($v)->toScale(2, RoundingMode::HALF_UP) : '0.00';
    }

    /** Строки файла → список счёт-фактур. @return list<array<string,mixed>> */
    public static function parse(string $content): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1251');
        }
        $h = fopen('php://memory', 'r+');
        fwrite($h, $content);
        rewind($h);
        $header = null;
        $col = [];
        $out = [];
        while (($cells = fgetcsv($h, 0, ';', '"', '')) !== false) {
            if ($cells === [null] || ! array_filter($cells, fn ($c) => trim((string) $c) !== '')) {
                continue;
            }
            if ($header === null) {
                $header = array_map(fn ($c) => mb_strtoupper(str_replace('Ё', 'Е', trim((string) $c))), $cells);
                $find = function (string $needle) use ($header) {
                    foreach ($header as $i => $c) {
                        if (str_starts_with($c, $needle)) {
                            return $i;
                        }
                    }

                    return null;
                };
                $col = ['id' => $find('ID'), 'status' => $find('СТАТУС'), 'number' => $find('СЧЕТ-ФАКТУРА'), 'kind' => $find('ТИП'), 'contract' => $find('ДОГОВОР'),
                    'inn' => $find('ПОКУПАТЕЛЬ (ИНН'), 'name' => $find('ПОКУПАТЕЛЬ (НАИМЕНОВАНИЕ'), 'amount' => $find('СУММА'), 'note' => $find('ПРИМЕЧАНИЕ')];
                if ($col['id'] === null || $col['status'] === null || $col['number'] === null || $col['amount'] === null) {
                    throw new BusinessRule(t('accounting.einvoice.badFile'));
                }

                continue;
            }
            $get = fn (string $k) => $col[$k] === null ? '' : trim((string) ($cells[$col[$k]] ?? ''));
            if ($get('id') === '' || $get('number') === '') {
                continue;
            }
            [$number, $date] = self::splitNumber($get('number'));
            $out[] = ['external_id' => mb_substr($get('id'), 0, 64), 'number' => mb_substr($number, 0, 128), 'invoice_date' => $date, 'kind' => mb_substr($get('kind'), 0, 64) ?: null,
                'status' => mb_substr($get('status'), 0, 128), 'state' => self::state($get('status')), 'contract' => mb_substr($get('contract'), 0, 191) ?: null,
                'buyer_inn' => mb_substr($get('inn'), 0, 32) ?: null, 'buyer_name' => mb_substr($get('name'), 0, 255) ?: null,
                'amount' => self::money($get('amount')), 'note' => mb_substr($get('note'), 0, 255) ?: null];
        }
        fclose($h);
        if (! $out) {
            throw new BusinessRule(t('accounting.einvoice.empty'));
        }

        return $out;
    }

    /** @return array{added:int,updated:int,matched:int,released:int} */
    public static function import(UploadedFile $file): array
    {
        $rows = self::parse((string) file_get_contents((string) $file->getRealPath()));

        return DB::transaction(function () use ($rows) {
            $added = $updated = $released = 0;
            foreach ($rows as $r) {
                $inv = AccInvoice::where('external_id', $r['external_id'])->lockForUpdate()->first();
                if (! $inv) {
                    AccInvoice::create($r);
                    $added++;

                    continue;
                }
                $inv->fill($r);
                if ($inv->isDirty()) {
                    $updated++;
                }
                $inv->save();
                if ($inv->state !== AccInvoice::ACCEPTED && $inv->transaction_id) {
                    self::release($inv);
                    $released++;
                }
            }
            $matched = self::match();
            Audit::log('accounting.invoice.import', 'acc_invoice', null, ['added' => ['old' => null, 'new' => $added], 'updated' => ['old' => null, 'new' => $updated], 'matched' => ['old' => null, 'new' => $matched]]);

            return compact('added', 'updated', 'matched', 'released');
        });
    }

    /** Снимает привязку: у прихода очищается счёт-фактура (если она именно эта). */
    private static function release(AccInvoice $inv): void
    {
        $tx = AccTransaction::lockForUpdate()->find($inv->transaction_id);
        if ($tx && $tx->invoice_number === $inv->number) {
            $tx->forceFill(['invoice_number' => null, 'invoice_date' => null])->save();
            Audit::log('accounting.operation.invoice', 'acc_transaction', $tx->id, ['invoice_number' => ['old' => $inv->number, 'new' => null]]);
        }
        $inv->forceFill(['transaction_id' => null])->save();
    }

    /**
     * Принятые счёт-фактуры без пары → приходы от клиентов без счёт-фактуры: та же сумма, то же название клиента, дата в пределах года.
     * Каждый приход и каждая счёт-фактура используются один раз; при нескольких подходящих берётся ближайший по дате.
     */
    public static function match(): int
    {
        $invoices = AccInvoice::where('state', AccInvoice::ACCEPTED)->whereNull('transaction_id')->whereNotNull('invoice_date')->orderBy('invoice_date')->get();
        if ($invoices->isEmpty()) {
            return 0;
        }
        $ops = AccTransaction::query()->where('direction', 'IN')->where('category', 'CLIENT_PAYMENT')->whereNull('invoice_date')
            ->whereNotIn('id', AccInvoice::whereNotNull('transaction_id')->select('transaction_id'))->get()
            ->map(fn ($o) => ['row' => $o, 'key' => self::nameKey($o->counterparty), 'amount' => (string) BigDecimal::of((string) $o->amount)->toScale(2)]);
        $used = [];
        $n = 0;
        foreach ($invoices as $inv) {
            $key = self::nameKey($inv->buyer_name);
            if (strlen($key) < 3) {
                continue;
            }
            $best = null;
            $bestDiff = PHP_INT_MAX;
            foreach ($ops as $i => $o) {
                if (isset($used[$i]) || $o['amount'] !== (string) $inv->amount || strlen($o['key']) < 3) {
                    continue;
                }
                if ($o['key'] !== $key && ! str_contains($o['key'], $key) && ! str_contains($key, $o['key'])) {
                    continue;
                }
                $diff = abs($o['row']->date->diffInDays($inv->invoice_date));
                if ($diff <= self::WINDOW_DAYS && $diff < $bestDiff) {
                    $best = $i;
                    $bestDiff = $diff;
                }
            }
            if ($best === null) {
                continue;
            }
            $used[$best] = true;
            $tx = $ops[$best]['row'];
            $tx->forceFill(['invoice_number' => $inv->number, 'invoice_date' => $inv->invoice_date->toDateString()])->save();
            $inv->forceFill(['transaction_id' => $tx->id])->save();
            Audit::log('accounting.operation.invoice', 'acc_transaction', $tx->id, ['invoice_number' => ['old' => null, 'new' => $inv->number], 'invoice_date' => ['old' => null, 'new' => $inv->invoice_date->toDateString()]]);
            $n++;
        }

        return $n;
    }

    /** Фильтр списка: state, year, q. */
    public static function query(array $f)
    {
        $q = AccInvoice::query()->with('transaction');
        if (in_array($f['state'] ?? '', [AccInvoice::ACCEPTED, AccInvoice::PENDING, AccInvoice::CANCELLED], true)) {
            $q->where('state', $f['state']);
        }
        if (! empty($f['year'])) {
            $q->whereYear('invoice_date', (int) $f['year']);
        }
        if (! empty($f['q'])) {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $f['q']).'%';
            $q->where(fn ($w) => $w->where('number', 'like', $like)->orWhere('buyer_name', 'like', $like)->orWhere('buyer_inn', 'like', $like));
        }

        return $q->orderByDesc('invoice_date')->orderByDesc('number');
    }

    /** Итоги по статусам для выбранного года. @return array<string,array{count:int,sum:string}> */
    public static function stats(?int $year): array
    {
        $out = [];
        foreach ([AccInvoice::ACCEPTED, AccInvoice::PENDING, AccInvoice::CANCELLED] as $s) {
            $q = AccInvoice::where('state', $s);
            if ($year) {
                $q->whereYear('invoice_date', $year);
            }
            $out[$s] = ['count' => (clone $q)->count(), 'sum' => (string) BigDecimal::of((string) ((clone $q)->sum('amount') ?? 0))->toScale(2)];
        }

        return $out;
    }
}
