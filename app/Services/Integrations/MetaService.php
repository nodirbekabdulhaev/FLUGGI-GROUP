<?php

namespace App\Services\Integrations;

use App\Exceptions\BusinessRule;
use App\Models\Lead;
use App\Models\Setting;
use App\Models\SocialMessage;
use App\Models\SocialThread;
use App\Models\User;
use App\Models\WebsiteLead;
use App\Services\Notifications\Notifier;
use App\Support\Secrets;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Instagram / Facebook через Meta Graph API:
 *  • Директ → переписка во «Входящих», лид (настройка «из Директа»);
 *  • комментарии → переписка, лид по ключевым словам («цена», «сколько»…);
 *  • лид-формы таргета (leadgen) → лид с источником «Таргет», кампанией и объявлением.
 * Подпись каждого webhook проверяется секретом приложения (X-Hub-Signature-256).
 */
final class MetaService
{
    public const GRAPH_BASE = 'https://graph.facebook.com/v21.0';

    public const HEALTH_KEY = 'meta.health';

    private static function token(): ?string
    {
        return config('fluggi.meta.page_access_token') ?: null;
    }

    private static function graph(string $method, string $path, array $params = [], ?array $body = null): array
    {
        $token = self::token();
        if (! $token) {
            throw new BusinessRule(t('integrations.errors.noPageToken'));
        }
        try {
            $req = Http::timeout(15)->acceptJson();
            $url = self::GRAPH_BASE.'/'.ltrim($path, '/').'?'.http_build_query($params + ['access_token' => $token]);
            $res = $method === 'GET' ? $req->get($url) : ($body !== null ? $req->asJson()->post($url, $body) : $req->post($url));
        } catch (ConnectionException $e) {
            throw new BusinessRule(t('integrations.errors.metaNetwork', ['error' => Secrets::redact($e->getMessage())]));
        }
        $json = $res->json() ?? [];
        if (! $res->successful()) {
            $message = $json['error']['message'] ?? 'HTTP '.$res->status();
            self::health($message);
            throw new BusinessRule('Meta: '.$message);
        }

        return $json;
    }

    private static function health(?string $error): void
    {
        Setting::updateOrCreate(['key' => self::HEALTH_KEY], ['value' => ['at' => now()->toIso8601ZuluString('millisecond'), 'error' => $error]]);
    }

    /** GET-проверка при подключении webhook в кабинете Meta. */
    public static function verify(?string $mode, ?string $token, ?string $challenge): ?string
    {
        $expected = config('fluggi.meta.verify_token');
        if ($mode === 'subscribe' && $expected && is_string($token) && hash_equals((string) $expected, $token) && $challenge) {
            return $challenge;
        }

        return null;
    }

    /** Подпись X-Hub-Signature-256 = sha256 HMAC тела запроса секретом приложения. */
    public static function signatureValid(string $raw, ?string $header): bool
    {
        $secret = config('fluggi.meta.app_secret');
        if (! $secret || ! $header || ! str_starts_with($header, 'sha256=')) {
            return false;
        }

        return hash_equals('sha256='.hash_hmac('sha256', $raw, $secret), $header);
    }

    public static function handle(array $body): void
    {
        $object = $body['object'] ?? null;
        foreach ((array) ($body['entry'] ?? []) as $entry) {
            $ownId = $entry['id'] ?? null;
            foreach ((array) ($entry['messaging'] ?? []) as $m) {
                self::safe(fn () => self::onMessage((array) $m, $ownId, $object));
            }
            foreach ((array) ($entry['changes'] ?? []) as $c) {
                $field = $c['field'] ?? null;
                if ($field === 'comments' || $field === 'feed') {
                    self::safe(fn () => self::onComment((array) ($c['value'] ?? []), $object, $ownId));
                }
                if ($field === 'leadgen') {
                    self::safe(fn () => self::onLeadgen((array) ($c['value'] ?? [])));
                }
            }
        }
        self::health(null);
    }

    /** Ошибка одного события не должна терять остальные. */
    private static function safe(callable $fn): void
    {
        try {
            $fn();
        } catch (Throwable $e) {
            Log::warning('Meta event failed: '.Secrets::redact($e->getMessage()));
            self::health(Secrets::redact($e->getMessage()));
        }
    }

