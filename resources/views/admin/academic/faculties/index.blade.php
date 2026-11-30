@extends('layouts.admin')

@php
    $pageTitle = 'إدارة الكليات';
    $pageSubtitle = 'إضافة وعرض الكليات داخل النظام';
    $currentUser = auth()->user();
    $isUniversityAdmin = $currentUser?->role === 'university_admin';
@endphp

@section('content')
    <div class="page-actions academic-actions">
        <a href="{{ route('admin.dashboard') }}" class="btn btn-secondary">لوحة المؤشرات</a>
        <a href="{{ route('admin.academic.departments.index') }}" class="btn btn-secondary">الأقسام</a>
        <a href="{{ route('admin.academic.courses.index') }}" class="btn btn-secondary">المقررات</a>
        <a href="{{ route('admin.academic.offerings.index') }}" class="btn btn-secondary">المقررات المسجلة</a>
    </div>

    @if($isUniversityAdmin)
        <div class="academic-options">
            <details class="card card-body academic-panel" @if(old('academic_form') === 'add') open @endif>
                <summary>إضافة كلية</summary>
                <form method="POST" action="{{ route('admin.academic.faculties.store') }}">
                    @csrf
                    <input type="hidden" name="academic_form" value="add">

                    <div class="grid-2">
                        <div class="form-group">
                            <label class="form-label">اسم الكلية بالعربية</label>
                            <input type="text" name="name_ar" value="{{ old('name_ar') }}" required>
                        </div>

                        <div class="form-group">
                            <label class="form-label">اسم الكلية بالإنجليزية</label>
                            <input type="text" name="name_en" value="{{ old('name_en') }}">
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary">إضافة الكلية</button>
                </form>
            </details>
        </div>
    @endif

    <h2 class="academic-list-title">الكليات <small>({{ $faculties->count() }})</small></h2>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th scope="col">الكلية</th>
                    <th scope="col">كود الكلية</th>
                    @if($isUniversityAdmin)
                        <th>الإجراءات</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse($faculties as $faculty)
                    <tr>
                        <td>
                            <strong>{{ $faculty->name_ar }}</strong>
                            @if($faculty->name_en)
                                <small class="academic-secondary"><bdi>{{ $faculty->name_en }}</bdi></small>
                            @endif
                        </td>

                        <td><bdi>{{ $faculty->id }}</bdi></td>

                        @if($isUniversityAdmin)
                            <td>
                                <div class="academic-actions">
                                    <a href="{{ route('admin.academic.faculties.edit', $faculty->id) }}" class="btn btn-secondary">
                                        تعديل
                                    </a>

                                    <form method="POST"
                                          action="{{ route('admin.academic.faculties.destroy', $faculty->id) }}"
                                          onsubmit="return confirm('هل أنت متأكد من حذف هذه الكلية؟');">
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
                        <td colspan="{{ $isUniversityAdmin ? 3 : 2 }}">
                            <div class="empty-state">لا توجد كليات حتى الآن</div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
