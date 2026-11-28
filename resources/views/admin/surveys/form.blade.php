    @php
        $courseOfferingsJson = $courseOfferings->map(function ($offering) {
            return [
                'id' => $offering->id,
                'instructor_name' => $offering->instructor_name,
                'assistant_name' => $offering->assistant_name,
            ];
        })->values();

        $templatesJson = $templates->map(function ($template) {
            return [
                'id' => $template->id,
                'name' => $template->name,
                'scope_level' => $template->scope_level,
            ];
        })->values();

        $currentUser = auth()->user();
        $canManageUniversitySurveys = $currentUser->canManageUniversitySurveys();
        $isPresidencyAdmin = $currentUser->isPresidencyAdmin();
        $isFacultyAdmin = $currentUser->isFacultyAdmin();
        $isDepartmentAdmin = $currentUser->isDepartmentAdmin();

        $oldSurveyScope = old('survey_scope', $survey?->course_offering_id ? 'course' : 'general');
        $oldTemplateId = old('template_id');
    @endphp

    <form class="survey-builder" method="POST" action="{{ $survey ? route('admin.surveys.update', $survey) : route('admin.surveys.store') }}">
        @csrf
        @if($survey)
            @method('PUT')
        @endif

        <div class="builder-actions">
            <a href="{{ route('admin.surveys.index') }}" class="btn btn-secondary">رجوع إلى الاستبيانات</a>
            @if($survey)
                <a href="{{ route('admin.surveys.show', $survey) }}" class="btn btn-secondary">عرض الاستبيان</a>
            @elseif($isDepartmentAdmin)
                <a href="{{ route('admin.surveys.bulk.create') }}" class="btn btn-secondary">إنشاء استبيانات بشكل مجمع</a>
            @endif
        </div>

        <section class="card builder-panel builder-intro">
            <label class="form-label" for="survey-title">عنوان الاستبيان</label>
            <input type="text" id="survey-title" name="title" value="{{ old('title', $survey?->title) }}"
                   placeholder="اكتب عنوان الاستبيان" required maxlength="255" @error('title') aria-invalid="true" @enderror>
            @error('title')
                <p class="builder-error">{{ $message }}</p>
            @enderror

            <label class="form-label" for="survey-description">الوصف <small>اختياري</small></label>
            <textarea id="survey-description" name="description" rows="2">{{ old('description', $survey?->description) }}</textarea>
        </section>

        <section class="card builder-panel">
            <h2>نطاق الاستبيان</h2>
            @if($canManageUniversitySurveys)
                <input type="hidden" name="survey_scope" id="survey_scope" value="general">
                <input type="hidden" name="scope_level" value="university">
                <span class="badge btn-secondary">الجامعة{{ $isPresidencyAdmin || $currentUser->isUniversityUnit() ? ' · ' . $currentUser->name : '' }}</span>
            @elseif($isFacultyAdmin)
                <input type="hidden" name="survey_scope" id="survey_scope" value="general">
                <input type="hidden" name="scope_level" value="faculty">
                <input type="hidden" name="faculty_id" value="{{ $currentUser->faculty_id }}">
                <span class="badge btn-secondary">{{ $faculties->first()?->name_ar ?? 'الكلية' }}</span>
            @else
                <input type="hidden" name="scope_level" value="department">
                <input type="hidden" name="faculty_id" value="{{ $currentUser->faculty_id }}">
                <input type="hidden" name="department_id" value="{{ $currentUser->department_id }}">
                <div class="form-group">
                    <label class="form-label" for="survey_scope">{{ $departments->first()?->name_ar ?? 'القسم' }}</label>
                    <select name="survey_scope" id="survey_scope">
                        <option value="general" @selected($oldSurveyScope === 'general')>استبيان للقسم</option>
                        <option value="course" @selected($oldSurveyScope === 'course')>استبيان لمقرر</option>
                    </select>
                </div>
                <div id="course-offering-wrapper" @if($oldSurveyScope !== 'course') hidden @endif>
                    <label class="form-label" for="course_offering_id">المقرر والفصل الدراسي</label>
                    <select name="course_offering_id" id="course_offering_id">
                        <option value="">اختر المقرر</option>
                        @foreach($courseOfferings as $offering)
                            <option value="{{ $offering->id }}" @selected(old('course_offering_id', $survey?->course_offering_id) == $offering->id)>
                                {{ $offering->course?->name_ar }} · {{ $offering->course?->code }}
                                | {{ $offering->academic_year }}
                                | {{ $offering->semester === 'first' ? 'الفصل الأول' : ($offering->semester === 'second' ? 'الفصل الثاني' : 'الفصل الصيفي') }}
                                | {{ $offering->level }}
                            </option>
                        @endforeach
                    </select>
                    <div id="offering-preview" class="builder-note" hidden>
                        <div id="offering-preview-content"></div>
                    </div>
                </div>
            @endif
        </section>

        @unless($isPresidencyAdmin || $currentUser->isUniversityUnit())
            @if($templates->isNotEmpty())
                <details class="card builder-panel builder-details" @if($oldTemplateId) open @endif>
                    <summary>استخدام قالب جاهز</summary>
                    <label class="form-label" for="template_id">القالب</label>
                    <select name="template_id" id="template_id">
                        <option value="">بدون قالب</option>
                    </select>
                    <p class="builder-note">عند اختيار قالب، هيتنسخ محتواه إلى الاستبيان الجديد.</p>
                    <a href="{{ route('admin.templates.index') }}">عرض القوالب</a>
                </details>
            @endif
        @endunless

        @include('admin.forms.record-questions', ['record' => $survey, 'sectionKey' => 'survey_section_id'])

        <details class="card builder-panel builder-details" @error('expected_responses') open @enderror>
            <summary>إعدادات الردود</summary>
            <div class="form-group">
                <label class="form-label" for="expected-responses">عدد الردود المتوقع <small>اختياري</small></label>
                <input class="form-control" type="number" id="expected-responses" name="expected_responses"
                       min="1" value="{{ old('expected_responses', $survey?->expected_responses) }}">
            </div>
            <label class="checkbox-row">
                <input type="checkbox" name="auto_close_on_limit" @checked(old() ? old('auto_close_on_limit') : ($survey ? $survey->auto_close_on_limit : true))>
                الإغلاق تلقائيًا عند بلوغ العدد المطلوب
            </label>
            <label class="checkbox-row">
                <input type="checkbox" name="allow_multiple_submissions" @checked(old() ? old('allow_multiple_submissions') : $survey?->allow_multiple_submissions)>
                السماح بأكثر من رد من نفس المتصفح
            </label>
        </details>

        <div class="card builder-panel builder-actions builder-publish">
            <button type="submit" class="btn btn-primary">حفظ الاستبيان</button>
            <label class="checkbox-row">
                <input type="checkbox" name="is_active" @checked(old() ? old('is_active') : ($survey ? $survey->is_active : true))>
                استقبال الردود بعد الحفظ
            </label>
        </div>
    </form>

