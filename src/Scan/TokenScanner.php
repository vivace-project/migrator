<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Migrator\Scan;

use Symfony\Component\Filesystem\Path;
use Symfony\Component\Finder\Finder;
use Vivace\Migrator\Rules\RuleSet;

/**
 * Finds every token that contains "sonata" (case-insensitive) and classifies it
 * against the rules. Used by rebrand:scan to grow the rules, later by
 * rebrand:validate to prove that nothing is left unclassified.
 */
final class TokenScanner
{
    private const TOKEN_PATTERN = '~sonata-project/[a-z0-9-]+|[@A-Za-z0-9_.\\\\-]*sonata[A-Za-z0-9_.\\\\-]*~i';

    public function __construct(private readonly RuleSet $rules)
    {
    }

    /**
     * @param array<string, string> $packages package name => absolute directory
     * @param string|null           $root     directory the reported file paths are relative to
     *                                        (the core repository); default: the package directory
     */
    public function scan(array $packages, ?ScanReport $report = null, ?string $root = null): ScanReport
    {
        $report ??= new ScanReport();

        foreach ($packages as $package => $directory) {
            foreach ($this->textFiles($directory) as $file) {
                $path = null === $root ? $file->getRelativePathname() : Path::makeRelative($file->getPathname(), $root);

                $report->addFile($package);
                $content = (string) file_get_contents($file->getPathname());
                $this->scanContent($package, $path, $file->getFilename(), $content, $report);
            }
        }

        return $report;
    }

    /**
     * The text files of a package that the rules apply to: not excluded, not
     * binary, sorted by path. rebrand:validate checks the same files.
     *
     * @return iterable<\Symfony\Component\Finder\SplFileInfo>
     */
    public function textFiles(string $directory): iterable
    {
        $finder = (new Finder())
            ->files()
            ->in($directory)
            ->ignoreDotFiles(false)
            ->ignoreVCS(true)
            ->exclude($this->excludedDirectories())
            ->sortByName();

        foreach ($finder as $file) {
            // The directory exclusion above is only a shortcut; file globs such as
            // CONTRIBUTING.md are matched here, the same way rebrand:apply does.
            if (!$this->isExcluded($file->getRelativePathname()) && !$this->isBinary($file->getPathname(), $file->getExtension())) {
                yield $file;
            }
        }
    }

    public function scanContent(string $package, string $path, string $fileName, string $content, ScanReport $report): void
    {
        // The imported headers first: after rebrand:apply they replace the original ones.
        $pairs = $this->rules->headerPairs();
        foreach ([...array_column($pairs, 'imported'), ...array_column($pairs, 'original')] as $header) {
            $header = rtrim($header, "\n");
            if ('' === $header || !str_contains($content, $header)) {
                continue;
            }
            $occurrences = substr_count($content, $header);
            $tokensInHeader = preg_match_all(self::TOKEN_PATTERN, $header);
            for ($i = 0; $i < $occurrences * $tokensInHeader; ++$i) {
                $report->add($package, $path, '', 'header');
            }
            $content = str_replace($header, '', $content);
        }

        if (false === preg_match_all(self::TOKEN_PATTERN, $content, $matches)) {
            return;
        }

        $attribution = $this->rules->isAttributionFile($fileName);
        foreach ($matches[0] as $raw) {
            $token = trim($raw, '.-\\');
            if ('' === $token) {
                continue;
            }
            $report->add($package, $path, $token, $attribution ? 'attribution' : $this->classify($token));
        }
    }

    public function classify(string $token): string
    {
        $normalized = str_replace('\\\\', '\\', $token);

        foreach ($this->rules->keep as $keep) {
            if (str_contains($normalized, $keep)) {
                return 'keep';
            }
        }
        foreach ($this->rules->pending as $pending) {
            if (str_contains($normalized, $pending)) {
                return 'pending';
            }
        }
        foreach ($this->rules->sources() as $source) {
            if (str_contains($normalized, $source) || str_contains($normalized.'\\', $source)) {
                return 'covered';
            }
        }

        return 'uncovered';
    }

    /**
     * Same matching as rebrand:apply: path globs relative to the package.
     */
    private function isExcluded(string $relative): bool
    {
        foreach ($this->rules->exclude as $pattern) {
            if (fnmatch($pattern, $relative)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Directories that Finder can skip without descending into them.
     *
     * @return list<string>
     */
    private function excludedDirectories(): array
    {
        $directories = [];
        foreach ($this->rules->exclude as $pattern) {
            $directory = preg_replace('~/\*\*$~', '', $pattern);
            if (\is_string($directory) && '' !== $directory && $directory !== $pattern && !str_contains($directory, '*')) {
                $directories[] = $directory;
            }
        }

        return $directories;
    }

    private function isBinary(string $pathname, string $extension): bool
    {
        if (\in_array(strtolower($extension), $this->rules->binaryExtensions, true)) {
            return true;
        }

        $handle = fopen($pathname, 'r');
        if (false === $handle) {
            return true;
        }
        $chunk = (string) fread($handle, 8000);
        fclose($handle);

        return str_contains($chunk, "\0");
    }
}
