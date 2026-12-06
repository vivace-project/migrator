<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Migrator\Rules;

use Symfony\Component\Yaml\Yaml;

/**
 * All rebranding rules: global settings plus the renames owned by each package.
 * Owned renames apply to all packages, see doc/RULES.md.
 */
final readonly class RuleSet
{
    public const KINDS = [
        'namespaces',
        'classes',
        'composer',
        'identifiers',
        'prefixes',
        'twig_namespaces',
        'translation_domains',
        'asset_paths',
        'frontend_prefixes',
    ];

    /**
     * @param array<string, array<string, string>>            $replacements     kind => [source => target]
     * @param list<string>                                    $keep
     * @param list<string>                                    $pending
     * @param list<string>                                    $attributionFiles file name globs
     * @param list<string>                                    $binaryExtensions
     * @param list<string>                                    $exclude          path globs relative to a package
     * @param list<string>                                    $composerRemove   packages removed from every composer.json
     * @param array<string, list<string>>                     $dropConstraints  package glob => constraint alternatives to drop
     * @param list<array{original: string, imported: string}> $headerVariants   the header in the comment syntax of other file types
     * @param string                                          $newHeader        the header of new Vivace files (rules/headers/new.txt)
     */
    public function __construct(
        public array $replacements,
        public array $keep,
        public array $pending,
        public array $attributionFiles,
        public array $binaryExtensions,
        public array $exclude,
        public string $originalHeader,
        public string $importedHeader = '',
        public array $composerRemove = [],
        public array $dropConstraints = [],
        public array $headerVariants = [],
        public string $newHeader = '',
    ) {
    }

    /**
     * Every original header with its imported counterpart: the PHP header first,
     * then the variants.
     *
     * @return list<array{original: string, imported: string}>
     */
    public function headerPairs(): array
    {
        return [['original' => $this->originalHeader, 'imported' => $this->importedHeader], ...$this->headerVariants];
    }

    /**
     * @param array<string, string> $packageRules package name => its rules file, relative to $root
     */
    public static function load(string $root, array $packageRules): self
    {
        $global = self::parse($root.'/rules/global.yaml');

        $replacements = array_fill_keys(self::KINDS, []);
        $targets = [];
        $keep = self::stringList($global, 'keep', 'rules/global.yaml');
        $pending = self::stringList($global, 'pending', 'rules/global.yaml');

        foreach ($packageRules as $name => $file) {
            $name = (string) $name;
            $data = self::parse($root.'/'.$file);

            if (($data['package'] ?? null) !== $name) {
                throw new RulesException(\sprintf('%s must declare "package: %s".', $file, $name));
            }

            foreach (self::KINDS as $kind) {
                $map = $data[$kind] ?? [];
                if (!\is_array($map)) {
                    throw new RulesException(\sprintf('%s: "%s" must be a map.', $file, $kind));
                }

                foreach ($map as $source => $target) {
                    $source = (string) $source;
                    if (!\is_string($target) || '' === $source || '' === $target) {
                        throw new RulesException(\sprintf('%s: %s entries must map a non-empty string to a non-empty string.', $file, $kind));
                    }
                    if (str_contains($target, $source)) {
                        throw new RulesException(\sprintf('%s: target "%s" contains its source "%s"; the rule would not be idempotent.', $file, $target, $source));
                    }
                    if (isset($targets[$source]) && $targets[$source][0] !== $target) {
                        throw new RulesException(\sprintf('"%s" is mapped to "%s" in %s and to "%s" in %s.', $source, $targets[$source][0], $targets[$source][1], $target, $file));
                    }

                    $targets[$source] = [$target, $file];
                    $replacements[$kind][$source] = $target;
                }
            }

            array_push($keep, ...self::stringList($data, 'keep', $file));
            array_push($pending, ...self::stringList($data, 'pending', $file));
        }

        $composer = $global['composer'] ?? [];
        if (!\is_array($composer)) {
            throw new RulesException('rules/global.yaml: "composer" must be a map.');
        }

        return new self(
            $replacements,
            array_values(array_unique($keep)),
            array_values(array_unique($pending)),
            self::stringList($global, 'attribution_files', 'rules/global.yaml'),
            array_map(strtolower(...), self::stringList($global, 'binary_extensions', 'rules/global.yaml')),
            self::stringList($global, 'exclude', 'rules/global.yaml'),
            self::header($root, $global, 'original'),
            self::header($root, $global, 'imported'),
            self::stringList($composer, 'remove', 'rules/global.yaml composer'),
            self::dropConstraints($composer),
            self::headerVariants($root, $global),
            self::header($root, $global, 'new'),
        );
    }

    /**
     * Every rule source, longest first, so that more specific rules win.
     *
     * @return list<string>
     */
    public function sources(): array
    {
        $sources = [];
        foreach ($this->replacements as $map) {
            foreach (array_keys($map) as $source) {
                $sources[] = (string) $source;
            }
        }
        $sources = array_values(array_unique($sources));
        usort($sources, static fn (string $a, string $b): int => [\strlen($b), $a] <=> [\strlen($a), $b]);

        return $sources;
    }

    public function isAttributionFile(string $fileName): bool
    {
        foreach ($this->attributionFiles as $pattern) {
            if (fnmatch($pattern, $fileName)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<mixed> $global
     *
     * @return list<array{original: string, imported: string}>
     */
    private static function headerVariants(string $root, array $global): array
    {
        $variants = \is_array($global['headers'] ?? null) ? ($global['headers']['variants'] ?? []) : [];
        if (!\is_array($variants) || !array_is_list($variants)) {
            throw new RulesException('rules/global.yaml: headers.variants must be a list.');
        }

        $pairs = [];
        foreach ($variants as $index => $variant) {
            if (!\is_array($variant)) {
                throw new RulesException(\sprintf('rules/global.yaml: headers.variants.%d must be a map with original and imported.', $index));
            }
            $headers = [];
            foreach (['original', 'imported'] as $key) {
                $path = $variant[$key] ?? null;
                if (!\is_string($path) || !is_file($root.'/'.$path)) {
                    throw new RulesException(\sprintf('rules/global.yaml: headers.variants.%d.%s must point to an existing file.', $index, $key));
                }
                $headers[$key] = (string) file_get_contents($root.'/'.$path);
            }
            $pairs[] = ['original' => $headers['original'], 'imported' => $headers['imported']];
        }

        return $pairs;
    }

    /**
     * @param array<mixed> $global
     */
    private static function header(string $root, array $global, string $key): string
    {
        $headers = $global['headers'] ?? [];
        $path = \is_array($headers) && \is_string($headers[$key] ?? null) ? $headers[$key] : null;
        if (null === $path || !is_file($root.'/'.$path)) {
            throw new RulesException(\sprintf('rules/global.yaml: headers.%s must point to an existing file.', $key));
        }

        return (string) file_get_contents($root.'/'.$path);
    }

    /**
     * @param array<mixed> $composer
     *
     * @return array<string, list<string>>
     */
    private static function dropConstraints(array $composer): array
    {
        $map = $composer['drop_constraints'] ?? [];
        if (!\is_array($map)) {
            throw new RulesException('rules/global.yaml: composer.drop_constraints must be a map of package globs to lists.');
        }

        $result = [];
        foreach ($map as $glob => $constraints) {
            $glob = (string) $glob;
            if ('' === $glob || !\is_array($constraints)) {
                throw new RulesException('rules/global.yaml: composer.drop_constraints must be a map of package globs to lists.');
            }
            $result[$glob] = self::stringList(['list' => $constraints], 'list', 'rules/global.yaml composer.drop_constraints.'.$glob);
        }
        ksort($result, \SORT_STRING);

        return $result;
    }

    /**
     * @return array<mixed>
     */
    private static function parse(string $path): array
    {
        if (!is_file($path)) {
            throw new RulesException(\sprintf('Rule file "%s" does not exist.', $path));
        }
        $data = Yaml::parseFile($path);
        if (!\is_array($data)) {
            throw new RulesException(\sprintf('Rule file "%s" must contain a map.', $path));
        }

        return $data;
    }

    /**
     * @param array<mixed> $data
     *
     * @return list<string>
     */
    private static function stringList(array $data, string $key, string $file): array
    {
        $value = $data[$key] ?? [];
        if (!\is_array($value) || !array_is_list($value)) {
            throw new RulesException(\sprintf('%s: "%s" must be a list.', $file, $key));
        }
        $list = [];
        foreach ($value as $item) {
            if (!\is_string($item) || '' === $item) {
                throw new RulesException(\sprintf('%s: "%s" must only contain non-empty strings.', $file, $key));
            }
            $list[] = $item;
        }

        return $list;
    }
}
