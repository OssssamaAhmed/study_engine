<?php

namespace Tests\Feature;

use App\Models\PhaseProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * User requirement: the portfolio is ONE growing project. The research prompt for a phase carries the earlier
 * phases' projects and tells the researcher to extend the newest one, never to jump to an unrelated idea.
 */
class PhaseResearchPromptTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const BRIEF = "# Mega Portfolio Project: Secure AI Log Sentinel (SALSA)\n\n**Target Role:** AI Security Engineer\n\n"
        . "## 1. Executive Summary & Real-World AI Security Problem\nSALSA_SUMMARY parses AI interaction logs and flags threats.\n\n"
        . "## 2. Concepts Integrated\nNOT_THE_SUMMARY\n";

    private function prompt(int $phase): string
    {
        return $this->getJson("/phases/{$phase}/research-prompt")->assertOk()->json('prompt');
    }

    public function test_the_prompt_is_built_without_calling_a_model(): void
    {
        Http::fake();

        $prompt = $this->prompt(2);

        Http::assertNothingSent();
        $this->assertStringContainsString('Phase 2 of', $prompt);
        $this->assertStringContainsString('Prior phases completed (full skill stack)', $prompt);
    }

    public function test_without_an_earlier_project_there_is_no_continuity_rule(): void
    {
        $prompt = $this->prompt(2);

        $this->assertStringNotContainsString('MY PROJECT SO FAR', $prompt);
        $this->assertStringNotContainsString('Project Continuity Rule', $prompt);
    }

    public function test_the_next_phase_extends_the_previous_phases_project(): void
    {
        PhaseProgress::create([
            'phase_number' => 1,
            'status' => PhaseProgress::MOVED_ON,
            'mega_project_md' => self::BRIEF,
            'project_score' => 69,
            'project_attempts' => [[
                'n' => 1, 'at' => '2026-12-01 10:00:00', 'score' => 69, 'passed' => false, 'kind' => 'audit', 'failed_rows' => 0, 'feedback_md' => 'x',
                'defects' => "## 9. Defects and missing requirements\n1. **FIXED** — ALREADY_FIXED_ITEM\n2. **STILL OPEN** — OPEN_ITEM at parser.py:12\n3. **OUT OF SCOPE** — SCOPE_ITEM\n",
            ]],
        ]);

        $prompt = $this->prompt(2);

        $this->assertStringContainsString('## MY PROJECT SO FAR', $prompt);
        $this->assertStringContainsString('The project to extend now is **Secure AI Log Sentinel (SALSA)** (Phase 1)', $prompt);
        $this->assertStringContainsString('SALSA_SUMMARY', $prompt);                      // what the project is
        $this->assertStringNotContainsString('NOT_THE_SUMMARY', $prompt);                 // only its summary, not the whole brief
        $this->assertStringContainsString('last graded 69/100 (moved on', $prompt);
        $this->assertStringContainsString('OPEN_ITEM', $prompt);                          // open problems carried forward
        $this->assertStringNotContainsString('ALREADY_FIXED_ITEM', $prompt);
        $this->assertStringNotContainsString('SCOPE_ITEM', $prompt);
        $this->assertStringContainsString('Project Continuity Rule', $prompt);
        $this->assertStringContainsString('How Phase 2 Grows Secure AI Log Sentinel (SALSA)', $prompt);
        $this->assertStringContainsString('Do not recommend a project unrelated to Secure AI Log Sentinel (SALSA)', $prompt);
    }

    public function test_the_newest_earlier_project_is_the_one_to_extend(): void
    {
        PhaseProgress::create(['phase_number' => 1, 'status' => PhaseProgress::COMPLETED, 'mega_project_md' => self::BRIEF]);
        PhaseProgress::create(['phase_number' => 2, 'status' => 'pending_project', 'mega_project_md' => "# Mega Portfolio Project: SALSA v2\n\n## 1. Summary\nV2_SUMMARY\n"]);

        $prompt = $this->prompt(3);

        $this->assertStringContainsString('The project to extend now is **SALSA v2** (Phase 2)', $prompt);
        $this->assertStringContainsString('SALSA_SUMMARY', $prompt);   // the whole line of projects, oldest first
        $this->assertLessThan(strpos($prompt, 'V2_SUMMARY'), strpos($prompt, 'SALSA_SUMMARY'));
        $this->assertStringContainsString('completed and passed', $prompt);
    }

    public function test_a_later_phases_project_never_leaks_into_an_earlier_phases_prompt(): void
    {
        PhaseProgress::create(['phase_number' => 2, 'status' => 'pending_project', 'mega_project_md' => "# Mega Portfolio Project: LATER_PROJECT\n"]);

        $this->assertStringNotContainsString('LATER_PROJECT', $this->prompt(2));
    }
}
