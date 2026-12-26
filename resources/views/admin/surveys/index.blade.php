@extends('layouts.admin')

@php
    $pageTitle = 'إدارة الاستبيانات';
    $pageSubtitle = 'عرض وإدارة الاستبيانات الجامعية';
@endphp

@section('content')
    @php
        $currentUser = auth()->user();
        $canSelectSurveys = $currentUser->canManageUniversitySurveys() || $currentUser->isFacultyAdmin() || $currentUser->isDepartmentAdmin();
    @endphp

    @if($canSelectSurveys)
        <div class="page-actions survey-toolbar">
            <a href="{{ route('admin.surveys.create') }}" class="btn btn-primary">إنشاء استبيان جديد</a>
            <a href="{{ route('admin.surveys.export.active') }}" class="btn btn-secondary">تصدير الاستبيانات النشطة</a>

            @if($currentUser->isDepartmentAdmin())
                <a href="{{ route('admin.surveys.bulk.create') }}" class="btn btn-secondary">إنشاء استبيانات بشكل مجمع</a>
            @endif

            @if($activeManageableCount > 0)
                <form method="POST" action="{{ route('admin.surveys.close-active') }}"
                      onsubmit="return confirm('سيتم إغلاق كل الاستبيانات النشطة التي يمكنك إدارتها. ستظل الردود والنتائج محفوظة. هل تريد المتابعة؟')">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="btn btn-danger">إغلاق الاستبيانات النشطة ({{ $activeManageableCount }})</button>
                </form>
            @endif
        </div>
    @endif

    <form method="GET" action="{{ route('admin.surveys.index') }}" class="survey-filters">
        <div class="form-group">
            <label class="form-label" for="survey-title">اسم الاستبيان</label>
            <input type="search" id="survey-title" class="form-control" name="title" value="{{ $title }}" placeholder="ابحث باسم الاستبيان">
        </div>
        <div class="form-group">
            <label class="form-label" for="survey-year">العام الدراسي</label>
            <select id="survey-year" name="academic_year">
                <option value="">كل الأعوام</option>
                @foreach($academicYears as $year)
                    <option value="{{ $year }}" @selected($academicYear === $year)>{{ $year }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group">
            <label class="form-label" for="survey-status">الحالة</label>
            <select id="survey-status" name="status">
                <option value="">كل الحالات</option>
                <option value="active" @selected($status === 'active')>نشط</option>
                <option value="inactive" @selected($status === 'inactive')>غير نشط</option>
                <option value="archived" @selected($status === 'archived')>مؤرشف</option>
            </select>
        </div>
        <div class="survey-filter-actions">
            <button type="submit" class="btn btn-primary">بحث</button>
            @if($title !== '' || $academicYear !== '' || $status !== '')
                <a href="{{ route('admin.surveys.index') }}" class="btn btn-secondary">مسح الفلاتر</a>
            @endif
        </div>
    </form>

    @if($canSelectSurveys && $surveys->isNotEmpty())
        <form id="survey-selection" method="POST" action="{{ route('admin.surveys.selection') }}" class="survey-selection">
            @csrf
            <output id="survey-selection-count" aria-live="polite">المحدد: ٠</output>
            <div class="survey-selection-actions">
                <button class="btn btn-secondary" type="submit" name="action" value="export" disabled>تصدير المحدد Excel</button>
                <button class="btn btn-secondary" type="submit" name="action" value="activate" disabled
                        onclick="return confirm('هل تريد تفعيل الاستبيانات المحددة لاستقبال الردود؟')">تفعيل المحدد</button>
                <button class="btn btn-secondary" type="submit" name="action" value="deactivate" disabled
                        onclick="return confirm('هل تريد إيقاف استقبال الردود في الاستبيانات المحددة؟')">إيقاف المحدد</button>
            </div>
        </form>
    @endif

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    @if($canSelectSurveys)
                        <th scope="col" class="survey-checkbox-cell">
                            @if($surveys->isNotEmpty())
                                <input type="checkbox" id="select-visible-surveys" aria-label="تحديد كل الاستبيانات المعروضة">
                            @endif
                        </th>
                    @endif
                    <th>العنوان</th>
                    <th>مستوى الاستبيان</th>
                    <th>نوع الربط</th>
                    <th>الكلية</th>
                    <th>القسم</th>
                    <th>المقرر</th>
                    <th>العام الدراسي</th>
                    <th>الحالة</th>
                    <th>الحد الأقصى للردود</th>
                    <th>الإجراءات</th>
                </tr>
            </thead>
            <tbody>
                @forelse($surveys as $survey)
                    @php
                        $isCourseSurvey = !empty($survey->course_offering_id);

                        $surveyFaculty = $survey->courseOffering?->course?->department?->faculty?->name_ar
                            ?? $survey->faculty?->name_ar
                            ?? '—';

                        $surveyDepartment = $survey->courseOffering?->course?->department?->name_ar
                            ?? $survey->department?->name_ar
                            ?? $survey->department_name
                            ?? '—';

                        $surveyCourse = $survey->courseOffering?->course?->name_ar
                            ?? $survey->course_title
                            ?? '—';

                        $surveyAcademicYear = $survey->display_academic_year ?? '—';

                        $responsesCount = $survey->responses_count ?? $survey->responses()->count();

                        $canManageThisSurvey = in_array($survey->id, $manageableSurveyIds, true);
                        $canEdit = $canManageThisSurvey && !$survey->archived_at && !$responsesCount;
                    @endphp

                    <tr>
                        @if($canSelectSurveys)
                            <td class="survey-checkbox-cell">
                                <input type="checkbox" form="survey-selection" name="survey_ids[]" value="{{ $survey->id }}"
                                       aria-label="تحديد {{ $survey->title }}">
                            </td>
                        @endif
                        <td>{{ $survey->title }}</td>

                        <td>
                            @if($survey->scope_level === 'university')
                                <span class="badge badge-success">
                                    {{ $survey->owner?->name ?? 'استبيان جامعي' }}
                                </span>
                            @elseif($survey->scope_level === 'faculty')
                                <span class="badge badge-warning">كلية</span>
                            @else
                                <span class="badge badge-secondary">قسم</span>
                            @endif
                        </td>
                        <td>
                            @if($isCourseSurvey)
                                <span class="badge badge-success">مقرر</span>
                            @else
                                <span class="badge badge-warning">عام</span>
                            @endif
                        </td>

                        <td>{{ $surveyFaculty }}</td>
                        <td>{{ $surveyDepartment }}</td>
                        <td>{{ $surveyCourse }}</td>
                        <td>{{ $surveyAcademicYear }}</td>

                        <td>
                            @if($survey->archived_at)
                                <span class="badge badge-secondary">مؤرشف</span>
                            @elseif($survey->is_active)
                                <span class="badge badge-success">نشط</span>
                            @else
                                <span class="badge badge-warning">غير نشط</span>
                            @endif

                            @if($survey->expected_responses && $responsesCount >= $survey->expected_responses)
                                <br><small style="color:#b45309;">تم بلوغ الحد</small>
                            @endif
                        </td>

                        <td>
                            @if($survey->expected_responses)
                                {{ $responsesCount }} / {{ $survey->expected_responses }}
                                @if($survey->auto_close_on_limit)
                                    <br><small style="color:#6b7280;">إغلاق تلقائي</small>
                                @endif
                            @else
                                —
                            @endif
                        </td>

                        <td>
                            @if($canManageThisSurvey)
                            <div class="page-actions" style="margin:0;">
                                @if(

                                    $currentUser->canManageUniversitySurveys()

                                    || $currentUser->isFacultyAdmin()

                                    || $currentUser->isDepartmentAdmin()

                                )
                                    <a href="{{ route('admin.surveys.show', $survey->id) }}" class="btn btn-secondary">تفاصيل</a>

                                    @if($canEdit)
                                        <a href="{{ route('admin.surveys.edit', $survey->id) }}" class="btn btn-secondary">تعديل</a>
                                    @endif

                                    <a href="{{ route('admin.surveys.results', $survey->id) }}" class="btn btn-primary">النتائج</a>

                                    @if($currentUser->isUniversityAdmin())
                                        <a href="{{ route('admin.surveys.permissions', $survey->id) }}" class="btn btn-secondary">الصلاحيات</a>
                                    @endif
                                @else
                                    <a href="{{ route('admin.surveys.results', $survey->id) }}" class="btn btn-primary">عرض النتائج</a>
                                    <a href="{{ route('admin.surveys.export.excel', $survey->id) }}" class="btn btn-success">Excel</a>
                                    <a href="{{ route('admin.surveys.export.pdf', $survey->id) }}" class="btn btn-secondary">PDF</a>
                                @endif
                            </div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ ($canSelectSurveys ? 1 : 0) + 10 }}">
                            <div class="empty-state">{{ $title !== '' || $academicYear !== '' || $status !== '' ? 'لا توجد استبيانات مطابقة للفلاتر' : 'لا توجد استبيانات حتى الآن' }}</div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection

