<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Migrator\Migrate;

use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;
use Vivace\Migrator\Rules\RuleSet;

/**
 * rules/migration.yaml: how the core rules apply to an application.
 */
final readonly class MigrationProfile
{
    /**
     * @param list<string>                         $drop       rule sources of the core rules that do not apply
     * @param list<string>                         $exclude    path globs relative to the application
     * @param list<string>                         $keep       names of Sonata bundles that Vivace does not take over
     * @param array<string, string>                $removed    marker => what Vivace removed
     * @param string                               $constraint constraint of the Vivace packages in composer.json
     * @param array<string, array<string, string>> $rules      kind => [source => target]: renames of bundles outside the core that move to Vivace together with it
     * @param array<string, string>                $paths      old directory sequence => new one, for paths that renaming segment by segment cannot express
     */
    public function __construct(
        public array $drop,
        public array $exclude,
        public array $keep,
        public array $removed,
        public string $constraint,
        public array $rules = [],
        public array $paths = [],
    ) {
    }

    public static function load(string $path): self
    {
        if (!is_file($path)) {
            throw new MigrationException(\sprintf('The migration profile "%s" does not exist.', $path));
        }
        try {
            $data = Yaml::parseFile($path);
        } catch (ParseException $exception) {
            throw new MigrationException(\sprintf('%s is not valid YAML: %s', $path, $exception->getMessage()), 0, $exception);
        }
        if (!\is_array($data)) {
            throw new MigrationException(\sprintf('%s must be a mapping.', $path));
        }

        $entries = $data['removed'] ?? [];
        if (!\is_array($entries)) {
            throw new MigrationException(\sprintf('%s: "removed" must map text to a description.', $path));
        }
        $removed = [];
        foreach ($entries as $marker => $description) {
            if (!\is_string($marker) || !\is_string($description) || '' === $description) {
                throw new MigrationException(\sprintf('%s: "removed" must map text to a description.', $path));
            }
            $removed[$marker] = $description;
        }
        $constraint = $data['constraint'] ?? null;
        if (!\is_string($constraint) || '' === $constraint) {
            throw new MigrationException(\sprintf('%s needs a "constraint" for the Vivace packages.', $path));
        }

        return new self(
            self::stringList($data, 'drop', $path),
            self::stringList($data, 'exclude', $path),
            self::stringList($data, 'keep', $path),
            $removed,
            $constraint,
            self::ruleMap($data, $path),
            self::pathMap($data, $path),
        );
    }

    /**
     * The Composer packages the profile's own rules rename (old name => new name);
     * composer.json gets them with the constraint of the profile, like the core packages.
     *
     * @return array<string, string>
     */
    public function composerRenames(): array
    {
        return $this->rules['composer'] ?? [];
    }

    /**
     * The core rules as they apply to an application: without the dropped rules,
     * with the additional keep entries and the exclude list of the profile, and
     * without the structural composer.json changes of the core (migrate handles
     * composer.json itself).
     */
    public function rules(RuleSet $core): RuleSet
    {
        $replacements = [];
        $dropped = [];
        foreach ($core->replacements as $kind => $rules) {
            foreach ($rules as $source => $target) {
                if (\in_array((string) $source, $this->drop, true)) {
                    $dropped[] = (string) $source;
                } else {
                    $replacements[$kind][(string) $source] = $target;
                }
            }
        }
        $unknown = array_diff($this->drop, $dropped);
        if ([] !== $unknown) {
            throw new MigrationException(\sprintf('The migration profile drops rules that do not exist: %s. Update rules/migration.yaml.', implode(', ', $unknown)));
        }

        foreach ($this->rules as $kind => $rules) {
            foreach ($rules as $source => $target) {
                $existing = $replacements[$kind][$source] ?? null;
                if (null !== $existing && $existing !== $target) {
                    throw new MigrationException(\sprintf('The migration profile maps "%s" to "%s", the core rules to "%s".', $source, $target, $existing));
                }
                $replacements[$kind][$source] = $target;
            }
        }

        foreach ($this->keep as $keep) {
            foreach ($replacements as $rules) {
                foreach (array_keys($rules) as $source) {
                    if (str_contains((string) $source, $keep)) {
                        throw new MigrationException(\sprintf('The keep entry "%s" of the migration profile is part of the rule "%s" and would block it.', $keep, $source));
                    }
                }
            }
        }

        return new RuleSet(
            $replacements,
            array_values(array_unique([...$core->keep, ...$this->keep])),
            $core->pending,
            $core->attributionFiles,
            $core->binaryExtensions,
            $this->exclude,
            $core->originalHeader,
            $core->importedHeader,
            [],
            [],
            $core->headerVariants,
            $core->newHeader,
        );
    }

    /**
     * @param array<mixed> $data
     *
     * @return array<string, string>
     */
    private static function pathMap(array $data, string $path): array
    {
        $paths = $data['paths'] ?? [];
        if (!\is_array($paths)) {
            throw new MigrationException(\sprintf('%s: "paths" must map directories to directories.', $path));
        }
        $map = [];
        foreach ($paths as $source => $target) {
            if (!\is_string($source) || !\is_string($target) || !self::isRelativePath($source) || !self::isRelativePath($target)) {
                throw new MigrationException(\sprintf('%s: "paths" must map relative paths without empty, "." or ".." segments to each other, found "%s".', $path, \is_string($source) ? $source : get_debug_type($source)));
            }
            $map[$source] = $target;
        }

        return $map;
    }

    private static function isRelativePath(string $path): bool
    {
        foreach (explode('/', $path) as $segment) {
            if (\in_array($segment, ['', '.', '..'], true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<mixed> $data
     *
     * @return array<string, array<string, string>>
     */
    private static function ruleMap(array $data, string $path): array
    {
        $rules = $data['rules'] ?? [];
        if (!\is_array($rules)) {
            throw new MigrationException(\sprintf('%s: "rules" must map rule kinds to renames.', $path));
        }
        $map = [];
        foreach ($rules as $kind => $renames) {
            if (!\is_string($kind) || !\in_array($kind, RuleSet::KINDS, true)) {
                throw new MigrationException(\sprintf('%s: unknown rule kind "%s" in "rules", expected one of %s.', $path, $kind, implode(', ', RuleSet::KINDS)));
            }
            if (!\is_array($renames)) {
                throw new MigrationException(\sprintf('%s: "rules.%s" must map names to names.', $path, $kind));
            }
            $map[$kind] = [];
            foreach ($renames as $source => $target) {
                if (!\is_string($source) || '' === $source || !\is_string($target) || '' === $target) {
                    throw new MigrationException(\sprintf('%s: "rules.%s" must map names to names.', $path, $kind));
                }
                $map[$kind][$source] = $target;
            }
        }

        return $map;
    }

    /**
     * @param array<mixed> $data
     *
     * @return list<string>
     */
    private static function stringList(array $data, string $key, string $path): array
    {
        $value = $data[$key] ?? [];
        if (!\is_array($value) || !array_is_list($value)) {
            throw new MigrationException(\sprintf('%s: "%s" must be a list of strings.', $path, $key));
        }
        $list = [];
        foreach ($value as $item) {
            if (!\is_string($item) || '' === $item) {
                throw new MigrationException(\sprintf('%s: "%s" must be a list of strings.', $path, $key));
            }
            $list[] = $item;
        }

        return $list;
    }
}