@push('scripts')
<script>
    const offeringsData = @json($courseOfferingsJson);
    const templatesData = @json($templatesJson);
    const oldTemplateId = @json($oldTemplateId);

    const surveyScopeSelect = document.getElementById('survey_scope');
    const courseOfferingWrapper = document.getElementById('course-offering-wrapper');
    const offeringSelect = document.getElementById('course_offering_id');
    const offeringPreview = document.getElementById('offering-preview');
    const offeringPreviewContent = document.getElementById('offering-preview-content');

    const scopeLevelInput = document.querySelector('input[name="scope_level"]');
    const templateSelect = document.getElementById('template_id');
    const manualBuilderWrapper = document.getElementById('manual-builder-wrapper');

    function getCurrentTemplateScope() {
        if (surveyScopeSelect?.value === 'course') {
            return 'course';
        }

        return scopeLevelInput ? scopeLevelInput.value : 'department';
    }

    function showOfferingPreview() {
        if (!offeringPreview || !offeringPreviewContent || !offeringSelect) return;

        offeringPreview.hidden = true;
        offeringPreviewContent.innerHTML = '';

        const selectedOfferingId = offeringSelect.value;
        if (!selectedOfferingId) return;

        const selectedOffering = offeringsData.find(
            offering => String(offering.id) === String(selectedOfferingId)
        );

        if (!selectedOffering) return;

        const details = [
            ['القائم على التدريس', selectedOffering.instructor_name],
            ['الهيئة المعاونة', selectedOffering.assistant_name],
        ];

        for (const [label, value] of details) {
            if (!value) continue;
            const line = document.createElement('div');
            line.textContent = `${label}: ${value}`;
            offeringPreviewContent.appendChild(line);
        }

        offeringPreview.hidden = !offeringPreviewContent.children.length;
    }

    function toggleSurveyScope() {
        if (!surveyScopeSelect || !courseOfferingWrapper) {
            populateTemplates();
            return;
        }

        if (surveyScopeSelect.value === 'course') {
            courseOfferingWrapper.hidden = false;
        } else {
            courseOfferingWrapper.hidden = true;
            if (offeringSelect) offeringSelect.value = '';
            if (offeringPreview) offeringPreview.hidden = true;
            if (offeringPreviewContent) offeringPreviewContent.innerHTML = '';
        }

        populateTemplates();
    }

    function populateTemplates(selectedTemplate = templateSelect?.value) {
        if (!templateSelect) {
            toggleTemplateMode();
            return;
        }

        const currentScope = getCurrentTemplateScope();
        templateSelect.innerHTML = '<option value="">إنشاء استبيان بدون قالب</option>';

        const filteredTemplates = templatesData.filter(template => template.scope_level === currentScope);

        filteredTemplates.forEach(template => {
            const option = document.createElement('option');
            option.value = template.id;
            option.textContent = template.name;

            if (String(selectedTemplate) === String(template.id)) {
                option.selected = true;
            }

            templateSelect.appendChild(option);
        });

        toggleTemplateMode();
    }

    function toggleTemplateMode() {
        const usesTemplate = Boolean(templateSelect?.value);
        manualBuilderWrapper.hidden = usesTemplate;
        manualBuilderWrapper.querySelectorAll('input, select, textarea').forEach(field => {
            field.disabled = usesTemplate;
        });

        if (!usesTemplate) initializeQuestions();
    }

    surveyScopeSelect?.addEventListener('change', toggleSurveyScope);
    offeringSelect?.addEventListener('change', showOfferingPreview);
    templateSelect?.addEventListener('change', toggleTemplateMode);

    populateTemplates(oldTemplateId);
    showOfferingPreview();
</script>
@endpush
