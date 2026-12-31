<?php

namespace Database\Seeders;

use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Survey;
use App\Models\SurveySection;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class QualityTrainingEvaluationSurveySeeder extends Seeder
{
    private array $ratingOptions = ['ضعيف جدا', 'ضعيف', 'جيد', 'جيد جدا', 'ممتاز'];

    public function run(): void
    {
        DB::transaction(function () {
            $owner = User::where('email', 'qac@psu.edu.eg')->firstOrFail();
            $title = 'استبيان تقييم التدريب والمدرب';

            $survey = Survey::firstOrCreate(
                ['owner_user_id' => $owner->id, 'title' => $title],
                [
                    'description' => 'استبيان تقييم فاعلية التدريب والمدرب لمتدربي وحدات الجودة بالكليات.',
                    'scope_level' => 'university',
                    'survey_owner' => Survey::OWNER_QUALITY_CENTER,
                    'is_active' => true,
                    'allow_multiple_submissions' => false,
                ]
            );

            if (!$survey->wasRecentlyCreated) {
                return;
            }

            $this->saveTextQuestions($survey, 'بيانات المتدرب', [
                'الاسم',
                'القسم',
                'رقم الهاتف',
                'البريد الإلكتروني',
                'دوركم في وحدة الجودة بالكلية',
            ], 1);

            $this->saveChoiceQuestion($survey, 'بيانات المتدرب', 'الكلية', [
                'علوم رياضة', 'تربية نوعية', 'طفولة مبكرة', 'آداب', 'تربية', 'حقوق',
                'تجارة', 'تكنولوجيا الإدارة', 'علوم', 'هندسة', 'تمريض', 'علاج طبيعي',
                'صيدلة', 'طب',
            ], 6);
            $this->saveChoiceQuestion($survey, 'بيانات المتدرب', 'الدرجة الوظيفية', [
                'إداري', 'معيد', 'مدرس مساعد', 'مدرس', 'أستاذ مساعد', 'أستاذ',
            ], 7);

            $this->saveTextQuestions($survey, 'تقييم التدريب والمدرب', [
                'اسم التدريب',
                'اسم المدرب',
                'المكان',
                'التوقيت',
            ], 1);

            $this->saveRatingSection($survey, 'تقييم فاعلية التدريب', [
                'الأهداف التدريبية واضحة ومعلنة منذ بداية التدريب.',
                'أهداف التدريب ذات قيمة وظيفية في تنمية مهارات المتدربين.',
                'أهداف التدريب في ضوء الاتجاهات العالمية الحديثة.',
                'محتوى المادة التدريبية مرتبط بأهداف التدريب ويغطي مداها.',
                'الموضوعات منظمة ومسلسلة بطريقة تساعد على استيعاب المعلومات وتنمية المهارات الفعلية اللازمة.',
                'الدورة التدريبية تلبي احتياجاتك الفعلية من المهارات التطبيقية.',
                'اللغة المستخدمة في عرض المادة التدريبية مناسبة للمتدربين وثقافتهم وطبيعة عملهم.',
                'المادة التدريبية مخرجة بشكل يساعد المتدربين على استخدامها في العمل الميداني.',
                'طريقة إعلامك بالدورة التدريبية مناسبة.',
                'مساحة قاعات التدريب ملائمة وتساعد على تحقيق الهدف من التدريب.',
                'تتوفر الوسائل المساعدة من أجهزة عرض بصرية وسمعية.',
                'الفترة الزمنية للتدريب مناسبة لتغطية جميع موضوعات التدريب سواء من الناحية النظرية أو التطبيقية.',
            ]);

            $this->saveRatingSection($survey, 'تقييم المدرب', [
                'المدرب قادر على توضيح الأفكار والمعلومات.',
                'المدرب قادر على استخدام أساليب متنوعة في التدريب.',
                'المدرب قادر على استخدام الأمثلة الفعلية والتطبيقات العملية المناسبة.',
                'المدرب يسمح بمشاركة المتدربين ويقبل اقتراحاتهم.',
                'المدرب قادر على استثمار الوقت وإدارته بشكل جيد.',
                'الحوار والمناقشات اتسما بالموضوعية.',
                'هل ترغب في حضور ورش عمل مع المدرب مرة أخرى؟',
            ]);

            $this->saveTextQuestions($survey, 'ملاحظات أخرى', [
                'ملاحظات أخرى',
            ], 1, false);
        });
    }

    private function saveTextQuestions(Survey $survey, string $sectionTitle, array $questions, int $startOrder, bool $required = true): void
    {
        $section = $this->section($survey, $sectionTitle);

        foreach ($questions as $index => $questionText) {
            Question::create([
                'survey_id' => $survey->id,
                'survey_section_id' => $section->id,
                'question_text' => $questionText,
                'type' => 'text',
                'is_required' => $required,
                'display_order' => $startOrder + $index,
            ]);
        }
    }

    private function saveChoiceQuestion(Survey $survey, string $sectionTitle, string $questionText, array $options, int $order): void
    {
        $section = $this->section($survey, $sectionTitle);
        $question = Question::create([
            'survey_id' => $survey->id,
            'survey_section_id' => $section->id,
            'question_text' => $questionText,
            'type' => 'mcq',
            'is_required' => true,
            'display_order' => $order,
        ]);

        foreach ($options as $index => $optionText) {
            QuestionOption::create([
                'question_id' => $question->id,
                'option_text' => $optionText,
                'option_value' => $index + 1,
                'display_order' => $index + 1,
            ]);
        }
    }

    private function saveRatingSection(Survey $survey, string $sectionTitle, array $questions): void
    {
        $section = $this->section($survey, $sectionTitle);

        foreach ($questions as $index => $questionText) {
            $question = Question::create([
                'survey_id' => $survey->id,
                'survey_section_id' => $section->id,
                'question_text' => $questionText,
                'type' => 'scale',
                'is_required' => true,
                'display_order' => $index + 1,
            ]);

            foreach ($this->ratingOptions as $optionIndex => $optionText) {
                QuestionOption::create([
                    'question_id' => $question->id,
                    'option_text' => $optionText,
                    'option_value' => $optionIndex + 1,
                    'display_order' => $optionIndex + 1,
                ]);
            }
        }
    }

    private function section(Survey $survey, string $title): SurveySection
    {
        $section = SurveySection::firstOrCreate(
            ['survey_id' => $survey->id, 'title' => $title],
            ['display_order' => SurveySection::where('survey_id', $survey->id)->count() + 1]
        );

        return $section;
    }
}
