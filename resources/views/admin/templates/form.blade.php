@php
    $currentUser = auth()->user();
    $scopeLevel = old('scope_level', $template?->scope_level ?? 'faculty');
@endphp

<form class="survey-builder" method="POST" action="{{ $template ? route('admin.templates.update', $template) : route('admin.templates.store') }}">
    @csrf
    @if($template)
        @method('PUT')
    @endif

    <div class="builder-actions">
        <a href="{{ route('admin.templates.index') }}" class="btn btn-secondary">الرجوع إلى القوالب</a>
    </div>

    <section class="card builder-panel builder-intro">
        <label class="form-label" for="survey-title">اسم القالب</label>
        <input type="text" id="survey-title" name="name" value="{{ old('name', $template?->name) }}"
               placeholder="اكتب اسم القالب" required maxlength="255">

        <label class="form-label" for="template-description">الوصف <small>اختياري</small></label>
        <textarea id="template-description" name="description" rows="2">{{ old('description', $template?->description) }}</textarea>
    </section>

    <section class="card builder-panel">
        <h2>نطاق القالب</h2>
        @if($currentUser->isUniversityAdmin())
            <input type="hidden" name="scope_level" value="university">
            <span class="badge btn-secondary">الجامعة</span>
        @elseif($currentUser->isFacultyAdmin())
            <input type="hidden" name="faculty_id" value="{{ $currentUser->faculty_id }}">
            <label class="form-label" for="scope_level">{{ $faculties->first()?->name_ar ?? 'الكلية' }}</label>
            <select name="scope_level" id="scope_level">
                <option value="faculty" @selected($scopeLevel === 'faculty')>قالب استبيان كلية</option>
                <option value="course" @selected($scopeLevel === 'course')>قالب استبيان مقرر</option>
            </select>
        @else
            <input type="hidden" name="scope_level" value="department">
            <input type="hidden" name="faculty_id" value="{{ $currentUser->faculty_id }}">
            <input type="hidden" name="department_id" value="{{ $currentUser->department_id }}">
            <span class="badge btn-secondary">{{ $departments->first()?->name_ar ?? 'القسم' }}</span>
        @endif
    </section>

    @include('admin.forms.record-questions', ['record' => $template, 'sectionKey' => 'survey_template_section_id'])

    <div class="card builder-panel builder-actions builder-publish">
        <button type="submit" class="btn btn-primary">حفظ القالب</button>
        <label class="checkbox-row">
            <input type="checkbox" name="is_active" @checked(old() ? old('is_active') : ($template ? $template->is_active : true))>
            إتاحة القالب للاستخدام
        </label>
    </div>
</form>

@push('scripts')
<script>
    initializeQuestions();
</script>
@endpush
