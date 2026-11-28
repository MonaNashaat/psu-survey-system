<section id="manual-builder-wrapper" aria-labelledby="builder-questions-title">
    <h2 id="builder-questions-title">الأسئلة</h2>
    <div id="sections-wrapper"></div>
    <div class="builder-actions">
        <button type="button" class="btn btn-secondary" onclick="addSection({}, true)">+ إضافة محور</button>
    </div>
    <details class="card builder-panel builder-details">
        <summary>سؤال التعليقات الإضافية</summary>
        <label class="form-label" for="comments-question">نص السؤال <small>اختياري</small></label>
        <input type="text" id="comments-question" name="comments_question" value="{{ old('comments_question', $commentsQuestion ?? 'تعليقات أخرى') }}">
    </details>
</section>

@push('styles')
<style>
    .survey-builder {
        display: grid;
        gap: 14px;
    }

    .builder-panel {
        padding: 18px 20px;
    }

    .builder-intro {
        border-block-start: 4px solid var(--primary);
    }

    .builder-intro #survey-title {
        margin-block-end: 14px;
    }

    .builder-intro textarea,
    .builder-question-fields textarea {
        min-height: 64px;
    }

    .builder-panel h2 {
        margin: 0 0 12px;
    }

    .builder-panel small,
    .builder-note {
        color: var(--text-muted);
        font-weight: normal;
    }

    .builder-error {
        color: var(--danger);
        margin-top: 0;
    }

    .builder-details summary {
        cursor: pointer;
        font-weight: var(--weight-semibold);
    }

    .builder-details[open] summary {
        margin-bottom: 14px;
    }

    .builder-actions {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 8px;
    }

    .builder-actions .btn {
        width: auto;
        white-space: normal;
    }

    .builder-actions .checkbox-row,
    .builder-details .checkbox-row:last-child {
        margin: 0;
    }

    .builder-publish {
        justify-content: space-between;
    }

    .section-box {
        margin-bottom: 12px;
        border-inline-start: 3px solid var(--border);
    }

    .question-box {
        background: var(--background);
        border: 1px solid var(--border);
        border-radius: 14px;
        padding: 14px;
        margin-bottom: 12px;
    }

    .question-box:focus-within {
        border-color: var(--secondary);
    }

    .builder-question-fields {
        display: grid;
        grid-template-columns: minmax(0, 2fr) minmax(9rem, 1fr);
        gap: 12px;
    }

    .builder-question-fields .form-group {
        margin-bottom: 10px;
    }

    .option-input {
        margin-bottom: 8px;
    }

    .scale-options {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(8rem, 1fr));
        gap: 8px;
    }

    .mcq-option {
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .mcq-option input {
        flex: 1;
        min-width: 0;
    }

    .remove-option-btn {
        flex: 0 0 auto;
        padding-inline: 12px;
    }

    #manual-builder-wrapper > .builder-actions {
        margin-block-end: 12px;
    }

    @media (max-width: 600px) {
        .builder-panel {
            padding: 14px;
        }

        .builder-question-fields {
            grid-template-columns: minmax(0, 1fr);
            gap: 0;
        }
    }
</style>
@endpush

