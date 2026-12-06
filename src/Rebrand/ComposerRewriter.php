<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Migrator\Rebrand;

use Vivace\Migrator\Rules\RuleSet;

/**
 * Structural composer.json changes from rules/global.yaml: removes packages
 * (composer.remove) and drops constraint alternatives (composer.drop_constraints).
 * Package renames are done by TextRewriter.
 *
 * The file is decoded and encoded again, so it must already be formatted the way
 * Composer writes it; otherwise the rewriter fails instead of reformatting it.
 */
final class ComposerRewriter
{
    private const DEPENDENCY_SECTIONS = ['require', 'require-dev', 'conflict', 'provide', 'replace', 'suggest'];

    private const CONSTRAINT_SECTIONS = ['require', 'require-dev'];

    private const FLAGS = \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE;

    /**
     * @param list<string>                $remove
     * @param array<string, list<string>> $dropConstraints package glob => alternatives
     */
    public function __construct(
        private readonly array $remove,
        private readonly array $dropConstraints,
    ) {
    }

    public static function fromRules(RuleSet $rules): self
    {
        return new self($rules->composerRemove, $rules->dropConstraints);
    }

    public function rewrite(string $path, string $content): string
    {
        if ([] === $this->remove && [] === $this->dropConstraints) {
            return $content;
        }

        try {
            $data = json_decode($content, false, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new RebrandException(\sprintf('%s is not valid JSON: %s', $path, $e->getMessage()), 0, $e);
        }
        if (!$data instanceof \stdClass) {
            throw new RebrandException(\sprintf('%s must contain a JSON object.', $path));
        }
        if (self::encode($data) !== $content) {
            throw new RebrandException(\sprintf('%s is not formatted the way Composer writes it (4 spaces, unescaped slashes, final newline), so it cannot be edited without reformatting the whole file.', $path));
        }

        $changed = false;
        foreach (self::DEPENDENCY_SECTIONS as $section) {
            $links = $data->{$section} ?? null;
            if (!$links instanceof \stdClass) {
                continue;
            }
            foreach ($this->remove as $package) {
                if (property_exists($links, $package)) {
                    unset($links->{$package});
                    $changed = true;
                }
            }
        }

        foreach (self::CONSTRAINT_SECTIONS as $section) {
            $links = $data->{$section} ?? null;
            if (!$links instanceof \stdClass) {
                continue;
            }
            foreach (get_object_vars($links) as $package => $constraint) {
                $package = (string) $package;
                $drop = $this->alternativesToDrop($package);
                if ([] === $drop || !\is_string($constraint)) {
                    continue;
                }

                $alternatives = preg_split('/\s*\|\|?\s*/', trim($constraint)) ?: [];
                $kept = array_values(array_filter($alternatives, static fn (string $alternative): bool => !\in_array($alternative, $drop, true)));
                if (\count($kept) === \count($alternatives)) {
                    continue;
                }
                if ([] === $kept) {
                    throw new RebrandException(\sprintf('%s: dropping %s from "%s" would leave %s without a constraint in %s.', $path, implode(', ', $drop), $constraint, $package, $section));
                }
                $links->{$package} = implode(' || ', $kept);
                $changed = true;
            }
        }

        return $changed ? self::encode($data) : $content;
    }

    /**
     * @return list<string>
     */
    private function alternativesToDrop(string $package): array
    {
        $drop = [];
        foreach ($this->dropConstraints as $glob => $alternatives) {
            if (fnmatch($glob, $package)) {
                array_push($drop, ...$alternatives);
            }
        }

        return $drop;
    }

    private static function encode(\stdClass $data): string
    {
        return json_encode($data, self::FLAGS | \JSON_THROW_ON_ERROR)."\n";
    }
}
