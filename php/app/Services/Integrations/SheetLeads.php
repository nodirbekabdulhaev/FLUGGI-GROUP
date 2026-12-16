<?php

namespace App\Services\Integrations;

use App\Exceptions\BusinessRule;
use App\Models\LeadSource;
use App\Models\Setting;
use App\Models\SheetLeadImport;
use App\Models\Todo;
use App\Models\User;
use App\Services\Notifications\Notifier;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Лиды из Google Sheets: агент каждое утро добавляет строки со статусом «Yangi», CRM забирает их через Google Sheets API
 * (сервисный аккаунт с правом редактирования: после импорта в колонке «Holat» ставится «CRMga o‘tdi»), создаёт лиды и делит поровну между выбранными менеджерами.
 * Телефон — ключ дубля: строка, уже попавшая в CRM (или совпавшая с открытым лидом), второй раз не создаётся.
 */
final class SheetLeads
{
    public const SETTINGS_KEY = 'sheetLeads';

    public const SOURCE_CODE = 'GOOGLE_SHEETS';

    public const NEW_STATUS = 'yangi';

    public const DONE_STATUS = 'CRMga o‘tdi';

    public const DUPLICATE_STATUS = 'CRMda bor';

    /** Не больше строк за один запуск (время запроса на виртуальном хостинге). */
    public const MAX_PER_RUN = 200;

    public static function settings(): array
    {
        $v = Setting::find(self::SETTINGS_KEY)?->value;
        $v = is_array($v) ? $v : [];

        return [
            'enabled' => (bool) ($v['enabled'] ?? false),
            'spreadsheetId' => (string) ($v['spreadsheetId'] ?? ''),
            'sheet' => (string) ($v['sheet'] ?? 'Kompaniyalar'),
            'managerIds' => array_values(array_filter((array) ($v['managerIds'] ?? []), 'is_string')),
            'last' => is_array($v['last'] ?? null) ? $v['last'] : null,
        ];
    }

    public static function saveSettings(array $in, string $userId): array
    {
        $cur = self::settings();
        $value = [
            'enabled' => (bool) ($in['enabled'] ?? false),
            'spreadsheetId' => self::spreadsheetId((string) ($in['spreadsheetId'] ?? '')),
            'sheet' => trim((string) ($in['sheet'] ?? '')) ?: 'Kompaniyalar',
            'managerIds' => array_values(array_unique($in['managerIds'] ?? [])),
            'last' => $cur['last'],
        ];
        Setting::updateOrCreate(['key' => self::SETTINGS_KEY], ['value' => $value, 'updated_by_id' => $userId]);

        return self::settings();
    }

    /** ID таблицы из ссылки https://docs.google.com/spreadsheets/d/<id>/edit или из самого ID. */
    public static function spreadsheetId(string $v): string
    {
        $v = trim($v);
        if (preg_match('#/spreadsheets/d/([A-Za-z0-9_-]+)#', $v, $m)) {
            return $m[1];
        }

        return preg_match('/^[A-Za-z0-9_-]{20,}$/', $v) ? $v : '';
    }

    /** @return array{client_email:string,private_key:string}|null */
    public static function credentials(): ?array
    {
        $file = (string) config('fluggi.google.service_account_file');
        if ($file === '') {
            return null;
        }
        $path = str_starts_with($file, '/') ? $file : base_path($file);
        $json = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return is_array($json) && ! empty($json['client_email']) && ! empty($json['private_key']) ? $json : null;
    }

    public static function serviceEmail(): ?string
    {
        return self::credentials()['client_email'] ?? null;
    }

