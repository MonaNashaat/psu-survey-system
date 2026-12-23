@extends('layouts.admin')

@php
    $pageTitle = $survey->title;
    $pageSubtitle = 'عرض تفاصيل الاستبيان والمحاور والأسئلة';
@endphp

@section('content')
    @php
        $currentUser = auth()->user();

        $offering = $survey->courseOffering;
        $department = $offering?->course?->department ?? $survey->department;
        $scope = match ($survey->scope_level) {
            'university' => 'جامعة بورسعيد',
            'faculty' => 'كلية',
            'department' => 'قسم',
            default => '—',
        };
        [$status, $statusStyle] = match (true) {
            (bool) $survey->archived_at => ['مؤرشف', 'btn-secondary'],
            (bool) $survey->is_active => ['نشط', 'badge-success'],
            default => ['غير نشط', 'badge-warning'],
        };

        $academicDetails = array_filter([
            'الكلية' => $department?->faculty?->name_ar ?? $survey->faculty?->name_ar,
            'القسم' => $department?->name_ar ?? $survey->department_name,
            'المقرر' => $offering?->course?->name_ar ?? $survey->course_title,
            'العام الدراسي' => $offering?->academic_year ?? $survey->academic_year,
            'الفصل الدراسي' => match ($offering?->semester ?? $survey->semester) {
                'first' => 'الفصل الدراسي الأول',
                'second' => 'الفصل الدراسي الثاني',
                'summer' => 'الفصل الصيفي',
                default => $survey->semester,
            },
            'الفرقة' => $offering?->level ?? $survey->level,
            'القائم على التدريس' => $offering?->instructor_name,
            'الهيئة المعاونة' => $offering?->assistant_name,
        ], fn ($value) => filled($value));

        $questionGroups = $survey->sections->map(fn ($section) => [
            'title' => $section->title,
            'questions' => $section->questions,
        ]);
        $standaloneQuestions = $survey->questions->whereNull('survey_section_id');
        if ($standaloneQuestions->isNotEmpty()) {
            $questionGroups->push(['title' => 'أسئلة مستقلة', 'questions' => $standaloneQuestions]);
        }
        $questionTypes = [
            'scale' => 'مقياس تقييم',
            'mcq' => 'اختيار واحد',
            'checkbox' => 'اختيارات متعددة',
            'short_text' => 'إجابة قصيرة',
            'text' => 'إجابة طويلة',
            'date' => 'تاريخ',
        ];
        $responsesCount = $survey->responses_count ?? $survey->responses()->count();

    @endphp

    <div class="survey-detail">
        <div class="detail-actions">
            <a href="{{ route('admin.surveys.index') }}" class="btn btn-secondary">رجوع إلى الاستبيانات</a>
            <a href="{{ route('admin.surveys.results', $survey) }}" class="btn btn-primary">عرض النتائج</a>
            <a href="{{ route('surveys.show', $survey) }}" target="_blank" rel="noopener" class="btn btn-secondary">فتح الرابط العام</a>
            <a href="{{ route('admin.surveys.analysis.export', $survey) }}" class="btn btn-secondary">تصدير التحليل Excel</a>
        </div>

        <section class="card card-body detail-overview" aria-label="ملخص الاستبيان">
            <dl class="detail-metrics">
                <div>
                    <dt>حالة الاستبيان</dt>
                    <dd><span class="badge {{ $statusStyle }}">{{ $status }}</span></dd>
                </div>
                <div>
                    <dt>الردود المستلمة</dt>
                    <dd><strong>{{ $responsesCount }}</strong>
                        @if($survey->expected_responses)
                            <small>من {{ $survey->expected_responses }} متوقع</small>
                        @endif
                    </dd>
                </div>
                <div>
                    <dt>نطاق الاستبيان</dt>
                    <dd>
                        <strong>{{ $scope }}</strong>
                        @if($survey->scope_level === 'university' && $survey->owner?->name)
                            <small>{{ $survey->owner->name }}</small>
                        @elseif($offering)
                            <small>مرتبط بمقرر</small>
                        @endif
                    </dd>
                </div>
            </dl>
            @if(filled($survey->description))
                <p class="detail-description">{{ $survey->description }}</p>
            @endif
        </section>

        @if($canManage)
            @php
                $canChange = !$survey->archived_at;
            @endphp
            @if($canChange || $currentUser->isUniversityAdmin())
                <section class="card card-body">
                    <h2>إدارة الاستبيان</h2>
                    <div class="detail-actions">
                        @if($canChange && !$responsesCount)
                            <a href="{{ route('admin.surveys.edit', $survey) }}" class="btn btn-secondary">تعديل</a>
                        @endif
                        @if($currentUser->isUniversityAdmin())
                            <a href="{{ route('admin.surveys.permissions', $survey) }}" class="btn btn-secondary">الصلاحيات</a>
                        @endif
                        @if($canChange)
                            @if($survey->is_active)
                                <form method="POST" action="{{ route('admin.surveys.close', $survey) }}"
                                      onsubmit="return confirm('هل تريد إغلاق الاستبيان وإيقاف استقبال الردود؟')">
                                    @csrf
                                    @method('PATCH')
                                    <button class="btn btn-secondary" type="submit">إغلاق الاستبيان</button>
                                </form>
                            @else
                                <form method="POST" action="{{ route('admin.surveys.reopen', $survey) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button class="btn btn-primary" type="submit">إعادة فتح الاستبيان</button>
                                </form>
                            @endif

                            @if($responsesCount)
                                <form method="POST" action="{{ route('admin.surveys.archive', $survey) }}"
                                      onsubmit="return confirm('هل تريد أرشفة الاستبيان؟ ستظل نتائجه متاحة للعرض والتصدير.')">
                                    @csrf
                                    @method('PATCH')
                                    <button class="btn btn-secondary" type="submit">أرشفة الاستبيان</button>
                                </form>
                            @else
                                <form method="POST" action="{{ route('admin.surveys.destroy', $survey) }}"
                                      onsubmit="return confirm('هل تريد حذف هذا الاستبيان؟')">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-danger" type="submit">حذف</button>
                                </form>
                            @endif
                        @endif
                    </div>
                </section>
            @endif
        @endif

        @if($academicDetails)
            <section class="card card-body">
                <h2>الربط الأكاديمي</h2>
                <dl class="detail-fields">
                    @foreach($academicDetails as $label => $value)
                        <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                    @endforeach
                </dl>
            </section>
        @endif

        <details class="card card-body">
            <summary>إعدادات الردود</summary>
            <dl class="detail-fields">
                <div><dt>أكثر من رد من نفس المتصفح</dt><dd>{{ $survey->allow_multiple_submissions ? 'مسموح' : 'غير مسموح' }}</dd></div>
                <div><dt>الإغلاق التلقائي عند بلوغ العدد</dt><dd>{{ $survey->auto_close_on_limit ? 'مفعّل' : 'غير مفعّل' }}</dd></div>
            </dl>
        </details>

        <section class="detail-questions">
            <h2>المحاور والأسئلة <small>({{ $survey->questions->count() }} سؤال)</small></h2>

            @forelse($questionGroups as $group)
                <details class="card card-body" @if($loop->first) open @endif>
                    <summary>{{ $group['title'] }} <small>({{ $group['questions']->count() }})</small></summary>
                    <ol class="detail-question-list">
                        @foreach($group['questions'] as $question)
                            <li class="detail-question">
                                <h3>{{ $question->question_text }}</h3>
                                <div class="detail-question-meta">
                                    <span>{{ $questionTypes[$question->type] ?? 'سؤال' }}</span>
                                    <span>{{ $question->is_required ? 'إجباري' : 'اختياري' }}</span>
                                </div>
                                @if($question->options->isNotEmpty())
                                    <ul>
                                        @foreach($question->options as $option)
                                            <li>{{ $option->option_text }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                </details>
            @empty
                <p class="card card-body">لا توجد أسئلة في هذا الاستبيان.</p>
            @endforelse
        </section>
    </div>
@endsection

@push('styles')
<style>
    .survey-detail,
    .detail-questions {
        display: grid;
        gap: 14px;
    }

    .survey-detail h2,
    .survey-detail h3 {
        margin: 0 0 8px;
    }

    .survey-detail summary {
        cursor: pointer;
        font-weight: var(--weight-semibold);
    }

    .detail-actions {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 8px;
    }

    .detail-actions .btn {
        width: auto;
        white-space: normal;
    }

    .detail-overview {
        border-block-start: 4px solid var(--primary);
    }

    .detail-metrics,
    .detail-fields {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 12rem), 1fr));
        gap: 14px;
        margin: 0;
    }

    details > .detail-fields {
        margin-block-start: 12px;
    }

    .detail-metrics dt,
    .detail-fields dt,
    .detail-question-meta,
    .survey-detail small {
        color: var(--text-muted);
        font-size: var(--text-small);
    }

    .detail-metrics dd,
    .detail-fields dd {
        margin: 4px 0 0;
    }

    .detail-metrics strong {
        font-size: var(--text-section);
    }

    .detail-description {
        border-block-start: 1px solid var(--border);
        margin: 14px 0 0;
        padding-block-start: 14px;
        white-space: pre-line;
        overflow-wrap: anywhere;
    }

    .detail-question-list {
        display: grid;
        gap: 10px;
        margin: 12px 0 0;
        padding-inline-start: 1.75rem;
    }

    .detail-question {
        padding: 12px 14px;
        border: 1px solid var(--border);
        border-radius: 12px;
        background: var(--background);
        overflow-wrap: anywhere;
    }

    .detail-question-meta {
        display: flex;
        flex-wrap: wrap;
        gap: 4px 12px;
    }

    .detail-question ul {
        margin: 8px 0 0;
        padding-inline-start: 1.25rem;
    }
</style>
@endpush
