<?php

namespace Tests\Unit;

use App\Support\PastedText;
use PHPUnit\Framework\TestCase;

/** A plan copied as plain text from a chat page must not render as one giant paragraph. */
class PastedTextTest extends TestCase
{
    public function test_real_markdown_is_left_alone(): void
    {
        $md = "# Plan\n\n- step one\n- step two\n";

        $this->assertSame($md, PastedText::toMarkdown($md));
    }

    public function test_every_plain_line_becomes_its_own_paragraph(): void
    {
        $out = PastedText::toMarkdown("Shuru karne se pehle\r\nAap ko kya chahiye\r\n\r\nVirtual environment on karein.");

        $this->assertSame("# Shuru karne se pehle\n\nAap ko kya chahiye\n\nVirtual environment on karein.", $out);
    }

    public function test_tab_separated_lines_become_a_table(): void
    {
        $out = PastedText::toMarkdown("Aap ko kya chahiye\nCheez\tCheck karne ka tareeqa\tChahiye\nPython\t`python --version`\t3.12 ya naya\nAfter the table");

        $this->assertStringContainsString("| Cheez | Check karne ka tareeqa | Chahiye |\n| --- | --- | --- |\n| Python | `python --version` | 3.12 ya naya |", $out);
        $this->assertStringEndsWith("\n\nAfter the table", $out);
    }

    public function test_a_code_block_is_kept_exactly_and_does_not_count_as_markdown(): void
    {
        $text = "Sample logs\n```json\n[\n  {\"id\": 1}\n]\n```\nNext line";

        $this->assertFalse(PastedText::looksLikeMarkdown($text));
        $this->assertSame("# Sample logs\n\n```json\n[\n  {\"id\": 1}\n]\n```\n\nNext line", PastedText::toMarkdown($text));
    }

    public function test_a_code_block_left_open_is_closed(): void
    {
        $this->assertSame("# Intro\n\n```\nx = 1\n```", PastedText::toMarkdown("Intro\n```\nx = 1"));
    }

    public function test_plan_structure_is_rebuilt_from_plain_text(): void
    {
        $out = PastedText::toMarkdown(implode("\n", [
            'Implementation Plan (click by click)',
            'Phase 2 mein aap ne bash seekha.',
            'Phase 1: walker.py, nested data mein DFS (2 ghante)',
            'Maqsad: aisa function jo har string nikaal de.',
            'Function 1: iter_strings(value)',
            'Banao, is tarteeb se:',
            'Function likhein',
            'Step 1.2: tests likho',
            '`chmod +x main.py`',
            '3. Exit code constants:',
            '1. Shebang: file ki pehli line.',
            'Phase 1 ka check:',
            '[ ] 7 naye tests OK',
            'Appendix: test data (copy-paste)',
        ]));

        $this->assertSame(implode("\n\n", [
            '# Implementation Plan (click by click)',
            'Phase 2 mein aap ne bash seekha.',
            '## Phase 1: walker.py, nested data mein DFS (2 ghante)',
            '**Maqsad:** aisa function jo har string nikaal de.',
            '### Function 1: iter_strings(value)',
            '**Banao, is tarteeb se:**',
            'Function likhein',
            '### Step 1.2: tests likho',
            "```\nchmod +x main.py\n```",
            '3. **Exit code constants:**',
            '1. **Shebang:** file ki pehli line.',
            '**Phase 1 ka check:**',
            '- [ ] 7 naye tests OK',
            '## Appendix: test data (copy-paste)',
        ]), $out);
    }

    public function test_a_short_title_above_a_table_becomes_its_heading_and_a_leading_tab_keeps_columns(): void
    {
        $out = PastedText::toMarkdown("Plan\nWaqt ka andaza\nPhase\tKaam\n0\tBranch\n\tKul");

        $this->assertStringContainsString("#### Waqt ka andaza\n\n| Phase | Kaam |", $out);
        $this->assertStringContainsString('|  | Kul |', $out);
    }

    public function test_a_pipe_in_a_cell_does_not_break_the_table(): void
    {
        $this->assertStringContainsString('| a \| b | c |', PastedText::toMarkdown("Col\tOther\na | b\tc"));
    }
}
