<?php

namespace App\Http\Controllers;

use App\Models\PhaseProgress;
use App\Services\AuditReportRejected;
use App\Services\DocumentExportService;
use App\Services\PhaseService;
use App\Services\RoadmapService;
use App\Support\StudyMode;
use Illuminate\Http\Request;

class PhaseController extends Controller
{
    /** phase-progress column + filename label for each exportable document (attempt-N plans live in fix_plans). */
    protected const EXPORTABLE_DOCUMENTS = [
        'brief' => ['column' => 'mega_project_md', 'label' => 'Brief'],
        'plan' => ['column' => 'implementation_plan_md', 'label' => 'Implementation-Plan'],
    ];

    protected const EXPORT_FORMATS = ['txt', 'md', 'doc', 'docx'];

    public function __construct(
        protected PhaseService $phaseService,
        protected RoadmapService $roadmap,
        protected DocumentExportService $exporter
    ) {}

    public function index()
    {
        $phases = $this->roadmap->phases();
        $phaseData = [];

        foreach ($phases as $p) {
            $num = $p['phase_number'];
            $check = $this->phaseService->checkPhaseCompletable($num);
            $phaseData[] = [
                'phase' => $p,
                'check' => $check,
            ];
        }

        return view('phases.index', [
            'phases' => $phaseData,
            'currentPhaseNumber' => $this->roadmap->currentPhaseTopic()?->phase_number,
        ]);
    }

    public function show(int $phase)
    {
        $phaseInfo = $this->roadmap->getPhase($phase);
        if (! $phaseInfo) {
            abort(404, "Phase {$phase} not found.");
        }

        $check = $this->phaseService->checkPhaseCompletable($phase);
        $progress = $check['progress'];

        return view('phases.show', [
            'phaseNumber' => $phase,
            'phaseInfo' => $phaseInfo,
            'check' => $check,
            'progress' => $progress,
            'attempts' => $this->phaseService->attemptHistory($progress),
            'fixPlans' => $this->phaseService->fixPlans($progress),
            'nextPhase' => $this->roadmap->getPhase($phase + 1),
        ]);
    }

    public function generateProject(int $phase)
    {
        $this->phaseService->generateMegaProject($phase);

        return redirect("/phases/{$phase}")->with('status', StudyMode::label()." Mega Portfolio Project brief generated for Phase {$phase}!");
    }