    private static function thread(string $channel, string $peerId, array $peer): SocialThread
    {
        $existing = SocialThread::where('channel', $channel)->where('peer_id', $peerId)->first();
        if ($existing) {
            if ((! empty($peer['username']) && ! $existing->peer_username) || (! empty($peer['name']) && ! $existing->peer_name)) {
                $existing->update([
                    'peer_username' => $existing->peer_username ?? ($peer['username'] ?? null),
                    'peer_name' => $existing->peer_name ?? ($peer['name'] ?? null),
                ]);
                self::syncLead($existing);
            }

            return $existing;
        }
        $settings = IntakeService::settings();
        $ownerId = IntakeService::pickOwner($settings['ownerId'], $settings['teamId']);

        return SocialThread::create([
            'channel' => $channel, 'peer_id' => $peerId, 'peer_name' => $peer['name'] ?? null, 'peer_username' => $peer['username'] ?? null,
            'owner_id' => $ownerId, 'team_id' => User::whereKey($ownerId)->value('team_id'), 'last_message_at' => now(),
        ]);
    }

    private static function addMessage(SocialThread $t, string $direction, string $text, ?string $externalId, ?string $mediaId, CarbonImmutable $at): ?SocialMessage
    {
        if ($externalId && SocialMessage::where('external_id', $externalId)->exists()) {
            return null;
        }
        $msg = SocialMessage::create(['thread_id' => $t->id, 'direction' => $direction, 'text' => mb_substr($text, 0, 4000),
            'external_id' => $externalId, 'media_id' => $mediaId, 'created_at' => $at]);
        $t->last_message_at = $at;
        if ($direction === 'IN') {
            $t->unread = $t->unread + 1;
        }
        $t->save();

        return $msg;
    }

    /** Лид из переписки: дубль ищется по Instagram; ссылка лида сохраняется в переписке. */
    private static function leadFor(SocialThread $t, string $text, string $channel): void
    {
        if ($t->lead_id) {
            return;
        }
        $settings = IntakeService::settings();
        $who = $t->peer_username ? '@'.$t->peer_username : ($t->peer_name ?? 'Instagram');
        $res = IntakeService::intake([
            'title' => $who.' — '.$channel,
            'contactName' => $t->peer_name ?? $t->peer_username,
            'instagram' => $t->peer_username,
            'comment' => $channel.': '.$text,
            'sourceCode' => 'INSTAGRAM',
            'serviceId' => $settings['serviceId'],
            'ownerId' => $t->owner_id,
            'channel' => $channel,
        ]);
        $t->update(['lead_id' => $res['leadId']]);
    }

    private static function onMessage(array $m, ?string $ownId, ?string $object): void
    {
        $message = $m['message'] ?? null;
        $sender = $m['sender']['id'] ?? null;
        $text = $message['text'] ?? (! empty($message['attachments']) ? '[вложение]' : null);
        if (! $message || ! $text || ! $sender) {
            return;
        }
        $echo = ! empty($message['is_echo']) || ($ownId !== null && $sender === $ownId);
        $peerId = $echo ? ($m['recipient']['id'] ?? null) : $sender;
        if (! $peerId) {
            return;
        }
        // Имя и @username подтягиваются, пока их нет (в том числе если переписку начали мы — первым пришло наше сообщение)
        $known = SocialThread::where('channel', 'INSTAGRAM_DM')->where('peer_id', (string) $peerId)->first();
        $profile = $known && ($known->peer_username || $known->peer_name) ? [] : self::profile((string) $peerId, $object);
        $t = self::thread('INSTAGRAM_DM', (string) $peerId, $profile);
        $at = isset($m['timestamp']) ? CarbonImmutable::createFromTimestampMsUTC((int) $m['timestamp']) : CarbonImmutable::now('UTC');
        $msg = self::addMessage($t, $echo ? 'OUT' : 'IN', $text, $message['mid'] ?? null, null, $at);
        if (! $msg || $echo) {
            return;
        }
        if (IntakeService::settings()['autoLeadFromDirect']) {
            self::leadFor($t, $text, 'Директ Instagram');
        }
        $who = $t->peer_username ? '@'.$t->peer_username : $t->peer_name;
        Notifier::notify([$t->owner_id], 'social.message', fn () => [t('inbox.notify.direct', ['who' => $who ?? t('inbox.notify.message')]), mb_substr($text, 0, 300)], '/inbox?thread='.$t->id);
    }

    /** Дозагрузить имя и @username собеседника у переписки, где их нет (для Директа); true — что-то нашли. */
    public static function refreshIdentity(SocialThread $t): bool
    {
        if ($t->channel !== 'INSTAGRAM_DM' || $t->peer_username || $t->peer_name) {
            return false;
        }
        $p = self::profile($t->peer_id, 'instagram');
        if (empty($p['username']) && empty($p['name'])) {
            return false;
        }
        $t->update(['peer_username' => $p['username'] ?? null, 'peer_name' => $p['name'] ?? null]);
        self::syncLead($t);

        return true;
    }