@push('scripts')
<script>
    let sectionIndex = 0;
    const questionCounters = {};

    function addSection(section = {}, focus = false) {
        const wrapper = document.getElementById('sections-wrapper');
        const currentSectionIndex = sectionIndex;

        questionCounters[currentSectionIndex] = 0;

        const html = `
            <div class="card builder-panel section-box" id="section-${currentSectionIndex}">

                <div class="form-group">
                    <label class="form-label" for="section-title-${currentSectionIndex}">عنوان المحور</label>
                    <input
                        type="text"
                        id="section-title-${currentSectionIndex}"
                        name="sections[${currentSectionIndex}][title]" maxlength="255"
                    >
                </div>

                <div id="questions-wrapper-${currentSectionIndex}"></div>

                <div class="builder-actions">
                    <button
                        type="button"
                        class="btn btn-primary"
                        onclick="addQuestion(${currentSectionIndex}, {}, true)"
                    >
                        إضافة سؤال
                    </button>

                    <button
                        type="button"
                        class="btn btn-danger"
                        onclick="removeElement('section-${currentSectionIndex}')"
                    >
                        حذف المحور
                    </button>
                </div>
            </div>
        `;

        wrapper.insertAdjacentHTML('beforeend', html);

        sectionIndex++;
        const title = document.getElementById(`section-title-${currentSectionIndex}`);
        title.value = section.title ?? 'الأسئلة';

        const questions = Object.values(section.questions ?? {});
        if (questions.length) {
            questions.forEach(question => addQuestion(currentSectionIndex, question));
        } else {
            addQuestion(currentSectionIndex);
        }

        if (focus) {
            title.focus();
            title.select();
        }
    }

    function addQuestion(sectionIdx, question = {}, focus = false) {
        const wrapper = document.getElementById(
            `questions-wrapper-${sectionIdx}`
        );

        if (!wrapper) {
            return;
        }

        if (typeof questionCounters[sectionIdx] === 'undefined') {
            questionCounters[sectionIdx] = 0;
        }

        const questionIdx = questionCounters[sectionIdx]++;

        const html = `
            <div
                class="question-box"
                id="section-${sectionIdx}-question-${questionIdx}"
            >
                <div class="builder-question-fields">
                    <div class="form-group">
                        <label class="form-label" for="question-text-${sectionIdx}-${questionIdx}">نص السؤال</label>

                        <textarea rows="2" id="question-text-${sectionIdx}-${questionIdx}"
                            name="sections[${sectionIdx}][questions][${questionIdx}][question_text]"
                        ></textarea>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="question-type-${sectionIdx}-${questionIdx}">نوع السؤال</label>

                        <select id="question-type-${sectionIdx}-${questionIdx}"
                            name="sections[${sectionIdx}][questions][${questionIdx}][type]"
                            onchange="toggleOptions(this, ${sectionIdx}, ${questionIdx})"
                        >
                            <option value="scale">تقييم 1-5</option>
                            <option value="mcq">اختيار واحد</option>
                            <option value="checkbox">اختيارات متعددة</option>
                            <option value="short_text">إجابة قصيرة</option>
                            <option value="text">إجابة طويلة</option>
                            <option value="date">تاريخ</option>
                        </select>
                    </div>

                </div>

                <div
                    class="form-group options-box"
                    id="options-box-${sectionIdx}-${questionIdx}"
                >
                    <label class="form-label">الخيارات</label>

                    <div
                        class="options-list"
                        id="options-list-${sectionIdx}-${questionIdx}"
                    >
                    </div>

                    <button
                        type="button"
                        class="btn btn-secondary add-option-btn"
                        id="add-option-btn-${sectionIdx}-${questionIdx}"
                        style="display:none; margin-top:10px;"
                        onclick="addOption(${sectionIdx}, ${questionIdx})"
                    >
                        + إضافة اختيار
                    </button>
                </div>

                <div class="builder-actions">
                    <div class="checkbox-row">
                        <input
                            type="checkbox"
                            id="required-${sectionIdx}-${questionIdx}"
                            name="sections[${sectionIdx}][questions][${questionIdx}][is_required]"
                            value="1"
                        >

                        <label
                            for="required-${sectionIdx}-${questionIdx}"
                            style="margin:0;"
                        >
                            سؤال إجباري
                        </label>
                    </div>

                    <button
                        type="button"
                        class="btn btn-danger"
                        onclick="removeElement('section-${sectionIdx}-question-${questionIdx}')"
                    >
                        حذف السؤال
                    </button>
                </div>
            </div>
        `;

        wrapper.insertAdjacentHTML('beforeend', html);

        const text = document.getElementById(`question-text-${sectionIdx}-${questionIdx}`);
        const type = document.getElementById(`question-type-${sectionIdx}-${questionIdx}`);
        text.value = question.question_text ?? '';
        type.value = question.type ?? 'short_text';
        if (!type.value) type.value = 'short_text';
        document.getElementById(`required-${sectionIdx}-${questionIdx}`).checked =
            !Object.keys(question).length || Boolean(Number(question.is_required));

        toggleOptions(type, sectionIdx, questionIdx, question.options);
        if (focus) text.focus();
    }

    function toggleOptions(selectEl, sectionIdx, questionIdx, options) {
        const type = selectEl.value;

        const box = document.getElementById(
            `options-box-${sectionIdx}-${questionIdx}`
        );

        const list = document.getElementById(
            `options-list-${sectionIdx}-${questionIdx}`
        );

        const addButton = document.getElementById(
            `add-option-btn-${sectionIdx}-${questionIdx}`
        );

        if (!box || !list || !addButton) {
            return;
        }

        /*
         * Text + Date
         * لا يحتاجان اختيارات.
         */
         if (
            type === 'text' ||
            type === 'short_text' ||
            type === 'date'
        ) {
            box.style.display = 'none';
            list.innerHTML = '';
            addButton.style.display = 'none';
            return;
        }

        box.style.display = 'block';
        list.classList.toggle('scale-options', type === 'scale');

        /*
         * Scale
         * يظل ثابتًا على خمس درجات.
         */
        if (type === 'scale') {
            addButton.style.display = 'none';
            setScaleOptions(sectionIdx, questionIdx, options);
            return;
        }

        /*
         * Multiple Choice
         */
         if (type === 'mcq' || type === 'checkbox') {
            list.innerHTML = '';
            addButton.style.display = 'inline-flex';

            (options ?? ['', '']).forEach(value => addOption(sectionIdx, questionIdx, value));
        }
    }

    function setScaleOptions(sectionIdx, questionIdx, options) {
        const list = document.getElementById(
            `options-list-${sectionIdx}-${questionIdx}`
        );

        const addButton = document.getElementById(
            `add-option-btn-${sectionIdx}-${questionIdx}`
        );

        if (!list) {
            return;
        }

        if (addButton) {
            addButton.style.display = 'none';
        }

        const scaleOptions = options ?? [
            'غير موافق بشدة',
            'غير موافق',
            'محايد',
            'أوافق',
            'أوافق بشدة'
        ];

        list.innerHTML = '';

        scaleOptions.forEach(optionText => {
            list.insertAdjacentHTML(
                'beforeend',
                `
                    <div class="option-input">
                        <input
                            type="text"
                            name="sections[${sectionIdx}][questions][${questionIdx}][options][]"
                            aria-label="درجة التقييم"
                        >
                    </div>
                `
            );
            list.lastElementChild.querySelector('input').value = optionText;
        });
    }

    function addOption(sectionIdx, questionIdx, value = '') {
        const list = document.getElementById(
            `options-list-${sectionIdx}-${questionIdx}`
        );

        if (!list) {
            return;
        }

        const html = `
            <div class="option-input mcq-option">
                <input
                    type="text"
                    name="sections[${sectionIdx}][questions][${questionIdx}][options][]"
                    aria-label="نص الاختيار" required
                    placeholder="اكتب الاختيار"
                >

                <button
                    type="button"
                    class="btn btn-danger remove-option-btn"
                    onclick="removeOption(this)"
                    title="حذف الاختيار"
                >
                    ×
                </button>
            </div>
        `;

        list.insertAdjacentHTML('beforeend', html);
        list.lastElementChild.querySelector('input').value = value;
    }

    function removeOption(button) {
        const optionRow = button.closest('.option-input');

        if (!optionRow) {
            return;
        }

        const list = optionRow.parentElement;
        const optionsCount = list.querySelectorAll('.option-input').length;

        /*
         * نحافظ على اختيارين على الأقل في MCQ.
         */
        if (optionsCount <= 2) {
            alert('يجب أن يحتوي سؤال الاختيار من متعدد على اختيارين على الأقل.');
            return;
        }

        optionRow.remove();
    }

    function removeElement(id) {
        const el = document.getElementById(id);

        if (el) {
            el.remove();
        }
    }
    function initializeQuestions() {
        const wrapper = document.getElementById('sections-wrapper');
        if (wrapper.children.length) return;

        const sections = Object.values({{ \Illuminate\Support\Js::from(old('sections', $initialSections ?? [])) }} ?? {});
        if (sections.length) {
            sections.forEach(section => addSection(section));
        } else {
            addSection();
        }
    }

    document.getElementById('manual-builder-wrapper').closest('form').addEventListener('submit', () => {
        const sections = document.getElementById('sections-wrapper').children;
        Array.from(sections).forEach((section, sectionIndex) => {
            const title = section.querySelector('input[name$="[title]"]');
            title.name = 'sections[' + sectionIndex + '][title]';

            section.querySelectorAll('.question-box').forEach((question, questionIndex) => {
                const prefix = 'sections[' + sectionIndex + '][questions][' + questionIndex + ']';
                question.querySelectorAll('[name]').forEach(field => {
                    field.name = field.name.replace(/^sections\[\d+\]\[questions\]\[\d+\]/, prefix);
                });
            });
        });
    });
</script>

@endpush
