<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Faculty;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class AcademicOfferingImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_reports_successful_and_skipped_rows_and_continues_after_errors(): void
    {
        $admin = User::factory()->create(['role' => 'university_admin']);
        $faculty = Faculty::create(['name_ar' => 'Faculty']);
        $department = $faculty->departments()->create(['name_ar' => 'Department']);
        $course = Course::create(['department_id' => $department->id, 'code' => 'C101', 'name_ar' => 'Course']);
        $course->offerings()->create([
            'academic_year' => '2026/2027', 'semester' => 'first', 'level' => '1', 'instructor_name' => 'Old',
        ]);

        $file = UploadedFile::fake()->createWithContent('offerings.csv', <<<'CSV'
course_code,academic_year,semester,level,instructor_name,assistant_name
C101,2026/2027,first,1,New,
C101,2026/2027,second,1,,
UNKNOWN,2026/2027,first,1,,
C101,2026/2027,first,,,
C101,2026/2028,first,2,,
C101,2026/2027,wrong,2,,
C101,2026/2027,first,1,New,
C101,2026-2027,summer,1,,
CSV);

        $this->actingAs($admin)
            ->post(route('admin.academic.offerings.import'), ['file' => $file])
            ->assertRedirect(route('admin.academic.offerings.index'))
            ->assertSessionHas('offerings_import_summary', function (array $summary) {
                return $summary['added'] === 2
                    && $summary['updated'] === 1
                    && $summary['unchanged'] === 1
                    && array_column($summary['skipped'], 'row') === [4, 5, 6, 7];
            });

        $this->assertDatabaseCount('course_offerings', 3);
        $this->assertDatabaseHas('course_offerings', ['course_id' => $course->id, 'semester' => 'first', 'instructor_name' => 'New']);
        $this->get(route('admin.academic.offerings.index'))
            ->assertOk()
            ->assertSee('نتيجة الاستيراد')
            ->assertSee('كود المقرر غير موجود ضمن المقررات المتاحة لحسابك.')
            ->assertSee('بيانات ناقصة: الفرقة.')
            ->assertSee('العام الأكاديمي غير صالح.')
            ->assertSee('الفصل الدراسي غير صالح.');
    }

    public function test_shared_course_code_can_be_imported_for_different_semesters(): void
    {
        $admin = User::factory()->create(['role' => 'university_admin']);
        $faculty = Faculty::create(['name_ar' => 'Faculty']);
        $department = $faculty->departments()->create(['name_ar' => 'Department']);
        $firstCourse = Course::create(['department_id' => $department->id, 'code' => 'ARC102', 'name_ar' => 'Architecture']);
        $secondCourse = Course::create(['department_id' => $department->id, 'code' => 'ARC102', 'name_ar' => 'Architecture']);
        $firstCourse->offerings()->create(['academic_year' => '2025/2026', 'semester' => 'first', 'level' => '1']);
        $secondCourse->offerings()->create(['academic_year' => '2025/2026', 'semester' => 'second', 'level' => '1']);

        $file = UploadedFile::fake()->createWithContent('offerings.csv', <<<'CSV'
course_code,academic_year,semester,level
ARC102,2026/2027,first,1
ARC102,2026/2027,second,1
CSV);

        $this->actingAs($admin)->post(route('admin.academic.offerings.import'), ['file' => $file])
            ->assertSessionHas('offerings_import_summary.added', 2);
        $this->assertDatabaseHas('course_offerings', ['course_id' => $firstCourse->id, 'academic_year' => '2026/2027', 'semester' => 'first']);
        $this->assertDatabaseHas('course_offerings', ['course_id' => $secondCourse->id, 'academic_year' => '2026/2027', 'semester' => 'second']);
    }

    public function test_exported_workbook_can_be_reimported_after_changing_the_academic_year(): void
    {
        $admin = User::factory()->create(['role' => 'university_admin']);
        $faculty = Faculty::create(['name_ar' => 'Faculty']);
        $department = $faculty->departments()->create(['name_ar' => 'Department']);
        $course = Course::create(['department_id' => $department->id, 'code' => '001', 'name_ar' => 'Course']);
        $course->offerings()->create([
            'academic_year' => '2026/2027', 'semester' => 'first', 'level' => '1', 'instructor_name' => 'Instructor',
        ]);

        $this->actingAs($admin);
        $download = $this->get(route('admin.academic.offerings.export'))->assertDownload('course-offerings.xlsx');
        $path = $download->baseResponse->getFile()->getPathname();

        try {
            $workbook = IOFactory::load($path);
            $workbook->getActiveSheet()->setCellValue('E2', '2027/2028');
            IOFactory::createWriter($workbook, 'Xlsx')->save($path);

            $this->post(route('admin.academic.offerings.import'), [
                'file' => new UploadedFile($path, 'offerings.xlsx', null, null, true),
            ])->assertSessionHas('offerings_import_summary', [
                'added' => 1, 'updated' => 0, 'unchanged' => 0, 'skipped' => [],
            ]);
        } finally {
            unlink($path);
        }

        $this->assertDatabaseCount('course_offerings', 2);
        $this->assertDatabaseHas('course_offerings', [
            'course_id' => $course->id, 'academic_year' => '2027/2028', 'semester' => 'first', 'instructor_name' => 'Instructor',
        ]);
    }
}
