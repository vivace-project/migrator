<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Migrator\Migrate;

use Symfony\Component\Filesystem\Filesystem;
use Vivace\Migrator\Git\Git;
use Vivace\Migrator\Rebrand\RebrandException;
use Vivace\Migrator\Rebrand\TextRewriter;
use Vivace\Migrator\Rules\RuleSet;
use Vivace\Migrator\Scan\ScanReport;
use Vivace\Migrator\Scan\TokenScanner;

/**
 * Applies the rules of the core to an application: the content and the path of
 * every file git knows (tracked or untracked, not ignored), so bundle overrides
 * (templates/bundles/SonataAdminBundle/) move along with the names in them, and
 * the requirements of composer.json. Directories are renamed here, unlike in
 * core, because an application keeps overrides in directories named after the
 * bundles.
 *
 * plan() only reads; apply() writes the plan into the working tree and leaves
 * committing to the user.
 */
final class Migrator
{
    public const PACKAGE = 'application';

    /**
     * Console commands that the rules rename; scripts outside the repository
     * (cron jobs, deployment, CI) need the same change.
     */
    private const COMMANDS = ['sonata:admin:', 'make:sonata:admin', 'debug:sonata:block'];

    private readonly TextRewriter $text;

    private readonly TokenScanner $scanner;

    private readonly ComposerMigration $composer;

    private readonly Filesystem $filesystem;

    /** @var list<array{list<string>, list<string>}> segments of the path rules, the longest source first */
    private readonly array $pathRules;

    /**
     * @param RuleSet               $rules    the migration rules (MigrationProfile::rules())
     * @param array<string, string> $packages the core packages that composer.json replaces, Sonata package => Vivace package
     */
    public function __construct(
        private readonly RuleSet $rules,
        private readonly MigrationProfile $profile,
        array $packages,
    ) {
        $this->text = TextRewriter::fromRules($rules);
        $this->scanner = new TokenScanner($rules);
        $map = $packages;
        foreach ($profile->composerRenames() as $old => $new) {
            $map[$old] = $new;
        }
        ksort($map);
        $this->composer = new ComposerMigration($map, $profile->constraint);
        $this->filesystem = new Filesystem();
        $pathRules = [];
        foreach ($profile->paths as $source => $target) {
            $pathRules[] = [explode('/', $source), explode('/', $target)];
        }
        usort($pathRules, static fn (array $a, array $b): int => [\count($b[0]), implode('/', $a[0])] <=> [\count($a[0]), implode('/', $b[0])]);
        $this->pathRules = $pathRules;
    }

    public function plan(string $target): MigrationPlan
    {
        $git = new Git($target);
        if (!$git->succeeds('rev-parse', '--is-inside-work-tree')) {
            throw new MigrationException(\sprintf('"%s" is not a git working tree. migrate works on a repository, so every change can be reviewed with git diff.', $target));
        }

        $paths = array_values(array_unique(array_filter(explode("\0", $git->runRaw('ls-files', '-z', '--cached', '--others', '--exclude-standard')))));
        sort($paths, \SORT_STRING);

        $changes = [];
        $composer = [];
        $removed = [];
        $manual = [];
        $roles = [];
        $commands = [];
        $leftovers = new ScanReport();
        foreach ($paths as $path) {
            $absolute = $target.'/'.$path;
            if ($this->isExcluded($path) || is_link($absolute) || !is_file($absolute)) {
                continue;
            }
            $content = (string) file_get_contents($absolute);
            $new = $content;
            $newPath = $this->rewritePath($path);

            if (!$this->isBinary($path, $content)) {
                if ('composer.json' === basename($path)) {
                    // The requirements first; the text rules then reach scripts and the
                    // rest. A file migrate cannot change safely stays as it is.
                    $composer[$newPath] = $this->composer->migrate($path, $content);
                    if (null === $composer[$newPath]['problem']) {
                        $new = $this->rewrite($path, $composer[$newPath]['content'] ?? $content);
                    }
                } else {
                    $new = $this->rewrite($path, $content);
                }
                $this->findRemoved($newPath, $content, $removed);
                $this->findManual($newPath, $content, $manual);
                $this->findRoles($content, $roles);
                foreach (self::COMMANDS as $command) {
                    if (str_contains($content, $command) && !str_contains($new, $command)) {
                        $commands[] = $newPath;
                        break;
                    }
                }
                $leftovers->addFile(self::PACKAGE);
                $this->scanner->scanContent(self::PACKAGE, $newPath, basename($newPath), $new, $leftovers);
            }

            if ($new !== $content || $newPath !== $path) {
                $changes[] = ['path' => $path, 'newPath' => $newPath, 'content' => $new === $content ? null : $new];
            }
        }
        $this->checkCollisions($target, $changes);

        $lock = $target.'/composer.lock';
        ksort($removed);
        ksort($roles);

        return new MigrationPlan(
            $target,
            $changes,
            $composer,
            is_file($lock) ? $this->composer->blockers((string) file_get_contents($lock)) : [],
            is_file($lock),
            $removed,
            $roles,
            $commands,
            $leftovers,
            $manual,
        );
    }

