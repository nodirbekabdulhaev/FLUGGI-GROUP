<?php

namespace App\Services;

use App\Models\BillingAccrual;
use App\Models\GroupStudent;
use App\Models\Lesson;
use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Billing modes. The mode is read from the org setting at enrolment and snapshotted on the membership,
 * so a later change of the setting only affects new enrolments.
 *   full_course  – whole course price is charged at enrolment (default, legacy behaviour)
 *   manual       – same as full_course but nothing is ever accrued automatically
 *   monthly      – one charge per calendar month starting with the joining month
 *   monthly_anniversary – one charge per month counted from the joining date
 *   per_lesson   – one charge per held lesson after joining
 * Accrual modes keep GroupStudent.price = sum of accruals (already net of discount_percent).
 */
class BillingService
{
    public const MODES = [
        'full_course' => 'Весь курс сразу',
        'manual' => 'Вручную (без автоначислений)',
        'monthly' => 'Ежемесячно (календарный месяц)',
        'monthly_anniversary' => 'Ежемесячно (от даты вступления)',
        'per_lesson' => 'За каждое проведённое занятие',
    ];

    public function __construct(protected PaymentService $payments) {}

    public static function mode(): string
    {
        $m = Setting::get('billing.mode', 'full_course');

        return isset(self::MODES[$m]) ? $m : 'full_course';
    }

    public static function isAccrual(string $mode): bool
    {
        return in_array($mode, ['monthly', 'monthly_anniversary', 'per_lesson'], true);
    }

    /** Called from enrolment: returns the attributes to store on a new membership. */
    public function enrolmentAttributes(float $basePrice, float $absDiscount, ?string $carryMode = null): array
    {
        if ($carryMode !== null) {
            // transfer: the amount already charged follows the student; accrual memberships continue manually
            return ['billing_mode' => self::isAccrual($carryMode) ? 'manual' : $carryMode, 'price' => $basePrice, 'discount' => $absDiscount, 'discount_percent' => 0];
        }
        $mode = self::mode();
        if (! self::isAccrual($mode)) {
            return ['billing_mode' => $mode, 'price' => $basePrice, 'discount' => $absDiscount, 'discount_percent' => 0];
        }
        $pct = $basePrice > 0 ? min(100, round($absDiscount / $basePrice * 100, 2)) : 0;

        return ['billing_mode' => $mode, 'price' => 0, 'discount' => 0, 'discount_percent' => $pct];
    }

    /** Idempotently creates every accrual that is due up to $asOf. Returns number of new accruals. */
    public function accrue(GroupStudent $gs, ?Carbon $asOf = null): int
    {
        if (! self::isAccrual($gs->billing_mode) || $gs->status !== 'active') {
            return 0;
        }
        $asOf = ($asOf ?? today())->copy()->startOfDay();
        $gs->loadMissing('group.course');
        $base = $gs->group->effectivePrice();
        $factor = 1 - ((float) $gs->discount_percent / 100);
        $joined = Carbon::parse($gs->joined_at)->startOfDay();

        $due = [];   // period key => amount
        if (in_array($gs->billing_mode, ['monthly', 'monthly_anniversary'], true)) {
            $months = max(1, (int) ($gs->group->course->duration_months ?? 1));
            $amount = round($base / $months * $factor, 2);
            for ($n = 0; $n < $months; $n++) {
                if ($gs->billing_mode === 'monthly') {
                    $start = $joined->copy()->startOfMonth()->addMonthsNoOverflow($n);
                    $key = $start->format('Y-m');
                } else {
                    $start = $joined->copy()->addMonthsNoOverflow($n);
                    $key = 'A'.$n;
                }
                if ($start->gt($asOf)) {
                    break;
                }
                $due[$key] = $amount;
            }
        } else {
            $count = max(1, (int) ($gs->group->course->lessons_count ?? 1));
            $amount = round($base / $count * $factor, 2);
            $trial = max(0, (int) Setting::get('trial.lessons', 0));   // first N held lessons are free
            Lesson::where('group_id', $gs->group_id)->where('status', 'held')
                ->whereDate('lesson_date', '>=', $joined->toDateString())->whereDate('lesson_date', '<=', $asOf->toDateString())
                ->orderBy('lesson_date')->orderBy('id')->limit($count + $trial)->pluck('id')->slice($trial)
                ->each(function ($id) use (&$due, $amount) {
                    $due['L'.$id] = $amount;
                });
        }
        if (! $due) {
            return 0;
        }

        return DB::transaction(function () use ($gs, $due) {
            $existing = BillingAccrual::where('group_student_id', $gs->id)->pluck('period')->flip();
            $created = 0;
            foreach ($due as $period => $amount) {
                if (isset($existing[$period])) {
                    continue;
                }
                BillingAccrual::create(['group_student_id' => $gs->id, 'period' => $period, 'amount' => $amount]);
                $created++;
            }
            if ($created) {
                $gs->update(['price' => BillingAccrual::where('group_student_id', $gs->id)->sum('amount')]);
                $this->payments->refreshDebt($gs);
            }

            return $created;
        });
    }

    /** Cron entry: accrue for every active accrual-mode membership of the current tenant. */
    public function accrueAll(?Carbon $asOf = null): int
    {
        $n = 0;
        GroupStudent::where('status', 'active')->whereIn('billing_mode', ['monthly', 'monthly_anniversary', 'per_lesson'])
            ->chunkById(200, function ($rows) use (&$n, $asOf) {
                foreach ($rows as $gs) {
                    $n += $this->accrue($gs, $asOf);
                }
            });

        return $n;
    }
}
