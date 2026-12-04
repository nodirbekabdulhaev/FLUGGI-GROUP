<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\DiscountRule;
use App\Models\Group;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DiscountRuleController extends Controller
{
    public function index()
    {
        return view('discounts.index', ['rules' => DiscountRule::latest('id')->get(), 'groups' => Group::orderBy('name')->pluck('name', 'id')]);
    }

    public function store(Request $request)
    {
        $d = $request->validate([
            'name' => 'required|string|max:120', 'scope' => ['required', Rule::in(array_keys(DiscountRule::SCOPES))],
            'group_ids' => 'nullable|array', 'group_ids.*' => 'integer', 'student_ids' => 'nullable|string|max:500',
            'type' => 'required|in:percent,amount', 'value' => 'required|numeric|min:0.01|max:100000000',
            'active_from' => 'nullable|date', 'active_to' => 'nullable|date|after_or_equal:active_from',
        ]);
        if ($d['type'] === 'percent' && $d['value'] > 100) {
            return back()->withErrors(['value' => __('Процент не больше 100')])->withInput();
        }
        $targets = match ($d['scope']) {
            'group' => Group::whereIn('id', $d['group_ids'] ?? [])->pluck('id')->all(),
            'students' => Student::whereIn('id', array_filter(array_map('intval', preg_split('/[\s,;]+/', (string) ($d['student_ids'] ?? '')))))->pluck('id')->all(),
            default => null,
        };
        DiscountRule::create(['name' => $d['name'], 'scope' => $d['scope'], 'targets' => $targets, 'type' => $d['type'], 'value' => $d['value'],
            'active_from' => $d['active_from'] ?? null, 'active_to' => $d['active_to'] ?? null, 'is_active' => true]);

        return back()->with('ok', __('Правило добавлено'));
    }

    public function toggle(int $id)
    {
        $r = DiscountRule::findOrFail($id);
        $r->update(['is_active' => ! $r->is_active]);

        return back();
    }

    public function destroy(int $id)
    {
        DiscountRule::findOrFail($id)->delete();

        return back()->with('ok', __('Удалено'));
    }
}
