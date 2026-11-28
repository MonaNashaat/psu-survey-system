<?php

namespace App\Imports;

use App\Exports\CourseOfferingsExport;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\User;
use App\Rules\AcademicYear;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;

class CourseOfferingsImport implements ToCollection, WithHeadingRow
{
    private int $added = 0;
    private int $updated = 0;
    private int $unchanged = 0;
    private array $skipped = [];
    private int $sheet = 0;

    public function __construct(private User $user) {}

    public function summary(): array
    {
        return [
            'added' => $this->added,
            'updated' => $this->updated,
            'unchanged' => $this->unchanged,
            'skipped' => $this->skipped,
        ];
    }

    public function collection(Collection $rows): void
    {
        $this->sheet++;
        $aliases = HeadingRowFormatter::format(CourseOfferingsExport::HEADINGS);
        $semesterCodes = array_flip(CourseOfferingsExport::SEMESTER_LABELS);

        foreach ($rows as $index => $row) {
            if (collect($row)->every(fn ($value) => blank($value))) {
                continue;
            }

            $read = fn (string $field) => trim((string) ($row[$field] ?? $row[$aliases[$field]] ?? ''));
            $courseCode = $read('course_code');
            $academicYear = $read('academic_year');
            $semester = strtolower($read('semester'));
            $semester = $semesterCodes[$semester] ?? $semester;
            $level = $read('level');
            $instructorName = $read('instructor_name');
            $assistantName = $read('assistant_name');

            $required = [
                'كود المقرر' => $courseCode,
                'العام الأكاديمي' => $academicYear,
                'الفصل الدراسي' => $semester,
                'الفرقة' => $level,
            ];
            $missing = array_keys(array_filter($required, fn ($value) => $value === ''));

            if ($missing) {
                $this->skip($index + 2, $courseCode, 'بيانات ناقصة: ' . implode('، ', $missing) . '.');
                continue;
            }

            $academicYear = AcademicYear::normalize($academicYear);
            if ($academicYear === null) {
                $this->skip($index + 2, $courseCode, 'العام الأكاديمي غير صالح. ' . AcademicYear::MESSAGE);
                continue;
            }

            if (!in_array($semester, ['first', 'second', 'summer'], true)) {
                $this->skip($index + 2, $courseCode, 'الفصل الدراسي غير صالح. القيم المسموحة: first أو second أو summer.');
                continue;
            }

            if (max(mb_strlen($level), mb_strlen($instructorName), mb_strlen($assistantName)) > 255) {
                $this->skip($index + 2, $courseCode, 'أحد حقول الفرقة أو القائم على التدريس أو الهيئة المعاونة يتجاوز 255 حرفًا.');
                continue;
            }

            $courseQuery = Course::query()->where('code', $courseCode);

            if ($this->user->isFacultyAdmin()) {
                $courseQuery->whereHas('department', function ($query) {
                    $query->where('faculty_id', $this->user->faculty_id);
                });
            }

            if ($this->user->isDepartmentAdmin()) {
                $courseQuery->where('department_id', $this->user->department_id);
            }

            if ($read('department_name') !== '') {
                $courseQuery->whereRelation('department', 'name_ar', $read('department_name'));
            }

            if ($read('faculty_name') !== '') {
                $courseQuery->whereRelation('department.faculty', 'name_ar', $read('faculty_name'));
            }

            $courseId = $read('course_id');
            if ($courseId !== '') {
                if (!ctype_digit($courseId)) {
                    $this->skip($index + 2, $courseCode, 'معرّف المقرر غير صالح.');
                    continue;
                }

                $courseQuery->whereKey($courseId);
            } elseif ($read('course_name') !== '') {
                $courseQuery->where('name_ar', $read('course_name'));
            }

            $courses = (clone $courseQuery)->limit(2)->get();

            if ($courses->count() > 1) {
                $matchingOfferings = $courseQuery
                    ->whereHas('offerings', fn ($query) => $query->where('semester', $semester)->where('level', $level))
                    ->limit(2)
                    ->get();

                if ($matchingOfferings->count() === 1) {
                    $courses = $matchingOfferings;
                }
            }

            if ($courses->count() !== 1) {
                $this->skip($index + 2, $courseCode, $courses->isEmpty()
                    ? 'كود المقرر غير موجود ضمن المقررات المتاحة لحسابك.'
                    : 'تعذّر تحديد المقرر من الكود والفصل الدراسي والفرقة. استخدم ملف التصدير الذي يحتوي على معرّف المقرر.');
                continue;
            }

            $course = $courses->first();
            $offering = CourseOffering::query()
                ->where('course_id', $course->id)
                ->where('semester', $semester)
                ->where('level', $level)
                ->forAcademicYear($academicYear)
                ->orderBy('id')
                ->first() ?? new CourseOffering;

            $offering->fill([
                'course_id' => $course->id,
                'academic_year' => $academicYear,
                'semester' => $semester,
                'level' => $level,
                'instructor_name' => $instructorName !== '' ? $instructorName : null,
                'assistant_name' => $assistantName !== '' ? $assistantName : null,
            ]);

            if (!$offering->exists) {
                $offering->save();
                $this->added++;
            } elseif ($offering->isDirty()) {
                $offering->save();
                $this->updated++;
            } else {
                $this->unchanged++;
            }
        }
    }

    private function skip(int $row, string $courseCode, string $reason): void
    {
        $this->skipped[] = [
            'sheet' => $this->sheet,
            'row' => $row,
            'course_code' => mb_strimwidth($courseCode, 0, 80, '…'),
            'reason' => $reason,
        ];
    }
}
