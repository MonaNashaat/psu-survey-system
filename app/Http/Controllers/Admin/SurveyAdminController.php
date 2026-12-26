<?php

namespace App\Http\Controllers\Admin;

use App\Exports\SurveyResultsExport;
use App\Http\Controllers\Controller;
use App\Models\Answer;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Survey;
use App\Models\SurveyPermission;
use App\Models\SurveyResponse;
use App\Models\SurveySection;
use App\Models\SurveyTemplate;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Rules\AcademicYear;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\ActiveSurveysExport;
use App\Services\SurveyAnalysisExcelService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SurveyAdminController extends Controller
{
    public function index(Request $request)
    {
        $surveys = Survey::query()
            ->where('owner_user_id', auth()->id())
            ->with(['owner', 'faculty', 'department', 'courseOffering.course.department.faculty'])
            ->withCount('responses')
            ->latest()
            ->get();
        $manageableSurveys = $surveys->filter(fn (Survey $survey) => $this->canManageSurvey($survey));
        $manageableSurveyIds = $manageableSurveys->modelKeys();
        $activeManageableCount = $manageableSurveys->where('is_active', true)->whereNull('archived_at')->count();

        $academicYears = $surveys->pluck('display_academic_year')->filter()->unique()->sortDesc()->values();
        $title = trim($request->string('title')->toString());
        $academicYear = $request->string('academic_year')->toString();
        $status = $request->string('status')->toString();

        $surveys = $surveys->filter(function (Survey $survey) use ($title, $academicYear, $status) {
            $surveyStatus = match (true) {
                (bool) $survey->archived_at => 'archived',
                (bool) $survey->is_active => 'active',
                default => 'inactive',
            };

            return ($title === '' || mb_stripos($survey->title, $title) !== false)
                && ($academicYear === '' || $survey->display_academic_year === $academicYear)
                && ($status === '' || $surveyStatus === $status);
        });

        return view('admin.surveys.index', compact(
            'surveys', 'manageableSurveyIds', 'activeManageableCount', 'academicYears', 'title', 'academicYear', 'status'
        ));
    }

    public function __construct(

        private SurveyAnalysisExcelService $surveyAnalysisExcelService

    ) {}
    public function exportAnalysis(Survey $survey): BinaryFileResponse
    {
        $this->authorizeSurveyResultsAccess($survey);
        $filePath = $this->surveyAnalysisExcelService->export($survey);

        $safeTitle = preg_replace(
            '/[^\p{L}\p{N}\-_]+/u',
            '-',
            $survey->title ?? 'survey'
        );

        $fileName = sprintf(
            'survey-%d-%s-analysis.xlsx',
            $survey->id,
            trim($safeTitle, '-')
        );

        return response()
            ->download(
                $filePath,
                $fileName,
                [
                    'Content-Type' =>
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ]
            )
            ->deleteFileAfterSend(true);
    }

    public function create()
    {
        [$faculties, $departments, $courses, $courseOfferings] = $this->getAcademicDataForCurrentUser();
        $templates = $this->getTemplatesForCurrentUser();

        return view('admin.surveys.create', compact(
            'faculties',
            'departments',
            'courses',
            'courseOfferings',
            'templates'
        ));
    }

    public function store(Request $request)
    {
        $validated = $this->validateSurveyRequest($request);
        $user = auth()->user();
        $surveyOwner = match (true) {
            $user->isPresidencyAdmin() => Survey::OWNER_PRESIDENCY,
            $user->isUniversityUnit() => Survey::OWNER_UNIVERSITY_UNIT,
            default => Survey::OWNER_QUALITY_CENTER,
        };

        DB::transaction(function () use ($request, $validated, $user, $surveyOwner) {
            $courseOffering = $this->resolveCourseOffering($validated, $user);
            [$scopeLevel, $facultyId, $departmentId] = $this->resolveSurveyScope($validated, $user, $courseOffering);

            $department = $departmentId ? Department::find($departmentId) : null;

            $survey = Survey::create([
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,

                'scope_level' => $scopeLevel,
                'survey_owner' => $surveyOwner,
                'owner_user_id' => $user->id,
                'faculty_id' => $facultyId,
                'department_id' => $departmentId,

                'course_offering_id' => $courseOffering?->id,
                'course_title' => $courseOffering?->course?->name_ar,
                'department_name' => $courseOffering?->course?->department?->name_ar ?? $department?->name_ar,

                'semester' => $courseOffering?->semester,
                'level' => $courseOffering?->level,
                'academic_year' => $courseOffering?->academic_year,

                'is_active' => $request->has('is_active'),
                'allow_multiple_submissions' => $request->has('allow_multiple_submissions'),
                'expected_responses' => $validated['expected_responses'] ?? null,
                'auto_close_on_limit' => $request->has('auto_close_on_limit'),
            ]);

            if (!empty($validated['template_id'])) {
                $template = SurveyTemplate::with(['sections.questions.options', 'questions.options'])
                    ->findOrFail($validated['template_id']);

                $this->copyTemplateToSurvey($template, $survey);
            } else {
                $this->saveSectionsAndQuestions($survey, $validated, $request->comments_question);
            }
        });

        return redirect()->route('admin.surveys.index')
            ->with('success', 'تم إنشاء الاستبيان بنجاح');
    }

    public function show(Survey $survey)
    {
        $this->authorizeSurveyAccess($survey);

        $survey->load([
            'owner',
            'faculty',
            'department.faculty',
            'courseOffering.course.department.faculty',
            'sections.questions.options',
            'questions.options',
        ]);

        $survey->loadCount('responses');
        $canManage = $this->canManageSurvey($survey);

        return view('admin.surveys.show', compact('survey', 'canManage'));
    }

    public function edit(Survey $survey)
    {
        $this->authorizeSurveyManagement($survey);

        $survey->load([
            'faculty',
            'department',
            'courseOffering.course.department.faculty',
            'sections.questions.options',
            'questions',
        ]);

        [$faculties, $departments, $courses, $courseOfferings] = $this->getAcademicDataForCurrentUser();
        $templates = $this->getTemplatesForCurrentUser();

        return view('admin.surveys.edit', compact(
            'survey',
            'faculties',
            'departments',
            'courses',
            'courseOfferings',
            'templates'
        ));
    }

    public function update(Request $request, Survey $survey)
    {
        $this->authorizeSurveyManagement($survey);
        return DB::transaction(function () use ($request, $survey) {
            $survey = Survey::lockForMutation($survey->id);
            $this->authorizeSurveyManagement($survey);

            if ($survey->archived_at || $survey->responses()->exists()) {
                return redirect()
                    ->route('admin.surveys.show', $survey)
                    ->with('error', 'لا يمكن تعديل استبيان مؤرشف أو استبيان سجّل إجابات.');
            }

            $validated = $this->validateSurveyRequest($request);
            $user = auth()->user();
            $courseOffering = $this->resolveCourseOffering($validated, $user);
            [$scopeLevel, $facultyId, $departmentId] = $this->resolveSurveyScope($validated, $user, $courseOffering);

            $department = $departmentId ? Department::find($departmentId) : null;

            $survey->update([
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,

                'scope_level' => $scopeLevel,
                'faculty_id' => $facultyId,
                'department_id' => $departmentId,

                'course_offering_id' => $courseOffering?->id,
                'course_title' => $courseOffering?->course?->name_ar,
                'department_name' => $courseOffering?->course?->department?->name_ar ?? $department?->name_ar,

                'semester' => $courseOffering?->semester,
                'level' => $courseOffering?->level,
                'academic_year' => $courseOffering?->academic_year,

                'is_active' => $request->has('is_active'),
                'allow_multiple_submissions' => $request->has('allow_multiple_submissions'),
                'expected_responses' => $validated['expected_responses'] ?? null,
                'auto_close_on_limit' => $request->has('auto_close_on_limit'),
            ]);

            Question::where('survey_id', $survey->id)->delete();
            SurveySection::where('survey_id', $survey->id)->delete();

            if (!empty($validated['template_id'])) {
                $template = SurveyTemplate::with(['sections.questions.options', 'questions.options'])
                    ->findOrFail($validated['template_id']);

                $this->copyTemplateToSurvey($template, $survey);
            } else {
                $this->saveSectionsAndQuestions($survey, $validated, $request->comments_question);
            }
            return redirect()->route('admin.surveys.show', $survey)
                ->with('success', 'تم تعديل الاستبيان بنجاح');
        }, 3);
    }

    public function closeActive()
    {
        $user = auth()->user();

        $surveys = match (true) {
            $user->canManageUniversitySurveys() => Survey::where('scope_level', 'university')
                ->where('owner_user_id', $user->id),
            $user->isFacultyAdmin() && $user->faculty_id !== null => Survey::where('scope_level', 'faculty')
                ->where('faculty_id', $user->faculty_id),
            $user->isDepartmentAdmin() && $user->department_id !== null => Survey::where('scope_level', 'department')
                ->where('department_id', $user->department_id),
            default => abort(403),
        };

        $closed = $surveys->where('is_active', true)
            ->whereNull('archived_at')
            ->update(['is_active' => false]);

        return redirect()->route('admin.surveys.index')
            ->with('success', $closed
                ? "تم إغلاق الاستبيانات النشطة. عدد الاستبيانات التي تم إغلاقها: {$closed}"
                : 'لا توجد استبيانات نشطة يمكنك إغلاقها.');
    }

    public function close(Survey $survey)
    {
        $this->authorizeSurveyManagement($survey);

        return DB::transaction(function () use ($survey) {
            $survey = Survey::lockForMutation($survey->id);
            $this->authorizeSurveyManagement($survey);
            $survey->update(['is_active' => false]);

            return redirect()->route('admin.surveys.show', $survey)
                ->with('success', 'تم إغلاق الاستبيان وإيقاف استقبال الردود.');
        }, 3);
    }

    public function reopen(Survey $survey)
    {
        $this->authorizeSurveyManagement($survey);

        return DB::transaction(function () use ($survey) {
            $survey = Survey::lockForMutation($survey->id);
            $this->authorizeSurveyManagement($survey);
            $redirect = redirect()->route('admin.surveys.show', $survey);

            if ($survey->archived_at) {
                return $redirect->with('error', 'لا يمكن إعادة فتح استبيان مؤرشف.');
            }

            if ($this->isAutomaticallyClosedAtLimit($survey)) {
                return $redirect->with('error', 'لا يمكن إعادة فتح الاستبيان بعد بلوغ الحد الأقصى للردود مع تفعيل الإغلاق التلقائي.');
            }

            $survey->update(['is_active' => true]);

            return $redirect->with('success', 'تمت إعادة فتح الاستبيان لاستقبال الردود.');
        }, 3);
    }

    private function isAutomaticallyClosedAtLimit(Survey $survey): bool
    {
        return $survey->auto_close_on_limit && $survey->hasReachedResponseLimit();
    }

    public function processSelection(Request $request)
    {
        $validated = $request->validate([
            'action' => 'required|in:export,activate,deactivate',
            'survey_ids' => 'required|array|min:1',
            'survey_ids.*' => 'required|integer|min:1|distinct',
        ], [
            'survey_ids.required' => 'اختاري استبيانًا واحدًا على الأقل.',
        ]);

        $ids = array_map('intval', $validated['survey_ids']);
        $user = $request->user();

        if ($validated['action'] === 'export') {
            abort_unless($this->getVisibleSurveysQuery($user)->whereKey($ids)->count() === count($ids), 403);

            return Excel::download(
                new ActiveSurveysExport($user, $ids),
                'selected-surveys-' . now()->format('Y-m-d-H-i') . '.xlsx'
            );
        }

        $activate = $validated['action'] === 'activate';
        sort($ids, SORT_NUMERIC);

        [$updated, $skipped] = DB::transaction(function () use ($ids, $activate) {
            $updated = 0;
            $skipped = 0;

            foreach ($ids as $id) {
                $survey = Survey::lockForMutation($id);
                $this->authorizeSurveyManagement($survey);

                if ($survey->archived_at || ($activate && $this->isAutomaticallyClosedAtLimit($survey))) {
                    $skipped++;
                    continue;
                }

                if ((bool) $survey->is_active !== $activate) {
                    $survey->update(['is_active' => $activate]);
                    $updated++;
                }
            }

            return [$updated, $skipped];
        }, 3);

        $message = "تم تغيير حالة {$updated} من الاستبيانات المحددة.";
        if ($skipped > 0) {
            $message .= " تم تخطي {$skipped} بسبب الأرشفة أو الإغلاق التلقائي عند بلوغ حد الردود.";
        }

        return back()->with('success', $message);
    }

    public function archive(Survey $survey)
    {
        $this->authorizeSurveyManagement($survey);

        return DB::transaction(function () use ($survey) {
            $survey = Survey::lockForMutation($survey->id);
            $this->authorizeSurveyManagement($survey);
            $survey->update([
                'is_active' => false,
                'archived_at' => $survey->archived_at ?? now(),
            ]);

            return redirect()->route('admin.surveys.show', $survey)
                ->with('success', 'تمت أرشفة الاستبيان وحفظ نتائجه.');
        }, 3);
    }

    public function destroy(Survey $survey)
    {
        $this->authorizeSurveyManagement($survey);

        return DB::transaction(function () use ($survey) {
            $survey = Survey::lockForMutation($survey->id);
            $this->authorizeSurveyManagement($survey);

            if ($survey->archived_at || $survey->responses()->exists()) {
                return redirect()->route('admin.surveys.show', $survey)
                    ->with('error', 'الحذف متاح للاستبيانات غير المؤرشفة التي لم تستقبل ردودًا.');
            }

            $survey->delete();

            return redirect()->route('admin.surveys.index')
                ->with('success', 'تم حذف الاستبيان بنجاح');
        }, 3);
    }

    public function results(Survey $survey)
    {
        $this->authorizeSurveyResultsAccess($survey);

        $survey->load([
            'faculty',
            'department',
            'courseOffering.course.department.faculty',
            'sections.questions.options',
            'questions.options',
            'responses.answers',
        ]);

        $responsesCount = $survey->responses->count();
        $questionStats = [];

        foreach ($survey->sections as $section) {
            foreach ($section->questions as $question) {
                $questionStats[$question->id] = $this->buildQuestionStats($question, $survey);
            }
        }

        $standaloneQuestions = $survey->questions->whereNull('survey_section_id');
        foreach ($standaloneQuestions as $question) {
            $questionStats[$question->id] = $this->buildQuestionStats($question, $survey);
        }

        return view('admin.surveys.results', compact('survey', 'responsesCount', 'questionStats'));
    }

    public function exportExcel(Survey $survey)
    {
        $this->authorizeSurveyResultsAccess($survey);

        return Excel::download(new SurveyResultsExport($survey), 'survey-results-' . $survey->id . '.xlsx');
    }

    public function exportPdf(Survey $survey)
    {
        $this->authorizeSurveyResultsAccess($survey);

        $survey->load([
            'faculty',
            'department',
            'courseOffering.course.department.faculty',
            'sections.questions.options',
            'questions.options',
            'responses.answers',
        ]);

        $responsesCount = $survey->responses->count();
        $questionStats = [];

        foreach ($survey->sections as $section) {
            foreach ($section->questions as $question) {
                $questionStats[$question->id] = $this->buildQuestionStats($question, $survey);
            }
        }

        $standaloneQuestions = $survey->questions->whereNull('survey_section_id');
        foreach ($standaloneQuestions as $question) {
            $questionStats[$question->id] = $this->buildQuestionStats($question, $survey);
        }

        $pdf = Pdf::loadView('admin.surveys.results-pdf', [
            'survey' => $survey,
            'responsesCount' => $responsesCount,
            'questionStats' => $questionStats,
        ]);

        return $pdf->download('survey-results-' . $survey->id . '.pdf');
    }

    public function permissions(Survey $survey)
    {
        $user = auth()->user();

        if (!$user->isUniversityAdmin()) {
            abort(403, 'ليس لديك صلاحية إدارة الاستبيانات');
        }

        $this->authorizeSurveyManagement($survey);

        $survey->load('permissions.user');

        $users = User::orderBy('name')->get();

        return view('admin.surveys.permissions', compact('survey', 'users'));
    }

    public function storePermission(Request $request, Survey $survey)
    {
        $user = auth()->user();

        if (!$user->isUniversityAdmin()) {
            abort(403, 'ليس لديك صلاحية إدارة الاستبيانات');
        }

        $this->authorizeSurveyManagement($survey);

        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'permission_type' => 'required|in:view_results',
        ]);

        SurveyPermission::firstOrCreate([
            'survey_id' => $survey->id,
            'user_id' => $validated['user_id'],
            'permission_type' => $validated['permission_type'],
        ]);

        return redirect()
            ->route('admin.surveys.permissions', $survey->id)
            ->with('success', 'تم منح الصلاحية بنجاح');
    }

    public function destroyPermission(
        Survey $survey,
        SurveyPermission $permission
    ) {
        $user = auth()->user();

        if (!$user->isUniversityAdmin()) {
            abort(403, 'ليس لديك صلاحية إدارة الاستبيانات');
        }

        $this->authorizeSurveyManagement($survey);

        if ((int) $permission->survey_id !== (int) $survey->id) {
            abort(404);
        }

        $permission->delete();

        return redirect()
            ->route('admin.surveys.permissions', $survey->id)
            ->with('success', 'تم حذف الصلاحية بنجاح');
    }

    public function dashboard()
    {
        $user = auth()->user();

        if ($user->monitoredAdmins()->exists()) {
            $monitored = $user->monitoredAdmins()->with('faculty')->get();
            $surveyQuery = $this->getMonitoredSurveysQuery($user)
                ->with(['owner', 'faculty', 'department.faculty', 'courseOffering.course.department.faculty'])
                ->withCount('responses')
                ->latest();
            $allSurveys = (clone $surveyQuery)->get();
            $surveys = $surveyQuery->paginate(15)->withQueryString();
            $facultySummary = Faculty::query()->orderBy('name_ar')->get()->map(function (Faculty $faculty) use ($allSurveys) {
                $facultySurveys = $allSurveys->filter(fn (Survey $survey) =>
                    (int) ($survey->faculty_id ?? $survey->department?->faculty_id ?? $survey->courseOffering?->course?->department?->faculty_id) === (int) $faculty->id
                );

                return [
                    'faculty' => $faculty,
                    'surveys' => $facultySurveys->count(),
                    'responses' => $facultySurveys->sum('responses_count'),
                ];
            })->filter(fn ($row) => $row['surveys'] > 0)->values();

            return view('admin.monitoring.dashboard', [
                'monitored' => $monitored,
                'surveys' => $surveys,
                'facultySummary' => $facultySummary,
                'totalMonitoredResponses' => $allSurveys->sum('responses_count'),
                'totalMonitoredSurveys' => $allSurveys->count(),
            ]);
        }

        $surveys = $this->getVisibleSurveysQuery($user)
            ->with(['faculty', 'department', 'courseOffering.course.department.faculty'])
            ->withCount('responses')
            ->latest()
            ->get();

        $surveyIds = $surveys->pluck('id');

        $totalSurveys = $surveys->count();
        $activeSurveys = $surveys->where('is_active', true)->count();
        $totalResponses = SurveyResponse::whereIn('survey_id', $surveyIds)->count();
        $latestSurveys = $surveys->take(5);
        $responsesChartLabels = $surveys->pluck('title')->values();
        $responsesChartData = $surveys->pluck('responses_count')->values();

        $averageRatings = [];

        foreach ($surveys as $survey) {

            $avg = Answer::whereHas('response', function ($query) use ($survey) {
                $query->where('survey_id', $survey->id);
            })
                ->whereHas('question', function ($query) {
                    $query->where('type', 'scale');
                })
                ->whereNotNull('answer_value')
                ->avg('answer_value');

            $averageRatings[] = $avg !== null
                ? round((float) $avg, 2)
                : 0;
        }

        return view('admin.dashboard', compact(
            'totalSurveys',
            'activeSurveys',
            'totalResponses',
            'latestSurveys',
            'responsesChartLabels',
            'responsesChartData',
            'averageRatings'
        ));
    }

    private function validateSurveyRequest(Request $request): array
    {
        $request->merge([
            'auto_close_on_limit' => $request->has('auto_close_on_limit'),
        ]);

        $rules = [
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'template_id' => 'nullable|exists:survey_templates,id',

            'survey_scope' => 'required|in:general,course',
            'scope_level' => 'nullable|in:university,faculty,department',

            'faculty_id' => 'nullable|exists:faculties,id',
            'department_id' => 'nullable|exists:departments,id',
            'course_offering_id' => 'nullable|exists:course_offerings,id',

            'expected_responses' => 'nullable|integer|min:1',
            'auto_close_on_limit' => 'nullable|boolean',
        ];

        if (empty($request->template_id)) {
            $rules = array_merge($rules, [
                'sections' => 'required|array|min:1',
                'sections.*.title' => 'required|string|max:255',
                'sections.*.questions' => 'required|array|min:1',
                'sections.*.questions.*.question_text' => 'required|string',
                'sections.*.questions.*.type' => 'required|in:scale,mcq,checkbox,text,short_text,date',
                'sections.*.questions.*.options' => 'nullable|array',
                'sections.*.questions.*.is_required' => 'sometimes|boolean',
            ]);
        }

        $validated = $request->validate($rules);
        $user = auth()->user();

        if ($user->canManageUniversitySurveys()) {
            $validated['survey_scope'] = 'general';
            $validated['scope_level'] = 'university';
            $validated['faculty_id'] = null;
            $validated['department_id'] = null;
            $validated['course_offering_id'] = null;
        } elseif ($user->isFacultyAdmin()) {
            $validated['survey_scope'] = 'general';
            $validated['scope_level'] = 'faculty';
            $validated['faculty_id'] = $user->faculty_id;
            $validated['department_id'] = null;
            $validated['course_offering_id'] = null;
        } elseif ($user->isDepartmentAdmin()) {
            $validated['scope_level'] = 'department';
            $validated['faculty_id'] = $user->faculty_id;
            $validated['department_id'] = $user->department_id;

            if (($validated['survey_scope'] ?? null) !== 'course') {
                $validated['survey_scope'] = 'general';
                $validated['course_offering_id'] = null;
            }
        } else {
            abort(403, 'ليس لديك صلاحية إنشاء أو تعديل الاستبيانات');
        }

        if (($validated['survey_scope'] ?? null) === 'course' && !$user->isDepartmentAdmin()) {
            return back()->withErrors([
                'survey_scope' => 'استبيانات المواد من صلاحية أدمن القسم فقط.',
            ])->withInput()->throwResponse();
        }

        if (($validated['survey_scope'] ?? null) === 'course' && empty($validated['course_offering_id'])) {
            return back()->withErrors([
                'course_offering_id' => 'يجب اختيار المادة المسجلة عند إنشاء استبيان مرتبط بمادة.',
            ])->withInput()->throwResponse();
        }

        if (!empty($validated['template_id'])) {
            $template = SurveyTemplate::find($validated['template_id']);

            if (!$template || !$this->canUseTemplate($template, $user, $validated['survey_scope'])) {
                return back()->withErrors([
                    'template_id' => 'القالب المختار غير متاح لهذا النوع من الاستبيانات أو لهذا المستخدم.',
                ])->withInput()->throwResponse();
            }
        }

        return $validated;
    }

    private function saveSectionsAndQuestions(Survey $survey, array $validated, ?string $commentsQuestion = null): void
    {
        foreach ($validated['sections'] as $sectionIndex => $sectionData) {
            $section = SurveySection::create([
                'survey_id' => $survey->id,
                'title' => $sectionData['title'],
                'display_order' => $sectionIndex + 1,
            ]);

            foreach ($sectionData['questions'] as $questionIndex => $questionData) {
                $question = Question::create([
                    'survey_id' => $survey->id,
                    'survey_section_id' => $section->id,
                    'question_text' => $questionData['question_text'],
                    'type' => $questionData['type'],
                    'is_required' => filter_var(

                        $questionData['is_required'] ?? false,

                        FILTER_VALIDATE_BOOLEAN

                    ),
                    'display_order' => $questionIndex + 1,
                ]);

                if (in_array($questionData['type'], ['scale', 'mcq', 'checkbox'], true)) {
                    $options = $questionData['options'] ?? [];

                    foreach ($options as $optionIndex => $optionText) {
                        if (!filled($optionText)) {
                            continue;
                        }

                        QuestionOption::create([
                            'question_id' => $question->id,
                            'option_text' => $optionText,
                            'option_value' => $questionData['type'] === 'scale' ? $optionIndex + 1 : null,
                            'display_order' => $optionIndex + 1,
                        ]);
                    }
                }
            }
        }

        if (filled($commentsQuestion)) {
            Question::create([
                'survey_id' => $survey->id,
                'survey_section_id' => null,
                'question_text' => $commentsQuestion,
                'type' => 'text',
                'is_required' => false,
                'display_order' => 999,
            ]);
        }
    }

    private function copyTemplateToSurvey(SurveyTemplate $template, Survey $survey): void
    {
        foreach ($template->sections as $sectionIndex => $templateSection) {
            $section = SurveySection::create([
                'survey_id' => $survey->id,
                'title' => $templateSection->title,
                'display_order' => $sectionIndex + 1,
            ]);

            foreach ($templateSection->questions as $questionIndex => $templateQuestion) {
                $question = Question::create([
                    'survey_id' => $survey->id,
                    'survey_section_id' => $section->id,
                    'question_text' => $templateQuestion->question_text,
                    'type' => $templateQuestion->type,
                    'is_required' => $templateQuestion->is_required,
                    'display_order' => $questionIndex + 1,
                ]);

                foreach ($templateQuestion->options as $optionIndex => $templateOption) {
                    QuestionOption::create([
                        'question_id' => $question->id,
                        'option_text' => $templateOption->option_text,
                        'option_value' => $templateOption->option_value,
                        'display_order' => $optionIndex + 1,
                    ]);
                }
            }
        }

        $standaloneQuestions = $template->questions->whereNull('survey_template_section_id');

        foreach ($standaloneQuestions as $questionIndex => $templateQuestion) {
            $question = Question::create([
                'survey_id' => $survey->id,
                'survey_section_id' => null,
                'question_text' => $templateQuestion->question_text,
                'type' => $templateQuestion->type,
                'is_required' => $templateQuestion->is_required,
                'display_order' => $templateQuestion->display_order ?? ($questionIndex + 1),
            ]);

            foreach ($templateQuestion->options as $optionIndex => $templateOption) {
                QuestionOption::create([
                    'question_id' => $question->id,
                    'option_text' => $templateOption->option_text,
                    'option_value' => $templateOption->option_value,
                    'display_order' => $optionIndex + 1,
                ]);
            }
        }
    }

    private function buildQuestionStats($question, Survey $survey): array
    {
        /*
        |--------------------------------------------------------------------------
        | Scale / MCQ / Checkbox
        |--------------------------------------------------------------------------
        |
        | scale    = اختيار واحد رقمي
        | mcq      = اختيار واحد
        | checkbox = أكثر من اختيار
        |
        */

        if (in_array($question->type, ['scale', 'mcq', 'checkbox'], true)) {

            $answers = Answer::where('question_id', $question->id)
                ->whereHas('response', function ($query) use ($survey) {
                    $query->where('survey_id', $survey->id);
                })
                ->get();

            /*
             * في checkbox قد يكون للطالب أكثر من Answer لنفس السؤال.
             *
             * لذلك total_answers يجب أن يمثل عدد المشاركين الذين
             * أجابوا السؤال، وليس عدد الاختيارات التي تم تحديدها.
             */
            if ($question->type === 'checkbox') {
                $totalAnswers = $answers
                    ->pluck('survey_response_id')
                    ->unique()
                    ->count();
            } else {
                $totalAnswers = $answers->count();
            }

            /*
             * المتوسط له معنى فقط في scale.
             */
            $average = $question->type === 'scale'
                ? $answers->whereNotNull('answer_value')->avg('answer_value')
                : null;

            $distribution = [];

            foreach ($question->options as $option) {

                $count = $answers
                    ->where('question_option_id', $option->id)
                    ->count();

                $distribution[] = [
                    'label' => $option->option_text,
                    'count' => $count,
                ];
            }

            return [
                'type' => $question->type,
                'total_answers' => $totalAnswers,
                'average' => $average,
                'distribution' => $distribution,
                'comments' => [],
            ];
        }


        /*
        |--------------------------------------------------------------------------
        | Text / Short Text / Date
        |--------------------------------------------------------------------------
        */

        if (in_array($question->type, ['text', 'short_text', 'date'], true)) {

            $comments = Answer::where('question_id', $question->id)
                ->whereHas('response', function ($query) use ($survey) {
                    $query->where('survey_id', $survey->id);
                })
                ->whereNotNull('answer_text')
                ->pluck('answer_text')
                ->filter(function ($value) {
                    return filled($value);
                })
                ->values();

            return [
                'type' => $question->type,
                'total_answers' => $comments->count(),
                'average' => null,
                'distribution' => [],
                'comments' => $comments,
            ];
        }


        /*
        |--------------------------------------------------------------------------
        | Unknown Question Type
        |--------------------------------------------------------------------------
        */

        return [
            'type' => $question->type,
            'total_answers' => 0,
            'average' => null,
            'distribution' => [],
            'comments' => [],
        ];
    }

    private function getAcademicDataForCurrentUser(): array
    {
        $user = auth()->user();

        if ($user->isPresidencyAdmin()) {

            $faculties = collect();

            $departments = collect();

            $courses = collect();

            $courseOfferings = collect();
        } else if ($user->canManageUniversitySurveys()) {
            $faculties = Faculty::orderBy('name_ar')->get();
            $departments = Department::with('faculty')->orderBy('name_ar')->get();
            $courses = Course::with('department.faculty')->orderBy('name_ar')->get();
            $courseOfferings = CourseOffering::with('course.department.faculty')->latest()->get();
        } elseif ($user->isFacultyAdmin()) {
            $faculties = Faculty::where('id', $user->faculty_id)->orderBy('name_ar')->get();
            $departments = Department::with('faculty')
                ->where('faculty_id', $user->faculty_id)
                ->orderBy('name_ar')
                ->get();
            $courses = Course::with('department.faculty')
                ->whereHas('department', function ($query) use ($user) {
                    $query->where('faculty_id', $user->faculty_id);
                })
                ->orderBy('name_ar')
                ->get();
            $courseOfferings = CourseOffering::with('course.department.faculty')
                ->whereHas('course.department', function ($query) use ($user) {
                    $query->where('faculty_id', $user->faculty_id);
                })
                ->latest()
                ->get();
        } elseif ($user->isDepartmentAdmin()) {
            $faculties = Faculty::where('id', $user->faculty_id)->orderBy('name_ar')->get();
            $departments = Department::with('faculty')
                ->where('id', $user->department_id)
                ->orderBy('name_ar')
                ->get();
            $courses = Course::with('department.faculty')
                ->where('department_id', $user->department_id)
                ->orderBy('name_ar')
                ->get();
            $courseOfferings = CourseOffering::with('course.department.faculty')
                ->whereHas('course', function ($query) use ($user) {
                    $query->where('department_id', $user->department_id);
                })
                ->latest()
                ->get();
        } else {
            abort(403, 'ليس لديك صلاحية الوصول إلى هذه الصفحة');
        }

        return [$faculties, $departments, $courses, $courseOfferings];
    }

    private function getTemplatesForCurrentUser()
    {
        $user = auth()->user();

        if ($user->isPresidencyAdmin()) {
            return collect();
        }

        if ($user->canManageUniversitySurveys()) {
            return SurveyTemplate::with(['faculty', 'department'])
                ->where('is_active', true)
                ->where('scope_level', 'university')
                ->where(function ($query) use ($user) {
                    $query->whereNull('owner_user_id');
                    if ($user->isUniversityUnit()) {
                        $query->orWhere('owner_user_id', $user->id);
                    }
                })
                ->orderBy('name')
                ->get();
        }

        if ($user->isFacultyAdmin()) {
            return SurveyTemplate::with(['faculty', 'department'])
                ->where('is_active', true)
                ->where('scope_level', 'faculty')
                ->where('faculty_id', $user->faculty_id)
                ->orderBy('name')
                ->get();
        }

        if ($user->isDepartmentAdmin()) {
            return SurveyTemplate::with(['faculty', 'department'])
                ->where('is_active', true)
                ->where(function ($query) use ($user) {
                    $query->where(function ($q) use ($user) {
                        $q->where('scope_level', 'department')
                            ->where('department_id', $user->department_id);
                    })->orWhere(function ($q) use ($user) {
                        $q->where('scope_level', 'course')
                            ->where('faculty_id', $user->faculty_id);
                    });
                })
                ->orderBy('name')
                ->get();
        }

        abort(403, 'ليس لديك صلاحية الوصول إلى هذه الصفحة');
    }

    private function getVisibleSurveysQuery(User $user)
    {
        if ($user->monitoredAdmins()->exists()) {
            return $this->getMonitoredSurveysQuery($user);
        }

        if ($user->canManageUniversitySurveys()) {
            return Survey::where('scope_level', 'university')
                ->where('owner_user_id', $user->id);
        }

        if ($user->isFacultyAdmin()) {
            return Survey::where('faculty_id', $user->faculty_id)
                ->whereIn('scope_level', ['faculty', 'department']);
        }

        if ($user->isDepartmentAdmin()) {
            return Survey::where('department_id', $user->department_id)
                ->where('scope_level', 'department');
        }

        return Survey::whereHas('permissions', function ($query) use ($user) {
            $query->where('user_id', $user->id)
                ->where('permission_type', 'view_results');
        });
    }

    private function getMonitoredSurveysQuery(User $user)
    {
        $monitoredAdmins = $user->monitoredAdmins()->get(['users.id', 'users.role', 'users.faculty_id', 'users.department_id']);
        $ownerIds = $monitoredAdmins->modelKeys();
        $facultyIds = $monitoredAdmins->whereNotNull('faculty_id')->pluck('faculty_id')->unique();
        $departmentIds = $monitoredAdmins->whereNotNull('department_id')->pluck('department_id')->unique();

        return Survey::query()->where(function ($query) use ($ownerIds, $facultyIds, $departmentIds) {
            $query->whereIn('owner_user_id', $ownerIds);

            if ($facultyIds->isNotEmpty()) {
                $query->orWhereIn('faculty_id', $facultyIds)
                    ->orWhereHas('department', fn ($department) => $department->whereIn('faculty_id', $facultyIds))
                    ->orWhereHas('courseOffering.course.department', fn ($department) => $department->whereIn('faculty_id', $facultyIds));
            }

            if ($departmentIds->isNotEmpty()) {
                $query->orWhereIn('department_id', $departmentIds)
                    ->orWhereHas('courseOffering.course', fn ($course) => $course->whereIn('department_id', $departmentIds));
            }
        });
    }

    private function resolveCourseOffering(array $validated, User $user): ?CourseOffering
    {
        if (($validated['survey_scope'] ?? null) !== 'course' || empty($validated['course_offering_id'])) {
            return null;
        }

        if (!$user->isDepartmentAdmin()) {
            abort(403, 'استبيانات المواد من صلاحية أدمن القسم فقط');
        }

        $courseOffering = CourseOffering::with('course.department.faculty')
            ->find($validated['course_offering_id']);

        if (!$courseOffering) {
            abort(404, 'المادة المسجلة غير موجودة');
        }

        $courseDepartmentId = $courseOffering->course?->department_id;

        if ((int) $courseDepartmentId !== (int) $user->department_id) {
            abort(403, 'لا يمكنك إنشاء استبيان لمادة خارج قسمك');
        }

        return $courseOffering;
    }

    private function resolveSurveyScope(array $validated, User $user, ?CourseOffering $courseOffering = null): array
    {
        if ($user->canManageUniversitySurveys()) {
            return ['university', null, null];
        }

        if ($user->isFacultyAdmin()) {
            return ['faculty', $user->faculty_id, null];
        }

        if ($user->isDepartmentAdmin()) {
            if ($courseOffering) {
                return [
                    'department',
                    $courseOffering->course?->department?->faculty_id,
                    $courseOffering->course?->department_id,
                ];
            }

            return ['department', $user->faculty_id, $user->department_id];
        }

        abort(403, 'ليس لديك صلاحية إنشاء أو تعديل الاستبيانات');
    }

    private function canUseTemplate(SurveyTemplate $template, User $user, string $surveyScope = 'general'): bool
    {
        if ($user->isUniversityAdmin()) {
            return (bool) $template->is_active
                && $template->scope_level === 'university'
                && $surveyScope === 'general';
        }

        if ($user->isFacultyAdmin()) {
            return (bool) $template->is_active
                && $template->scope_level === 'faculty'
                && (int) $template->faculty_id === (int) $user->faculty_id
                && $surveyScope === 'general';
        }

        if ($user->isDepartmentAdmin()) {
            if ($surveyScope === 'course') {
                return (bool) $template->is_active
                    && $template->scope_level === 'course'
                    && (int) $template->faculty_id === (int) $user->faculty_id;
            }

            return (bool) $template->is_active
                && $template->scope_level === 'department'
                && (int) $template->department_id === (int) $user->department_id;
        }

        return false;
    }

    private function authorizeSurveyAccess(Survey $survey): void
    {
        $user = auth()->user();

        if ($this->isSurveyWithinMonitoringScope($user, $survey)) {
            return;
        }

        // University-level accounts: access only their own surveys.
        if ($user->canManageUniversitySurveys()) {

            if (
                $survey->scope_level === 'university'
                && (int) $survey->owner_user_id === (int) $user->id
            ) {
                return;
            }

            abort(403, 'ليس لديك صلاحية الوصول إلى هذا الاستبيان');
        }

        // Faculty admins: preserve existing faculty-level visibility.
        if ($user->isFacultyAdmin()) {

            if (

                in_array($survey->scope_level, ['faculty', 'department'], true)

                && $survey->faculty_id !== null

                && (int) $survey->faculty_id === (int) $user->faculty_id

            ) {

                return;
            }

            abort(403, 'ليس لديك صلاحية الوصول إلى هذا الاستبيان');
        }

        // Department admins: preserve existing department-level visibility.
        if ($user->isDepartmentAdmin()) {

            if (
                $survey->scope_level === 'department'
                && $survey->department_id !== null
                && (int) $survey->department_id === (int) $user->department_id
            ) {
                return;
            }

            abort(403, 'ليس لديك صلاحية الوصول إلى هذا الاستبيان');
        }

        // Users with explicitly granted results access.
        $hasPermission = $survey->permissions()
            ->where('user_id', $user->id)
            ->where('permission_type', 'view_results')
            ->exists();

        if (!$hasPermission) {
            abort(403, 'ليس لديك صلاحية الوصول إلى هذا الاستبيان');
        }
    }

    private function isSurveyWithinMonitoringScope(User $user, Survey $survey): bool
    {
        return $user->canMonitorSurvey($survey);
    }

    private function authorizeSurveyManagement(Survey $survey): void
    {
        abort_unless($this->canManageSurvey($survey), 403, 'ليس لديك صلاحية تعديل هذا الاستبيان');
    }

    private function canManageSurvey(Survey $survey): bool
    {
        $user = auth()->user();

        return match (true) {
            $user->canManageUniversitySurveys() =>
                $survey->scope_level === 'university'
                && (int) $survey->owner_user_id === (int) $user->id,
            $user->isFacultyAdmin() =>
                $survey->scope_level === 'faculty'
                && $survey->faculty_id !== null
                && (int) $survey->faculty_id === (int) $user->faculty_id,
            $user->isDepartmentAdmin() =>
                $survey->scope_level === 'department'
                && $survey->department_id !== null
                && (int) $survey->department_id === (int) $user->department_id,
            default => false,
        };
    }

    private function authorizeSurveyResultsAccess(Survey $survey): void
    {
        $this->authorizeSurveyAccess($survey);
    }
    public function bulkCreate()
    {
        $user = auth()->user();

        if (!$user->isDepartmentAdmin()) {
            abort(403, 'الإنشاء الجماعي لاستبيانات المقررات متاح لأدمن القسم فقط');
        }

        $templates = SurveyTemplate::with(['faculty', 'department'])
            ->where('is_active', true)
            ->where('scope_level', 'course')
            ->where('faculty_id', $user->faculty_id)
            ->orderBy('name')
            ->get();

        $offerings = CourseOffering::with('course.department.faculty')
            ->whereHas('course', function ($query) use ($user) {
                $query->where('department_id', $user->department_id);
            })
            ->latest()
            ->get();

        $academicYears = $offerings->pluck('academic_year')->filter(fn ($year) => $year && AcademicYear::normalize($year))->unique()->sortDesc()->values();
        $semesters = [
            'first' => 'الفصل الدراسي الأول',
            'second' => 'الفصل الدراسي الثاني',
            'summer' => 'الفصل الصيفي',
        ];

        return view('admin.surveys.bulk-create', compact(
            'templates',
            'offerings',
            'academicYears',
            'semesters'
        ));
    }
    public function bulkStore(Request $request)
    {
        $user = auth()->user();


        if (!$user->isDepartmentAdmin()) {
            abort(403, 'الإنشاء الجماعي لاستبيانات المقررات متاح لأدمن القسم فقط');
        }

        $request->merge([
            'auto_close_on_limit' => $request->has('auto_close_on_limit'),
        ]);

        $validated = $request->validate([
            'template_id' => 'required|exists:survey_templates,id',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'academic_year' => ['bail', 'required', new AcademicYear],
            'semester' => 'required|in:first,second,summer',
            'expected_responses' => 'nullable|integer|min:1',
            'auto_close_on_limit' => 'nullable|boolean',
        ]);

        $template = SurveyTemplate::with(['sections.questions.options', 'questions.options'])
            ->findOrFail($validated['template_id']);

        if ($template->scope_level !== 'course') {
            return back()->withErrors([
                'template_id' => 'يجب اختيار قالب خاص بالمقررات.',
            ])->withInput();
        }

        if ((int) $template->faculty_id !== (int) $user->faculty_id) {
            return back()->withErrors([
                'template_id' => 'هذا القالب لا يتبع نفس كلية المستخدم الحالي.',
            ])->withInput();
        }

        $offerings = CourseOffering::with('course.department.faculty')
            ->forAcademicYear(AcademicYear::normalize($validated['academic_year']))
            ->where('semester', $validated['semester'])
            ->whereHas('course', function ($query) use ($user) {
                $query->where('department_id', $user->department_id);
            })
            ->get();

        if ($offerings->isEmpty()) {
            return back()->withErrors([
                'academic_year' => 'لا توجد مواد مسجلة مطابقة لهذا العام الدراسي والفصل داخل القسم.',
            ])->withInput();
        }

        $created = 0;
        $skipped = 0;

        DB::transaction(function () use ($offerings, $validated, $template, $request, $user, &$created, &$skipped) {
            foreach ($offerings as $offering) {
                $alreadyExists = Survey::where('course_offering_id', $offering->id)
                    ->where('title', $validated['title'])
                    ->exists();

                if ($alreadyExists) {
                    $skipped++;
                    continue;
                }

                $survey = Survey::create([
                    'title' => $validated['title'],
                    'description' => $validated['description'] ?? null,

                    'scope_level' => 'department',
                    'owner_user_id' => $user->id,
                    'survey_owner' => Survey::OWNER_QUALITY_CENTER,
                    'faculty_id' => $offering->course?->department?->faculty_id,
                    'department_id' => $offering->course?->department_id,

                    'course_offering_id' => $offering->id,
                    'course_title' => $offering->course?->name_ar,
                    'department_name' => $offering->course?->department?->name_ar,

                    'semester' => $offering->semester,
                    'level' => $offering->level,
                    'academic_year' => $offering->academic_year,


                    'is_active' => $request->has('is_active'),
                    'allow_multiple_submissions' => $request->has('allow_multiple_submissions'),
                    'expected_responses' => $validated['expected_responses'] ?? null,
                    'auto_close_on_limit' => $request->has('auto_close_on_limit'),
                ]);

                $this->copyTemplateToSurvey($template, $survey);
                $created++;
            }
        });

        return redirect()->route('admin.surveys.index')
            ->with('success', "تم إنشاء {$created} استبيان/استبيانات بنجاح، وتم تخطي {$skipped} لوجودها مسبقًا.");
    }
    public function exportActiveSurveys()
    {
        $user = auth()->user();

        if (
            !$user->canManageUniversitySurveys() &&
            !$user->isFacultyAdmin() &&
            !$user->isDepartmentAdmin()
        ) {
            abort(403, 'ليس لديك صلاحية تصدير الاستبيانات');
        }

        return \Maatwebsite\Excel\Facades\Excel::download(
            new ActiveSurveysExport($user),
            'active-surveys-' . now()->format('Y-m-d-H-i') . '.xlsx'
        );
    }
}
