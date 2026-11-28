@php
    $initialSections = $record?->sections->map(fn ($section) => [
        'title' => $section->title,
        'questions' => $section->questions->map(fn ($question) => [
            'question_text' => $question->question_text,
            'type' => $question->type,
            'is_required' => (bool) $question->is_required,
            'options' => $question->options->pluck('option_text')->values(),
        ])->values(),
    ])->values() ?? [];
    $commentsQuestion = $record?->questions->firstWhere($sectionKey, null)?->question_text;
@endphp

@include('admin.forms.questions')