    private static function b64(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    private static function token(array $cred): string
    {
        return Cache::remember('google-sheets-token', now()->addMinutes(50), function () use ($cred) {
            $now = time();
            $unsigned = self::b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.self::b64(json_encode([
                'iss' => $cred['client_email'], 'scope' => 'https://www.googleapis.com/auth/spreadsheets',
                'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600,
            ]));
            if (! openssl_sign($unsigned, $sig, $cred['private_key'], OPENSSL_ALGO_SHA256)) {
                throw new BusinessRule(t('sheetLeads.errors.key'));
            }
            $r = Http::timeout(20)->asForm()->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $unsigned.'.'.self::b64($sig),
            ]);
            if (! $r->ok() || ! $r->json('access_token')) {
                throw new BusinessRule(t('sheetLeads.errors.auth'));
            }

            return (string) $r->json('access_token');
        });
    }

    /** @return list<list<string>> */
    private static function fetchRows(array $s): array
    {
        $cred = self::credentials();
        if (! $cred) {
            throw new BusinessRule(t('sheetLeads.errors.noKey'));
        }
        $r = Http::timeout(30)->withToken(self::token($cred))->get('https://sheets.googleapis.com/v4/spreadsheets/'.$s['spreadsheetId'].'/values/'.rawurlencode($s['sheet'].'!A1:Z3000'));
        if ($r->status() === 401) {
            Cache::forget('google-sheets-token');
        }
        if (! $r->ok()) {
            throw new BusinessRule($r->status() === 403 || $r->status() === 404 ? t('sheetLeads.errors.access', ['email' => $cred['client_email']]) : t('sheetLeads.errors.http', ['code' => $r->status()]));
        }

        return $r->json('values') ?? [];
    }

    /** Колонки по заголовкам первой строки (регистр не важен): Kompaniya, Telefon, Holat, Taklif, Sabab, Xabar, Soha, Sayt, Xarita, Sana, Izoh. */
    private static function parse(array $rows): array
    {
        $head = array_map(fn ($h) => mb_strtolower(trim((string) $h)), $rows[0] ?? []);
        $out = [];
        foreach (array_slice($rows, 1) as $i => $row) {
            $get = fn (string $k) => trim((string) ($row[array_search($k, $head, true)] ?? ''));
            if (! in_array('kompaniya', $head, true) || ! in_array('telefon', $head, true)) {
                throw new BusinessRule(t('sheetLeads.errors.columns'));
            }
            $out[] = ['row' => $i + 2, 'company' => $get('kompaniya'), 'phone' => $get('telefon'), 'status' => mb_strtolower($get('holat')),
                'offer' => $get('taklif'), 'reason' => $get('sabab'), 'message' => $get('xabar'), 'field' => $get('soha'), 'site' => $get('sayt'),
                'map' => $get('xarita'), 'date' => $get('sana'), 'note' => $get('izoh')];
        }

        return $out;
    }

    private static function comment(array $r): string
    {
        $lines = array_filter([
            t('sheetLeads.c.offer').': '.$r['offer'], t('sheetLeads.c.reason').': '.$r['reason'], t('sheetLeads.c.field').': '.$r['field'],
            $r['site'] !== '' ? t('sheetLeads.c.site').': '.$r['site'] : null, $r['map'] !== '' ? t('sheetLeads.c.map').': '.$r['map'] : null,
            $r['date'] !== '' ? t('sheetLeads.c.date').': '.$r['date'] : null, $r['note'] !== '' ? t('sheetLeads.c.note').': '.$r['note'] : null,
        ], fn ($l) => ! str_ends_with($l, ': '));

        return implode("\n", $lines).($r['message'] !== '' ? "\n\n".t('sheetLeads.c.message').":\n".$r['message'] : '');
    }

    private static function source(): void
    {
        if (! LeadSource::where('code', self::SOURCE_CODE)->exists()) {
            LeadSource::create(['code' => self::SOURCE_CODE, 'name_ru' => 'Google Таблица (агент)', 'name_uz' => 'Google jadval (agent)', 'name_en' => 'Google Sheet (agent)', 'is_active' => true, 'sort' => 110]);
        }
    }

    /** Менеджеры для раздачи: выбранные в настройках (активные МОП/РОП), если не выбраны — все активные менеджеры. */
    public static function managers(array $ids): array
    {
        $q = User::where('status', 'ACTIVE')->whereHas('role', fn ($q) => $q->whereIn('code', ['MANAGER', 'ROP']));
        if ($ids) {
            $q->whereIn('id', $ids);
        } else {
            $q->whereHas('role', fn ($q) => $q->where('code', 'MANAGER'));
        }

        return $q->orderBy('full_name')->pluck('id')->all();
    }

    /**
     * Забрать новые строки и создать лиды.
     *
     * @return array{created:int,skipped:int,invalid:int,perManager:array<string,int>}
     */
    public static function run(bool $force = false): array
    {
        $s = self::settings();
        if (! $force && ! $s['enabled']) {
            return ['created' => 0, 'skipped' => 0, 'invalid' => 0, 'perManager' => []];
        }
        $marks = [];
        try {
            if ($s['spreadsheetId'] === '') {
                throw new BusinessRule(t('sheetLeads.errors.noSheet'));
            }
            $managers = self::managers($s['managerIds']);
            if (! $managers) {
                throw new BusinessRule(t('sheetLeads.errors.noManagers'));
            }
            $result = self::import(self::parse(self::fetchRows($s)), $managers, $marks);
            $result['marked'] = self::mark($s, $marks);
            $last = ['at' => now()->toIso8601String(), 'error' => null] + $result;
        } catch (BusinessRule $e) {
            $last = ['at' => now()->toIso8601String(), 'error' => $e->getMessage(), 'created' => 0, 'skipped' => 0, 'invalid' => 0, 'perManager' => []];
        }
        $row = Setting::firstOrNew(['key' => self::SETTINGS_KEY]);
        $row->value = ['last' => $last] + (is_array($row->value) ? $row->value : []);
        $row->save();
        if ($last['error'] && $force) {
            throw new BusinessRule($last['error']);
        }

        return $last;
    }

    /**
     * Статус в колонке Holat у обработанных строк. Нет права редактирования — лиды уже созданы, защита от повторов работает по телефону,
     * поэтому ошибка записи не ломает импорт и не показывается как провал.
     */
    private static function mark(array $s, array $marks): bool
    {
        if (! $marks) {
            return true;
        }
        try {
            $col = self::statusColumn($s);
            $data = [];
            foreach ($marks as $row => $text) {
                $data[] = ['range' => $s['sheet'].'!'.$col.$row, 'values' => [[$text]]];
            }
            $r = Http::timeout(30)->withToken(self::token(self::credentials()))
                ->post('https://sheets.googleapis.com/v4/spreadsheets/'.$s['spreadsheetId'].'/values:batchUpdate', ['valueInputOption' => 'RAW', 'data' => $data]);

            return $r->ok();
        } catch (\Throwable) {
            return false;
        }
    }

    private static function statusColumn(array $s): string
    {
        $r = Http::timeout(30)->withToken(self::token(self::credentials()))->get('https://sheets.googleapis.com/v4/spreadsheets/'.$s['spreadsheetId'].'/values/'.rawurlencode($s['sheet'].'!A1:Z1'));
        $i = array_search('holat', array_map(fn ($h) => mb_strtolower(trim((string) $h)), $r->json('values.0') ?? []), true);

        return $i === false ? 'C' : chr(65 + $i);
    }

    /** @param  list<string>  $managers */
    private static function import(array $rows, array $managers, array &$marks): array
    {
        self::source();
        // Сколько лидов из таблицы менеджер уже получил сегодня — раздача выравнивает нагрузку и между запусками
        $load = array_fill_keys($managers, 0);
        foreach (SheetLeadImport::where('outcome', 'created')->where('created_at', '>=', now()->startOfDay())->whereIn('owner_id', $managers)->get() as $i) {
            $load[$i->owner_id]++;
        }
        $created = $skipped = $invalid = 0;
        $per = [];
        foreach ($rows as $r) {
            if ($r['status'] !== self::NEW_STATUS) {
                continue;
            }
            $key = IntakeService::phoneKey($r['phone']);
            if (! $key || $r['company'] === '') {
                $invalid++;

                continue;
            }
            if (SheetLeadImport::where('phone_key', $key)->exists()) {
                continue;
            }
            if ($created + $skipped >= self::MAX_PER_RUN) {
                break;
            }
            if (IntakeService::findDuplicate($r['phone'], null)) {
                SheetLeadImport::create(['phone_key' => $key, 'company' => mb_substr($r['company'], 0, 200), 'outcome' => 'duplicate']);
                $marks[$r['row']] = self::DUPLICATE_STATUS;
                $skipped++;

                continue;
            }
            asort($load);
            $ownerId = array_key_first($load);
            $lead = IntakeService::createInbound([
                'title' => $r['company'], 'companyName' => $r['company'], 'phone' => $r['phone'], 'comment' => self::comment($r),
                'sourceCode' => self::SOURCE_CODE, 'channel' => 'Google Sheets',
            ], $ownerId);
            Todo::create(['title' => t('sheetLeads.todo', ['title' => mb_substr($r['company'], 0, 120)]), 'kind' => 'CALL', 'priority' => 'MEDIUM',
                'owner_id' => $ownerId, 'creator_id' => $ownerId, 'lead_id' => $lead->id, 'due_at' => now()->setTime(18, 0)->max(now()->addHours(2))]);
            SheetLeadImport::create(['phone_key' => $key, 'company' => mb_substr($r['company'], 0, 200), 'lead_id' => $lead->id, 'owner_id' => $ownerId, 'outcome' => 'created']);
            $marks[$r['row']] = self::DONE_STATUS;
            $load[$ownerId]++;
            $per[$ownerId] = ($per[$ownerId] ?? 0) + 1;
            $created++;
        }
        foreach ($per as $uid => $n) {
            Notifier::notify([$uid], 'lead.sheet_batch', fn () => [t('sheetLeads.notify', ['n' => $n]), t('sheetLeads.notifyText')], '/sales/leads');
        }

        return ['created' => $created, 'skipped' => $skipped, 'invalid' => $invalid, 'perManager' => $per];
    }
}
