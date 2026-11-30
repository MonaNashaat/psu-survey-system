@extends('layouts.admin')

@php
    $pageTitle = 'إدارة الأقسام';
    $pageSubtitle = 'إضافة وعرض الأقسام وربطها بالكليات';

    $currentUser = auth()->user();
    $isUniversityAdmin = $currentUser?->role === 'university_admin';
    $isFacultyAdmin = $currentUser?->role === 'faculty_admin';
    $canManageDepartments = $isUniversityAdmin || $isFacultyAdmin;
@endphp

@section('content')
    <div class="page-actions academic-actions">
        <a href="{{ route('admin.academic.faculties.index') }}" class="btn btn-secondary">الكليات</a>
        <a href="{{ route('admin.academic.courses.index') }}" class="btn btn-secondary">المقررات</a>
        <a href="{{ route('admin.academic.offerings.index') }}" class="btn btn-secondary">المقررات المسجلة</a>
    </div>

    @if($canManageDepartments)
        <div class="academic-options">
            <details class="card card-body academic-panel" @if(old('academic_form') === 'add') open @endif>
                <summary>إضافة قسم</summary>
                <form method="POST" action="{{ route('admin.academic.departments.store') }}">
                    @csrf
                    <input type="hidden" name="academic_form" value="add">

                    <div class="grid-2">
                        <div class="form-group">
                            <label class="form-label">الكلية</label>
                            <select name="faculty_id" required>
                                <option value="">اختر الكلية</option>
                                @foreach($faculties as $faculty)
                                    <option value="{{ $faculty->id }}" {{ old('faculty_id') == $faculty->id ? 'selected' : '' }}>
                                        {{ $faculty->name_ar }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label">اسم القسم بالعربية</label>
                            <input type="text" name="name_ar" value="{{ old('name_ar') }}" required>
                        </div>

                        <div class="form-group">
                            <label class="form-label">اسم القسم بالإنجليزية</label>
                            <input type="text" name="name_en" value="{{ old('name_en') }}">
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary">إضافة القسم</button>
                </form>
            </details>
        </div>
    @endif

    <h2 class="academic-list-title">الأقسام <small>({{ $departments->count() }})</small></h2>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th scope="col">القسم</th>
                    <th scope="col">كود القسم</th>
                    <th scope="col">الكلية</th>
                    @if($canManageDepartments)
                        <th>الإجراءات</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse($departments as $department)
                    <tr>
                        <td>
                            <strong>{{ $department->name_ar }}</strong>
                            @if($department->name_en)
                                <small class="academic-secondary"><bdi>{{ $department->name_en }}</bdi></small>
                            @endif
                        </td>
                        <td><bdi>{{ $department->id }}</bdi></td>
                        <td>{{ $department->faculty?->name_ar ?? '—' }}</td>

                        @if($canManageDepartments)
                            <td>
                                <div class="academic-actions">
                                    <a href="{{ route('admin.academic.departments.edit', $department->id) }}" class="btn btn-secondary">
                                        تعديل
                                    </a>

                                    <form method="POST"
                                          action="{{ route('admin.academic.departments.destroy', $department->id) }}"
                                          onsubmit="return confirm('هل أنت متأكد من حذف هذا القسم؟');">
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
                        <td colspan="{{ $canManageDepartments ? 4 : 3 }}">
                            <div class="empty-state">لا توجد أقسام حتى الآن</div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
