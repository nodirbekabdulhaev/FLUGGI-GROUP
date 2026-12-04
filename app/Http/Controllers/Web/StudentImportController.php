<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\StudentImportService;
use App\Support\Lookup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class StudentImportController extends Controller
{
    public function __construct(protected StudentImportService $svc) {}

    public function form()
    {
        return view('students.import', ['branches' => Lookup::branches(), 'preview' => null]);
    }

    public function template()
    {
        return response()->streamDownload(function () {
            $o = fopen('php://output', 'w');
            fwrite($o, "\xEF\xBB\xBF");
            fputcsv($o, StudentImportService::TEMPLATE_HEADERS, ';');
            fputcsv($o, ['Алишер', 'Каримов', '+998901234567', '15.03.2012', 'М', 'Ташкент', 'Карим Каримов', '+998901112233'], ';');
            fclose($o);
        }, 'students_template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function preview(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:csv,txt|max:2048', 'branch_id' => 'required|integer']);
        $parsed = $this->svc->parse($request->file('file')->getRealPath());
        $token = Str::random(32);
        Storage::disk('local')->put("imports/{$request->user()->id}_{$token}.json", json_encode($parsed));

        return view('students.import', ['branches' => Lookup::branches(), 'preview' => $parsed, 'token' => $token, 'branchId' => (int) $request->input('branch_id')]);
    }

    public function commit(Request $request)
    {
        $d = $request->validate(['token' => 'required|alpha_num|size:32', 'branch_id' => ['required', 'integer', Lookup::exists('branches')]]);
        $path = "imports/{$request->user()->id}_{$d['token']}.json";
        abort_unless(Storage::disk('local')->exists($path), 404);
        $parsed = json_decode(Storage::disk('local')->get($path), true);
        $parsed['rows'] = collect($parsed['rows'])->mapWithKeys(fn ($r, $k) => [(int) $k => $r])->all();
        $parsed['errors'] = collect($parsed['errors'])->mapWithKeys(fn ($r, $k) => [(int) $k => $r])->all();
        $count = $this->svc->import($parsed, (int) $d['branch_id']);
        Storage::disk('local')->delete($path);

        return redirect()->route('students.index')->with('ok', __('Импортировано учеников').': '.$count);
    }
}
