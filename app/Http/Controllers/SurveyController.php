<?php

namespace App\Http\Controllers;

use App\Models\Answer;
use App\Models\Survey;
use App\Models\SurveyResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SurveyController extends Controller
{
    public function show(Request $request, $id)
    {
        $survey = Survey::with([
            'owner:id,name',
            'faculty',
            'department',
            'courseOffering.course.department.faculty',
            'sections.questions.options',
            'questions.options',
        ])->findOrFail($id);
        $creatorName = $survey->owner?->name;

        if (!$survey->isAvailableForSubmission()) {
            return view('surveys.closed', compact('survey', 'creatorName'));
        }

        $cookieName = 'survey_' . $survey->id . '_submitted';
        $alreadySubmittedByCookie = $request->cookie($cookieName) ? true : false;

        return view('surveys.show', compact('survey', 'alreadySubmittedByCookie', 'creatorName'));
    }

    public function submit(Request $request, $id)
    {
        return DB::transaction(function () use ($request, $id) {
            $survey = Survey::lockForMutation($id);

            if (!$survey->isAvailableForSubmission()) {
                return redirect()
                    ->route('surveys.show', $survey->id)
                    ->with('survey_closed', 'تم إغلاق هذا الاستبيان، ولم يعد متاحًا لاستقبال ردود جديدة.');
            }

            $cookieName = 'survey_' . $survey->id . '_submitted';

            if (!$survey->allow_multiple_submissions && $request->cookie($cookieName)) {
                return back()
                    ->withInput()
                    ->with('duplicate_error', 'تم إرسال هذا الاستبيان من هذا المتصفح من قبل.');
            }

            $questions = $survey->questions()->with('options')->get();
            $rules = [];

            foreach ($questions as $question) {
                $key = 'answers.' . $question->id;
                $presence = $question->is_required ? 'required' : 'nullable';
                $optionIds = $question->options->modelKeys();

                $rules[$key] = match ($question->type) {
                    'text', 'short_text' => [$presence, 'string'],
                    'date' => [$presence, 'date'],
                    'checkbox' => $question->is_required
                        ? ['required', 'array', 'min:1']
                        : ['nullable', 'array'],
                    default => [$presence, 'integer', Rule::in($optionIds)],
                };

                if ($question->type === 'checkbox') {
                    $rules[$key . '.*'] = ['required', 'integer', 'distinct', Rule::in($optionIds)];
                }
            }

            $validated = $request->validate($rules);

            $response = SurveyResponse::create([
                'survey_id' => $survey->id,
                'response_token' => Str::uuid(),
                'submitted_at' => now(),
            ]);

            foreach ($questions as $question) {
                $this->storeAnswer($question, $validated, $response->id);
            }

            if ($survey->auto_close_on_limit && $survey->hasReachedResponseLimit()) {
                $survey->update(['is_active' => false]);
            }

            return redirect()
                ->route('surveys.thankyou')
                ->with('survey_title', $survey->title)
                ->cookie($cookieName, '1', 60 * 24 * 365);
        }, 3);
    }

    public function thankyou()
    {
        return view('surveys.thankyou');
    }

    private function storeAnswer($question, array $validated, int $responseId): void
    {
        $value = $validated['answers'][$question->id] ?? null;

        if (is_null($value) || $value === '') {
            return;
        }

        if (in_array($question->type, ['text', 'short_text', 'date'], true)) {
            Answer::create([
                'survey_response_id' => $responseId,
                'question_id' => $question->id,
                'answer_text' => $value,
            ]);

            return;
        }
        $optionIds = $question->type === 'checkbox' ? $value : [$value];

        foreach ($optionIds as $optionId) {
            $selectedOption = $question->options->findOrFail((int) $optionId);

            Answer::create([
                'survey_response_id' => $responseId,
                'question_id' => $question->id,
                'question_option_id' => $selectedOption->id,
                'answer_value' => $selectedOption->option_value,
            ]);
        }
    }
}
