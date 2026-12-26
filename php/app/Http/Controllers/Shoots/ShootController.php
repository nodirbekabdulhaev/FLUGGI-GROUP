<?php

namespace App\Http\Controllers\Shoots;

use App\Http\Controllers\Controller;
use App\Services\Shoots\ShootAccess;
use App\Services\Shoots\ShootService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Календарь внешних съёмок (SMM, видеограф, проект-менеджер, CEO) и инвентаризация аппаратуры. */
class ShootController extends Controller
{
    public function index(Request $request): View
    {
        ShootAccess::authorize();
        $month = $request->validate(['month' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/']])['month'] ?? now()->format('Y-m');
        $first = CarbonImmutable::createFromFormat('!Y-m', $month)->startOfMonth();

        return view('shoots.index', [
            'month' => $month, 'first' => $first, 'prev' => $first->subMonth()->format('Y-m'), 'next' => $first->addMonth()->format('Y-m'),
            'shoots' => ShootService::month($month), 'upcoming' => ShootService::upcoming(), 'equipment' => ShootService::equipment()->where('is_active', true)->values(),
            'slots' => ShootService::slots(), 'isApprover' => ShootAccess::isApprover(), 'me' => access()->id(),
        ]);
    }

    /** Слоты дня (для окна «Новая съёмка»): занято / свободно. */
    public function day(Request $request): JsonResponse
    {
        ShootAccess::authorize();
        $date = $request->validate(['date' => ['required', 'date_format:Y-m-d']])['date'];

        return response()->json(['slots' => ShootService::day($date)]);
    }

    public function store(Request $request): RedirectResponse
    {
        ShootAccess::authorize();
        $d = $request->validate([
            'title' => ['required', 'string', 'min:2', 'max:191'], 'location' => ['nullable', 'string', 'max:191'], 'date' => ['required', 'date_format:Y-m-d'],
            'from' => ['required', 'date_format:H:i'], 'to' => ['required', 'date_format:H:i'], 'note' => ['nullable', 'string', 'max:2000'],
            'equipment' => ['nullable', 'array'], 'equipment.*' => ['nullable', 'integer', 'min:0', 'max:999'],
            'repeat' => ['nullable', Rule::in(['NONE', 'WEEKLY'])], 'until' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $r = ShootService::propose($d);

        $msg = ShootAccess::isApprover() ? t('shoots.createdN', ['n' => $r['created']]) : t('shoots.proposedN', ['n' => $r['created']]);

        return redirect('/shoots?month='.substr($d['date'], 0, 7))->with('ok', $msg.($r['skipped'] ? ' '.t('shoots.skippedN', ['n' => $r['skipped']]) : ''));
    }

    public function decide(Request $request, string $id): RedirectResponse
    {
        $d = $request->validate(['decision' => ['required', Rule::in(['confirm', 'reject'])], 'note' => ['nullable', 'string', 'max:1000']]);
        ShootService::decide($id, $d['decision'] === 'confirm', $d['note'] ?? null);

        return back()->with('ok', t($d['decision'] === 'confirm' ? 'shoots.confirmed' : 'shoots.rejected'));
    }

    public function cancel(Request $request, string $id): RedirectResponse
    {
        $n = ShootService::cancel($id, $request->boolean('series'));

        return back()->with('ok', t('shoots.cancelledN', ['n' => $n]));
    }

    public function equipment(): View
    {
        ShootAccess::authorize();

        return view('shoots.equipment', ['items' => ShootService::equipment(), 'isApprover' => ShootAccess::isApprover()]);
    }

    public function saveEquipment(Request $request, ?string $id = null): RedirectResponse
    {
        ShootAccess::authorizeApprover();
        $d = $request->validate(['name' => ['required', 'string', 'min:2', 'max:191'], 'category' => ['nullable', 'string', 'max:60'], 'quantity' => ['required', 'integer', 'min:0', 'max:9999'],
            'note' => ['nullable', 'string', 'max:1000'], 'is_active' => ['nullable', 'boolean']]);
        ShootService::saveEquipment($id, $d);

        return back()->with('ok', t('shoots.equipmentSaved'));
    }

    public function deleteEquipment(string $id): RedirectResponse
    {
        ShootService::deleteEquipment($id);

        return back()->with('ok', t('shoots.equipmentDeleted'));
    }
}
