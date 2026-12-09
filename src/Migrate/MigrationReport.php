<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Migrator\Migrate;

/**
 * The report of a migration as Markdown: what changed, what blocks the
 * migration and what text rules cannot do.
 */
final class MigrationReport
{
    private const SHOWN_TOKENS = 30;

    public function markdown(MigrationPlan $plan, bool $dryRun): string
    {
        $lines = ['# Migration to Vivace', ''];
        $lines[] = \sprintf('Application: `%s`%s', $plan->target, $dryRun ? ' (dry run, nothing was written)' : '');
        $lines[] = '';

        $renames = $plan->renames();
        $lines[] = '## Changes';
        $lines[] = '';
        $lines[] = \sprintf('%d files changed, %d of them renamed.%s', \count($plan->changes), \count($renames), $dryRun ? '' : ' Review them with `git diff`; `git add --all` records the renames.');
        foreach ($renames as [$old, $new]) {
            $lines[] = \sprintf('- `%s` → `%s`', $old, $new);
        }
        $lines[] = '';

        $lines[] = '## composer.json';
        $lines[] = '';
        if ([] === $plan->composer) {
            $lines[] = 'No composer.json found.';
        }
        foreach ($plan->composer as $path => $result) {
            $lines[] = \sprintf('`%s`:', $path);
            if (null !== $result['problem']) {
                $lines[] = '';
                $lines[] = '**'.$result['problem'].'**';
                $lines[] = '';
            }
            foreach ($result['replaced'] as $replaced) {
                $lines[] = '- '.$replaced;
            }
            if ([] === $result['replaced']) {
                $lines[] = '- requires none of the Sonata core packages';
            }
        }
        $lines[] = '';
        $lines[] = 'Then run `composer update`, `bin/console assets:install` and `bin/console cache:clear`.';
        $lines[] = '';

        $remaining = [];
        foreach ($plan->composer as $result) {
            $remaining = [...$remaining, ...$result['remaining']];
        }
        $remaining = array_values(array_unique($remaining));
        sort($remaining);
        if ([] !== $remaining || [] !== $plan->blockers) {
            $lines[] = '## Sonata packages that Vivace does not take over';
            $lines[] = '';
            foreach ($plan->blockers as $package => $needs) {
                $lines[] = \sprintf('- **`%s` requires %s and cannot be installed next to Vivace.** Replace or remove it before migrating.', $package, implode(', ', array_map(static fn (string $name): string => '`'.$name.'`', $needs)));
            }
            foreach ($remaining as $package) {
                if (!isset($plan->blockers[$package])) {
                    $lines[] = \sprintf('- `%s` stays%s.', $package, $plan->hasLock ? '; composer.lock shows no requirement on the Sonata core packages' : '; without composer.lock, check whether it requires one of the Sonata core packages');
                }
            }
            $lines[] = '';
        }

        if ([] !== $plan->removed) {
            $lines[] = '## Removed in Vivace';
            $lines[] = '';
            foreach ($plan->removed as $description => $files) {
                $lines[] = \sprintf('- %s: %s', $description, implode(', ', array_map(static fn (string $file): string => '`'.$file.'`', $files)));
            }
            $lines[] = '';
        }

        $lines[] = '## Manual steps';
        $lines[] = '';
        $roles = [] === $plan->roles ? '' : ' Roles found in the application: '.implode(', ', array_map(
            static fn (string $old, string $new): string => $old === $new ? '`'.$old.'` (stays)' : '`'.$old.'` → `'.$new.'`',
            array_keys($plan->roles),
            $plan->roles,
        )).'.';
        $lines[] = '1. Database: roles and ACL entries keep their old names. Rename `ROLE_SONATA_ADMIN` and the roles composed from admin codes the migration changed (codes `sonata.admin.*` become `vivace.admin.*`) in user records, ACL security identities and `security.yaml`.'.$roles;
        $lines[] = '2. Console commands outside this repository (cron jobs, deployment, CI): `sonata:admin:*` becomes `vivace:admin:*`, `make:sonata:admin` becomes `make:vivace:admin`, `debug:sonata:block` becomes `debug:vivace:block`.'.([] === $plan->commands ? '' : ' Already renamed in '.implode(', ', array_map(static fn (string $file): string => '`'.$file.'`', $plan->commands)).'.');
        $lines[] = '3. Templates: overridden Twig blocks and form themes were renamed (`sonata_*` blocks become `vivace_*`). Twig falls back silently when a block name does not match, so open every page with an override.';
        $lines[] = '4. Assets: built assets of other bundles that use Sonata CSS classes, data attributes or JavaScript events (`sonata-ba-*`, `sonata.add_element`) are not migrated.';
        $step = 5;
        foreach ($plan->manual as $description => $files) {
            $lines[] = \sprintf('%d. %s Found in %s.', $step++, $description, implode(', ', array_map(static fn (string $file): string => '`'.$file.'`', $files)));
        }
        $lines[] = '';

        $lines[] = '## Left as it is';
        $lines[] = '';
        $keep = $plan->leftovers->tokens('keep');
        $review = $plan->leftovers->tokens('covered') + $plan->leftovers->tokens('uncovered');
        uasort($review, static fn (array $a, array $b): int => $b['count'] <=> $a['count']);
        $lines[] = 'Unchanged names of Sonata packages that Vivace does not take over:'.([] === $keep ? ' none.' : '');
        $lines = [...$lines, ...$this->tokenLines($keep)];
        $lines[] = '';
        $lines[] = 'Other Sonata names, to review:'.([] === $review ? ' none.' : '');
        $lines = [...$lines, ...$this->tokenLines($review)];
        $lines[] = '';

        return implode("\n", $lines);
    }

    /**
     * @param array<string, array{count: int, file: string}> $tokens
     *
     * @return list<string>
     */
    private function tokenLines(array $tokens): array
    {
        $lines = [];
        foreach (\array_slice($tokens, 0, self::SHOWN_TOKENS, true) as $token => $info) {
            $lines[] = \sprintf('- `%s`: %d, first in `%s`', $token, $info['count'], $info['file']);
        }
        if (\count($tokens) > self::SHOWN_TOKENS) {
            $lines[] = \sprintf('- ... and %d more', \count($tokens) - self::SHOWN_TOKENS);
        }

        return $lines;
    }
}
