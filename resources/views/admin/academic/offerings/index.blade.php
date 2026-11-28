@extends('layouts.admin')

@php
    $pageTitle = 'إدارة المقررات المسجلة';
    $pageSubtitle = 'متابعة طرح المقررات حسب العام والفصل الدراسي';

    $currentUser = auth()->user();
    $isUniversityAdmin = $currentUser?->role === 'university_admin';
    $isFacultyAdmin = $currentUser?->role === 'faculty_admin';
    $isDepartmentAdmin = $currentUser?->role === 'department_admin';
    $canManageOfferings = $isUniversityAdmin || $isFacultyAdmin || $isDepartmentAdmin;
@endphp

@section('content')
    @php
        $semesterLabels = [
            'first' => 'الفصل الدراسي الأول',
            'second' => 'الفصل الدراسي الثاني',
            'summer' => 'الفصل الصيفي',
        ];
    @endphp

    <div class="page-actions academic-actions">
        <a href="{{ route('admin.academic.faculties.index') }}" class="btn btn-secondary">الكليات</a>
        <a href="{{ route('admin.academic.departments.index') }}" class="btn btn-secondary">الأقسام</a>
        <a href="{{ route('admin.academic.courses.index') }}" class="btn btn-secondary">المقررات</a>
        <a href="{{ route('admin.academic.offerings.export') }}" class="btn btn-primary">تصدير المقررات المسجلة Excel</a>
    </div>

    @if($summary = session('offerings_import_summary'))
        <section class="card card-body academic-import-summary" aria-labelledby="import-summary-title">
            <h2 id="import-summary-title">نتيجة الاستيراد</h2>
            <ul class="academic-actions academic-import-counts">
                <li class="badge badge-success">أضيف {{ $summary['added'] }}</li>
                <li class="badge btn-secondary">تحدّث {{ $summary['updated'] }}</li>
                <li class="badge btn-secondary">بدون تغيير {{ $summary['unchanged'] }}</li>
                <li class="badge badge-warning">لم يُستورد {{ count($summary['skipped']) }}</li>
            </ul>

            @if(!$summary['added'] && !$summary['updated'] && !$summary['unchanged'] && !$summary['skipped'])
                <p>الملف لا يحتوي على صفوف بيانات بعد صف العناوين.</p>
            @endif

            @if($summary['skipped'])
                <details class="academic-panel" open>
                    <summary>أسباب عدم استيراد الصفوف</summary>
                    <ul>
                        @foreach($summary['skipped'] as $issue)
                            <li>
                                <strong>الصف {{ $issue['row'] }} من الورقة {{ $issue['sheet'] }}</strong>
                                @if($issue['course_code'] !== '')
                                    (<bdi>{{ $issue['course_code'] }}</bdi>)
                                @endif
                                <span>{{ $issue['reason'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </section>
    @endif

    @if($canManageOfferings)
        <div class="academic-options">
            <details class="card card-body academic-panel" @if(old('academic_form') === 'add') open @endif>
                <summary>إضافة مقرر مسجل</summary>
                <form method="POST" action="{{ route('admin.academic.offerings.store') }}">
                    @csrf
                    <input type="hidden" name="academic_form" value="add">

                    <div class="grid-2">

                        <div class="form-group">
                            <label class="form-label">المقرر</label>
                            <select name="course_id" required>
                                <option value="">اختر المقرر</option>
                                @foreach($courses as $course)
                                    <option value="{{ $course->id }}" {{ old('course_id') == $course->id ? 'selected' : '' }}>
                                        {{ $course->name_ar }}{{ $course->code ? ' - ' . $course->code : '' }} - {{ $course->department?->name_ar }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label">العام الدراسي</label>
                            <input type="text" name="academic_year" value="{{ old('academic_year') }}" placeholder="2026/2027" dir="ltr" pattern="[0-9]{4}/[0-9]{4}" title="اكتب العام الدراسي بالصيغة 2026/2027" required>
                        </div>

                        <div class="form-group">
                            <label class="form-label">الفصل الدراسي</label>
                            <select name="semester" required>
                                <option value="">اختر الفصل الدراسي</option>
                                <option value="first" {{ old('semester') == 'first' ? 'selected' : '' }}>الفصل الدراسي الأول</option>
                                <option value="second" {{ old('semester') == 'second' ? 'selected' : '' }}>الفصل الدراسي الثاني</option>
                                <option value="summer" {{ old('semester') == 'summer' ? 'selected' : '' }}>الفصل الصيفي</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label">الفرقة</label>
                            <input type="text" name="level" value="{{ old('level') }}" placeholder="مثال: الفرقة الثانية" required>
                        </div>

                        <div class="form-group">
                            <label class="form-label">القائم على التدريس</label>
                            <input type="text" name="instructor_name" value="{{ old('instructor_name') }}">
                        </div>

                        <div class="form-group">
                            <label class="form-label">الهيئة المعاونة</label>
                            <input type="text" name="assistant_name" value="{{ old('assistant_name') }}">
                        </div>

                    </div>

                    <button type="submit" class="btn btn-primary">إضافة المقرر المسجل</button>
                </form>
            </details>

            <details class="card card-body academic-panel" @if(old('academic_form') === 'import' || $errors->has('file')) open @endif>
                <summary>استيراد من ملف</summary>
                <form method="POST" action="{{ route('admin.academic.offerings.import') }}" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="academic_form" value="import">
                    <div class="form-group">
                        <label class="form-label" for="academic-import-file">ملف المقررات (Excel أو CSV)</label>
                        <input id="academic-import-file" type="file" name="file" accept=".xlsx,.xls,.csv" required>
                    </div>
                    <p><small>يمكنك استيراد ملف التصدير بعد تعديل العام الأكاديمي، أو استخدام نموذج Excel. أعمدة النموذج: <code>course_code</code> و<code>academic_year</code> و<code>semester</code> و<code>level</code> و<code>instructor_name</code> و<code>assistant_name</code>.</small></p>
                    <div class="academic-actions">
                        <button type="submit" class="btn btn-primary">استيراد الملف</button>
                        <a href="{{ asset('templates/offerings_template.xlsx') }}" class="btn btn-secondary" download>تحميل نموذج Excel</a>
                    </div>
                </form>
            </details>
        </div>
    @endif

    <h2 class="academic-list-title">المقررات المسجلة <small>({{ $offerings->total() }})</small></h2>
    <form method="GET" action="{{ route('admin.academic.offerings.index') }}" class="card card-body academic-search">
        <div>
            <label class="form-label" for="academic-search">كود المقرر أو اسمه</label>
            <input id="academic-search" class="form-control" type="search" name="q" value="{{ $search }}">
        </div>
        <div>
            <label class="form-label" for="academic-year-filter">العام الدراسي</label>
            <select id="academic-year-filter" name="academic_year">
                <option value="">كل الأعوام</option>
                @foreach($academicYears as $year)
                    <option value="{{ $year }}" @selected($academicYear === $year)>{{ $year }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="form-label" for="academic-semester-filter">الفصل الدراسي</label>
            <select id="academic-semester-filter" name="semester">
                <option value="">كل الفصول</option>
                @foreach($semesterLabels as $value => $label)
                    <option value="{{ $value }}" @selected($semester === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="form-label" for="academic-level-filter">الفرقة</label>
            <select id="academic-level-filter" name="level">
                <option value="">كل الفرق</option>
                @foreach($levels as $option)
                    <option value="{{ $option }}" @selected($level === $option)>{{ $option }}</option>
                @endforeach
            </select>
        </div>
        <div class="academic-actions">
            <button type="submit" class="btn btn-primary">بحث</button>
            @if($search !== '' || $academicYear || $semester !== '' || $level !== '')
                <a href="{{ route('admin.academic.offerings.index') }}" class="btn btn-secondary">مسح البحث</a>
            @endif
        </div>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th scope="col">المقرر</th>
                    <th scope="col">القسم والكلية</th>
                    <th scope="col">العام والفصل الدراسي</th>
                    <th scope="col">الفرقة</th>
                    <th scope="col">التدريس</th>
                    @if($canManageOfferings)
                        <th>الإجراءات</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse($offerings as $offering)
                    <tr>
                        <td>
                            <strong>{{ $offering->course?->name_ar ?? '—' }}</strong>
                            @if($offering->course?->code)
                                <small class="academic-secondary"><bdi>{{ $offering->course->code }}</bdi></small>
                            @endif
                        </td>
                        <td>
                            {{ $offering->course?->department?->name_ar ?? '—' }}
                            @if($offering->course?->department?->faculty)
                                <small class="academic-secondary">{{ $offering->course->department->faculty->name_ar }}</small>
                            @endif
                        </td>
                        <td>
                            <bdi>{{ $offering->academic_year }}</bdi>
                            <small class="academic-secondary">{{ $semesterLabels[$offering->semester] ?? $offering->semester }}</small>
                        </td>
                        <td>{{ $offering->level }}</td>
                        <td>
                            {{ $offering->instructor_name ?: '—' }}
                            @if($offering->assistant_name)
                                <small class="academic-secondary">الهيئة المعاونة: {{ $offering->assistant_name }}</small>
                            @endif
                        </td>

                        @if($canManageOfferings)
                            <td>
                                <div class="academic-actions">
                                    <a href="{{ route('admin.academic.offerings.edit', $offering->id) }}" class="btn btn-secondary">
                                        تعديل
                                    </a>

                                    <form method="POST"
                                          action="{{ route('admin.academic.offerings.destroy', $offering->id) }}"
                                          onsubmit="return confirm('هل أنت متأكد من حذف هذا المقرر المسجل؟');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-danger">حذف</button>
                                    </form>
                                </div>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $canManageOfferings ? 6 : 5 }}">
                            <div class="empty-state">{{ $search !== '' || $academicYear || $semester !== '' || $level !== '' ? 'لا توجد نتائج مطابقة للبحث.' : 'لا توجد مقررات مسجلة حتى الآن' }}</div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @include('admin.academic.pagination', ['records' => $offerings])
@endsection
