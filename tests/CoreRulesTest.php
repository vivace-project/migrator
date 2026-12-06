<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Migrator\Tests;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Vivace\Migrator\CoreRules;
use Vivace\Migrator\Rules\RulesException;
use Vivace\Migrator\Tests\Support\TemporaryDirectory;

final class CoreRulesTest extends TestCase
{
    public function testEveryCorePackageHasItsRulesAndComposerNames(): void
    {
        $rules = new CoreRules();
        $packages = $rules->packages();

        self::assertSame(['admin-bundle', 'admin-orm-bundle', 'block-bundle', 'exporter', 'form-extensions', 'twig-extensions'], array_keys($packages));
        foreach ($packages as $package) {
            self::assertFileExists($rules->directory.'/'.$package['rules']);
            self::assertStringStartsWith('sonata-project/', $package['sonata']);
            self::assertStringStartsWith('vivace-project/', $package['vivace']);
        }
        self::assertSame('vivace-project/admin-orm-bundle', $rules->composerRenames()['sonata-project/doctrine-orm-admin-bundle']);
        self::assertSame('rules/exporter.yaml', $rules->ruleFiles()['exporter']);
    }

    public function testTheRulesAndTheProfileOfThePackageFitTogether(): void
    {
        $rules = new CoreRules();
        $core = $rules->ruleSet();
        $profile = $rules->profile();
        $migration = $profile->forApplication(array_keys($profile->bundles))->rules($core);

        self::assertSame('Vivace\\AdminBundle\\', $core->replacements['namespaces']['Sonata\\AdminBundle\\']);
        self::assertStringContainsString('Sonata Project', $core->originalHeader);
        self::assertNotEmpty($migration->replacements['namespaces']);
    }

    public function testAPackageWithoutAComposerNameIsRejected(): void
    {
        $directory = new TemporaryDirectory();
        try {
            (new Filesystem())->dumpFile($directory->path(CoreRules::PACKAGES), "exporter:\n  rules: rules/exporter.yaml\n  sonata: sonata-project/exporter\n");

            $this->expectException(RulesException::class);
            $this->expectExceptionMessage('package "exporter" needs "vivace"');
            (new CoreRules($directory->path()))->packages();
        } finally {
            $directory->remove();
        }
    }
}
