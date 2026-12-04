<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Holiday;
use App\Services\HolidayService;
use Illuminate\Http\Request;

class HolidayController extends Controller
{
    public function __construct(protected HolidayService $svc) {}

    public function index()
    {
        return view('holidays.index', ['holidays' => Holiday::orderBy('date')->whereDate('date', '>=', today()->subMonths(2))->get()]);
    }

    public function store(Request $request)
    {
        $d = $request->validate(['date' => 'required|date', 'name' => 'required|string|max:120']);
        $n = $this->svc->add($d['date'], $d['name']);

        return back()->with('ok', __('Праздник добавлен').($n ? '. '.__('Отменено занятий').': '.$n : ''));
    }

    public function presets(Request $request)
    {
        $y = (int) $request->validate(['year' => 'required|integer|min:2024|max:2100'])['year'];

        return back()->with('ok', __('Добавлено праздников').': '.$this->svc->addUzbekistanPresets($y));
    }

    public function destroy(int $id)
    {
        Holiday::findOrFail($id)->delete();

        return back()->with('ok', __('Удалено'));
    }
}