@push('scripts')
    <script>
        const selectVisibleSurveys = document.getElementById('select-visible-surveys');

        if (selectVisibleSurveys) {
            const surveyCheckboxes = Array.from(document.querySelectorAll('input[form="survey-selection"]'));
            const selectionForm = document.getElementById('survey-selection');
            const selectionCount = document.getElementById('survey-selection-count');
            const selectionButtons = selectionForm.querySelectorAll('button[type="submit"]');

            function updateSurveySelection() {
                const selectedCount = surveyCheckboxes.filter(checkbox => checkbox.checked).length;
                selectionCount.textContent = `المحدد: ${selectedCount.toLocaleString('ar-EG')}`;
                selectionButtons.forEach(button => button.disabled = selectedCount === 0);
                selectVisibleSurveys.checked = selectedCount === surveyCheckboxes.length;
                selectVisibleSurveys.indeterminate = selectedCount > 0 && selectedCount < surveyCheckboxes.length;
            }

            selectVisibleSurveys.addEventListener('change', () => {
                surveyCheckboxes.forEach(checkbox => checkbox.checked = selectVisibleSurveys.checked);
                updateSurveySelection();
            });

            surveyCheckboxes.forEach(checkbox => checkbox.addEventListener('change', updateSurveySelection));
            window.addEventListener('pageshow', updateSurveySelection);
            updateSurveySelection();
        }
    </script>
@endpush