    /** Лид из переписки получает имя и Instagram собеседника, как только они стали известны (заглушка в названии заменяется). */
    private static function syncLead(SocialThread $t): void
    {
        $lead = $t->lead_id ? Lead::find($t->lead_id) : null;
        if (! $lead) {
            return;
        }
        $who = $t->peer_username ? '@'.$t->peer_username : $t->peer_name;
        $title = (string) $lead->title;
        foreach (['Instagram', $t->peer_id] as $placeholder) {
            if ($who && str_starts_with($title, $placeholder.' — ')) {
                $title = $who.mb_substr($title, mb_strlen($placeholder));
            }
        }
        $lead->update(array_filter([
            'contact_name' => $lead->contact_name ?: ($t->peer_name ?? $t->peer_username),
            'instagram' => $lead->instagram ?: $t->peer_username,
            'title' => $title !== $lead->title ? mb_substr($title, 0, 200) : null,
        ]));
    }

    /** Имя и username собеседника (Instagram User Profile API); без токена — пусто. */
    private static function profile(string $id, ?string $object): array
    {
        if ($object !== 'instagram' || ! self::token()) {
            return [];
        }
        try {
            $p = self::graph('GET', $id, ['fields' => 'name,username']);

            return ['name' => $p['name'] ?? null, 'username' => $p['username'] ?? null];
        } catch (Throwable) {
            return [];
        }
    }

    private static function onComment(array $v, ?string $object, ?string $ownId = null): void
    {
        $from = (array) ($v['from'] ?? []);
        $commentId = $v['id'] ?? $v['comment_id'] ?? null;
        $text = $v['text'] ?? $v['message'] ?? null;
        if (empty($from['id']) || ! $commentId || ! $text) {
            return;
        }
        if ($object === 'page' && ($v['item'] ?? null) !== 'comment') {
            return;
        }
        if (! empty($v['verb']) && $v['verb'] !== 'add') {
            return;
        }
        // Комментарий от нашего же аккаунта (ответ из CRM или из приложения) — не новый собеседник и не лид:
        // ответ из CRM уже сохранён; ответ из приложения кладём исходящим в переписку родительского комментария.
        if (SocialMessage::where('external_id', (string) $commentId)->exists()) {
            return;
        }
        if ($ownId !== null && (string) $from['id'] === (string) $ownId) {
            $parent = ! empty($v['parent_id']) ? SocialMessage::where('external_id', (string) $v['parent_id'])->first() : null;
            if ($parent) {
                self::addMessage(SocialThread::findOrFail($parent->thread_id), 'OUT', (string) $text, (string) $commentId, $parent->media_id, CarbonImmutable::now('UTC'));
            }

            return;
        }
        $channel = $object === 'page' ? 'FACEBOOK_COMMENT' : 'INSTAGRAM_COMMENT';
        $t = self::thread($channel, (string) $from['id'], ['name' => $from['name'] ?? null, 'username' => $from['username'] ?? null]);
        $msg = self::addMessage($t, 'IN', (string) $text, (string) $commentId, $v['media']['id'] ?? ($v['post_id'] ?? null), CarbonImmutable::now('UTC'));
        if (! $msg) {
            return;
        }
        $s = IntakeService::settings();
        $lower = mb_strtolower((string) $text);
        $hot = $s['autoLeadFromComments'] === 'all' || ($s['autoLeadFromComments'] === 'keywords'
            && collect($s['commentKeywords'])->contains(fn ($k) => str_contains($lower, mb_strtolower($k))));
        if ($hot) {
            self::leadFor($t, (string) $text, 'Комментарий');
        }
        $who = ! empty($from['username']) ? '@'.$from['username'] : ($from['name'] ?? '');
        Notifier::notify([$t->owner_id], 'social.message', fn () => [t('inbox.notify.comment', ['who' => $who]), mb_substr((string) $text, 0, 300)], '/inbox?thread='.$t->id);
    }

    /** Лид-форма таргета: данные лида запрашиваются у Meta по leadgen_id. */
    private static function onLeadgen(array $v): void
    {
        $id = $v['leadgen_id'] ?? null;
        if ($id) {
            self::ingestLeadgen((string) $id, isset($v['form_id']) ? (string) $v['form_id'] : null);
        }
    }

