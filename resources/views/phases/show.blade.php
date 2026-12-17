@extends('layouts.app', ['title' => "Phase {$phaseNumber} — Study Engine"])

@section('content')
    @php($latestAttempt = $attempts ? end($attempts) : null)
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <a href="/phases" class="font-mono text-xs text-muted hover:underline">← Back to All Phases</a>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight">Phase {{ $phaseNumber }}: {{ $phaseInfo['title'] }}</h1>
            <p class="font-mono text-xs text-muted">Weeks {{ $phaseInfo['weeks'] }}</p>
        </div>
        <div class="max-w-sm text-right">
            @if ($progress?->status === 'completed')
                <span class="badge bg-emerald-600 text-white">✓ Phase completed</span>
            @elseif ($progress?->status === 'moved_on')
                <span class="badge bg-amber-600 text-white">Moved on · project still open</span>
                <p class="mt-2 text-xs text-muted">
                    @if ($nextPhase) <a href="/" class="underline">Phase {{ $phaseNumber + 1 }}</a> is your active phase. @endif
                    Keep fixing this project and resubmitting below — at 70+ this phase turns Completed.
                </p>
            @elseif ($check['is_completable'])
                <form method="POST" action="/phases/{{ $phaseNumber }}/complete">
                    @csrf
                    <button type="submit" class="btn btn-accent">
                        {{ $check['project_passed'] ? 'Mark Phase Completed' : 'Move on'.($nextPhase ? ' to Phase '.($phaseNumber + 1) : '').' →' }}
                    </button>
                </form>
                @unless ($check['project_passed'])
                    <p class="mt-2 text-xs text-muted">
                        One graded attempt is enough. The next phase becomes your active phase, and this project stays open — you can keep resubmitting it (attempt 2, 3, …) without stopping your studies.
                    </p>
                @endunless
            @else
                <button type="button" class="btn btn-outline" disabled title="{{ $check['reason'] }}">Next phase locked</button>
                <p class="mt-2 text-xs text-muted">Submit this project once (any score) at the bottom of the page and the next phase unlocks.</p>
            @endif
        </div>
    </div>

    @if ($phaseInfo['notes'] ?? false)
        <div class="card mb-6 p-5 text-sm text-muted">
            <p class="eyebrow mb-1">Phase Notes &amp; Strategy</p>
            <p>{{ $phaseInfo['notes'] }}</p>
        </div>
    @endif

    {{-- Project Evaluation Summary — right under the phase notes, so a graded project shows its result without scrolling --}}
    @if ($progress?->project_eval_md && $latestAttempt)
        @php($nextAttempt = $latestAttempt['n'] + 1)
        <div class="mb-8 rounded-lg border p-5 text-sm {{ $progress->project_score >= 70 ? 'border-emerald-500/30 bg-emerald-50/30' : 'border-amber-500/30 bg-amber-50/30' }}">
            <div class="flex flex-wrap items-center justify-between gap-2 font-mono text-xs">
                <span class="font-semibold">Evaluation Score: {{ $progress->project_score }}/100</span>
                <span class="badge {{ $progress->project_score >= 70 ? 'bg-emerald-600 text-white' : 'bg-amber-600 text-white' }}">
                    {{ $progress->project_score >= 70 ? 'PASSED' : 'NEEDS REVISION (Requires 70+)' }}
                </span>
            </div>
            <div class="mission mt-4 text-xs">
                {!! Illuminate\Support\Str::markdown($progress->project_eval_md, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}
            </div>
            <p class="mt-4 flex flex-wrap items-center gap-2 border-t border-line pt-3 font-mono text-xs text-muted">
                <span class="font-semibold">Attempts:</span>
                @foreach ($attempts as $attempt)
                    <span class="badge {{ $attempt['passed'] ? 'bg-emerald-600 text-white' : 'bg-amber-600 text-white' }}" title="{{ $attempt['at'] }}">#{{ $attempt['n'] }} · {{ $attempt['score'] }}/100</span>
                @endforeach
            </p>

            {{-- Next step: the app writes the implementation plan for the next attempt --}}
            <div class="mt-4 rounded-md border border-accent/20 bg-accent-wash p-4">
                <p class="eyebrow">Next step // fix what was found weak</p>
                <p class="mt-1 text-xs text-accent-deep">
                    The app writes an implementation plan for <strong>attempt {{ $nextAttempt }}</strong> — in the same step-by-step format as your other plans — covering exactly what this evaluation found weak. Build it, run the audit again and submit in the box at the bottom. Repeat for every attempt.
                </p>
                <form method="POST" action="/phases/{{ $phaseNumber }}/fix-plan" data-llm class="mt-3 flex flex-wrap items-center gap-3">
                    @csrf
                    <button id="fix-btn" type="submit" class="btn btn-sm btn-accent">
                        {{ isset($fixPlans[$nextAttempt]) ? '↺ Recreate' : '✦ Create' }} implementation plan for attempt {{ $nextAttempt }}
                    </button>
                    @if (isset($fixPlans[$nextAttempt]))
                        <a href="#attempt-{{ $nextAttempt }}" class="text-xs text-accent-deep underline" onclick="openDoc('attempt-{{ $nextAttempt }}'); return false;">Already created — open it (Attempt {{ $nextAttempt }})</a>
                    @endif
                </form>
            </div>
        </div>
    @endif

    {{-- Concept Coverage Validation --}}
    <div class="card mb-8 p-6">
        <h2 class="text-lg font-semibold tracking-tight">1. Concept Mastery Check</h2>
        <p class="mt-1 text-sm text-muted">
            The Study Engine checks your concepts database to ensure you have learned and practiced the essential topics required for this phase.
        </p>

        <div class="mt-4">
            @if (empty($check['missing_topics']))
                <div class="rounded-md border border-emerald-500/30 bg-emerald-50/50 p-4 text-sm text-emerald-800">
                    <span class="font-semibold">✓ Concept Coverage Approved!</span> You have learned all required core concepts for this phase.
                </div>
            @else
                <div class="rounded-md border border-amber-500/30 bg-amber-50/50 p-4 text-sm text-amber-900">
                    <p class="font-semibold text-amber-800">⚠️ Phase Completion Declined — Missing Topics:</p>
                    <p class="mt-1 font-mono text-xs">First learn and practice these topics:</p>
                    <ul class="mt-2 list-disc pl-5 space-y-1 font-mono text-xs text-amber-950">
                        @foreach ($check['missing_topics'] as $topic)
                            <li>{{ $topic }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    </div>

    {{-- Mega Portfolio Project --}}
    <div class="card mb-8 overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line bg-paper/60 px-6 py-4">
            <div>
                <p class="eyebrow">Portfolio Milestone // {{ \App\Support\StudyMode::label() }}</p>
                <h2 class="text-lg font-semibold tracking-tight">2. Mega Portfolio Project</h2>
            </div>
            {{-- Research prompt copy button always visible --}}
            <button id="btn-research-prompt" type="button" class="btn btn-outline btn-sm" onclick="openResearchFlow()">
                🔬 {{ $progress?->mega_project_md ? 'New Research Prompt' : 'Get Research Prompt' }}
            </button>
        </div>

        {{-- Research Prompt Panel (Stage 1 only — copy prompt, do research externally) --}}
        <div id="research-flow" class="hidden border-b border-line bg-paper/40">
            <div id="stage-1" class="px-6 py-6">
                <div class="mb-4 flex items-start gap-3">
                    <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-accent/10 text-sm font-bold text-accent">1</div>
                    <div>
                        <h3 class="font-semibold text-ink">Copy this prompt into Claude Pro</h3>
                        <p class="mt-0.5 text-xs text-muted">Claude Pro will research Reddit, GitHub, HN, job boards, CVE feeds, and DEF CON talks to find what 2026 employers actually need. Copy the prompt, run it, then come back and paste your brief below.</p>
                    </div>
                </div>

                <div class="relative">
                    <div id="prompt-loading" class="flex items-center gap-2 py-8 text-center text-sm text-muted">
                        <span class="inline-block h-4 w-4 animate-spin rounded-full border-2 border-accent border-t-transparent"></span>
                        <span>Building your research prompt…</span>
                    </div>
                    <textarea id="research-prompt-box"
                        class="input hidden font-mono text-xs leading-relaxed"
                        rows="20"
                        readonly
                        placeholder="Loading prompt…"></textarea>
                </div>

                <div class="mt-3 flex items-center justify-between">
                    <button id="copy-btn" type="button"
                        class="btn btn-accent btn-sm hidden"
                        onclick="copyPrompt()">
                        📋 Copy Prompt to Clipboard
                    </button>
                    <button type="button" class="ml-auto text-xs text-muted hover:text-ink hover:underline hidden" id="close-research" onclick="document.getElementById('research-flow').classList.add('hidden')">Close ✕</button>
                </div>
            </div>
        </div>

        <div class="px-6 py-6 space-y-6">

            {{-- Step 2: Paste Brief --}}
            <div class="rounded-lg border border-line p-5">
                <div class="mb-3 flex items-center gap-2">
                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-accent text-xs font-bold text-white">2</span>
                    <h3 class="font-semibold text-ink">Project Brief</h3>
                    @if ($progress?->mega_project_md)
                        <span class="badge bg-emerald-600 text-white ml-auto">✓ Saved</span>
                    @endif
                </div>
                <p class="mb-3 text-xs text-muted">Use Claude Pro's research output to choose a project topic and write a brief. Paste it here.</p>
                <form method="POST" action="/phases/{{ $phaseNumber }}/brief" class="space-y-3">
                    @csrf
                    @error('brief_md') <div class="rounded border border-red-300 bg-red-50 px-3 py-2 text-xs text-red-800">{{ $message }}</div> @enderror
                    <textarea name="brief_md" data-paste-markdown rows="8"
                        class="input font-mono text-xs leading-relaxed"
                        placeholder="Paste your project brief here (written with Claude Pro)…">{{ old('brief_md', $progress?->mega_project_md) }}</textarea>
                    <div class="flex justify-end">
                        <button type="submit" class="btn btn-sm btn-accent">
                            {{ $progress?->mega_project_md ? '↺ Update Brief' : '✦ Save Brief' }}
                        </button>
                    </div>
                </form>
            </div>

            @if ($progress?->mega_project_md)
                {{-- Step 3: Paste Implementation Plan --}}
                <div class="rounded-lg border border-line p-5">
                    <div class="mb-3 flex items-center gap-2">
                        <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-accent text-xs font-bold text-white">3</span>
                        <h3 class="font-semibold text-ink">Implementation Plan</h3>
                        @if ($progress?->implementation_plan_md)
                            <span class="badge bg-emerald-600 text-white ml-auto">✓ Saved</span>
                        @endif
                    </div>
                    <p class="mb-3 text-xs text-muted">Ask Claude Pro to write a milestone-based implementation plan for your brief. Paste it here.</p>
                    <form method="POST" action="/phases/{{ $phaseNumber }}/plan" class="space-y-3">
                        @csrf
                        @error('plan_md') <div class="rounded border border-red-300 bg-red-50 px-3 py-2 text-xs text-red-800">{{ $message }}</div> @enderror
                        <textarea name="plan_md" data-paste-markdown rows="8"
                            class="input font-mono text-xs leading-relaxed"
                            placeholder="Paste your implementation plan here…">{{ old('plan_md', $progress?->implementation_plan_md) }}</textarea>
                        <div class="flex justify-end">
                            <button type="submit" class="btn btn-sm btn-accent">
                                {{ $progress?->implementation_plan_md ? '↺ Update Plan' : '✦ Save Plan' }}
                            </button>
                        </div>
                    </form>
                </div>

                {{-- Step 4: Paste Passing Criteria --}}
                <div class="rounded-lg border border-line p-5">
                    <div class="mb-3 flex items-center gap-2">
                        <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-accent text-xs font-bold text-white">4</span>
                        <h3 class="font-semibold text-ink">Passing Criteria</h3>
                        @if ($progress?->passing_criteria_md)
                            <span class="badge bg-emerald-600 text-white ml-auto">✓ Saved</span>
                        @endif
                    </div>
                    <p class="mb-3 text-xs text-muted">Ask Claude Pro to define the passing criteria for this project (what DONE looks like). This is injected into the audit prompt so Claude Code knows exactly what to check.</p>
                    <form method="POST" action="/phases/{{ $phaseNumber }}/criteria" class="space-y-3">
                        @csrf
                        @error('criteria_md') <div class="rounded border border-red-300 bg-red-50 px-3 py-2 text-xs text-red-800">{{ $message }}</div> @enderror
                        <textarea name="criteria_md" data-paste-markdown rows="6"
                            class="input font-mono text-xs leading-relaxed"
                            placeholder="Paste your passing criteria here…">{{ old('criteria_md', $progress?->passing_criteria_md) }}</textarea>
                        <div class="flex justify-end">
                            <button type="submit" class="btn btn-sm btn-accent">
                                {{ $progress?->passing_criteria_md ? '↺ Update Criteria' : '✦ Save Criteria' }}
                            </button>
                        </div>
                    </form>
                </div>

                {{-- Document viewer: Brief, Plan, Criteria, Attempt plans --}}
                @if ($progress->implementation_plan_md || count($fixPlans) > 0)
                    <div>
                        <div class="mb-4 flex flex-wrap items-center gap-3 border-b border-line pb-4">
                            <label for="doc-select" class="text-xs font-semibold text-ink-soft">View saved document</label>
                            <select id="doc-select" class="input w-auto min-w-[16rem] py-1.5 text-sm">
                                <option value="brief">📄 Brief</option>
                                @if ($progress->implementation_plan_md)
                                    <option value="plan">🗺 Implementation Plan</option>
                                @endif
                                @if ($progress->passing_criteria_md)
                                    <option value="criteria">✅ Passing Criteria</option>
                                @endif
                                @foreach ($fixPlans as $forAttempt => $fixPlan)
                                    <option value="attempt-{{ $forAttempt }}">🛠 Attempt {{ $forAttempt }} Plan</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="doc-panel" data-panel="brief">
                            <article class="mission text-sm">
                                {!! Illuminate\Support\Str::markdown(\App\Support\PastedText::toMarkdown($progress->mega_project_md), ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}
                            </article>
                            @include('phases.partials.export-buttons', ['phase' => $phaseNumber, 'document' => 'brief'])
                        </div>

                        @if ($progress->implementation_plan_md)
                            <div class="doc-panel hidden" data-panel="plan">
                                <article class="mission text-sm">
                                    {!! Illuminate\Support\Str::markdown(\App\Support\PastedText::toMarkdown($progress->implementation_plan_md), ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}
                                </article>
                                @include('phases.partials.cut-off-warning', ['md' => $progress->implementation_plan_md])
                                @include('phases.partials.export-buttons', ['phase' => $phaseNumber, 'document' => 'plan'])
                            </div>
                        @endif

                        @if ($progress->passing_criteria_md)
                            <div class="doc-panel hidden" data-panel="criteria">
                                <article class="mission text-sm">
                                    {!! Illuminate\Support\Str::markdown(\App\Support\PastedText::toMarkdown($progress->passing_criteria_md), ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}
                                </article>
                            </div>
                        @endif

                        {{-- Attempt plans --}}
                        @foreach ($fixPlans as $forAttempt => $fixPlan)
                            <div class="doc-panel hidden" data-panel="attempt-{{ $forAttempt }}">
                                <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <h3 class="font-semibold text-ink">Attempt {{ $forAttempt }} — implementation plan</h3>
                                        <p class="mt-0.5 text-xs text-muted">Written by the app from what attempt {{ $fixPlan['from'] }} found weak.</p>
                                    </div>
                                    @if ($latestAttempt && $forAttempt === $latestAttempt['n'] + 1)
                                        <form method="POST" action="/phases/{{ $phaseNumber }}/fix-plan" data-llm>
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline">↺ Recreate this plan</button>
                                        </form>
                                    @endif
                                </div>
                                <article class="mission text-sm">
                                    {!! Illuminate\Support\Str::markdown($fixPlan['md'], ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}
                                </article>
                                @include('phases.partials.cut-off-warning', ['md' => $fixPlan['md']])
                                @include('phases.partials.export-buttons', ['phase' => $phaseNumber, 'document' => 'attempt-'.$forAttempt])
                            </div>
                        @endforeach
                    </div>
                @endif

                {{-- Submit Project Form --}}
                <div class="mt-8 border-t border-line pt-6">
                    <h3 class="text-base font-semibold">Submit Your Implementation</h3>
                    <p class="mt-1 text-xs text-muted">
                        Audit your project with Claude Code, then paste the full report here. The app reads the score from the report automatically.
                    </p>
                    @if (count($attempts) > 0)
                        <p class="mt-3 rounded-md border border-amber-500/30 bg-amber-50/50 px-4 py-2.5 text-xs text-amber-900">
                            <strong>Resubmission:</strong> this will be attempt {{ end($attempts)['n'] + 1 }}. The audit prompt below already lists the problems Claude Code must re-check.
                        </p>
                    @endif

                    {{-- Audit with Claude Code --}}
                    <div class="mt-4 rounded-lg border border-accent/20 bg-accent-wash p-5">
                        <p class="eyebrow">Recommended // audit with Claude Code</p>
                        <ol class="mt-2 list-decimal space-y-1 pl-5 text-xs text-accent-deep">
                            <li>Finish the project and commit it.</li>
                            <li>Click <strong>Generate Audit Prompt</strong> and copy the prompt.</li>
                            <li>Open your project folder in Claude Code and paste the prompt. It reads the code, runs the tests and prints a report — it changes nothing.</li>
                            <li>Paste the <strong>whole</strong> report in the box below and submit. The app grades the report.</li>
                        </ol>
                        <button id="audit-btn" type="button" class="btn btn-sm btn-accent mt-3" onclick="openAuditPrompt()">
                            🧪 Generate Audit Prompt
                        </button>

                        <div id="audit-flow" class="mt-4 hidden">
                            <div id="audit-loading" class="flex items-center gap-2 text-xs text-muted">
                                <span class="inline-block h-4 w-4 animate-spin rounded-full border-2 border-accent border-t-transparent"></span>
                                <span>Building your audit prompt…</span>
                            </div>
                            <div id="audit-ready" class="hidden">
                                <textarea id="audit-prompt-box" class="input font-mono text-xs leading-relaxed" rows="14" readonly></textarea>
                                <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
                                    <button id="audit-copy-btn" type="button" class="btn btn-sm btn-accent" onclick="copyAuditPrompt()">📋 Copy Prompt to Clipboard</button>
                                    <p class="text-xs text-muted">Audit ID: <code id="audit-id"></code> — if you change the brief or the plan, generate a new prompt.</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <form method="POST" action="/phases/{{ $phaseNumber }}/submit" data-llm class="mt-4 space-y-4">
                        @csrf
                        <div>
                            <label for="submission" class="label">Claude Code's audit report <span class="font-normal text-muted">(or, instead, your code, test results and README text)</span></label>
                            <textarea id="submission" name="submission" rows="12" class="input font-mono text-xs"
                                placeholder="Paste the whole report here — it starts with “# PROJECT AUDIT REPORT” and ends with “END OF REPORT”." required>{{ old('submission', $progress->project_submission) }}</textarea>
                        </div>
                        <button type="submit" class="btn btn-accent">Submit Mega Project for AI Evaluation</button>
                    </form>
                </div>
            @else
                <div class="py-8 text-center text-muted">
                    <p class="text-2xl mb-3">🔬</p>
                    <p class="text-sm font-medium">No Mega Project brief yet for Phase {{ $phaseNumber }}.</p>
                    <p class="mt-1 text-xs">Click <strong>Generate Mega Project Brief</strong> above to start the research-grounded workflow.</p>
                </div>
            @endif
        </div>
    </div>

    <script>
    (function () {
        const phaseNumber = {{ $phaseNumber }};
        let promptText = '';

        function openResearchFlow() {
            const flow = document.getElementById('research-flow');
            flow.classList.remove('hidden');
            flow.scrollIntoView({ behavior: 'smooth', block: 'start' });
            // Auto-load the prompt
            loadResearchPrompt();
        }

        function loadResearchPrompt() {
            const box = document.getElementById('research-prompt-box');
            const loading = document.getElementById('prompt-loading');
            const copyBtn = document.getElementById('copy-btn');
            // The old "Next" button (#stage1-next) was removed in the phase revamp; looking it up
            // returned null and crashed here before the fetch ran, so the spinner never stopped.
            const nextBtn = document.getElementById('close-research');

            if (promptText) {
                // Already loaded
                showPromptBox(box, loading, copyBtn, nextBtn);
                return;
            }

            loading.classList.remove('hidden');
            box.classList.add('hidden');
            copyBtn.classList.add('hidden');
            nextBtn.classList.add('hidden');

            fetch(`/phases/${phaseNumber}/research-prompt`, {
                headers: { 'Accept': 'application/json' }
            })
            .then(r => r.json())
            .then(data => {
                if (data.error) throw new Error(data.error);
                promptText = data.prompt;
                box.value = promptText;
                showPromptBox(box, loading, copyBtn, nextBtn);
            })
            .catch(err => {
                loading.innerHTML = `<span class="text-red-600">Failed to load prompt: ${err.message}</span>`;
            });
        }

        function showPromptBox(box, loading, copyBtn, nextBtn) {
            loading.classList.add('hidden');
            box.classList.remove('hidden');
            copyBtn.classList.remove('hidden');
            nextBtn.classList.remove('hidden');
        }

        function copyPrompt() {
            const btn = document.getElementById('copy-btn');
            navigator.clipboard.writeText(promptText).then(() => {
                btn.textContent = '✓ Copied!';
                btn.classList.remove('btn-accent');
                btn.classList.add('btn-outline');
                setTimeout(() => {
                    btn.textContent = '📋 Copy Prompt to Clipboard';
                    btn.classList.add('btn-accent');
                    btn.classList.remove('btn-outline');
                }, 2500);
            }).catch(() => {
                // Fallback: select the textarea
                document.getElementById('research-prompt-box').select();
                btn.textContent = '👆 Selected — Ctrl+C to copy';
                setTimeout(() => { btn.textContent = '📋 Copy Prompt to Clipboard'; }, 3000);
            });
        }

        // #stage-2 no longer exists on the page; keep these helpers harmless if they are called.
        function goToStage2() {
            const stage2 = document.getElementById('stage-2');
            if (!stage2) return;
            stage2.classList.remove('hidden');
            stage2.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }

        function goToStage1() {
            document.getElementById('stage-2')?.classList.add('hidden');
            document.getElementById('stage-1')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }

        // Prompt boxes in the Submit section (audit prompt, fix plan prompt) work the same way.
        // ids: {prefix}-flow, {prefix}-loading, {prefix}-ready, {prefix}-prompt-box, {prefix}-copy-btn
        function promptBox(prefix, endpoint, what, onData) {
            let text = '';
            const el = suffix => document.getElementById(`${prefix}-${suffix}`);

            return {
                open() {
                    if (! el('flow')) return;
                    el('flow').classList.remove('hidden');
                    if (text) return;

                    fetch(`/phases/${phaseNumber}/${endpoint}`, { headers: { 'Accept': 'application/json' } })
                        .then(r => r.json())
                        .then(data => {
                            if (data.error) throw new Error(data.error);
                            text = data.prompt;
                            el('prompt-box').value = text;
                            onData(data);
                            el('loading').classList.add('hidden');
                            el('ready').classList.remove('hidden');
                        })
                        .catch(err => {
                            el('loading').innerHTML = `<span class="text-red-600">Failed to build the ${what}: ${err.message}</span>`;
                        });
                },
                copy() {
                    const btn = el('copy-btn');
                    const label = '📋 Copy Prompt to Clipboard';
                    navigator.clipboard.writeText(text).then(() => {
                        btn.textContent = '✓ Copied!';
                        setTimeout(() => { btn.textContent = label; }, 2500);
                    }).catch(() => {
                        el('prompt-box').select();
                        btn.textContent = '👆 Selected — Ctrl+C to copy';
                        setTimeout(() => { btn.textContent = label; }, 3000);
                    });
                },
            };
        }

        const auditBox = promptBox('audit', 'audit-prompt', 'audit prompt', data => {
            document.getElementById('audit-id').textContent = data.audit_id;
        });

        // Expose to onclick handlers
        window.openAuditPrompt = auditBox.open;
        window.copyAuditPrompt = auditBox.copy;
        window.openResearchFlow = openResearchFlow;
        window.copyPrompt = copyPrompt;
        window.goToStage2 = goToStage2;
        window.goToStage1 = goToStage1;

        // Learner-mode "*→ why*" notes show as a small teal line under their action
        document.querySelectorAll('.doc-panel article.mission em').forEach(em => {
            if (em.textContent.trim().startsWith('→')) em.classList.add('why');
        });

        // "Reference solution" headings fold into a closed <details> (open only after the checkpoint passes)
        document.querySelectorAll('.doc-panel article.mission').forEach(article => {
            article.querySelectorAll('h2, h3, h4, h5').forEach(h => {
                if (! /^reference solution/i.test(h.textContent.trim())) return;
                const level = Number(h.tagName[1]);
                const details = document.createElement('details');
                details.className = 'reference-solution';
                const summary = document.createElement('summary');
                summary.textContent = '🔒 ' + h.textContent.trim() + ' — open only after the checkpoint passes or 20 minutes stuck';
                details.appendChild(summary);
                let node = h.nextElementSibling;
                while (node && ! (/^H[1-6]$/.test(node.tagName) && Number(node.tagName[1]) <= level)) {
                    const following = node.nextElementSibling;
                    details.appendChild(node);
                    node = following;
                }
                h.replaceWith(details);
            });
        });

        // Support level per milestone (FULL / GUIDED / LIGHT / SPEC ONLY). The plan is written at FULL detail;
        // a lower level only hides parts. Each milestone keeps its own choice between visits.
        const LEVELS = [['full', 'FULL'], ['guided', 'GUIDED'], ['light', 'LIGHT'], ['spec', 'SPEC ONLY']];
        const LEVEL_HELP = {
            full: 'every line of code is a step, with its why underneath',
            guided: 'every line of code is a step — no whys',
            light: 'only step titles and where they go — you work out the lines',
            spec: 'only the spec and the checks — you design the steps yourself',
        };
        const strongText = node => node.tagName === 'P' && node.firstElementChild?.tagName === 'STRONG'
            ? node.firstElementChild.textContent.trim() : '';

        // wrap each "## Milestone N" / "## Fix Milestone N" section in <div class="ms">
        // (the prefix keeps every plan's milestones apart: 1 for the plan, A2F1 for Attempt 2's first fix milestone)
        function wrapMilestones(article, pattern, extraClass, prefix = '') {
            let current = null;
            [...article.children].forEach(node => {
                if (node.tagName === 'H2') {
                    current = null;
                    const m = node.textContent.match(pattern);
                    if (m) {
                        current = document.createElement('div');
                        current.className = 'ms ' + extraClass;
                        current.dataset.milestone = prefix + m[1];
                        node.before(current);
                    }
                }
                if (current) current.appendChild(node);
            });
            return [...article.querySelectorAll(':scope > .ms')];
        }

        // wrap a lead paragraph and the list right after it (Spec:, Try it:) in <div class="cls">
        function wrapLead(section, label, cls) {
            [...section.children].forEach(node => {
                if (! strongText(node).startsWith(label)) return;
                const box = document.createElement('div');
                box.className = cls;
                const list = node.nextElementSibling;
                node.before(box);
                box.appendChild(node);
                if (list && /^(UL|OL)$/.test(list.tagName)) box.appendChild(list);
            });
        }

        // plan: each "#### Step N" + its Goal / Where becomes <div class="step-block">
        function wrapSteps(section) {
            let block = null;
            let afterGoal = false;
            [...section.children].forEach(node => {
                if (node.tagName === 'H4' && node.textContent.trim().startsWith('Step ')) {
                    block = document.createElement('div');
                    block.className = 'step-block';
                    node.before(block);
                } else if (block && ! (/^(UL|OL)$/.test(node.tagName) || ['Goal:', 'Where:'].includes(strongText(node)))) {
                    block = null;
                }
                if (! block) return;
                const isList = /^(UL|OL)$/.test(node.tagName);
                if (strongText(node) === 'Goal:') node.classList.add('goal-label');
                if (isList && afterGoal) node.classList.add('goal-list');
                afterGoal = strongText(node) === 'Goal:';
                block.appendChild(node);
            });
        }

        const planArticle = document.querySelector('.doc-panel[data-panel="plan"] article.mission');
        const levelMilestones = {};

        // the plan and every attempt's plan share one layout: milestones with steps, specs and a recommended support level
        function preparePlan(article, pattern, prefix) {
            wrapMilestones(article, pattern, 'plan-ms', prefix).forEach(section => {
                wrapLead(section, 'Spec:', 'spec-block');
                wrapSteps(section);
                if (! section.querySelector('.step-block, .spec-block')) return;
                const rec = section.textContent.match(/Recommended support level:\s*(FULL|GUIDED|LIGHT|SPEC ONLY)/);
                levelMilestones[section.dataset.milestone] = rec ? rec[1] === 'SPEC ONLY' ? 'spec' : rec[1].toLowerCase() : 'full';
            });
        }
        if (planArticle) preparePlan(planArticle, /^Milestone (\d+)\b/, '');
        document.querySelectorAll('.doc-panel[data-panel^="attempt-"]').forEach(panel => {
            const article = panel.querySelector('article.mission');
            if (article) preparePlan(article, /^Fix Milestone (\d+)\b/, 'A' + panel.dataset.panel.slice('attempt-'.length) + 'F');
        });

        function applyLevel(milestone, level, remember) {
            document.querySelectorAll(`.ms[data-milestone="${milestone}"]`).forEach(s => s.dataset.level = level);
            document.querySelectorAll(`.level-picker[data-milestone="${milestone}"]`).forEach(picker => {
                picker.querySelectorAll('button').forEach(b => {
                    const on = b.dataset.level === level;
                    b.classList.toggle('btn-accent', on);
                    b.classList.toggle('btn-outline', ! on);
                });
                picker.querySelector('.level-help').textContent = LEVEL_HELP[level];
            });
            if (remember) {
                try { localStorage.setItem(`phase-${phaseNumber}-level-M${milestone}`, level); } catch (e) {}
            }
        }

        Object.entries(levelMilestones).forEach(([milestone, recommended]) => {
            document.querySelectorAll(`.ms[data-milestone="${milestone}"]`).forEach(section => {
                const picker = document.createElement('div');
                picker.className = 'level-picker';
                picker.dataset.milestone = milestone;
                picker.innerHTML = '<span class="level-label">Support level:</span>'
                    + LEVELS.map(([key, label]) => `<button type="button" class="btn btn-sm btn-outline" data-level="${key}">${label}${key === recommended ? ' ★' : ''}</button>`).join('')
                    + '<span class="level-help"></span>';
                picker.querySelectorAll('button').forEach(b => b.addEventListener('click', () => applyLevel(milestone, b.dataset.level, true)));
                section.querySelector(':scope > h2').after(picker);
            });
            let saved = null;
            try { saved = localStorage.getItem(`phase-${phaseNumber}-level-M${milestone}`); } catch (e) {}
            applyLevel(milestone, LEVELS.some(([key]) => key === saved) ? saved : recommended, false);
        });

        // Document picker (Brief / Implementation Plan / Attempt N) — the URL hash (#attempt-2, set by the generate redirect)
        // wins, then the last document viewed
        const tabKey = `phase-${phaseNumber}-tab`;
        const docSelect = document.getElementById('doc-select');
        function showTab(name) {
            const panels = document.querySelectorAll('.doc-panel');
            if (![...panels].some(p => p.dataset.panel === name)) name = 'brief';
            panels.forEach(p => p.classList.toggle('hidden', p.dataset.panel !== name));
            if (docSelect) docSelect.value = name;
            try { localStorage.setItem(tabKey, name); } catch (e) {}
        }
        function openDoc(name) {
            showTab(name);
            history.replaceState(null, '', '#' + name);
            document.getElementById('doc-select')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        window.openDoc = openDoc;
        if (docSelect) {
            docSelect.addEventListener('change', () => {
                showTab(docSelect.value);
                history.replaceState(null, '', '#' + docSelect.value);
            });
            let saved = null;
            try { saved = localStorage.getItem(tabKey); } catch (e) {}
            showTab(location.hash.slice(1) || saved || 'brief');
        }

        // If there's a validation error on 'research', auto-open to stage 2
        @error('research')
            document.addEventListener('DOMContentLoaded', () => {
                openResearchFlow();
                goToStage2();
            });
        @enderror
    })();
    </script>
    @include('phases.partials.paste-as-markdown')
@endsection
