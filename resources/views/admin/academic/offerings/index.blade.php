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
    </div>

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
                    <p><small>أعمدة النموذج: <code>course_code</code> و<code>academic_year</code> و<code>semester</code> و<code>level</code> و<code>instructor_name</code> و<code>assistant_name</code>.</small></p>
                    <div class="academic-actions">
                        <button type="submit" class="btn btn-primary">استيراد الملف</button>
                        <a href="{{ asset('templates/offerings_template.xlsx') }}" class="btn btn-secondary" download>تحميل نموذج Excel</a>
                    </div>
                </form>
            </details>
        </div>
    @endif

    <h2 class="academic-list-title">المقررات المسجلة <small>({{ $offerings->count() }})</small></h2>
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
                            <div class="empty-state">لا توجد مقررات مسجلة حتى الآن</div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
