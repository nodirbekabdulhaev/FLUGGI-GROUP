<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\StudentEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Bulk student import from CSV (UTF-8; "," ";" or tab delimited; Excel → "Save as CSV UTF-8"). */
class StudentImportService
{
    public const MAX_ROWS = 2000;

    public const TEMPLATE_HEADERS = ['Имя', 'Фамилия', 'Телефон', 'Дата рождения', 'Пол', 'Адрес', 'Родитель', 'Телефон родителя'];

    /** header aliases (lower-cased) → field */
    protected const ALIASES = [
        'first_name' => ['имя', 'ism', 'first_name', 'name', 'firstname'],
        'last_name' => ['фамилия', 'familiya', 'last_name', 'surname', 'lastname'],
        'phone' => ['телефон', 'telefon', 'phone', 'tel'],
        'birth_date' => ['дата рождения', "tug'ilgan sana", 'tugilgan sana', 'birth_date', 'birthday', 'birth date'],
        'gender' => ['пол', 'jins', 'gender', 'sex'],
        'address' => ['адрес', 'manzil', 'address'],
        'parent_name' => ['родитель', 'ota-ona', 'parent', 'parent_name'],
        'parent_phone' => ['телефон родителя', 'ota-ona telefoni', 'parent_phone', 'parent phone'],
    ];

    /** @return array{rows: list<array>, errors: array<int,list<string>>, valid:int, duplicates:int} */
    public function parse(string $path): array
    {
        $text = (string) file_get_contents($path);
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1251');
        }
        $firstLine = strtok($text, "\n") ?: '';
        $delim = collect([';' => substr_count($firstLine, ';'), ',' => substr_count($firstLine, ','), "\t" => substr_count($firstLine, "\t")])->sortDesc()->keys()->first();

        $lines = array_filter(preg_split('/\r\n|\n|\r/', $text), fn ($l) => trim($l) !== '');
        $header = null;
        $map = [];
        $rows = [];
        $errors = [];
        $seenPhones = [];
        $existing = Student::query()->whereNotNull('phone')->pluck('phone')->flip();
        $duplicates = 0;
        $n = 0;

        foreach ($lines as $line) {
            $cells = str_getcsv($line, $delim, '"', '');
            if ($header === null) {
                $header = array_map(fn ($h) => mb_strtolower(trim((string) $h)), $cells);
                foreach (self::ALIASES as $field => $names) {
                    $i = array_search(true, array_map(fn ($h) => in_array($h, $names, true), $header), true);
                    if ($i !== false) {
                        $map[$field] = $i;
                    }
                }
                if (! isset($map['first_name'])) {
                    return ['rows' => [], 'errors' => [0 => ['Не найдена колонка «Имя»']], 'valid' => 0, 'duplicates' => 0];
                }

                continue;
            }
            if (++$n > self::MAX_ROWS) {
                $errors[$n] = ['Лимит '.self::MAX_ROWS.' строк за один импорт'];
                break;
            }
            $row = [];
            foreach ($map as $f => $i) {
                $row[$f] = isset($cells[$i]) ? trim($cells[$i]) : null;
                if ($row[$f] === '') {
                    $row[$f] = null;
                }
            }
            if (! empty($row['gender'])) {
                $g = mb_strtolower($row['gender']);
                $row['gender'] = in_array($g, ['м', 'm', 'male', 'мужской', 'erkak'], true) ? 'male' : (in_array($g, ['ж', 'f', 'female', 'женский', 'ayol'], true) ? 'female' : $row['gender']);
            }
            if (! empty($row['birth_date'])) {
                $row['birth_date'] = $this->date($row['birth_date']) ?? $row['birth_date'];
            }
            $v = Validator::make($row, [
                'first_name' => 'required|string|max:100', 'last_name' => 'nullable|string|max:100',
                'phone' => ['nullable', 'regex:/^[+\d\s\-()]{7,20}$/'], 'birth_date' => 'nullable|date|before:today',
                'gender' => 'nullable|in:male,female', 'address' => 'nullable|string|max:255',
                'parent_name' => 'nullable|string|max:150', 'parent_phone' => ['nullable', 'regex:/^[+\d\s\-()]{7,20}$/'],
            ]);
            $rowErrors = $v->errors()->all();
            $norm = Student::normalizePhone($row['phone'] ?? null);
            if ($norm) {
                if (isset($existing[$norm]) || isset($seenPhones[$norm])) {
                    $rowErrors[] = 'Дубль: ученик с таким телефоном уже есть';
                    $duplicates++;
                }
                $seenPhones[$norm] = true;
            }
            if ($rowErrors) {
                $errors[$n] = $rowErrors;
            }
            $rows[$n] = $row;
        }

        return ['rows' => $rows, 'errors' => $errors, 'valid' => count($rows) - count(array_intersect_key($errors, $rows)), 'duplicates' => $duplicates];
    }

    protected function date(string $v): ?string
    {
        foreach (['d.m.Y', 'd/m/Y', 'Y-m-d', 'd-m-Y'] as $fmt) {
            $d = \DateTime::createFromFormat($fmt, $v);
            if ($d && $d->format($fmt) === $v) {
                return $d->format('Y-m-d');
            }
        }

        return null;
    }

    /** Imports only valid rows, all in one transaction. Returns number of created students. */
    public function import(array $parsed, int $branchId): int
    {
        Branch::findOrFail($branchId);

        return DB::transaction(function () use ($parsed, $branchId) {
            $count = 0;
            foreach ($parsed['rows'] as $n => $row) {
                if (isset($parsed['errors'][$n])) {
                    continue;
                }
                $student = Student::create([
                    'first_name' => $row['first_name'], 'last_name' => $row['last_name'] ?? null, 'phone' => $row['phone'] ?? null,
                    'birth_date' => $row['birth_date'] ?? null, 'gender' => $row['gender'] ?? null, 'address' => $row['address'] ?? null,
                    'branch_id' => $branchId, 'status' => 'active', 'status_changed_at' => today()->toDateString(), 'registered_at' => today()->toDateString(),
                ]);
                if (! empty($row['parent_name']) || ! empty($row['parent_phone'])) {
                    $g = (! empty($row['parent_phone']) ? Guardian::where('phone', Guardian::normalizePhone($row['parent_phone']))->first() : null)
                        ?? Guardian::create(['full_name' => $row['parent_name'] ?: 'Родитель', 'phone' => $row['parent_phone'] ?? null]);
                    $student->guardians()->attach($g->id, ['is_primary' => true]);
                }
                StudentEvent::log($student, 'created', 'Импорт из файла');
                $count++;
            }

            return $count;
        });
    }
}
