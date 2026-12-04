<?php

namespace App\Services;

use App\Models\Guardian;
use App\Models\GroupStudent;
use App\Models\Debt;
use App\Models\Organization;
use App\Models\Setting;
use App\Models\SmsMessage;
use App\Models\SmsPackageRequest;
use App\Models\SmsTemplate;
use App\Models\Student;
use App\Models\Teacher;
use App\Services\Sms\EskizGateway;
use App\Services\Sms\LogGateway;
use App\Services\Sms\SmsGateway;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SmsService
{
    public const RECIPIENT_TYPES = ['students' => 'Ученики', 'guardians' => 'Родители', 'teachers' => 'Преподаватели'];
    public const PRICE_PER_SMS = 400;
    public const PACKAGES = [100 => 40000, 500 => 180000, 1000 => 350000];

    public function gateway(): SmsGateway
    {
        return config('services.sms.driver') === 'eskiz' ? new EskizGateway : new LogGateway;
    }

    /** Number of SMS parts: 70/67 chars for unicode (Cyrillic, ʻ), 160/153 for latin. */
    public static function parts(string $text): int
    {
        $len = mb_strlen($text);
        $unicode = preg_match('/[^\x00-\x7F]/u', $text) === 1;
        $single = $unicode ? 70 : 160;
        $multi = $unicode ? 67 : 153;

        return $len <= $single ? 1 : (int) ceil($len / $multi);
    }

    public function balance(): int
    {
        return (int) Tenant::organization()?->sms_balance;
    }

    public function render(string $body, Model|array $ctx = []): string
    {
        $org = Tenant::organization();
        $vars = ['markaz' => $org?->name ?? '', 'ism' => '', 'qarz' => '', 'guruh' => ''];
        if ($ctx instanceof Student) {
            $vars['ism'] = $ctx->first_name;
            $debt = (float) Debt::where('student_id', $ctx->id)->sum('balance');
            $vars['qarz'] = number_format(max(0, $debt), 0, '.', ' ');
        } elseif ($ctx instanceof Guardian) {
            $vars['ism'] = $ctx->full_name;
        } elseif ($ctx instanceof Teacher) {
            $vars['ism'] = $ctx->full_name;
        } elseif (is_array($ctx)) {
            $vars = array_merge($vars, $ctx);
        }
        $pairs = [];
        foreach ($vars as $k => $v) {
            $pairs['{'.$k.'}'] = (string) $v;
        }

        return trim(strtr($body, $pairs));
    }

    /**
     * Queue one SMS: the balance is charged right away (refunded if delivery fails).
     * Returns null when the same dedupe key was already queued.
     */
    public function queue(string $phone, string $body, ?Model $recipient = null, ?SmsTemplate $template = null, ?string $dedupe = null): ?SmsMessage
    {
        $phone = \App\Models\Teacher::normalizePhone($phone);
        if (! $phone) {
            return null;
        }
        if ($dedupe && SmsMessage::where('dedupe_key', $dedupe)->exists()) {
            return null;
        }
        $parts = self::parts($body);

        return DB::transaction(function () use ($phone, $body, $recipient, $template, $dedupe, $parts) {
            $org = Organization::lockForUpdate()->findOrFail(Tenant::id());
            if ($org->sms_balance < $parts) {
                throw ValidationException::withMessages(['sms' => 'Недостаточно SMS на балансе ('.$org->sms_balance.' шт., нужно '.$parts.').']);
            }
            $org->decrement('sms_balance', $parts);
            Tenant::set($org->id, Tenant::branchId());

            return SmsMessage::create([
                'template_id' => $template?->id,
                'recipient_type' => $recipient?->getMorphClass(),
                'recipient_id' => $recipient?->getKey(),
                'phone' => $phone, 'body' => $body, 'parts' => $parts, 'status' => 'pending', 'dedupe_key' => $dedupe,
            ]);
        });
    }

    /** Same as queue(), but never throws: automatic SMS must not break attendance / payments. */
    public function queueQuietly(string $phone, string $body, ?Model $recipient = null, ?SmsTemplate $template = null, ?string $dedupe = null): ?SmsMessage
    {
        try {
            return $this->queue($phone, $body, $recipient, $template, $dedupe);
        } catch (ValidationException) {
            return null;
        }
    }

    /** Send pending messages through the gateway. Returns [sent, failed]. */
    public function process(int $limit = 100): array
    {
        $sent = $failed = 0;
        $gw = $this->gateway();
        foreach (SmsMessage::where('status', 'pending')->orderBy('id')->limit($limit)->get() as $m) {
            [$ok, $id, $err] = $gw->send($m->phone, $m->body);
            if ($ok) {
                $m->update(['status' => 'sent', 'provider_id' => $id, 'sent_at' => now(), 'error' => null]);
                $sent++;
            } else {
                $m->update(['status' => 'failed', 'error' => $err]);
                Organization::whereKey($m->organization_id)->increment('sms_balance', $m->parts);   // refund
                Tenant::organization()?->refresh();
                $failed++;
            }
        }

        return [$sent, $failed];
    }

    /**
     * Resolve recipients of a campaign.
     * @param array{type:string,mode:string,ids?:array,group_id?:int,debtors?:bool} $opt
     * @return \Illuminate\Support\Collection<int,array{phone:string,model:Model}>
     */
    public function recipients(array $opt): \Illuminate\Support\Collection
    {
        $type = $opt['type'];
        $ids = array_map('intval', $opt['ids'] ?? []);
        $selected = ($opt['mode'] ?? 'all') === 'selected';

        $studentQuery = Student::query()->whereIn('status', ['active', 'frozen']);
        if (! empty($opt['group_id'])) {
            $studentQuery->whereIn('id', GroupStudent::where('group_id', $opt['group_id'])->whereIn('status', ['active', 'frozen'])->pluck('student_id'));
        }
        if (! empty($opt['debtors'])) {
            $studentQuery->whereIn('id', Debt::where('balance', '>', 0)->pluck('student_id'));
        }

        $rows = collect();
        if ($type === 'students') {
            $q = $studentQuery;
            if ($selected) {
                $q->whereIn('id', $ids);
            }
            $q->get()->each(fn (Student $s) => $s->phone ? $rows->push(['phone' => $s->phone, 'model' => $s]) : null);
        } elseif ($type === 'guardians') {
            $studentIds = (clone $studentQuery)->pluck('id');
            $guardians = Guardian::whereHas('children', fn ($q) => $q->whereIn('students.id', $studentIds));
            if ($selected) {
                $guardians->whereIn('id', $ids);
            }
            $guardians->get()->each(fn (Guardian $g) => $g->phone ? $rows->push(['phone' => $g->phone, 'model' => $g]) : null);
        } elseif ($type === 'teachers') {
            $q = Teacher::where('status', '!=', 'inactive');
            if ($selected) {
                $q->whereIn('id', $ids);
            }
            $q->get()->each(fn (Teacher $t) => $t->phone ? $rows->push(['phone' => $t->phone, 'model' => $t]) : null);
        } else {
            throw ValidationException::withMessages(['type' => 'Неизвестный тип получателей.']);
        }

        return $rows->unique('phone')->values();
    }

    public function estimate(string $body, \Illuminate\Support\Collection $recipients): int
    {
        return $recipients->sum(fn ($r) => self::parts($this->render($body, $r['model'])));
    }

    /** @return int number of messages queued */
    public function campaign(string $body, array $opt, ?SmsTemplate $template = null): int
    {
        $body = trim($body);
        if ($body === '') {
            throw ValidationException::withMessages(['body' => 'Введите текст сообщения.']);
        }
        $recipients = $this->recipients($opt);
        if ($recipients->isEmpty()) {
            throw ValidationException::withMessages(['type' => 'Нет получателей с номером телефона.']);
        }
        $need = $this->estimate($body, $recipients);
        if ($need > $this->balance()) {
            throw ValidationException::withMessages(['sms' => "Недостаточно SMS: нужно $need, на балансе ".$this->balance().'.']);
        }

        $n = 0;
        foreach ($recipients as $r) {
            $this->queue($r['phone'], $this->render($body, $r['model']), $r['model'], $template);
            $n++;
        }

        return $n;
    }

    public function packageRequest(int $quantity, ?string $receiptPath, ?string $note, ?int $userId): SmsPackageRequest
    {
        if ($quantity < 1) {
            throw ValidationException::withMessages(['quantity' => 'Укажите количество SMS.']);
        }
        $amount = self::PACKAGES[$quantity] ?? $quantity * self::PRICE_PER_SMS;

        return SmsPackageRequest::create(['user_id' => $userId, 'quantity' => $quantity, 'amount' => $amount, 'receipt_path' => $receiptPath, 'note' => $note]);
    }

    /** Super admin approves a package request → balance grows. */
    public function approvePackage(SmsPackageRequest $req): void
    {
        DB::transaction(function () use ($req) {
            $req = SmsPackageRequest::lockForUpdate()->findOrFail($req->id);
            if ($req->status !== 'pending') {
                return;
            }
            $req->update(['status' => 'approved']);
            Organization::whereKey($req->organization_id)->increment('sms_balance', $req->quantity);
        });
        Tenant::organization()?->refresh();
    }

    // ---- automatic messages -------------------------------------------------

    public function autoTemplate(string $key): ?SmsTemplate
    {
        $id = Setting::get('sms.auto.'.$key);

        return $id ? SmsTemplate::find($id) : null;
    }

    /** "Absent" → SMS to the parent (or to the student when he has no parent phone). */
    public function notifyAbsence(Student $student, string $dedupe, array $ctx = []): void
    {
        if (! ($tpl = $this->autoTemplate('absence'))) {
            return;
        }
        $phones = $student->guardians()->whereNotNull('phone')->pluck('phone')->all() ?: array_filter([$student->phone]);
        foreach (array_unique($phones) as $phone) {
            $body = $this->render($tpl->body, array_merge($ctx, ['ism' => $student->first_name, 'markaz' => Tenant::organization()?->name]));
            $this->queueQuietly($phone, $body, $student, $tpl, $dedupe.':'.$phone);
        }
    }

    public function notifyDebt(Student $student, float $amount, string $dedupe): void
    {
        if (! ($tpl = $this->autoTemplate('payment'))) {
            return;
        }
        $phones = $student->guardians()->whereNotNull('phone')->pluck('phone')->all() ?: array_filter([$student->phone]);
        foreach (array_unique($phones) as $phone) {
            $body = $this->render($tpl->body, ['ism' => $student->first_name, 'qarz' => number_format($amount, 0, '.', ' '), 'markaz' => Tenant::organization()?->name]);
            $this->queueQuietly($phone, $body, $student, $tpl, $dedupe.':'.$phone);
        }
    }
}
