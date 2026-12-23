<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Throwable;

/**
 * The Thai notes written for each release (resources/releases/<version>.md), shipped inside the package so a hospital
 * with no internet can still read what changed and what to do after updating (docs/plans/update-flow.md).
 *
 * File format: optional front matter (`date:`, `summary:`), then `## ` sections. The section named
 * {@see self::TODO_TITLE} is the list of things the hospital must do after updating.
 */
class ReleaseNotesService
{
    public const TODO_TITLE = 'ต้องทำหลังอัปเดต';

    /** @return array{version: string, date: ?CarbonImmutable, summary: string, sections: list<array{title: string, html: string, todo: bool}>}|null */
    public function current(): ?array
    {
        return $this->for((string) config('rdu.version'));
    }

    /** @return array{version: string, date: ?CarbonImmutable, summary: string, sections: list<array{title: string, html: string, todo: bool}>}|null */
    public function for(string $version): ?array
    {
        // Only plain x.y.z reaches the file system: the version is part of a file name.
        if (! preg_match('/^\d+\.\d+\.\d+\z/', $version)) {
            return null;
        }
        $file = $this->directory().DIRECTORY_SEPARATOR.$version.'.md';
        if (! is_file($file)) {
            return null;
        }
        $text = file_get_contents($file);
        if ($text === false) {
            return null;
        }

        [$meta, $body] = $this->split($text);

        return [
            'version'  => $version,
            'date'     => $this->date($meta['date'] ?? ''),
            'summary'  => $meta['summary'] ?? '',
            'sections' => $this->sections($body),
        ];
    }

    /**
     * Releases older than the one running, newest first.
     *
     * @return list<array{version: string, date: ?CarbonImmutable, summary: string}>
     */
    public function earlier(): array
    {
        $current = (string) config('rdu.version');
        if (! preg_match('/^\d+\.\d+\.\d+\z/', $current)) {
            return [];
        }

        $versions = [];
        foreach (glob($this->directory().DIRECTORY_SEPARATOR.'*.md') ?: [] as $path) {
            $version = basename($path, '.md');
            if (preg_match('/^\d+\.\d+\.\d+\z/', $version) && version_compare($version, $current, '<')) {
                $versions[] = $version;
            }
        }
        usort($versions, fn ($a, $b) => version_compare($b, $a));

        $rows = [];
        foreach ($versions as $version) {
            $notes = $this->for($version);
            if ($notes !== null) {
                $rows[] = ['version' => $version, 'date' => $notes['date'], 'summary' => $notes['summary']];
            }
        }

        return $rows;
    }

    private function directory(): string
    {
        return (string) config('rdu.releases_path');
    }

    /** @return array{0: array<string, string>, 1: string} */
    private function split(string $text): array
    {
        $text = str_replace("\r\n", "\n", ltrim($text, "\u{FEFF}"));
        if (! str_starts_with($text, "---\n")) {
            return [[], $text];
        }
        $end = strpos($text, "\n---\n", 3);
        if ($end === false) {
            return [[], $text];
        }

        $meta = [];
        foreach (explode("\n", substr($text, 4, $end - 4)) as $line) {
            if (preg_match('/^(\w+):\s*(.*)$/u', $line, $m)) {
                $meta[$m[1]] = trim($m[2]);
            }
        }

        return [$meta, substr($text, $end + 5)];
    }

    /** @return list<array{title: string, html: string, todo: bool}> */
    private function sections(string $body): array
    {
        // Text before the first "## " heading belongs to no section and is dropped.
        $blocks = [];
        foreach (explode("\n", $body) as $line) {
            if (preg_match('/^##\s+(.+?)\s*$/u', $line, $m)) {
                $blocks[] = ['title' => $m[1], 'text' => ''];
            } elseif ($blocks !== []) {
                $blocks[array_key_last($blocks)]['text'] .= $line."\n";
            }
        }

        return array_map(fn (array $block) => [
            'title' => $block['title'],
            'html'  => trim(Str::markdown(trim($block['text']), ['html_input' => 'strip', 'allow_unsafe_links' => false])),
            'todo'  => $block['title'] === self::TODO_TITLE,
        ], $blocks);
    }

    private function date(string $value): ?CarbonImmutable
    {
        try {
            return $value === '' ? null : CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (Throwable) {
            return null;
        }
    }
}
