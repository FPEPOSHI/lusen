<?php

declare(strict_types=1);

namespace Lusen\Support;

/**
 * Moves the headings of a piece of Markdown down the outline, so prose
 * written as its own document sits under the heading of the page that
 * quotes it.
 *
 * An endpoint description written with `## Rules` is a document to its
 * author and a section to the page; inserted verbatim under `## POST /orders`
 * it became a sibling of the operation and broke the outline of every page
 * that had one. Only the distance matters: the shallowest heading lands on
 * the level asked for and the rest keep their spacing.
 */
final class Headings
{
    public static function demote(string $markdown, int $top): string
    {
        $lines = preg_split('/\R/', $markdown) ?: [];
        $shallowest = null;
        $fenced = false;

        foreach ($lines as $line) {
            if (self::fence($line)) {
                $fenced = ! $fenced;

                continue;
            }

            if (! $fenced && preg_match('/^(#{1,6})\s/', $line, $match) === 1) {
                $shallowest = min($shallowest ?? 6, strlen($match[1]));
            }
        }

        if ($shallowest === null || $top <= $shallowest) {
            return $markdown;
        }

        $shift = $top - $shallowest;
        $fenced = false;

        foreach ($lines as $index => $line) {
            if (self::fence($line)) {
                $fenced = ! $fenced;

                continue;
            }

            if (! $fenced && preg_match('/^(#{1,6})(\s.*)$/', $line, $match) === 1) {
                $lines[$index] = str_repeat('#', min(6, strlen($match[1]) + $shift)).$match[2];
            }
        }

        return implode("\n", $lines);
    }

    private static function fence(string $line): bool
    {
        return preg_match('/^\s*(```|~~~)/', $line) === 1;
    }
}
