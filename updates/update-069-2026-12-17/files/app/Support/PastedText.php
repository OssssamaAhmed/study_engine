<?php

namespace App\Support;

/**
 * Documents the learner pastes in (brief, plan, criteria) are meant to be markdown, but text selected and copied
 * from a rendered chat page arrives as plain text: no "#" headings, no "-" bullets, and tables as tab-separated
 * lines. Rendered as markdown, every single line break disappears and the whole document becomes one paragraph.
 *
 * toMarkdown() leaves real markdown alone and gives plain text back its lines and tables. (Headings and bullets
 * the copy lost cannot be recovered — the paste box converts the copied HTML so new pastes keep them.)
 */
class PastedText
{
    public static function toMarkdown(?string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", (string) $text);

        if (self::looksLikeMarkdown($text)) {
            return $text;
        }

        $out = [];
        $table = [];
        $flush = function () use (&$table, &$out): void {
            if ($table !== []) {
                $out[] = self::table($table);
                $table = [];
            }
        };

        $fence = null;   // the lines of an open ``` code block, kept exactly as pasted
        foreach (explode("\n", $text) as $line) {
            if ($fence !== null) {
                $fence[] = $line;
                if (str_starts_with(trim($line), '```')) {
                    $out[] = implode("\n", $fence);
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
                $table[] = array_map('trim', explode("\t", trim($line, "\n")));

                continue;
            }
            $flush();
            if (trim($line) !== '') {
                $out[] = trim($line);
            }
        }
        $flush();
        if ($fence !== null) {   // a block left open at the end of the paste
            $out[] = implode("\n", $fence)."\n```";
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
