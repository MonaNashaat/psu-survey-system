<?php

namespace App\Exports;

use App\Models\CourseOffering;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

class CourseOfferingsExport extends StringValueBinder implements FromQuery, WithCustomValueBinder, WithHeadings, WithMapping
{
    public const HEADINGS = [
        'course_code' => 'كود المقرر',
        'course_name' => 'المقرر',
        'department_name' => 'القسم',
        'faculty_name' => 'الكلية',
        'academic_year' => 'العام الأكاديمي',
        'semester' => 'الفصل الدراسي',
        'level' => 'الفرقة',
        'instructor_name' => 'القائم على التدريس',
        'assistant_name' => 'الهيئة المعاونة',
        'course_id' => 'معرّف المقرر',
    ];

    public const SEMESTER_LABELS = [
        'first' => 'الفصل الدراسي الأول',
        'second' => 'الفصل الدراسي الثاني',
        'summer' => 'الفصل الصيفي',
    ];

    public function __construct(private Builder $offerings) {}

    public function query(): Builder
    {
        return $this->offerings;
    }

    public function headings(): array
    {
        return array_values(self::HEADINGS);
    }

    public function map($offering): array
    {
        /** @var CourseOffering $offering */
        return [
            $offering->course?->code,
            $offering->course?->name_ar,
            $offering->course?->department?->name_ar,
            $offering->course?->department?->faculty?->name_ar,
            $offering->academic_year,
            self::SEMESTER_LABELS[$offering->semester] ?? $offering->semester,
            $offering->level,
            $offering->instructor_name,
            $offering->assistant_name,
            $offering->course_id,
        ];
    }
}
