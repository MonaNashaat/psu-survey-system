<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'faculty_id',
        'department_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function faculty()
    {
        return $this->belongsTo(Faculty::class);
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function surveyPermissions()
    {
        return $this->hasMany(SurveyPermission::class);
    }

    public function permittedSurveys()
    {
        return $this->belongsToMany(Survey::class, 'survey_permissions')
            ->withPivot('permission_type')
            ->withTimestamps();
    }

    public function monitoredAdmins()
    {
        return $this->belongsToMany(self::class, 'user_survey_monitoring', 'supervisor_user_id', 'monitored_user_id')
            ->withTimestamps();
    }

    public function surveySupervisors()
    {
        return $this->belongsToMany(self::class, 'user_survey_monitoring', 'monitored_user_id', 'supervisor_user_id')
            ->withTimestamps();
    }

    public function isUniversityAdmin(): bool
    {
        return $this->role === 'university_admin';
    }
    public function isPresidencyAdmin(): bool
    {
        return $this->role === 'presidency_admin';
    }

    public function isUniversityUnit(): bool
    {
        return $this->role === 'university_unit';
    }

    public function canManageUniversitySurveys(): bool
    {
        return $this->isUniversityAdmin() || $this->isPresidencyAdmin() || $this->isUniversityUnit();
    }

    public function isFacultyAdmin(): bool
    {
        return $this->role === 'faculty_admin';
    }

    public function isDepartmentAdmin(): bool
    {
        return $this->role === 'department_admin';
    }

    public function isResultsViewer(): bool
    {
        return $this->role === 'results_viewer';
    }

    /**
     * عامّة لأي مستخدم إداري.
     */
    public function isAdmin(): bool
    {
        return in_array($this->role, [
            'university_admin',
            'presidency_admin',
            'university_unit',
            'faculty_admin',
            'department_admin',
        ], true);
    }

    /**
     * للتوافق المؤقت لو كان عندك كود قديم يعتمد على الاسم القديم.
     */
    public function isDepartmentManager(): bool
    {
        return $this->isDepartmentAdmin();
    }
    public function roleLabel(): string
    {
        return match ($this->role) {
            'university_admin' => 'أدمن جامعة',
            'university_unit' => 'وحدة جامعية',
            'presidency_admin' => 'المكتب الفني لرئيس الجامعة',
            'faculty_admin' => 'أدمن كلية',
            'department_admin' => 'أدمن قسم',
            'results_viewer' => 'عرض نتائج فقط',
            default => $this->role,
        };
    }
    public function canViewSurveyResults(Survey $survey): bool
    {
        if ($this->canMonitorSurvey($survey)) {
            return true;
        }

        // University and presidency admins can view results
        // only for university surveys they own.
        if ($this->canManageUniversitySurveys()) {
            return $survey->scope_level === 'university'
                && $survey->owner_user_id !== null
                && (int) $survey->owner_user_id === (int) $this->id;
        }
    
        // Faculty admins can view faculty and department survey results.
        if ($this->isFacultyAdmin()) {
            return in_array($survey->scope_level, ['faculty', 'department'], true)
                && $survey->faculty_id !== null
                && (int) $survey->faculty_id === (int) $this->faculty_id;
        }
    
        // Department admins can view their department survey results.
        if ($this->isDepartmentAdmin()) {
            return $survey->scope_level === 'department'
                && $survey->department_id !== null
                && (int) $survey->department_id === (int) $this->department_id;
        }
    
        // Explicitly authorized viewers.
        if ($this->isResultsViewer()) {
            return $this->surveyPermissions()
                ->where('survey_id', $survey->id)
                ->where('permission_type', 'view_results')
                ->exists();
        }
    
        return false;
    }

    public function canMonitorSurvey(Survey $survey): bool
    {
        if ($this->monitoredAdmins()->whereKey($survey->owner_user_id)->exists()) {
            return true;
        }

        $facultyIds = $this->monitoredAdmins()->whereNotNull('faculty_id')->pluck('faculty_id')->unique();
        if ($facultyIds->contains((int) $survey->faculty_id)
            || $facultyIds->contains((int) $survey->department?->faculty_id)
            || $facultyIds->contains((int) $survey->courseOffering?->course?->department?->faculty_id)) {
            return true;
        }

        $departmentIds = $this->monitoredAdmins()->whereNotNull('department_id')->pluck('department_id')->unique();
        return $departmentIds->contains((int) $survey->department_id)
            || $departmentIds->contains((int) $survey->courseOffering?->course?->department_id);
    }
}
