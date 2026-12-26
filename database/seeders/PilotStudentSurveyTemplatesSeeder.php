<?php

namespace Database\Seeders;

use App\Models\SurveyTemplate;
use App\Models\SurveyTemplateQuestion;
use App\Models\SurveyTemplateQuestionOption;
use App\Models\SurveyTemplateSection;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PilotStudentSurveyTemplatesSeeder extends Seeder
{
    private array $agreementOptions = [
        'غير موافق بشدة',
        'غير موافق',
        'محايد',
        'موافق',
        'موافق بشدة',
    ];

    public function run(): void
    {
        DB::transaction(function () {
            $owner = User::where('email', 'qac@psu.edu.eg')->firstOrFail();
            $this->saveTemplate(
                $owner->id,
                'استبيان رضا الطلاب عن فاعلية البرنامج التعليمي',
                [
                    'الرضا عن القاعات الدراسية والمعامل' => [
                        'المساحة الاستيعابية لقاعات التدريس والمعامل تكفي أعداد الطلاب.',
                        'المدرجات والمعامل مزودة بالوسائل التعليمية المناسبة.',
                        'التهوية والإضاءة مناسبة.',
                        'يتوفر وسائل الأمن والسلامة (طفايات الحريق - علامات إرشادية).',
                        'القاعات مزودة بخدمات الإنترنت.',
                    ],
                    'رضا الطلاب عن الإرشاد الأكاديمي' => [
                        'يوجد إرشاد أكاديمي فعال.',
                        'يتوفر دليل الطلاب ومعلن.',
                    ],
                    'رضا الطلاب عن الخدمات' => [
                        'تتوفر خدمات المكتبة بشكل مناسب.',
                        'يتم التعامل مع الطالب بعدالة وبدون تمييز.',
                        'تتوفر الأنشطة الطلابية بشكل مناسب.',
                        'يتم الاستجابة للشكاوى والمقترحات.',
                        'الخدمات الصحية متاحة عند الحاجة.',
                        'خدمات الدعم المادي متوفرة وتتم بسرية.',
                        'يتم الإعلان عن قواعد القبول والتحويل.',
                    ],
                ],
                [
                    'هل لديك أي شكوى خاصة بالتسهيلات الداعمة؟',
                    'هل لديك أي اقتراحات أخرى للتطوير؟',
                ],
            );

            $this->saveTemplate(
                $owner->id,
                'استبيان رضا الطلاب عن المقررات الدراسية',
                [
                    'الرضا عن المقرر' => [
                        'يتم الالتزام بمواعيد المحاضرات.',
                        'الأهداف التعليمية واضحة ومعلنة.',
                        'طرق التدريس مناسبة وتساعد على الفهم.',
                        'تتسم المادة العلمية بالحداثة ومرتبطة بسوق العمل.',
                        'يتم استخدام التكنولوجيا في التدريس.',
                    ],
                    'الرضا عن الامتحانات' => [
                        'يتم توضيح طرق الامتحان ومعايير توزيع الدرجات في بداية المقرر.',
                        'يتم تقييم الطلاب باستخدام أساليب ووسائل متنوعة (امتحانات عملية ونظرية / غيرها).',
                        'يقوم أستاذ المقرر بإعطاء الطلاب تغذية راجعة عن نتائج الاختبارات.',
                        'جدول الامتحان مناسب وترتيب المواد يسمح بمراجعة المقررات.',
                        'يتم تعريف الطلاب بالقواعد والتعليمات الخاصة بالامتحانات.',
                        'الأسئلة تغطي المقرر بشكل كبير.',
                        'تراعي الأسئلة الفروق الفردية بين الطلاب المتميز والجيد والضعيف.',
                    ],
                    'الرضا عن أعضاء هيئة التدريس' => [
                        'يظهر عضو هيئة التدريس تمكنًا عاليًا من موضوعات المقرر ويحرص على تعريف الطلاب بمصادر وتحصيل المعلومات المختلفة.',
                        'يوفر عضو هيئة التدريس التطبيقات الكافية ويدرب الطلاب على نمط وطبيعة أسئلة الاختبارات المختلفة.',
                        'يلتزم عضو هيئة التدريس بالمواعيد المحددة للمحاضرات والتواجد المعلن بالقسم بالساعات المكتبية.',
                        'يحرص عضو هيئة التدريس على مناقشة الطلاب ومتابعة مستواهم الدراسي وتقديم الدعم للطلاب عند الحاجة.',
                        'يتعامل عضو هيئة التدريس بعدالة ونزاهة ولا يميز بين الطلاب في تقديم الخدمة التعليمية والتعامل الأكاديمي.',
                    ],
                    'الرضا عن أعضاء الهيئة المعاونة' => [
                        'يحرص عضو الهيئة المعاونة على توجيه الطلاب وإلزامهم بقواعد الأمن والسلامة والاستخدام الآمن للعينات والكيميائيات والمعدات داخل المعمل.',
                        'يوفر عضو الهيئة المعاونة التطبيقات والتمارين الكافية ويناقش الطلاب خطوة بخطوة أثناء تنفيذهم للتجارب والأنشطة العلمية.',
                        'يظهر عضو الهيئة المعاونة إلمامًا واستعدادًا دائمًا للرد على استفسارات المقرر وتقديم المساعدة للطالب عند الحاجة.',
                        'يلتزم عضو الهيئة المعاونة بالمواعيد المحددة والتواجد المستمر والتفاعل الإيجابي مع زملائه في المعمل لضمان سير الدرس العلمي.',
                        'يتعامل عضو الهيئة المعاونة بعدالة ونزاهة ولا يميز بين الطلاب في تقديم الخدمة التعليمية داخل المعمل.',
                    ],
                ],
                ['هل لديك أي اقتراحات أخرى للتطوير؟'],
            );
        });
    }

    private function saveTemplate(int $ownerId, string $name, array $sections, array $textQuestions): void
    {
        $template = SurveyTemplate::firstOrNew(['name' => $name]);
        $template->fill([
            'description' => 'قالب جامعي مبني على استبيانات الطلاب التجريبية المرسلة.',
            'scope_level' => 'university',
            'faculty_id' => null,
            'department_id' => null,
            'owner_user_id' => $ownerId,
            'is_active' => true,
        ])->save();

        SurveyTemplateQuestionOption::whereIn(
            'survey_template_question_id',
            SurveyTemplateQuestion::where('survey_template_id', $template->id)->select('id')
        )->delete();
        SurveyTemplateQuestion::where('survey_template_id', $template->id)->delete();
        SurveyTemplateSection::where('survey_template_id', $template->id)->delete();

        $questionOrder = 1;
        foreach ($sections as $title => $questions) {
            $section = SurveyTemplateSection::create([
                'survey_template_id' => $template->id,
                'title' => $title,
                'display_order' => $questionOrder,
            ]);

            foreach ($questions as $questionText) {
                $question = SurveyTemplateQuestion::create([
                    'survey_template_id' => $template->id,
                    'survey_template_section_id' => $section->id,
                    'question_text' => $questionText,
                    'type' => 'scale',
                    'is_required' => true,
                    'display_order' => $questionOrder++,
                ]);
                $this->saveScaleOptions($question);
            }
        }

        foreach ($textQuestions as $questionText) {
            SurveyTemplateQuestion::create([
                'survey_template_id' => $template->id,
                'survey_template_section_id' => null,
                'question_text' => $questionText,
                'type' => 'text',
                'is_required' => false,
                'display_order' => $questionOrder++,
            ]);
        }
    }

    private function saveScaleOptions(SurveyTemplateQuestion $question): void
    {
        foreach ($this->agreementOptions as $index => $optionText) {
            SurveyTemplateQuestionOption::create([
                'survey_template_question_id' => $question->id,
                'option_text' => $optionText,
                'option_value' => $index + 1,
                'display_order' => $index + 1,
            ]);
        }
    }
}
