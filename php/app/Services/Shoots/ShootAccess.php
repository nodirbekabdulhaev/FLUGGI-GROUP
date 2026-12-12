<?php

namespace App\Services\Shoots;

use App\Models\Shoot;
use App\Models\User;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Календарь внешних съёмок видят только: CEO, проект-менеджеры (подтверждают день и ведут инвентаризацию) и исполнители
 * со специальностью SMM или видеограф (предлагают съёмки). Остальным — 403 и нет пункта меню.
 */
final class ShootAccess
{
    public const SPECIALTIES = ['SMM', 'VIDEOGRAPHER'];

    private static function user(): ?User
    {
        $a = access(false);

        return $a?->user;
    }

    public static function isApprover(?User $u = null): bool
    {
        $u ??= self::user();
        $u?->loadMissing('role');

        return $u !== null && in_array($u->role?->code, ['CEO', 'PROJECT_MANAGER'], true);
    }

    public static function allowed(?User $u = null): bool
    {
        $u ??= self::user();
        if ($u === null || $u->status !== 'ACTIVE') {
            return false;
        }
        $u->loadMissing(['role', 'employee']);
        if (self::isApprover($u)) {
            return true;
        }

        return $u->role?->code === 'EXECUTOR' && array_intersect($u->employee?->specialtyList() ?? [], self::SPECIALTIES) !== [];
    }

    public static function authorize(): void
    {
        if (! self::allowed()) {
            throw new HttpException(403);
        }
    }

    public static function authorizeApprover(): void
    {
        if (! self::isApprover()) {
            throw new HttpException(403);
        }
    }

    /** Число предложенных съёмок, ждущих решения (бейдж в меню — только подтверждающим). */
    public static function pendingCount(): int
    {
        return self::isApprover() ? Shoot::where('status', 'PROPOSED')->where('date', '>=', now()->toDateString())->count() : 0;
    }

    /** Кому сообщать о новой заявке и решении. */
    public static function approverIds(): array
    {
        return User::where('status', 'ACTIVE')->whereHas('role', fn ($q) => $q->whereIn('code', ['CEO', 'PROJECT_MANAGER']))->pluck('id')->all();
    }
}
