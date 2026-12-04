<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\BillingService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Operational policies of the center (billing mode, leaving rules, UI options …). Super admin only. */
class CenterSettingsController extends Controller
{
    /** key => [label, type, options|null, default, hint] */
    public static function schema(): array
    {
        return [
            'Лиды' => [
                'leads.distribution' => ['Автораспределение новых лидов', 'select', ['off' => 'Выключено', 'round_robin' => 'По очереди (round-robin)'], 'off', 'Новая заявка без менеджера назначается следующему из списка.'],
                'leads.pool' => ['Менеджеры для распределения', 'multi', fn () => \App\Support\Lookup::users(), '', null],
            ],
            'Выбытие и пробные занятия' => [
                'leave.policy' => ['Долг при выбытии ученика из группы', 'select', ['keep_debt' => 'Сохранять долг', 'cancel_unpaid' => 'Списывать неоплаченное'], 'keep_debt', 'Применяется при переводе ученика в статус «Выбыл».'],
                'trial.lessons' => ['Бесплатных пробных занятий', 'number', null, '0', 'Только для режима «За каждое занятие»: первые N занятий не начисляются.'],
            ],
            'Зарплата' => [
                'salary.teacher_visible' => ['Преподаватели видят «Мою зарплату»', 'bool', null, '1', null],
            ],
            'Рефералы' => [
                'referral.reward' => ['Вознаграждение за приведённого ученика (сум)', 'number', null, '0', 'После первой оплаты приведённого ученика сотрудники получат уведомление.'],
            ],
            'Интерфейс' => [
                'ui.large_font' => ['Крупный шрифт (для удобства чтения)', 'bool', null, '0', 'Увеличивает размер текста во всём интерфейсе.'],
            ],
            'Биллинг' => [
                'billing.mode' => ['Режим начисления оплаты', 'select', BillingService::MODES, 'full_course', 'Действует для новых записей в группы; существующие ученики не меняются.'],
            ],
        ];
    }

    protected function ensureSuper(Request $request): void
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
    }

    public function edit(Request $request)
    {
        $this->ensureSuper($request);
        $values = [];
        foreach (self::schema() as $fields) {
            foreach ($fields as $key => $def) {
                $values[$key] = Setting::get($key, $def[3]);
            }
        }

        return view('settings.center', ['schema' => self::schema(), 'values' => $values]);
    }

    public function update(Request $request)
    {
        $this->ensureSuper($request);
        $rules = [];
        foreach (self::schema() as $fields) {
            foreach ($fields as $key => $def) {
                $f = str_replace('.', '_', $key);
                $rules[$f] = match ($def[1]) {
                    'select' => ['nullable', Rule::in(array_keys($def[2]))],
                    'bool' => 'nullable|boolean',
                    'multi' => 'nullable|array',
                    'number' => 'nullable|integer|min:0|max:100000',
                    default => 'nullable|string|max:300',
                };
            }
        }
        $data = $request->validate($rules);
        foreach (self::schema() as $fields) {
            foreach ($fields as $key => $def) {
                $f = str_replace('.', '_', $key);
                $v = $data[$f] ?? null;
                if ($def[1] === 'multi') {
                    Setting::put($key, implode(',', array_map('intval', (array) $v)) ?: null);

                    continue;
                }
                Setting::put($key, $def[1] === 'bool' ? ($v ? '1' : '0') : ($v === null ? null : (string) $v));
            }
        }

        return back()->with('ok', __('Сохранено'));
    }
}
