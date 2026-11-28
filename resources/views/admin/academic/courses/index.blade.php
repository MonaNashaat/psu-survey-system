@extends('layouts.admin')

@php
    $pageTitle = 'إدارة المقررات';
    $pageSubtitle = 'تعريف المقررات وربطها بالأقسام';

    $currentUser = auth()->user();
    $isUniversityAdmin = $currentUser?->role === 'university_admin';
    $isFacultyAdmin = $currentUser?->role === 'faculty_admin';
    $isDepartmentAdmin = $currentUser?->role === 'department_admin';

    $canManageCourses = $isUniversityAdmin || $isFacultyAdmin || $isDepartmentAdmin;
@endphp

@section('content')
    <div class="page-actions academic-actions">
        <a href="{{ route('admin.academic.faculties.index') }}" class="btn btn-secondary">الكليات</a>
        <a href="{{ route('admin.academic.departments.index') }}" class="btn btn-secondary">الأقسام</a>
        <a href="{{ route('admin.academic.offerings.index') }}" class="btn btn-secondary">المقررات المسجلة</a>
        <a href="{{ route('admin.academic.courses.export') }}" class="btn btn-primary">تصدير المقررات Excel</a>
    </div>

    @if($canManageCourses)
        <div class="academic-options">
            <details class="card card-body academic-panel" @if(old('academic_form') === 'add') open @endif>
                <summary>إضافة مقرر</summary>
                <form method="POST" action="{{ route('admin.academic.courses.store') }}">
                    @csrf
                    <input type="hidden" name="academic_form" value="add">

                    <div class="grid-2">

                        <div class="form-group">
                            <label class="form-label">القسم</label>
                            <select name="department_id" required>
                                <option value="">اختر القسم</option>
                                @foreach($departments as $department)
                                    <option value="{{ $department->id }}" {{ old('department_id') == $department->id ? 'selected' : '' }}>
                                        {{ $department->name_ar }} - {{ $department->faculty?->name_ar }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label">كود المقرر</label>
                            <input type="text" name="code" value="{{ old('code') }}">
                        </div>

                        <div class="form-group">
                            <label class="form-label">اسم المقرر بالعربية</label>
                            <input type="text" name="name_ar" value="{{ old('name_ar') }}" required>
                        </div>

                        <div class="form-group">
                            <label class="form-label">اسم المقرر بالإنجليزية</label>
                            <input type="text" name="name_en" value="{{ old('name_en') }}">
                        </div>

                    </div>

                    <button type="submit" class="btn btn-primary">إضافة المقرر</button>
                </form>
            </details>

            <details class="card card-body academic-panel" @if(old('academic_form') === 'import' || $errors->has('file')) open @endif>
                <summary>استيراد من ملف</summary>
                <form method="POST" action="{{ route('admin.academic.courses.import') }}" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="academic_form" value="import">
                    <div class="form-group">
                        <label class="form-label" for="academic-import-file">ملف المقررات (Excel أو CSV)</label>
                        <input id="academic-import-file" type="file" name="file" accept=".xlsx,.xls,.csv" required>
                    </div>
                    <p><small>أعمدة النموذج: <code>department_id</code> أو <code>department_name_ar</code>، ثم <code>code</code> و<code>name_ar</code> و<code>name_en</code>.</small></p>
                    <div class="academic-actions">
                        <button type="submit" class="btn btn-primary">استيراد الملف</button>
                        <a href="{{ asset('templates/courses_template.xlsx') }}" class="btn btn-secondary" download>تحميل نموذج Excel</a>
                    </div>
                </form>
            </details>
        </div>
    @endif

    <h2 class="academic-list-title">المقررات <small>({{ $courses->total() }})</small></h2>
    <form method="GET" action="{{ route('admin.academic.courses.index') }}" class="card card-body academic-search">
        <div>
            <label class="form-label" for="academic-search">كود المقرر أو اسمه</label>
            <input id="academic-search" class="form-control" type="search" name="q" value="{{ $search }}">
        </div>
        <div class="academic-actions">
            <button type="submit" class="btn btn-primary">بحث</button>
            @if($search !== '')
                <a href="{{ route('admin.academic.courses.index') }}" class="btn btn-secondary">مسح البحث</a>
            @endif
        </div>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th scope="col">المقرر</th>
                    <th scope="col">الكود</th>
                    <th scope="col">القسم والكلية</th>
                    @if($canManageCourses)
                        <th>الإجراءات</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse($courses as $course)
                    <tr>
                        <td>
                            <strong>{{ $course->name_ar }}</strong>
                            @if($course->name_en)
                                <small class="academic-secondary"><bdi>{{ $course->name_en }}</bdi></small>
                            @endif
                        </td>
                        <td><bdi>{{ $course->code ?: '—' }}</bdi></td>
                        <td>
                            {{ $course->department?->name_ar ?? '—' }}
                            @if($course->department?->faculty)
                                <small class="academic-secondary">{{ $course->department->faculty->name_ar }}</small>
                            @endif
                        </td>

                        @if($canManageCourses)
                            <td>
                                <div class="academic-actions">
                                    <a href="{{ route('admin.academic.courses.edit', $course->id) }}" class="btn btn-secondary">
                                        تعديل
                                    </a>

                                    <form method="POST"
                                          action="{{ route('admin.academic.courses.destroy', $course->id) }}"
                                          onsubmit="return confirm('هل أنت متأكد من حذف هذا المقرر؟');">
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
                        <td colspan="{{ $canManageCourses ? 4 : 3 }}">
                            <div class="empty-state">{{ $search !== '' ? 'لا توجد نتائج مطابقة للبحث.' : 'لا توجد مقررات حتى الآن' }}</div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @include('admin.academic.pagination', ['records' => $courses])
@endsection