    /**
     * Принять лид по leadgen_id ровно один раз: повтор webhook или загрузка задним числом дубль не создаёт (ключ meta:<leadgen_id>).
     * Если Meta не отдала данные (ошибка сети или прав), лид остаётся в очереди повторов и подхватывается планировщиком — не теряется.
     *
     * @param  array<string,mixed>|null  $payload  уже полученные данные лида (при загрузке пачкой)
     * @return string created | repeat | exists | pending
     */
    public static function ingestLeadgen(string $leadgenId, ?string $formId = null, ?array $payload = null): string
    {
        $key = 'meta:'.$leadgenId;
        try {
            WebsiteLead::create(['external_id' => $key, 'type' => 'meta_pending', 'payload' => ['leadgen_id' => $leadgenId, 'form_id' => $formId]]);
        } catch (QueryException) {
            // строка уже есть — разберёмся ниже под блокировкой
        }

        return DB::transaction(function () use ($key, $leadgenId, $payload) {
            $row = WebsiteLead::where('external_id', $key)->lockForUpdate()->first();
            if (! $row || $row->lead_id) {
                return 'exists';
            }
            try {
                $lead = $payload ?? self::graph('GET', $leadgenId, ['fields' => 'field_data,campaign_name,ad_name,form_id,platform,created_time']);
            } catch (Throwable $e) {
                Log::warning('Meta lead fetch failed, will retry', ['leadgen_id' => $leadgenId, 'error' => Secrets::redact($e->getMessage())]);

                return 'pending';
            }
            $res = IntakeService::intake(MetaLeadMapper::map($lead, $leadgenId));
            $row->update(['type' => 'meta', 'lead_id' => $res['leadId'], 'payload' => ['leadgen_id' => $leadgenId, 'form_id' => $lead['form_id'] ?? null]]);

            return $res['duplicate'] ? 'repeat' : 'created';
        });
    }

    /** Планировщик: лиды, которые не удалось получить у Meta сразу, пробуем снова (в течение 3 суток). */
    public static function retryPending(): array
    {
        $done = $left = 0;
        foreach (WebsiteLead::where('type', 'meta_pending')->whereNull('lead_id')->where('created_at', '>=', now()->subDays(3))->orderBy('created_at')->limit(100)->get() as $row) {
            $r = self::ingestLeadgen((string) ($row->payload['leadgen_id'] ?? ''), $row->payload['form_id'] ?? null);
            $r === 'pending' ? $left++ : $done++;
        }

        return ['done' => $done, 'pending' => $left];
    }

    /** Загрузка лидов формы за последние дни прямо из Meta (Центр лидов): уже принятые пропускаются. @return array{created:int,repeat:int,exists:int,pending:int} */
    public static function syncForm(string $formId, int $days = 7): array
    {
        $out = ['created' => 0, 'repeat' => 0, 'exists' => 0, 'pending' => 0];
        $since = CarbonImmutable::now()->subDays($days)->getTimestamp();
        $after = null;
        do {
            $page = self::graph('GET', $formId.'/leads', array_filter(['fields' => 'id,field_data,campaign_name,ad_name,form_id,platform,created_time', 'limit' => 100, 'after' => $after]));
            foreach ((array) ($page['data'] ?? []) as $lead) {
                if (isset($lead['created_time']) && strtotime((string) $lead['created_time']) < $since) {
                    continue;
                }
                $out[self::ingestLeadgen((string) $lead['id'], $formId, $lead)]++;
            }
            $after = $page['paging']['cursors']['after'] ?? null;
            $more = isset($page['paging']['next']);
        } while ($more && $after);

        return $out;
    }

    // ─────────────── Ответы из CRM ───────────────

    public static function sendDirect(string $peerId, string $text): array
    {
        return self::graph('POST', 'me/messages', [], ['recipient' => ['id' => $peerId], 'message' => ['text' => $text], 'messaging_type' => 'RESPONSE']);
    }

    /** Публичный ответ на комментарий (Instagram: /replies; Facebook: /comments). */
    public static function replyComment(string $commentId, string $text, bool $facebook): array
    {
        return self::graph('POST', $commentId.'/'.($facebook ? 'comments' : 'replies'), ['message' => $text]);
    }

    /** Ответ на комментарий в Директ (private reply). */
    public static function privateReply(string $commentId, string $text): array
    {
        return self::graph('POST', 'me/messages', [], ['recipient' => ['comment_id' => $commentId], 'message' => ['text' => $text]]);
    }

    public static function status(): array
    {
        $missing = [];
        foreach (['META_APP_SECRET' => 'app_secret', 'META_VERIFY_TOKEN' => 'verify_token', 'META_PAGE_ACCESS_TOKEN' => 'page_access_token'] as $env => $key) {
            if (! config('fluggi.meta.'.$key)) {
                $missing[] = $env;
            }
        }
        $h = Setting::find(self::HEALTH_KEY)?->value;

        return [
            'configured' => ! $missing,
            'missing' => $missing,
            'webhookUrl' => rtrim((string) config('app.url'), '/').'/hooks/meta',
            'lastEventAt' => $h['at'] ?? null,
            'lastError' => $h['error'] ?? null,
            'threads' => SocialThread::count(),
            'adsLeads' => Lead::whereHas('source', fn ($q) => $q->where('code', 'TARGET'))->count(),
        ];
    }
}
