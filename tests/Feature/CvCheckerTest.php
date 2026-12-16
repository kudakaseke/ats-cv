<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AiCreditService;
use App\Services\CvPdfExtractor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class CvCheckerTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_saved_scores_are_not_presented_as_new_weighted_scores(): void
    {
        $user = User::factory()->create();
        $analysis = $user->analyses()->create(['job_description' => 'Skills: Excel, Python', 'status' => 'completed', 'score' => 69,
            'results' => ['keyword_score' => 69, 'certificate_bonus' => 2, 'matched' => ['Excel'], 'missing' => ['Python']]]);
        $this->actingAs($user)->get(route('workspace.analysis', $analysis))->assertOk()
            ->assertSee('previous wording method (69/100)')->assertSee('Not available for this check')
            ->assertDontSee('Includes 2 additional certificate bonus points');
        $this->assertSame(69, $analysis->fresh()->results['keyword_score']);
    }

    public function test_scan_cached_retry_and_saved_check_share_the_same_experience_assessment(): void
    {
        $this->mock(\App\Services\CvAiRewriter::class, function ($mock) {
            $mock->shouldReceive('analyse')->once()->andReturn([
                'summary' => 'The CV documents ten years of relevant procurement experience.',
                'recommendations' => [],
                'assessment' => ['original_score' => ['total' => 72.22], 'mandatory_requirements_status' => 'review_required',
                    'categories' => [], 'requirements' => [], 'warnings' => [], 'questions_for_candidate' => [], 'experience' => [
                    'required_years' => 4, 'documented_relevant_years' => 10, 'total_professional_years' => 13, 'date_warnings' => [],
                ]],
            ]);
        });
        $user = User::factory()->create();
        $input = ['operation_id' => (string) \Illuminate\Support\Str::uuid(), 'job_description' => '4 years of experience. Skills: Procurement', 'resume_text' => "Alex Example\nProcurement experience with dates in an unsupported layout."];
        $response = $this->actingAs($user)->postJson('/checker/scan', $input)->assertOk()
            ->assertJsonPath('experience_check.cv_years', 13)->assertJsonPath('experience_check.relevant_years', 10)
            ->assertJsonPath('experience_check.shortfall', false);
        $this->postJson('/checker/scan', $input)->assertOk()->assertJsonPath('experience_check.relevant_years', 10)
            ->assertJsonPath('compatibility_score', $response->json('compatibility_score'));
        $analysis = $user->analyses()->findOrFail($response->json('analysis_id'));
        // Simulate a previously saved check carrying the old contradictory warning.
        $results = $analysis->results;
        $results['experience_check'] = app(\App\Services\CvExperienceMatcher::class)->compare($input['job_description'], $input['resume_text']);
        $analysis->update(['results' => $results]);
        $this->get(route('workspace.analysis', $analysis))->assertOk()
            ->assertSee('Approximately 10 years were assessed as relevant')
            ->assertDontSee('We could not estimate your experience');
    }

    public function test_scan_handles_smart_quotes_and_records_upgraded_model_usage(): void
    {
        config(['services.openai.key' => 'fake-key', 'services.openai.model' => 'gpt-4.1']);
        Http::fake(['api.openai.com/*' => Http::response([
            'status' => 'completed',
            'usage' => ['input_tokens' => 100, 'output_tokens' => 30],
            'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode(['summary' => 'Skills matched.', 'recommendations' => []])]]]],
        ])]);

        $this->actingAs(User::factory()->create())->postJson('/checker/scan', [
            'job_description' => "Skills\n• ‘Customer service’ •", 'resume_text' => "Skills\nCustomer service",
        ])->assertOk()->assertJsonPath('keyword_score', 100)->assertJsonPath('ai_analysis.summary', 'Skills matched.');

        Http::assertSent(fn ($request) => $request->url() === 'https://api.openai.com/v1/responses' && $request['model'] === 'gpt-4.1');
        $this->assertDatabaseHas('ai_usage_logs', ['model' => 'gpt-4.1', 'feature' => 'analyse', 'status' => 'completed', 'input_tokens' => 100, 'output_tokens' => 30]);
    }

    public function test_checker_endpoints_require_a_verified_account(): void
    {
        $this->postJson('/checker/scan', [])->assertUnauthorized();
        $this->post('/checker/edit', [])->assertRedirect('/login');
        $this->actingAs(User::factory()->unverified()->create())->postJson('/checker/scan', [])->assertForbidden();
    }

    public function test_scan_calculates_scores_from_submitted_text_instead_of_client_scores(): void
    {
        config(['services.openai.key' => 'fake-key']);
        Http::fake(['api.openai.com/*' => Http::response(['status' => 'completed', 'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode(['summary' => 'Comparison complete.', 'recommendations' => []])]]]]])]);

        $this->actingAs(User::factory()->create())->get('/workspace/checker')->assertOk()
            ->assertSee('Job-to-CV ATS Detector')->assertSee('Upload Your Resume')->assertDontSee('Or paste resume text');
        $this->postJson('/checker/scan', ['job_description' => 'PHP HTML CSS', 'resume_text' => 'C# Python', 'score' => 100])->assertOk()->assertJsonPath('score', 0)->assertJsonPath('missing', ['PHP', 'HTML', 'CSS']);
        $this->postJson('/checker/scan', ['job_description' => 'PHP HTML CSS', 'resume_text' => "C# Python\nSkills\nPHP HTML"])->assertOk()->assertJsonPath('score', 41)->assertJsonPath('keyword_score', 67);
        $this->postJson('/checker/scan', ['job_description' => 'and the', 'resume_text' => 'Python'])->assertUnprocessable()->assertJsonValidationErrors('job_description');
        $this->postJson('/checker/scan', ['job_description' => 'PHP', 'resume_text' => ''])->assertUnprocessable();
    }

    public function test_text_upload_and_builder_handoff_preserve_revised_skills(): void
    {
        $text = "Alex Morgan\nalex@example.com\nSkills\nC#, Python, PHP, HTML";
        $this->actingAs(User::factory()->create())->post('/checker/upload', ['file' => UploadedFile::fake()->createWithContent('resume.txt', $text)], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('text', $text);
        $this->post('/checker/edit', ['resume_text' => $text])->assertRedirect(route('builder.start'))
            ->assertSessionHas('cv_builder.data.skills', 'C#, Python, PHP, HTML')->assertSessionHas('cv_builder.data.template', 'essential');
        $this->assertDatabaseCount('resumes', 0);
        $this->post('/checker/upload', ['file' => UploadedFile::fake()->createWithContent('bad.txt', "\xff\xfe")], ['Accept' => 'application/json'])->assertUnprocessable();
    }

    public function test_generated_cv_opens_in_review_with_recalculated_before_and_after_scores(): void
    {
        $this->actingAs(User::factory()->create())->post('/checker/edit', [
            'resume_text' => "Alex Morgan\nSkills\nHTML, CSS", 'original_resume_text' => "Alex Morgan\nSkills\nHTML",
            'job_description' => 'HTML CSS JavaScript', 'generated' => '1', 'score' => 100,
        ])->assertRedirect(route('builder.start'))->assertSessionHas('cv_builder.review_ready', true)
            ->assertSessionHas('cv_builder.checker_result.before', 20.2)->assertSessionHas('cv_builder.checker_result.after', 41.12);
        $this->get('/get-started')->assertOk()->assertSee('Your tailored CV is ready.');
        $this->post('/checker/edit', ['resume_text' => 'Alex', 'generated' => '1'], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors(['original_resume_text', 'job_description']);
    }

    public function test_editor_handoff_and_token_refresh_require_the_signed_in_account(): void
    {
        $this->getJson('/checker/session')->assertUnauthorized();
        $user = User::factory()->create();
        $session = $this->actingAs($user)->getJson('/checker/session')->assertOk()->assertJsonPath('user_id', $user->id);
        $this->assertNotEmpty($session->json('csrf'));
        $this->assertTrue($session->headers->hasCacheControlDirective('no-store'));

        $this->postJson('/checker/edit', ['resume_text' => "Alex Morgan\nSkills\nPHP"])
            ->assertOk()->assertJsonPath('redirect', '/get-started')->assertSessionHas('cv_builder.data.skills', 'PHP');
    }

    public function test_reopening_a_completed_revamp_recovers_the_owners_draft_without_spending_credits(): void
    {
        Http::preventStrayRequests();
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $credits = app(AiCreditService::class);
        $text = "Alex Morgan\nSkills\nPHP, Laravel";
        $operation = $credits->reserve($owner, 'revamp', (string) Str::uuid(), ['resume_text' => $text]);
        $credits->finish($owner, $operation->id, ['rewritten_resume' => $text]);
        $balance = $credits->wallet($owner)['credits'];

        $this->actingAs($other)->postJson('/checker/recover')->assertNotFound()->assertSessionMissing('cv_builder');
        $this->actingAs($owner)->get(route('workspace.module', 'checker'))->assertOk()->assertSee('Open last tailored CV');
        $this->postJson('/checker/recover')->assertOk()->assertJsonPath('redirect', '/get-started')
            ->assertSessionHas('cv_builder.data.imported_text', $text)->assertSessionHas('cv_builder.review_ready', true);
        $this->assertSame($balance, $credits->wallet($owner)['credits']);
        $this->assertDatabaseCount('ai_operations', 1);
    }

    public function test_existing_tailored_draft_moves_to_reference_layout_only_once(): void
    {
        $this->actingAs(User::factory()->create())->post('/checker/edit', [
            'resume_text' => "Alex Morgan\nSkills\nHTML, CSS", 'original_resume_text' => "Alex Morgan\nSkills\nHTML",
            'job_description' => 'HTML CSS JavaScript', 'generated' => '1',
        ])->assertRedirect(route('builder.start'));
        $draft = session('cv_builder');
        unset($draft['tailored_layout_version']);
        $draft['data']['template'] = 'essential';
        $draft['data']['section_positions'] = [['section' => 'skills', 'region' => 'cv-side', 'after' => null]];
        $this->withSession(['cv_builder' => $draft])->get('/get-started')->assertOk()
            ->assertSessionHas('cv_builder.data.template', 'tailored-reference')
            ->assertSessionHas('cv_builder.data.section_positions', [])
            ->assertSessionHas('cv_builder.tailored_layout_version', 1);
        $draft = session('cv_builder');
        $draft['data']['template'] = 'graduate';
        $this->withSession(['cv_builder' => $draft])->get('/get-started')->assertOk()
            ->assertSessionHas('cv_builder.data.template', 'graduate');
    }

    public function test_checker_accepts_docx_up_to_five_mb_while_builder_keeps_its_two_mb_limit(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'cvdocx-');
        unlink($path);
        $path .= '.zip';
        try {
            $archive = new \PharData($path, 0, null, \Phar::ZIP);
            $archive['word/document.xml'] = '<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Sample CV with SQL experience</w:t></w:r></w:p></w:body></w:document>';
            $archive['padding.bin'] = random_bytes(2 * 1024 * 1024 + 1024);
            unset($archive);
            $contents = file_get_contents($path);
            $this->actingAs(User::factory()->create())->post('/checker/upload', [
                'file' => UploadedFile::fake()->createWithContent('resume.docx', $contents),
            ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('text', 'Sample CV with SQL experience');
            $this->post('/get-started/import', [
                'file' => UploadedFile::fake()->createWithContent('resume.docx', $contents),
            ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('file');
        } finally {
            if (is_file($path)) unlink($path);
        }
    }

    public function test_pdf_upload_uses_the_bounded_pymupdf_extractor(): void
    {
        $this->mock(CvPdfExtractor::class, function ($mock) {
            $mock->shouldReceive('extract')->once()->andReturn(['text' => 'PHP HTML CSS', 'pages' => 1, 'extractor' => 'pymupdf']);
        });
        $this->actingAs(User::factory()->create())->post('/checker/upload', ['file' => UploadedFile::fake()->create('resume.pdf', 4, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('extractor', 'pymupdf')->assertJsonPath('text', 'PHP HTML CSS');
    }

    public function test_unchanged_cv_never_claims_a_score_improvement(): void
    {
        $text = "Alex Morgan\nSkills\nHTML";
        $this->actingAs(User::factory()->create())->post('/checker/edit', [
            'resume_text' => $text, 'original_resume_text' => $text,
            'job_description' => 'HTML CSS', 'generated' => '1', 'score' => 100,
        ])->assertRedirect(route('builder.start'));
        $comparison = session('cv_builder.checker_result');
        $this->assertSame($comparison['before'], $comparison['after']);
        $this->assertSame([], $comparison['added_keywords']);
        $this->get('/get-started')->assertOk()->assertSee('Wording Match has not increased.')
            ->assertSee('Compare original and tailored text')->assertSee('Missing requirements');
    }
}
