<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Services\Accounting\Accounting;
use App\Services\Accounting\AccountingExport;
use App\Services\Accounting\TaxReport;
use App\Services\Accounting\TaxReportExport;
use App\Services\Accounting\TurnoverReport;
use App\Services\Finance\Period;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** Отчёт в налоговую за месяц (приложение 4 к расчёту НДФЛ): просмотр и файл по официальному шаблону. */
class TaxReportController extends Controller
{
    public function index(Request $request): View
    {
        $period = self::period($request);
        $kind = self::kind($request);
        $common = ['kind' => $kind, 'canDownload' => access()->can('accounting.manage') && access()->can('export.run'), 'canManage' => access()->can('accounting.manage')];
        if ($kind !== 'ndfl') {
            return view('accounting.turnover-report', TurnoverReport::build($kind, $period) + $common);
        }

        return view('accounting.tax-report', TaxReport::build($period) + $common);
    }

    public function download(Request $request): Response
    {
        $kind = self::kind($request);
        $f = $kind === 'ndfl' ? TaxReportExport::build(self::period($request)) : TurnoverReport::export($kind, self::period($request));

        return response($f['body'], 200, ['Content-Type' => AccountingExport::XLSX, 'Content-Disposition' => 'attachment; filename="'.$f['filename'].'"']);
    }

    /** Вид отчёта: ndfl (приложение 4), turnover (по обороту), itpark. */
    private static function kind(Request $request): string
    {
        $v = $request->query('type');

        return is_string($v) && in_array($v, ['ndfl', 'turnover', 'itpark'], true) ? $v : 'ndfl';
    }

    /** Месяц из запроса; по умолчанию — прошлый (отчёт сдаётся после окончания месяца). */
    private static function period(Request $request): string
    {
        $v = $request->query('period');

        return is_string($v) && preg_match(Accounting::PERIOD_RE, $v) ? $v
            : CarbonImmutable::createFromFormat('!Y-m', Period::currentMonth())->subMonthNoOverflow()->format('Y-m');
    }
}
