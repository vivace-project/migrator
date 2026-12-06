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
 * Applies the rename rules to the content of one text file, see doc/RULES.md.
 *
 * 1. Protected text is masked: keep and pending entries, the imported header, and
 *    the exact original Sonata header (which is unmasked as the imported header).
 * 2. All rules run in one pass of one regular expression, longest source first,
 *    each with the boundaries of its kind.
 * 3. The masks are removed.
 *
 * The same rewriter handles PHP and every other text format: all renames are
 * exact tokens with boundaries, so the bytes around them, and with them the
 * formatting of every file, stay untouched.
 */
final class TextRewriter
{
    /**
     * Characters that must not directly precede and follow a match, per rule kind
     * (null: no condition), and optionally words that must not follow it.
     *
     * @var array<string, array{0: string, 1: ?string, 2?: list<string>}>
     */
    private const BOUNDARIES = [
        'namespaces' => ['A-Za-z0-9_', 'A-Za-z0-9_'],
        'classes' => ['A-Za-z0-9_', 'A-Za-z0-9_'],
        'composer' => ['A-Za-z0-9_-', 'A-Za-z0-9_-'],
        'identifiers' => ['A-Za-z0-9_', 'A-Za-z0-9_'],
        'prefixes' => ['A-Za-z0-9_.', null],
        'twig_namespaces' => ['A-Za-z0-9_', 'A-Za-z0-9_'],
        'translation_domains' => ['A-Za-z0-9_', 'A-Za-z0-9_'],
        'asset_paths' => ['A-Za-z0-9_-', 'A-Za-z0-9_'],
        // CSS classes and ids, data attributes, JavaScript events and Stimulus
        // identifiers: a dot (.sonata-ba-list), a hyphen (data-sonata-select2), a
        // quote or a backtick may precede the prefix. The vendor name
        // (sonata-project) is never a frontend name; composer rules and keep handle it.
        'frontend_prefixes' => ['A-Za-z0-9_', null, ['project']],
    ];

    /**
     * @param string                $pattern one alternation of all rules, '' without rules
     * @param array<string, string> $targets matched source spelling => replacement
     * @param array<string, string> $masks   protected text => placeholder
     * @param array<string, string> $unmasks placeholder => final text
     */
    private function __construct(
        private readonly string $pattern,
        private readonly array $targets,
        private readonly array $masks,
        private readonly array $unmasks,
    ) {
    }

    public static function fromRules(RuleSet $rules): self
    {
        $targets = [];
        $alternatives = [];

        foreach (RuleSet::KINDS as $kind) {
            [$before, $after] = self::BOUNDARIES[$kind];
            $notFollowedBy = self::BOUNDARIES[$kind][2] ?? [];
            foreach ($rules->replacements[$kind] ?? [] as $source => $target) {
                foreach (self::spellings($kind, (string) $source, $target) as [$literal, $replacement]) {
                    if (isset($targets[$literal]) && $targets[$literal] !== $replacement) {
                        throw new RebrandException(\sprintf('"%s" would be replaced by both "%s" and "%s"; fix the rules.', $literal, $targets[$literal], $replacement));
                    }
                    $targets[$literal] = $replacement;

                    $alternative = \sprintf('(?<![%s])%s', $before, preg_quote($literal, '~'));
                    if (null !== $after) {
                        $alternative .= \sprintf('(?![%s])', $after);
                    }
                    if ([] !== $notFollowedBy) {
                        $alternative .= \sprintf('(?!%s)', implode('|', array_map(static fn (string $word): string => preg_quote($word, '~'), $notFollowedBy)));
                    }
                    $alternatives[$alternative] = $literal;
                }
            }
        }

        foreach ($targets as $replacement) {
            foreach (array_keys($targets) as $literal) {
                if (str_contains($replacement, (string) $literal)) {
                    throw new RebrandException(\sprintf('The replacement "%s" contains the rule source "%s"; applying the rules twice would change it again.', $replacement, $literal));
                }
            }
        }

        // Longest source first, so that sonata.admin_doctrine_orm. wins over sonata.admin.
        uksort($alternatives, static fn (string $a, string $b): int => [\strlen($alternatives[$b]), $a] <=> [\strlen($alternatives[$a]), $b]);
        $pattern = [] === $alternatives ? '' : '~'.implode('|', array_keys($alternatives)).'~';

        return new self($pattern, $targets, ...self::masks($rules));
    }

    public function rewrite(string $content): string
    {
        if (str_contains($content, "\0")) {
            throw new RebrandException('The content contains a NUL byte; binary files must be skipped before rewriting.');
        }

        $result = [] === $this->masks ? $content : strtr($content, $this->masks);

        if ('' !== $this->pattern) {
            $result = preg_replace_callback($this->pattern, fn (array $match): string => $this->targets[$match[0]], $result);
            if (null === $result) {
                throw new RebrandException('Applying the rules failed: '.preg_last_error_msg());
            }
        }

        return [] === $this->unmasks ? $result : strtr($result, $this->unmasks);
    }

    /**
     * Namespaces are matched without their trailing separator (so that namespace
     * declarations match too) and in three spellings: Sonata\Exporter as in PHP,
     * Sonata\\Exporter as in JSON and escaped strings, and Sonata%5CExporter as in
     * URLs that carry a class name (admin codes).
     *
     * @return list<array{0: string, 1: string}>
     */
    private static function spellings(string $kind, string $source, string $target): array
    {
        // Twig names the template of the bundle itself, not an override, with "@!".
        if ('twig_namespaces' === $kind && str_starts_with($source, '@') && str_starts_with($target, '@')) {
            return [[$source, $target], ['@!'.substr($source, 1), '@!'.substr($target, 1)]];
        }
        if ('namespaces' !== $kind) {
            return [[$source, $target]];
        }

        $source = rtrim($source, '\\');
        $target = rtrim($target, '\\');
        if ('' === $source || '' === $target) {
            throw new RebrandException('Namespace rules must name a namespace, not only a separator.');
        }

        $spellings = [
            [$source, $target],
            [str_replace('\\', '\\\\', $source), str_replace('\\', '\\\\', $target)],
        ];
        // URL-encoded, as in admin codes passed in URLs (Sonata%5CExporter).
        if (str_contains($source, '\\')) {
            $spellings[] = [str_replace('\\', '%5C', $source), str_replace('\\', '%5C', $target)];
        }

        return $spellings;
    }

    /**
     * @return array{0: array<string, string>, 1: array<string, string>}
     */
    private static function masks(RuleSet $rules): array
    {
        $final = [];
        foreach ($rules->headerPairs() as $pair) {
            $imported = rtrim($pair['imported'], "\n");
            if ('' === $imported) {
                continue;
            }
            $final[$imported] = $imported;
            $original = rtrim($pair['original'], "\n");
            if ('' !== $original) {
                $final[$original] = $imported;
            }
        }
        foreach ([...$rules->keep, ...$rules->pending] as $protected) {
            $final[$protected] ??= $protected;
        }

        $masks = [];
        $unmasks = [];
        $index = 0;
        foreach ($final as $text => $replacement) {
            $placeholder = "\0".$index++."\0";
            $masks[(string) $text] = $placeholder;
            $unmasks[$placeholder] = $replacement;
        }

        return [$masks, $unmasks];
    }
}
