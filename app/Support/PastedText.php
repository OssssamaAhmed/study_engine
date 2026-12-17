<?php

namespace App\Support;

/**
 * Documents the learner pastes in (brief, plan, criteria) are meant to be markdown, but text selected and copied
 * from a rendered chat page arrives as plain text: no "#" headings, no "-" bullets, and tables as tab-separated
 * lines. Rendered as markdown, every single line break disappears and the whole document becomes one paragraph.
 *
 * toMarkdown() leaves real markdown alone. Plain text gets its lines and tables back, and the structure the copy
 * lost is rebuilt from the words themselves:
 *   - the first line is the title, "Phase 3: ..." / "Milestone 2: ..." / "Appendix: ..." become section headings,
 *     "Step 1.2: ..." / "Function 4: ..." / "Task 3: ..." become step headings;
 *   - a short title line right above a table becomes the table's heading;
 *   - a short line ending in ":" ("Phase 0 ka check:") and a short label before ":" ("Maqsad:", "Hint:") are bold;
 *   - "[ ] ..." lines become checklist items;
 *   - a line that is nothing but one `command` becomes its own code block; ``` code blocks are kept exactly.
 * (New pastes keep their real headings: the paste box converts the copied HTML.)
 */
class PastedText
{
    /** Words that open a top-level section: "Phase 2: ...", "Milestone 1 — ...", "Appendix: ...". */
    private const SECTION = 'Phase|Milestone|Part|Stage|Module|Week|Chapter|Section|Appendix|Fix Milestone';

    /** Words that open a step inside a section: "Step 1.2: ...", "Function 4: ...". */
    private const STEP = 'Step|Function|Class|Rule|Task|Drill|Boss Fight|Exercise|Lesson|Day';

    public static function toMarkdown(?string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", (string) $text);

        if (self::looksLikeMarkdown($text)) {
            return $text;
        }

        $blocks = self::blocks($text);
        $out = [];
        $titleDone = false;

        foreach ($blocks as $i => [$type, $body]) {
            if ($type !== 'line') {
                $out[] = $type === 'table' ? self::table($body) : $body;
                $titleDone = true;

                continue;
            }

            $nextIsTable = ($blocks[$i + 1][0] ?? null) === 'table';
            $out[] = self::line($body, ! $titleDone, $nextIsTable);
            $titleDone = true;
        }

        // every line its own paragraph, so nothing runs together
        return implode("\n\n", $out);
    }

    /**
     * Markdown has block structure: headings, bullets or pipe tables. A "1." line or a ``` code block proves nothing:
     * code blocks survive a plain-text copy (their text is copied as it is), headings and bullets do not.
     */
    public static function looksLikeMarkdown(string $text): bool
    {
        $outsideCode = preg_replace('/^```.*?(?:^```[^\n]*$|\z)/ms', '', $text);

        return (bool) preg_match('/^(?:#{1,6}\s|\s*[-*+]\s|\|.*\|\s*$)/m', $outsideCode);
    }

    /**
     * Splits plain text into blocks: ['line', text], ['table', rows] or ['code', fenced block].
     *
     * @return list<array{0: string, 1: mixed}>
     */
    private static function blocks(string $text): array
    {
        $blocks = [];
        $table = [];
        $fence = null;   // the lines of an open ``` code block, kept exactly as pasted
        $flush = function () use (&$table, &$blocks): void {
            if ($table !== []) {
                $blocks[] = ['table', $table];
                $table = [];
            }
        };

        foreach (explode("\n", $text) as $line) {
            if ($fence !== null) {
                $fence[] = $line;
                if (str_starts_with(trim($line), '```')) {
                    $blocks[] = ['code', implode("\n", $fence)];
                    $fence = null;
                }

                continue;
            }
            if (str_starts_with(trim($line), '```')) {
                $flush();
                $fence = [trim($line)];

                continue;
            }
            if (str_contains($line, "\t") && trim($line) !== '') {
                // trim spaces only: a leading tab is an empty first cell and must keep the columns in place
                $table[] = array_map('trim', explode("\t", trim($line, " \n")));

                continue;
            }
            $flush();
            if (trim($line) !== '') {
                $blocks[] = ['line', trim($line)];
            }
        }
        $flush();
        if ($fence !== null) {   // a block left open at the end of the paste
            $blocks[] = ['code', implode("\n", $fence)."\n```"];
        }

        return $blocks;
    }

    /** One plain line, given back the markdown its copy lost. */
    private static function line(string $line, bool $first, bool $nextIsTable): string
    {
        $short = mb_strlen($line) <= 120 && ! preg_match('/[.!?]$/u', $line);

        if ($short && preg_match('/^(?:'.self::SECTION.')\b(?:\s+[\w.]+)?\s*[:\x{2014}\x{2013}-]/u', $line)) {
            return '## '.$line;
        }
        if ($short && preg_match('/^(?:'.self::STEP.')\s+\d+(?:\.\d+)*\s*[:\x{2014}\x{2013}-]/u', $line)) {
            return '### '.$line;
        }
        if ($first && mb_strlen($line) <= 80 && ! preg_match('/[.:,;!?]$/u', $line)) {
            return '# '.$line;
        }

        // "[ ] Branch push ho gayi" / "[x] done"
        if (preg_match('/^\[([ xX])\]\s*(.+)$/u', $line, $m)) {
            return '- ['.strtolower($m[1]).'] '.$m[2];
        }

        // a line that is nothing but one `command` → a code block of its own
        if (preg_match('/^`([^`]+)`$/u', $line, $m)) {
            return "```\n".$m[1]."\n```";
        }

        // "Phase 0 ka check:" / "Banao, is tarteeb se:" — a lead-in to what follows
        if (mb_strlen($line) <= 60 && str_ends_with($line, ':')) {
            preg_match('/^(\d+\.\s+)?(.*)$/u', $line, $m);   // "3. Exit code constants:" stays a numbered item

            return $m[1].'**'.$m[2].'**';
        }

        // a short title right above a table is that table's heading ("Waqt ka andaza")
        if ($nextIsTable && mb_strlen($line) <= 60 && ! str_contains($line, '`') && ! preg_match('/[.,;:!?]$/u', $line)) {
            return '#### '.$line;
        }

        // "Maqsad: ...", "Hint: ...", "3. Exit code constants: ..." — bold the short label
        if (preg_match('/^(\d+\.\s+)?([^:`→\x{2192}]{2,30}?:)(\s+\S.*)$/u', $line, $m) && str_word_count($m[2]) <= 4) {
            return $m[1].'**'.$m[2].'**'.$m[3];
        }

        return $line;
    }

    /** @param list<list<string>> $rows tab-separated lines; the first is the header */
    private static function table(array $rows): string
    {
        $width = max(array_map('count', $rows));
        if ($width < 2) {
            return implode("\n\n", array_map(fn ($r) => implode(' ', $r), $rows));
        }

        $cell = fn (string $c): string => str_replace('|', '\|', $c);
        $line = fn (array $r): string => '| '.implode(' | ', array_map($cell, array_pad($r, $width, ''))).' |';

        $lines = [$line($rows[0]), '|'.str_repeat(' --- |', $width)];
        foreach (array_slice($rows, 1) as $r) {
            $lines[] = $line($r);
        }

        return implode("\n", $lines);
    }
}
