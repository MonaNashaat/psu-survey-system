<?php

namespace App\Exports;

use App\Models\Course;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

class CoursesExport extends StringValueBinder implements FromQuery, WithCustomValueBinder, WithHeadings, WithMapping
{
    public function __construct(private Builder $courses) {}

    public function query(): Builder
    {
        return $this->courses;
    }

    public function headings(): array
    {
        return ['كود المقرر', 'اسم المقرر بالعربية', 'اسم المقرر بالإنجليزية', 'القسم', 'الكلية'];
    }

    public function map($course): array
    {
        /** @var Course $course */
        return [
            $course->code,
            $course->name_ar,
            $course->name_en,
            $course->department?->name_ar,
            $course->department?->faculty?->name_ar,
        ];
    }
}
