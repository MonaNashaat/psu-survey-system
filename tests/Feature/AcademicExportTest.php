<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class AcademicExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_department_admin_can_download_both_spreadsheets_for_their_department(): void
    {
        $faculty = Faculty::create(['name_ar' => 'Faculty']);
        $department = $faculty->departments()->create(['name_ar' => 'Department A']);
        $otherDepartment = $faculty->departments()->create(['name_ar' => 'Department B']);
        $this->addCourseWithOffering($department, '001', 'Course A');
        $this->addCourseWithOffering($otherDepartment, '002', 'Course B');

        $this->actingAs(User::factory()->create([
            'role' => 'department_admin',
            'faculty_id' => $faculty->id,
            'department_id' => $department->id,
        ]));

        $courses = $this->downloadRows('courses', 'courses.xlsx');
        $this->assertCount(2, $courses);
        $this->assertSame(['001', 'Course A', null, 'Department A', 'Faculty'], $courses[1]);

        $offerings = $this->downloadRows('offerings', 'course-offerings.xlsx');
        $this->assertCount(2, $offerings);
        $this->assertSame(['001', 'Course A', 'Department A', 'Faculty', '2026/2027'], array_slice($offerings[1], 0, 5));
    }

    public function test_exports_do_not_grant_access_without_an_academic_scope(): void
    {
        $faculty = Faculty::create(['name_ar' => 'Faculty']);
        $department = $faculty->departments()->create(['name_ar' => 'Department A']);
        $this->addCourseWithOffering($department, '001', 'Course A');

        $this->actingAs(User::factory()->create(['role' => 'department_admin']));
        $this->assertCount(1, $this->downloadRows('courses', 'courses.xlsx'));
        $this->assertCount(1, $this->downloadRows('offerings', 'course-offerings.xlsx'));

        $this->actingAs(User::factory()->create(['role' => 'results_viewer']));
        $this->get(route('admin.academic.courses.export'))->assertForbidden();
        $this->get(route('admin.academic.offerings.export'))->assertForbidden();
    }

    public function test_academic_search_combines_filters_without_widening_department_access(): void
    {
        $faculty = Faculty::create(['name_ar' => 'Faculty']);
        $department = $faculty->departments()->create(['name_ar' => 'Department A']);
        $otherDepartment = $faculty->departments()->create(['name_ar' => 'Department B']);
        $this->addCourseWithOffering($department, 'ARC101', 'Architecture');
        $this->addCourseWithOffering($otherDepartment, 'ARC101', 'Outside department');
        $course = Course::where('department_id', $department->id)->sole();
        $course->offerings()->create(['academic_year' => '2026/2027', 'semester' => 'second', 'level' => '1']);
        $course->offerings()->create(['academic_year' => '2026/2027', 'semester' => 'second', 'level' => '2']);
        $course->offerings()->create(['academic_year' => '2027/2028', 'semester' => 'first', 'level' => '1']);

        $this->actingAs(User::factory()->create([
            'role' => 'department_admin',
            'faculty_id' => $faculty->id,
            'department_id' => $department->id,
        ]));

        foreach (['ARC101', 'Architecture'] as $search) {
            $this->get(route('admin.academic.courses.index', ['q' => $search]))
                ->assertOk()
                ->assertViewHas('courses', fn ($courses) => $courses->modelKeys() === [$course->id]);
        }

        $this->get(route('admin.academic.offerings.index', [
            'q' => 'ARC101',
            'academic_year' => '2026/2027',
            'semester' => 'second',
            'level' => '2',
        ]))->assertOk()->assertViewHas('offerings', fn ($offerings) =>
            $offerings->count() === 1
            && $offerings->first()->course_id === $course->id
            && $offerings->first()->semester === 'second'
            && $offerings->first()->level === '2'
            && $offerings->first()->academic_year === '2026/2027'
        );
    }

    public function test_course_and_offering_pages_keep_filters_and_show_25_records_per_page(): void
    {
        $faculty = Faculty::create(['name_ar' => 'Faculty']);
        $department = $faculty->departments()->create(['name_ar' => 'Department']);

        foreach (range(1, 26) as $number) {
            $this->addCourseWithOffering($department, "ARC{$number}", "Course {$number}");
        }
        $this->addCourseWithOffering($department, 'OTHER', 'Unrelated course');
        $this->actingAs(User::factory()->create(['role' => 'university_admin']));

        foreach (['courses' => ['q' => 'ARC'], 'offerings' => ['q' => 'ARC', 'academic_year' => '2026/2027', 'semester' => 'first', 'level' => '1']] as $section => $filters) {
            $route = "admin.academic.{$section}.index";
            $this->get(route($route, $filters))->assertOk()->assertViewHas($section, function ($records) use ($filters) {
                parse_str(parse_url($records->nextPageUrl(), PHP_URL_QUERY), $query);

                return $records->count() === 25
                    && $records->total() === 26
                    && $query === $filters + ['page' => '2'];
            });
            $this->get(route($route, $filters + ['page' => 2]))->assertOk()
                ->assertViewHas($section, fn ($records) => $records->count() === 1);
        }
    }

    private function addCourseWithOffering(Department $department, string $code, string $name): void
    {
        $course = Course::create(['department_id' => $department->id, 'code' => $code, 'name_ar' => $name]);
        $course->offerings()->create(['academic_year' => '2026/2027', 'semester' => 'first', 'level' => '1']);
    }

    private function downloadRows(string $section, string $filename): array
    {
        $response = $this->get(route("admin.academic.{$section}.export"))->assertDownload($filename);
        $file = $response->baseResponse->getFile()->getPathname();

        try {
            return IOFactory::load($file)->getActiveSheet()->toArray();
        } finally {
            unlink($file);
        }
    }
}