    /** Stage 1: Return the Claude Pro research prompt as JSON for the copy modal. */
    public function researchPrompt(int $phase): \Illuminate\Http\JsonResponse
    {
        try {
            $prompt = $this->phaseService->generateResearchPrompt($phase);
            return response()->json(['prompt' => $prompt]);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    /** Store a user-pasted project brief (written externally with Claude Pro). */
    public function storeBrief(Request $request, int $phase)
    {
        $request->validate([
            'brief_md' => ['required', 'string', 'min:50'],
        ], [
            'brief_md.required' => 'Please paste your project brief.',
            'brief_md.min'      => 'Brief seems too short — paste the full text from Claude.',
        ]);

        $progress = \App\Models\PhaseProgress::firstOrCreate(['phase_number' => $phase]);
        $progress->update([
            'mega_project_md'      => $request->input('brief_md'),
            'implementation_plan_md' => null, // reset plan when brief changes
            'status'               => in_array($progress->status, [\App\Models\PhaseProgress::COMPLETED, \App\Models\PhaseProgress::MOVED_ON], true)
                                        ? $progress->status : 'pending_project',
        ]);

        return redirect("/phases/{$phase}")->with('status', "Project brief saved for Phase {$phase}!");
    }

    /** Store a user-pasted implementation plan (written externally with Claude Pro). */
    public function storePlan(Request $request, int $phase)
    {
        $request->validate([
            'plan_md' => ['required', 'string', 'min:50'],
        ], [
            'plan_md.required' => 'Please paste your implementation plan.',
            'plan_md.min'      => 'Plan seems too short — paste the full text from Claude.',
        ]);

        $progress = \App\Models\PhaseProgress::firstOrCreate(['phase_number' => $phase]);
        $progress->update(['implementation_plan_md' => $request->input('plan_md')]);

        return redirect("/phases/{$phase}#plan")->with('status', "Implementation plan saved for Phase {$phase}!");
    }

    /** Store a user-pasted passing criteria (written externally with Claude Pro). */
    public function storeCriteria(Request $request, int $phase)
    {
        $request->validate([
            'criteria_md' => ['required', 'string', 'min:20'],
        ], [
            'criteria_md.required' => 'Please paste your passing criteria.',
            'criteria_md.min'      => 'Criteria seems too short.',
        ]);

        $progress = \App\Models\PhaseProgress::firstOrCreate(['phase_number' => $phase]);
        $progress->update(['passing_criteria_md' => $request->input('criteria_md')]);

        return redirect("/phases/{$phase}")->with('status', "Passing criteria saved for Phase {$phase}!");
    }

    public function generateImplementationPlan(Request $request, int $phase)
    {
        session(['learner_mode' => $request->boolean('learner_mode')]);

        try {
            $this->phaseService->generateImplementationPlan($phase, $request->boolean('learner_mode'));
        } catch (\Throwable $e) {
            return redirect("/phases/{$phase}#plan")->with('error', $e->getMessage());
        }

        return redirect("/phases/{$phase}#plan")->with('status', "Implementation plan generated for Phase {$phase}!");
    }

    /** The prompt the learner gives to Claude Code so it audits the whole project and prints a report. */
    public function auditPrompt(int $phase): \Illuminate\Http\JsonResponse
    {
        try {
            return response()->json($this->phaseService->generateAuditPrompt($phase));
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    /** The app writes the implementation plan for the next attempt from what the last evaluation found weak. */
    public function generateFixPlan(int $phase)
    {
        try {
            $forAttempt = $this->phaseService->generateFixPlan($phase);
        } catch (\Throwable $e) {
            return redirect("/phases/{$phase}")->with('error', $e->getMessage());
        }

        $from = $forAttempt - 1;

        return redirect("/phases/{$phase}#attempt-{$forAttempt}")->with('status', "Implementation plan for attempt {$forAttempt} created from your attempt {$from} evaluation!");
    }

    public function submitProject(Request $request, int $phase)
    {
        $request->validate([
            'submission' => ['required', 'string', 'min:20'],
        ]);

        try {
            $res = $this->phaseService->evaluateMegaProject($phase, $request->input('submission'));
        } catch (AuditReportRejected $e) {
            return redirect("/phases/{$phase}")->withInput()->with('error', $e->getMessage());
        } catch (\RuntimeException $e) {
            // No model grades the project any more: the score is read from the pasted report, so the reason
            // (no brief yet, no "Score: N/100" line) is the learner's to fix. Show it and keep their text.
            return redirect("/phases/{$phase}")->withInput()->with('error', $e->getMessage());
        }

        $attempt = $res['attempt'] > 1 ? "Attempt {$res['attempt']} evaluated" : 'Project evaluated';
        $statusMsg = $res['passed']
            ? "{$attempt}! Score: {$res['score']}/100. Project PASSED!"
            : "{$attempt}! Score: {$res['score']}/100. Review feedback to reach 70+ for pass.";

        return redirect("/phases/{$phase}")->with('status', $statusMsg);
    }

    /** Download the brief, the implementation plan or an attempt's plan ("attempt-2") as a .txt/.md/.doc/.docx file. */
    public function export(int $phase, string $document, string $format)
    {
        $isAttemptPlan = (bool) preg_match('/^attempt-(\d+)$/', $document, $attempt);

        if ((! $isAttemptPlan && ! isset(self::EXPORTABLE_DOCUMENTS[$document])) || ! in_array($format, self::EXPORT_FORMATS, true)) {
            abort(404);
        }

        $progress = PhaseProgress::where('phase_number', $phase)->first();
        if ($isAttemptPlan) {
            $content = $this->phaseService->fixPlans($progress)[(int) $attempt[1]]['md'] ?? null;
            $label = "Attempt-{$attempt[1]}-Plan";
        } else {
            ['column' => $column, 'label' => $label] = self::EXPORTABLE_DOCUMENTS[$document];
            $content = $progress?->{$column} ? \App\Support\PastedText::toMarkdown($progress->{$column}) : null;   // pasted plain text keeps its lines
        }
        if (! $content) {
            abort(404, 'This document has not been generated yet.');
        }

        [$body, $mime] = $this->exporter->export($content, "Phase {$phase} — {$label}", $format);

        return response($body, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => "attachment; filename=\"Phase-{$phase}-{$label}.{$format}\"",
        ]);
    }

    public function attemptComplete(int $phase)
    {
        $res = $this->phaseService->markPhaseCompleted($phase);

        if (! $res['success']) {
            return redirect("/phases/{$phase}")->with('error', $res['message']);
        }

        return redirect("/phases/{$phase}")->with('status', $res['message']);
    }
}
