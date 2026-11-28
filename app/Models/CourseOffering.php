<?php

namespace App\Models;

use App\Rules\AcademicYear;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class CourseOffering extends Model
{
    protected $fillable = [
        'course_id',
        'academic_year',
        'semester',
        'level',
        'instructor_name',
        'assistant_name',
    ];

    protected function academicYear(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value === null ? null : (AcademicYear::normalize($value) ?? $value),
            set: fn (?string $value) => $value === null ? null : (AcademicYear::normalize($value) ?? $value),
        );
    }

    public function scopeForAcademicYear(Builder $query, string $year): Builder
    {
        return $query->whereRaw(
            "REPLACE(REPLACE(academic_year, ' ', ''), '-', '/') = ?",
            [$year],
        );
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function surveys()
    {
        return $this->hasMany(Survey::class);
    }
}