    /**
     * Writes the plan into the working tree. Renamed files keep their mode; emptied
     * directories are removed.
     */
    public function apply(MigrationPlan $plan): void
    {
        $writes = [];
        foreach ($plan->changes as $change) {
            $old = $plan->target.'/'.$change['path'];
            $writes[] = [
                $plan->target.'/'.$change['newPath'],
                $change['content'] ?? (string) file_get_contents($old),
                fileperms($old) & 0777,
            ];
        }
        // Remove the old files of renames first, so a rename chain (a -> b, b -> c)
        // cannot overwrite a file before it moved.
        $emptied = [];
        foreach ($plan->renames() as [$path]) {
            $this->filesystem->remove($plan->target.'/'.$path);
            $emptied[\dirname($plan->target.'/'.$path)] = true;
        }
        foreach ($writes as [$file, $content, $mode]) {
            $this->filesystem->dumpFile($file, $content);
            $this->filesystem->chmod($file, $mode);
        }

        $directories = array_keys($emptied);
        rsort($directories, \SORT_STRING);
        foreach ($directories as $directory) {
            while (\strlen($directory) > \strlen($plan->target) && is_dir($directory) && [] === array_diff((array) scandir($directory), ['.', '..'])) {
                rmdir($directory);
                $directory = \dirname($directory);
            }
        }
    }

    private function rewrite(string $path, string $content): string
    {
        try {
            return $this->text->rewrite($content);
        } catch (RebrandException $exception) {
            throw new MigrationException(\sprintf('%s: %s', $path, $exception->getMessage()), 0, $exception);
        }
    }

    /**
     * Renames every segment of a path with the text rules. A sequence of segments
     * that a path rule of the profile names is replaced as a whole instead (the
     * longest first), because a single segment such as "sonata" must only change
     * below the directory that gives it its meaning.
     */
    private function rewritePath(string $path): string
    {
        $old = explode('/', $path);
        $new = [];
        for ($i = 0, $count = \count($old); $i < $count;) {
            foreach ($this->pathRules as [$source, $target]) {
                if (\array_slice($old, $i, \count($source)) === $source) {
                    array_push($new, ...$target);
                    $i += \count($source);

                    continue 2;
                }
            }
            $renamed = $this->text->rewrite($old[$i]);
            if ('' === $renamed || str_contains($renamed, '/')) {
                throw new MigrationException(\sprintf('The rules turn "%s" of "%s" into "%s", which is not a file name.', $old[$i], $path, $renamed));
            }
            $new[] = $renamed;
            ++$i;
        }

        return implode('/', $new);
    }

    /**
     * @param list<array{path: string, newPath: string, content: ?string}> $changes
     */
    private function checkCollisions(string $target, array $changes): void
    {
        $moved = [];
        foreach ($changes as $change) {
            if ($change['path'] !== $change['newPath']) {
                $moved[$change['path']] = true;
            }
        }
        $destinations = [];
        foreach ($changes as $change) {
            $newPath = $change['newPath'];
            if (isset($destinations[$newPath])) {
                throw new MigrationException(\sprintf('"%s" and "%s" would both become "%s"; rename one of them first.', $destinations[$newPath], $change['path'], $newPath));
            }
            $destinations[$newPath] = $change['path'];
            if ($newPath !== $change['path'] && file_exists($target.'/'.$newPath) && !isset($moved[$newPath])) {
                throw new MigrationException(\sprintf('Renaming "%s" would overwrite "%s"; merge or remove one of them first.', $change['path'], $newPath));
            }
        }
    }

    /**
     * @param array<string, list<string>> $removed
     */
    private function findRemoved(string $path, string $content, array &$removed): void
    {
        foreach ($this->profile->removed as $marker => $description) {
            if (str_contains($content, $marker) && !\in_array($path, $removed[$description] ?? [], true)) {
                $removed[$description][] = $path;
            }
        }
    }

    /**
     * The manual steps of the profile whose expression matches the content before
     * the migration, which still has the old names the rules rename.
     *
     * @param array<string, list<string>> $manual
     */
    private function findManual(string $path, string $content, array &$manual): void
    {
        foreach ($this->profile->manual as $pattern => $step) {
            if (1 === preg_match($pattern, $content) && !\in_array($path, $manual[$step] ?? [], true)) {
                $manual[$step][] = $path;
            }
        }
    }

    /**
     * @param array<string, string> $roles
     */
    private function findRoles(string $content, array &$roles): void
    {
        if (preg_match_all('/(?<![A-Za-z0-9_])ROLE_SONATA_[A-Z0-9_]+/', $content, $matches) > 0) {
            foreach ($matches[0] as $role) {
                $roles[$role] = $this->text->rewrite($role);
            }
        }
    }

    private function isExcluded(string $path): bool
    {
        foreach ($this->rules->exclude as $pattern) {
            if (fnmatch($pattern, $path)) {
                return true;
            }
        }

        return false;
    }

    private function isBinary(string $path, string $content): bool
    {
        return \in_array(strtolower(pathinfo($path, \PATHINFO_EXTENSION)), $this->rules->binaryExtensions, true)
            || str_contains($content, "\0");
    }
}
