<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Faculty;
use App\Models\QuestionOption;
use App\Models\Survey;
use App\Models\SurveyTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class SurveyWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_monitoring_dashboard_shows_surveys_and_results_only_for_assigned_admins(): void
    {
        $faculty = Faculty::create(['name_ar' => 'Faculty A']);
        $department = Department::create(['name_ar' => 'Department A', 'faculty_id' => $faculty->id]);
        $supervisor = User::factory()->create(['role' => 'university_unit']);
        $monitoredAdmin = User::factory()->create([
            'role' => 'faculty_admin',
            'faculty_id' => $faculty->id,
        ]);
        $otherAdmin = User::factory()->create(['role' => 'university_admin']);
        $programAdmin = User::factory()->create([
            'role' => 'department_admin',
            'faculty_id' => $faculty->id,
            'department_id' => $department->id,
        ]);
        $monitoredSurvey = Survey::create([
            'title' => 'Faculty survey',
            'scope_level' => 'faculty',
            'faculty_id' => $faculty->id,
            'owner_user_id' => $monitoredAdmin->id,
        ]);
        $departmentSurvey = Survey::create([
            'title' => 'Department survey',
            'scope_level' => 'department',
            'faculty_id' => $faculty->id,
            'department_id' => $department->id,
            'owner_user_id' => $monitoredAdmin->id,
        ]);
        $privateSurvey = Survey::create([
            'title' => 'Private survey',
            'scope_level' => 'university',
            'owner_user_id' => $otherAdmin->id,
        ]);
        $programSurvey = Survey::create([
            'title' => 'Program survey',
            'scope_level' => 'department',
            'faculty_id' => $faculty->id,
            'department_id' => $department->id,
            'owner_user_id' => $programAdmin->id,
        ]);

        $supervisor->monitoredAdmins()->attach($monitoredAdmin);
        $this->actingAs($supervisor)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewIs('admin.monitoring.dashboard')
            ->assertSee('Faculty survey')
            ->assertSee('Department survey')
            ->assertSee('Program survey')
            ->assertDontSee('Private survey');
        $this->get(route('admin.surveys.show', $monitoredSurvey))->assertOk();
        $this->get(route('admin.surveys.results', $monitoredSurvey))->assertOk();
        $this->get(route('admin.surveys.show', $programSurvey))->assertOk();
        $this->get(route('admin.surveys.results', $programSurvey))->assertOk();
        $this->get(route('admin.surveys.show', $privateSurvey))->assertForbidden();
        $this->get(route('admin.surveys.results', $privateSurvey))->assertForbidden();
        $this->get(route('admin.surveys.index'))
            ->assertOk()
            ->assertDontSee('Faculty survey')
            ->assertDontSee('Program survey')
            ->assertDontSee('Private survey');
        $this->assertSame(1, $supervisor->monitoredAdmins()->count());
    }

    public function test_editing_a_template_persists_required_and_optional_questions(): void
    {
        $admin = User::factory()->create(['role' => 'university_admin']);
        $template = SurveyTemplate::create([
            'name' => 'Feedback template',
            'scope_level' => 'university',
        ]);

        $payload = [
            'name' => $template->name,
            'sections' => [[
                'title' => 'Feedback',
                'questions' => [[
                    'question_text' => 'What should we improve?',
                    'type' => 'short_text',
                    'is_required' => '1',
                ]],
            ]],
        ];
        $url = route('admin.templates.update', $template);

        $this->actingAs($admin)->put($url, $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.templates.index'));
        $this->assertTrue((bool) $template->questions()->sole()->is_required);

        unset($payload['sections'][0]['questions'][0]['is_required']);

        $this->put($url, $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.templates.index'));
        $this->assertFalse((bool) $template->questions()->sole()->is_required);
    }

    public function test_university_unit_can_publish_a_survey_and_view_its_results(): void
    {
        $unit = User::factory()->create(['role' => 'university_unit']);

        $this->actingAs($unit)->get(route('admin.surveys.create'))->assertOk();

        $this->post(route('admin.surveys.store'), [
            'title' => 'University planning survey',
            'survey_scope' => 'general',
            'is_active' => '1',
            'sections' => [[
                'title' => 'Feedback',
                'questions' => [[
                    'question_text' => 'What should the university improve?',
                    'type' => 'short_text',
                    'is_required' => true,
                ]],
            ]],
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.surveys.index'));

        $survey = Survey::where('owner_user_id', $unit->id)->sole();
        $this->assertSame('university', $survey->scope_level);
        $this->assertTrue($survey->isAvailableForSubmission());
        $this->get(route('surveys.show', $survey))->assertOk()->assertSee($unit->name)->assertDontSee($unit->email);
        $this->get(route('admin.surveys.results', $survey))->assertOk();

        $question = $survey->questions()->sole();
        $this->assertSame('short_text', $question->type);
    }

    public function test_repeat_submission_is_rejected_by_cookie_but_another_browser_on_the_same_ip_can_respond(): void
    {
        $survey = Survey::create(['title' => 'Course survey']);
        $option = $this->addScaleQuestion($survey);
        $cookieName = "survey_{$survey->id}_submitted";
        $url = route('surveys.submit', $survey);
        $answers = ['answers' => [$option->question_id => $option->id]];

        $response = $this->post($url, $answers)
            ->assertRedirect(route('surveys.thankyou'))
            ->assertCookie($cookieName);

        $this->post($url, $answers)->assertRedirect(route('surveys.thankyou'));

        $this->withCookie($cookieName, $response->getCookie($cookieName)->getValue())
            ->post($url, $answers)
            ->assertSessionHas('duplicate_error');

        $this->assertDatabaseCount('survey_responses', 2);
        $this->assertDatabaseHas('survey_responses', [
            'survey_id' => $survey->id,
            'ip_address' => null,
            'device_hash' => null,
            'user_agent' => null,
        ]);
    }

    public function test_an_option_from_another_question_is_rejected(): void
    {
        $survey = Survey::create(['title' => 'Course survey']);
        $option = $this->addScaleQuestion($survey);
        $otherOption = $this->addScaleQuestion($survey);

        $this->post(route('surveys.submit', $survey), [
            'answers' => [
                $option->question_id => $otherOption->id,
                $otherOption->question_id => $otherOption->id,
            ],
        ])->assertSessionHasErrors("answers.{$option->question_id}");

        $this->assertDatabaseCount('survey_responses', 0);
    }

    public function test_a_failed_answer_write_rolls_back_the_response(): void
    {
        $survey = Survey::create(['title' => 'Course survey']);
        $option = $this->addScaleQuestion($survey);
        DB::statement("CREATE TRIGGER reject_answer BEFORE INSERT ON answers BEGIN SELECT RAISE(ABORT, 'Answer write failed'); END");

        try {
            $this->post(route('surveys.submit', $survey), [
                'answers' => [$option->question_id => $option->id],
            ])->assertServerError();
        } finally {
            DB::statement('DROP TRIGGER reject_answer');
        }

        $this->assertDatabaseCount('survey_responses', 0);
    }

    public function test_survey_closes_at_the_response_limit(): void
    {
        $survey = Survey::create([
            'title' => 'Course survey',
            'expected_responses' => 1,
            'auto_close_on_limit' => true,
        ]);
        $option = $this->addScaleQuestion($survey);
        $answers = ['answers' => [$option->question_id => $option->id]];

        $this->post(route('surveys.submit', $survey), $answers)
            ->assertRedirect(route('surveys.thankyou'));
        $this->post(route('surveys.submit', $survey), $answers)
            ->assertRedirect(route('surveys.show', $survey))
            ->assertSessionHas('survey_closed');

        $this->assertDatabaseCount('survey_responses', 1);
        $this->assertDatabaseCount('answers', 1);
        $this->assertFalse((bool) $survey->refresh()->is_active);
    }

    public function test_faculty_admin_can_view_own_faculty_results_but_not_another_facultys_results(): void
    {
        $faculty = Faculty::create(['name_ar' => 'Faculty A']);
        $otherFaculty = Faculty::create(['name_ar' => 'Faculty B']);
        $admin = User::factory()->create(['role' => 'faculty_admin', 'faculty_id' => $faculty->id]);
        $survey = Survey::create(['title' => 'Survey A', 'scope_level' => 'faculty', 'faculty_id' => $faculty->id]);
        $otherSurvey = Survey::create(['title' => 'Survey B', 'scope_level' => 'faculty', 'faculty_id' => $otherFaculty->id]);

        $this->actingAs($admin)->get(route('admin.surveys.results', $survey))->assertOk();

        foreach (['results', 'export.excel', 'export.pdf', 'analysis.export'] as $action) {
            $this->get(route("admin.surveys.{$action}", $otherSurvey))->assertForbidden();
        }
    }

    public function test_department_admin_can_close_reopen_and_archive_a_survey_with_responses(): void
    {
        $faculty = Faculty::create(['name_ar' => 'Faculty A']);
        $department = Department::create(['name_ar' => 'Department A', 'faculty_id' => $faculty->id]);
        $admin = User::factory()->create([
            'role' => 'department_admin',
            'faculty_id' => $faculty->id,
            'department_id' => $department->id,
        ]);
        $survey = Survey::create([
            'title' => 'Student feedback',
            'scope_level' => 'department',
            'department_id' => $department->id,
            'owner_user_id' => $admin->id,
            'academic_year' => '2025/2026',
        ]);
        $option = $this->addScaleQuestion($survey);
        $this->post(route('surveys.submit', $survey), [
            'answers' => [$option->question_id => $option->id],
        ])->assertRedirect(route('surveys.thankyou'));

        $this->actingAs($admin)->patch(route('admin.surveys.close', $survey))
            ->assertSessionHas('success');
        $this->get(route('surveys.show', $survey))->assertViewIs('surveys.closed');

        $filters = ['title' => 'feedback', 'academic_year' => '2025/2026', 'status' => 'inactive'];
        $this->get(route('admin.surveys.index', $filters))->assertOk()->assertSee('Student feedback');
        $this->get(route('admin.surveys.index', array_replace($filters, ['academic_year' => '2024/2025'])))
            ->assertOk()->assertDontSee('Student feedback');
        $this->get(route('admin.surveys.index', array_replace($filters, ['title' => 'staff'])))
            ->assertOk()->assertDontSee('Student feedback');

        $this->get(route('admin.surveys.show', $survey))->assertOk()->assertSee('إعادة فتح الاستبيان');
        $this->patch(route('admin.surveys.reopen', $survey))->assertSessionHas('success');
        $this->assertTrue($survey->refresh()->isAvailableForSubmission());
        $this->assertTrue($survey->questions()->whereKey($option->question_id)->exists());
        $this->get(route('admin.surveys.index', $filters))->assertOk()->assertDontSee('Student feedback');

        $this->delete(route('admin.surveys.destroy', $survey))->assertSessionHas('error');
        $this->patch(route('admin.surveys.archive', $survey))->assertSessionHas('success');
        $this->patch(route('admin.surveys.reopen', $survey))->assertSessionHas('error');

        $this->get(route('admin.surveys.show', $survey))
            ->assertOk()
            ->assertSee('مؤرشف')
            ->assertSee('How was the course?');

        $this->assertNotNull($survey->refresh()->archived_at);
        $this->assertDatabaseCount('survey_responses', 1);
        $this->assertDatabaseCount('answers', 1);
        $this->get(route('admin.surveys.results', $survey))->assertOk();
    }

    public function test_selected_survey_actions_only_export_or_change_the_selected_surveys(): void
    {
        $faculty = Faculty::create(['name_ar' => 'Faculty A']);
        $admin = User::factory()->create(['role' => 'faculty_admin', 'faculty_id' => $faculty->id]);
        $attributes = ['scope_level' => 'faculty', 'faculty_id' => $faculty->id];
        $selected = Survey::create($attributes + ['title' => 'Selected survey', 'is_active' => false]);
        $unselected = Survey::create($attributes + ['title' => 'Unselected survey', 'is_active' => true]);
        $archived = Survey::create($attributes + ['title' => 'Archived survey', 'is_active' => false, 'archived_at' => now()]);
        $outside = Survey::create(['title' => 'Outside scope', 'scope_level' => 'university']);
        $url = route('admin.surveys.selection');

        $response = $this->actingAs($admin)->post($url, [
            'action' => 'export',
            'survey_ids' => [$selected->id],
        ])->assertDownload();
        $path = $response->baseResponse->getFile()->getPathname();

        try {
            $sheet = IOFactory::load($path)->getActiveSheet();
            $this->assertSame('Selected survey', $sheet->getCell('B2')->getValue());
            $this->assertSame(2, $sheet->getHighestDataRow());
        } finally {
            unlink($path);
        }

        $this->post($url, ['action' => 'export', 'survey_ids' => [$outside->id]])->assertForbidden();
        $this->post($url, ['action' => 'activate', 'survey_ids' => [$selected->id, $outside->id]])->assertForbidden();
        $this->assertFalse((bool) $selected->refresh()->is_active);

        $this->post($url, ['action' => 'activate', 'survey_ids' => [$selected->id, $archived->id]])
            ->assertSessionHas('success');
        $this->assertTrue((bool) $selected->refresh()->is_active);
        $this->assertFalse((bool) $archived->refresh()->is_active);

        $this->post($url, ['action' => 'deactivate', 'survey_ids' => [$selected->id]])
            ->assertSessionHas('success');
        $this->assertFalse((bool) $selected->refresh()->is_active);
        $this->assertTrue((bool) $unselected->refresh()->is_active);
    }

    public function test_bulk_close_only_affects_active_surveys_the_admin_can_manage(): void
    {
        $faculty = Faculty::create(['name_ar' => 'Faculty A']);
        $otherFaculty = Faculty::create(['name_ar' => 'Faculty B']);
        $admin = User::factory()->create(['role' => 'faculty_admin', 'faculty_id' => $faculty->id]);
        $ownedSurvey = Survey::create([
            'title' => 'Faculty A survey',
            'scope_level' => 'faculty',
            'faculty_id' => $faculty->id,
            'owner_user_id' => $admin->id,
            'is_active' => true,
        ]);
        $departmentSurvey = Survey::create([
            'title' => 'Department survey',
            'scope_level' => 'department',
            'faculty_id' => $faculty->id,
            'is_active' => true,
        ]);
        $otherSurvey = Survey::create([
            'title' => 'Faculty B survey',
            'scope_level' => 'faculty',
            'faculty_id' => $otherFaculty->id,
            'is_active' => true,
        ]);
        $option = $this->addScaleQuestion($ownedSurvey);
        $this->post(route('surveys.submit', $ownedSurvey), [
            'answers' => [$option->question_id => $option->id],
        ])->assertRedirect(route('surveys.thankyou'));

        $this->actingAs($admin)->get(route('admin.surveys.index'))
            ->assertOk()
            ->assertViewHas('activeManageableCount', 1);
        $this->patch(route('admin.surveys.close-active'))
            ->assertRedirect(route('admin.surveys.index'))
            ->assertSessionHas('success');

        $this->assertFalse((bool) $ownedSurvey->refresh()->is_active);
        $this->assertNull($ownedSurvey->archived_at);
        $this->assertTrue((bool) $departmentSurvey->refresh()->is_active);
        $this->assertTrue((bool) $otherSurvey->refresh()->is_active);
        $this->assertDatabaseCount('survey_responses', 1);
        $this->assertDatabaseCount('answers', 1);
    }

    public function test_edit_form_loads_saved_survey_questions(): void
    {
        $admin = User::factory()->create(['role' => 'university_admin']);
        $survey = Survey::create(['title' => 'Survey title', 'scope_level' => 'university', 'owner_user_id' => $admin->id]);
        $section = $survey->sections()->create(['title' => 'Saved survey section']);
        $question = $survey->questions()->create([
            'survey_section_id' => $section->id,
            'question_text' => 'Saved survey question',
            'type' => 'scale',
        ]);
        $question->options()->create(['option_text' => 'Saved survey option', 'option_value' => 1]);

        $this->actingAs($admin)->get(route('admin.surveys.edit', $survey))
            ->assertOk()
            ->assertSee('Saved survey section')
            ->assertSee('Saved survey question')
            ->assertSee('Saved survey option');
    }

    public function test_template_forms_use_the_question_builder_and_load_saved_options(): void
    {
        $admin = User::factory()->create(['role' => 'university_admin']);
        $this->actingAs($admin)->get(route('admin.templates.create'))
            ->assertOk()
            ->assertSee('sections-wrapper');

        $template = SurveyTemplate::create(['name' => 'Template title', 'scope_level' => 'university']);
        $section = $template->sections()->create(['title' => 'Saved template section']);
        $question = $section->questions()->create([
            'survey_template_id' => $template->id,
            'question_text' => 'Saved template question',
            'type' => 'mcq',
        ]);
        $question->options()->create(['option_text' => 'Saved template option']);

        $this->get(route('admin.templates.edit', $template))
            ->assertOk()
            ->assertSee('Saved template section')
            ->assertSee('Saved template question')
            ->assertSee('Saved template option');
    }

    public function test_results_export_keeps_answers_starting_with_equals_as_text(): void
    {
        $admin = User::factory()->create(['role' => 'university_admin']);
        $survey = Survey::create(['title' => 'University survey', 'scope_level' => 'university', 'owner_user_id' => $admin->id]);
        $question = $survey->questions()->create(['question_text' => 'Comment', 'type' => 'text']);

        $this->post(route('surveys.submit', $survey), [
            'answers' => [$question->id => '=1+1'],
        ])->assertRedirect(route('surveys.thankyou'));

        $response = $this->actingAs($admin)->get(route('admin.surveys.export.excel', $survey))
            ->assertDownload("survey-results-{$survey->id}.xlsx");
        $path = $response->baseResponse->getFile()->getPathname();
        try {
            $sheet = IOFactory::load($path)->getActiveSheet();
            $this->assertSame('=1+1', $sheet->getCell('C2')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('C2')->getDataType());
            $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('A2')->getDataType());
        } finally {
            unlink($path);
        }
    }

    public function test_analysis_export_keeps_formula_like_comments_as_text(): void
    {
        $admin = User::factory()->create(['role' => 'university_admin']);
        $survey = Survey::create(['title' => 'استبيان تحليل', 'scope_level' => 'university', 'owner_user_id' => $admin->id]);
        $question = $survey->questions()->create(['question_text' => 'Comment', 'type' => 'text']);

        $this->post(route('surveys.submit', $survey), [
            'answers' => [$question->id => '=1+1'],
        ])->assertRedirect(route('surveys.thankyou'));

        $exportUrl = route('admin.surveys.analysis.export', $survey);

        $this->actingAs($admin)->get(route('admin.surveys.show', $survey))
            ->assertOk()
            ->assertSee('href="'.$exportUrl.'"', false);

        $response = $this->get($exportUrl)
            ->assertDownload();
        $path = $response->baseResponse->getFile()->getPathname();

        try {
            $sheet = IOFactory::load($path)->getSheet(0);
            $cells = $sheet->getCellCollection();
            $comments = collect($cells->getCoordinates())
                ->map(fn ($coordinate) => $sheet->getCell($coordinate))
                ->filter(fn ($cell) => $cell->getValue() === '=1+1');

            $this->assertNotEmpty($comments);
            $this->assertTrue($comments->every(fn ($cell) => $cell->getDataType() === DataType::TYPE_STRING));
        } finally {
            unlink($path);
        }
    }

    private function addScaleQuestion(Survey $survey): QuestionOption
    {
        $question = $survey->questions()->create([
            'question_text' => 'How was the course?',
            'type' => 'scale',
        ]);

        return $question->options()->create(['option_text' => 'Good', 'option_value' => 4]);
    }
}
