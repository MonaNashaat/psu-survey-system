@extends('layouts.admin')

@php
    $pageTitle = 'إدارة الاستبيانات';
    $pageSubtitle = 'عرض وإدارة الاستبيانات الجامعية';
@endphp

@section('content')
    @php
        $currentUser = auth()->user();
    @endphp

    @if($currentUser->canManageUniversitySurveys() || $currentUser->isFacultyAdmin() || $currentUser->isDepartmentAdmin())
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

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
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

                        $surveyAcademicYear = $survey->courseOffering?->academic_year
                            ?? $survey->academic_year
                            ?? '—';

                        $responsesCount = $survey->responses_count ?? $survey->responses()->count();

                        $canEdit = in_array($survey->id, $manageableSurveyIds, true)
                            && !$survey->archived_at
                            && !$responsesCount;
                    @endphp

                    <tr>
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
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="10">
                            <div class="empty-state">لا توجد استبيانات حتى الآن</div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection