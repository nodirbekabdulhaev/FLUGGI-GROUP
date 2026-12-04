<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\SalaryAccrual;
use App\Models\SalaryBracket;
use App\Models\SalaryPayment;
use App\Models\Setting;
use App\Models\Teacher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Bonus brackets per teacher + the teacher's own "my salary" screen. */
class SalaryExtrasController extends Controller
{
    public function brackets(int $id)
    {
        $teacher = Teacher::findOrFail($id);

        return view('salaries.brackets', ['teacher' => $teacher, 'brackets' => SalaryBracket::where('teacher_id', $id)->orderBy('from_count')->get()]);
    }

    public function saveBrackets(Request $request, int $id)
    {
        $teacher = Teacher::findOrFail($id);
        $d = $request->validate([
            'rows' => 'nullable|array|max:20',
            'rows.*.from' => 'required|integer|min:0|max:100000', 'rows.*.to' => 'nullable|integer|min:0|max:100000', 'rows.*.amount' => 'required|numeric|min:0|max:1000000000',
        ]);
        $rows = collect($d['rows'] ?? [])->map(fn ($r) => ['from' => (int) $r['from'], 'to' => ($r['to'] ?? '') === '' ? null : (int) $r['to'], 'amount' => (float) $r['amount']])->sortBy('from')->values();
        foreach ($rows as $i => $r) {
            if ($r['to'] !== null && $r['to'] < $r['from']) {
                return back()->withErrors(['rows' => __('«До» не может быть меньше «От»')])->withInput();
            }
            if ($i > 0 && ($rows[$i - 1]['to'] === null || $rows[$i - 1]['to'] >= $r['from'])) {
                return back()->withErrors(['rows' => __('Диапазоны не должны пересекаться')])->withInput();
            }
        }
        DB::transaction(function () use ($teacher, $rows) {
            SalaryBracket::where('teacher_id', $teacher->id)->get()->each->delete();
            foreach ($rows as $r) {
                SalaryBracket::create(['teacher_id' => $teacher->id, 'from_count' => $r['from'], 'to_count' => $r['to'], 'amount' => $r['amount']]);
            }
        });

        return back()->with('ok', __('Сохранено'));
    }

    /** "My salary": strictly the signed-in teacher's own accruals and payments. */
    public function mine(Request $request)
    {
        abort_unless(Setting::get('salary.teacher_visible', '1') === '1', 403);
        $teacher = Teacher::where('user_id', $request->user()->id)->firstOrFail();
        $accruals = SalaryAccrual::where('payable_type', $teacher->getMorphClass())->where('payable_id', $teacher->id)->orderByDesc('period')->get();
        $payments = SalaryPayment::where('payable_type', $teacher->getMorphClass())->where('payable_id', $teacher->id)->orderByDesc('paid_at')->get();

        return view('salaries.mine', ['teacher' => $teacher, 'accruals' => $accruals, 'payments' => $payments,
            'balance' => ['accrued' => (float) $accruals->sum('amount'), 'paid' => (float) $payments->sum('amount')]]);
    }
}
