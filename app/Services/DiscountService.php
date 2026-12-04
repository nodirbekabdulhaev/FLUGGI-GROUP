<?php

namespace App\Services;

use App\Models\DiscountRule;
use App\Models\Group;
use App\Models\Student;

class DiscountService
{
    /** Absolute discount of one rule for a base price. */
    public function amount(DiscountRule $r, float $base): float
    {
        $v = $r->type === 'percent' ? $base * min(100, $r->value) / 100 : $r->value;

        return round(min($base, max(0, $v)), 2);
    }

    public function matches(DiscountRule $r, Student $student, Group $group, ?\DateTimeInterface $on = null): bool
    {
        $on = \Illuminate\Support\Carbon::instance($on ?? now())->startOfDay();
        if (! $r->is_active || ($r->active_from && $r->active_from->gt($on)) || ($r->active_to && $r->active_to->lt($on))) {
            return false;
        }

        return match ($r->scope) {
            'group' => in_array($group->id, array_map('intval', $r->targets ?? []), true),
            'students' => in_array($student->id, array_map('intval', $r->targets ?? []), true),
            default => true,
        };
    }

    /** The largest matching rule wins (rules never stack). Returns [absolute amount, rule|null]. */
    public function best(Student $student, Group $group, float $base): array
    {
        $best = [0.0, null];
        foreach (DiscountRule::where('is_active', true)->get() as $r) {
            if ($this->matches($r, $student, $group)) {
                $a = $this->amount($r, $base);
                if ($a > $best[0]) {
                    $best = [$a, $r];
                }
            }
        }

        return $best;
    }
}
