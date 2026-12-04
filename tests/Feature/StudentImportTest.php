<?php

namespace Tests\Feature;

use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class StudentImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_preview_flags_errors_and_duplicates_then_imports_valid_rows(): void
    {
        $org = $this->makeOrg();
        $admin = $this->makeUser('super_admin');
        $this->makeStudent(['phone' => '+998901111111']);
        $csv = "Имя;Фамилия;Телефон;Дата рождения;Пол\n"
            ."Алишер;Каримов;+998 90 222 22 22;15.03.2012;М\n"
            ."Дубль;X;90 111 11 11;;\n"
            .";Без имени;+998903333333;;\n"
            ."Плохой;Тел;abc;;\n"
            ."Мадина;Рахимова;+998904444444;2011-01-02;ж\n";
        $file = UploadedFile::fake()->createWithContent('s.csv', $csv);

        $res = $this->actingAs($admin)->post('/students-import/preview', ['file' => $file, 'branch_id' => $this->branch()->id])->assertOk();
        $res->assertSee('Дубль: ученик с таким телефоном');
        $token = $res->viewData('token');
        $this->assertSame(2, $res->viewData('preview')['valid']);

        \App\Support\Tenant::set($org->id);
        $before = Student::count();
        $this->actingAs($admin)->post('/students-import/commit', ['token' => $token, 'branch_id' => $this->branch()->id])->assertRedirect('/students');
        \App\Support\Tenant::set($org->id);
        $this->assertSame($before + 2, Student::count());
        $this->assertSame('female', Student::where('first_name', 'Мадина')->value('gender'));
    }

    public function test_requires_import_permission(): void
    {
        $this->makeOrg();
        $u = $this->makeUser('teacher');
        $this->actingAs($u)->get('/students-import')->assertForbidden();
    }
}
