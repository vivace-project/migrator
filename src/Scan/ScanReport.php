<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Migrator\Scan;

final class ScanReport
{
    public const CATEGORIES = ['header', 'attribution', 'keep', 'pending', 'covered', 'uncovered'];

    /** @var array<string, array<string, int>> package => category => occurrences */
    private array $byPackage = [];

    /**
     * Tokens per category. A token that occurs in an attribution file and somewhere
     * else is listed under both categories, each with its own count and first file.
     *
     * @var array<string, array<string, array{category: string, count: int, file: string}>> category => token => info
     */
    private array $tokens = [];

    /** @var array<string, array<string, array<string, int>>> category => token => file => occurrences */
    private array $occurrences = [];

    /** @var array<string, int> package => scanned files */
    private array $files = [];

    public function addFile(string $package): void
    {
        $this->files[$package] = ($this->files[$package] ?? 0) + 1;
        $this->byPackage[$package] ??= array_fill_keys(self::CATEGORIES, 0);
    }

    public function add(string $package, string $file, string $token, string $category): void
    {
        $this->byPackage[$package] ??= array_fill_keys(self::CATEGORIES, 0);
        ++$this->byPackage[$package][$category];

        if ('header' === $category) {
            return;
        }

        $this->tokens[$category][$token] ??= ['category' => $category, 'count' => 0, 'file' => $file];
        ++$this->tokens[$category][$token]['count'];
        $this->occurrences[$category][$token][$file] = ($this->occurrences[$category][$token][$file] ?? 0) + 1;
    }

    /**
     * @return array<string, array<string, int>>
     */
    public function byPackage(): array
    {
        return $this->byPackage;
    }

    /**
     * @return array<string, int>
     */
    public function files(): array
    {
        return $this->files;
    }

    /**
     * @return array<string, int>
     */
    public function totals(): array
    {
        $totals = array_fill_keys(self::CATEGORIES, 0);
        foreach ($this->byPackage as $categories) {
            foreach ($categories as $category => $count) {
                $totals[$category] += $count;
            }
        }

        return $totals;
    }

    /**
     * Tokens of one category, most frequent first. With $withFiles, every token
     * also lists all files it occurs in, with the number of occurrences per file,
     * sorted by path.
     *
     * @return array<string, array{category: string, count: int, file: string, files?: array<string, int>}>
     */
    public function tokens(string $category, bool $withFiles = false): array
    {
        $tokens = $this->tokens[$category] ?? [];
        uksort($tokens, static fn (string $a, string $b): int => [$tokens[$b]['count'], $a] <=> [$tokens[$a]['count'], $b]);

        if ($withFiles) {
            foreach ($tokens as $token => $info) {
                $files = $this->occurrences[$category][$token];
                ksort($files, \SORT_STRING);
                $tokens[$token] = $info + ['files' => $files];
            }
        }

        return $tokens;
    }
}
