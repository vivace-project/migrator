<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Migrator;

use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;
use Vivace\Migrator\Migrate\MigrationProfile;
use Vivace\Migrator\Rules\RuleSet;
use Vivace\Migrator\Rules\RulesException;

/**
 * The rules of Vivace Core that ship with this package: the rules that renamed the
 * Sonata packages to Vivace Core (rules/global.yaml and one file per package, listed
 * in rules/packages.yaml) and the migration profile that applies them to an
 * application (rules/migration.yaml). Every path in them is relative to the
 * directory of the package.
 */
final readonly class CoreRules
{
    public const PACKAGES = 'rules/packages.yaml';

    public const PROFILE = 'rules/migration.yaml';

    public string $directory;

    public function __construct(?string $directory = null)
    {
        $this->directory = $directory ?? \dirname(__DIR__);
    }

    /**
     * The core packages in the order of rules/packages.yaml.
     *
     * @return array<string, array{rules: string, sonata: string, vivace: string}> package => its rules file and Composer names
     */
    public function packages(): array
    {
        $path = $this->directory.'/'.self::PACKAGES;
        try {
            $data = Yaml::parseFile($path);
        } catch (ParseException $exception) {
            throw new RulesException(\sprintf('%s is not valid YAML: %s', self::PACKAGES, $exception->getMessage()), 0, $exception);
        }
        if (!\is_array($data) || [] === $data) {
            throw new RulesException(\sprintf('%s must map every core package to its rules file and Composer names.', self::PACKAGES));
        }

        $packages = [];
        foreach ($data as $name => $package) {
            $fields = [];
            foreach (['rules', 'sonata', 'vivace'] as $key) {
                $value = \is_array($package) ? ($package[$key] ?? null) : null;
                if (!\is_string($value) || '' === $value) {
                    throw new RulesException(\sprintf('%s: package "%s" needs "%s".', self::PACKAGES, $name, $key));
                }
                $fields[$key] = $value;
            }
            $packages[(string) $name] = ['rules' => $fields['rules'], 'sonata' => $fields['sonata'], 'vivace' => $fields['vivace']];
        }

        return $packages;
    }

    /**
     * @return array<string, string> package => its rules file, relative to the directory of the package
     */
    public function ruleFiles(): array
    {
        return array_map(static fn (array $package): string => $package['rules'], $this->packages());
    }

    /**
     * @return array<string, string> Sonata package => Vivace package
     */
    public function composerRenames(): array
    {
        $renames = [];
        foreach ($this->packages() as $package) {
            $renames[$package['sonata']] = $package['vivace'];
        }

        return $renames;
    }

    /**
     * The rules of Vivace Core, as they built it.
     */
    public function ruleSet(): RuleSet
    {
        return RuleSet::load($this->directory, $this->ruleFiles());
    }

    public function profile(): MigrationProfile
    {
        return MigrationProfile::load($this->directory.'/'.self::PROFILE);
    }
}
