<?php

namespace Tests\Feature;

use App\Models\PhaseProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A pasted Learner-mode plan: the page warns when it was cut off and ships the support-level picker. (The app no longer writes the plan itself — it is pasted in.) */
class PhaseLearnerModeTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const LEARNER_PLAN = "# Implementation Plan: Test Brief\n\n**Learner mode: ON**\n\n## Milestone Map\n"
        . "- Milestone 1: Setup — support: FULL\n- Milestone 2: Parser — support: GUIDED\n\n"
        . "## Milestone 1: Setup\nstep one\n\n## GLOSSARY\n- `venv` — private Python\n\nEND OF DOCUMENT";

    protected function setUp(): void
    {
        parent::setUp();

        PhaseProgress::create([
            'phase_number' => 1,
            'status' => 'pending_project',
            'mega_project_md' => '# Mega Portfolio Project: Test Brief',
            'implementation_plan_md' => '# Implementation Plan: Test Brief',
        ]);
    }

    public function test_cut_off_learner_document_shows_a_warning(): void
    {
        PhaseProgress::first()->update(['implementation_plan_md' => "**Learner mode: ON**\n## Milestone 1: Setup\nWe open the fi"]);

        $this->get('/phases/1')->assertSee('the model was cut off');
    }

    public function test_phase_page_ships_the_support_level_picker(): void
    {
        PhaseProgress::first()->update(['implementation_plan_md' => self::LEARNER_PLAN]);

        $this->get('/phases/1')->assertOk()
            ->assertSee("['spec', 'SPEC ONLY']", false)
            ->assertSee('Recommended support level:', false);
    }
}
