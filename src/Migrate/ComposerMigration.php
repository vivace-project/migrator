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
 * The composer.json of an application: the six Sonata core packages become the
 * Vivace packages with the constraint of the profile, in place, in require and
 * require-dev. Only files in the format Composer writes are changed, so nothing
 * else of the file moves; for any other file the replacements are reported.
 */
final readonly class ComposerMigration
{
    private const SECTIONS = ['require', 'require-dev'];

    private const FLAGS = \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE;

    /**
     * @param array<string, string> $packages Sonata package => Vivace package
     */
    public function __construct(
        private array $packages,
        private string $constraint,
    ) {
    }

    /**
     * The packages a composer.json requires (require and require-dev); none if it
     * is not valid JSON, which migrate() reports.
     *
     * @return list<string>
     */
    public static function requires(string $content): array
    {
        try {
            $data = json_decode($content, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }
        $packages = [];
        foreach (['require', 'require-dev'] as $section) {
            $requires = \is_array($data) ? ($data[$section] ?? null) : null;
            foreach (\is_array($requires) ? $requires : [] as $package => $constraint) {
                $packages[] = (string) $package;
            }
        }

        return $packages;
    }

    /**
     * The migrated file (content null when nothing changes or the file cannot be
     * changed safely), the replacements as "section: old constraint => new
     * constraint", the Sonata packages that stay and a problem to report.
     *
     * @return array{content: ?string, replaced: list<string>, remaining: list<string>, problem: ?string}
     */
    public function migrate(string $path, string $content): array
    {
        try {
            $data = json_decode($content, false, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            return ['content' => null, 'replaced' => [], 'remaining' => [], 'problem' => \sprintf('%s is not valid JSON: %s', $path, $exception->getMessage())];
        }
        if (!$data instanceof \stdClass) {
            return ['content' => null, 'replaced' => [], 'remaining' => [], 'problem' => \sprintf('%s is not a JSON object.', $path)];
        }

        $replaced = [];
        $remaining = [];
        foreach (self::SECTIONS as $section) {
            if (!isset($data->{$section}) || !$data->{$section} instanceof \stdClass) {
                continue;
            }
            $requirements = new \stdClass();
            foreach (get_object_vars($data->{$section}) as $name => $constraint) {
                $name = (string) $name;
                if (isset($this->packages[$name])) {
                    $requirements->{$this->packages[$name]} = $this->constraint;
                    $replaced[] = \sprintf('%s: %s %s => %s %s', $section, $name, \is_string($constraint) ? $constraint : '?', $this->packages[$name], $this->constraint);
                } else {
                    $requirements->{$name} = $constraint;
                    if (str_starts_with($name, 'sonata-project/')) {
                        $remaining[] = $name;
                    }
                }
            }
            $data->{$section} = $requirements;
        }
        sort($remaining);

        if ([] === $replaced) {
            return ['content' => null, 'replaced' => [], 'remaining' => $remaining, 'problem' => null];
        }

        $original = json_decode($content, false, 512, \JSON_THROW_ON_ERROR);
        if (json_encode($original, self::FLAGS)."\n" !== str_replace("\r\n", "\n", $content)) {
            return ['content' => null, 'replaced' => $replaced, 'remaining' => $remaining, 'problem' => \sprintf('%s is not formatted the way Composer writes it, so migrate leaves it alone; make the replacements below by hand or with composer require/remove.', $path)];
        }

        return ['content' => json_encode($data, self::FLAGS)."\n", 'replaced' => $replaced, 'remaining' => $remaining, 'problem' => null];
    }

    /**
     * Sonata packages in composer.lock that require one of the replaced packages:
     * they cannot be installed next to Vivace.
     *
     * @return array<string, list<string>> package => the Sonata core packages it requires
     */
    public function blockers(string $lock): array
    {
        try {
            $data = json_decode($lock, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }
        if (!\is_array($data)) {
            return [];
        }

        $blockers = [];
        foreach (['packages', 'packages-dev'] as $list) {
            foreach (\is_array($data[$list] ?? null) ? $data[$list] : [] as $package) {
                $name = \is_array($package) && \is_string($package['name'] ?? null) ? $package['name'] : null;
                if (null === $name || isset($this->packages[$name]) || !\is_array($package['require'] ?? null)) {
                    continue;
                }
                $needs = array_values(array_intersect(array_keys($package['require']), array_keys($this->packages)));
                if ([] !== $needs) {
                    sort($needs);
                    $blockers[$name] = $needs;
                }
            }
        }
        ksort($blockers);

        return $blockers;
    }
}
