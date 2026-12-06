<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Migrator\Migrate;

use Vivace\Migrator\Scan\ScanReport;

/**
 * Everything migrate changes in an application and everything it reports, before
 * anything is written.
 */
final readonly class MigrationPlan
{
    /**
     * @param list<array{path: string, newPath: string, content: ?string}>                                              $changes  content is null when only the path changes
     * @param array<string, array{content: ?string, replaced: list<string>, remaining: list<string>, problem: ?string}> $composer per composer.json
     * @param array<string, list<string>>                                                                               $blockers Sonata package => the core packages it requires (composer.lock)
     * @param array<string, list<string>>                                                                               $removed  what Vivace removed => files that use it
     * @param array<string, string>                                                                                     $roles    role in the application => its name after the migration
     * @param list<string>                                                                                              $commands files that call renamed console commands
     * @param array<string, list<string>>                                                                               $manual   manual step of the profile => files that need it
     */
    public function __construct(
        public string $target,
        public array $changes,
        public array $composer,
        public array $blockers,
        public bool $hasLock,
        public array $removed,
        public array $roles,
        public array $commands,
        public ScanReport $leftovers,
        public array $manual = [],
    ) {
    }

    /**
     * @return list<array{0: string, 1: string}> old path, new path
     */
    public function renames(): array
    {
        $renames = [];
        foreach ($this->changes as $change) {
            if ($change['path'] !== $change['newPath']) {
                $renames[] = [$change['path'], $change['newPath']];
            }
        }

        return $renames;
    }

    public function isEmpty(): bool
    {
        return [] === $this->changes;
    }
}
