<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Migrator\Tests\Migrate;

use PHPUnit\Framework\TestCase;
use Vivace\Migrator\CoreRules;
use Vivace\Migrator\Migrate\MigrationException;
use Vivace\Migrator\Migrate\MigrationProfile;
use Vivace\Migrator\Rebrand\TextRewriter;
use Vivace\Migrator\Tests\Support\TestRules;

final class MigrationProfileTest extends TestCase
{
    public function testTheRepositoryProfileFitsTheRepositoryRules(): void
    {
        $root = \dirname(__DIR__, 2);
        $core = (new CoreRules())->ruleSet();
        $profile = MigrationProfile::load($root.'/rules/migration.yaml');

        $rules = $profile->rules($core);

        $sources = array_merge(...array_values(array_map('array_keys', $rules->replacements)));
        foreach ($profile->drop as $dropped) {
            self::assertNotContains($dropped, $sources);
        }
        self::assertContains('sonata_admin', $sources);
        self::assertSame($profile->exclude, $rules->exclude);
        self::assertSame([], $rules->composerRemove);
        foreach ([...$core->keep, ...$profile->keep] as $keep) {
            self::assertContains($keep, $rules->keep);
        }
        self::assertSame('^1.0', $profile->constraint);

        // The public names stay covered without the catch-alls.
        $text = TextRewriter::fromRules($rules);
        self::assertSame("document.addEventListener('vivace.add_element')", $text->rewrite("document.addEventListener('sonata.add_element')"));
        self::assertSame('{% block vivace_head_title %}', $text->rewrite('{% block sonata_head_title %}'));
        self::assertSame('sonata.media.provider.image, sonata_user, ROLE_SONATA_USER_ADMIN', $text->rewrite('sonata.media.provider.image, sonata_user, ROLE_SONATA_USER_ADMIN'));
    }

    public function testTheRepositoryProfileMigratesTheThemeBundle(): void
    {
        $root = \dirname(__DIR__, 2);
        $profile = MigrationProfile::load($root.'/rules/migration.yaml');
        $text = TextRewriter::fromRules($profile->rules((new CoreRules())->ruleSet()));

        self::assertSame(['byteworks/sonata-theme-bundle' => 'vivace-project/adminlte-theme-bundle'], $profile->composerRenames());
        self::assertSame('vivace_adminlte_theme:', $text->rewrite('byteworks_sonata_theme:'));
        self::assertSame("path('vivace_adminlte_theme_colors')", $text->rewrite("path('byteworks_sonata_theme_colors')"));
        self::assertSame('Vivace\AdminlteThemeBundle\VivaceAdminlteThemeBundle::class', $text->rewrite('Byteworks\SonataThemeBundle\ByteworksSonataThemeBundle::class'));
        self::assertSame("{% extends '@VivaceAdminlteTheme/vivace/VivaceAdmin/CRUD/base_list.html.twig' %}", $text->rewrite("{% extends '@ByteworksSonataTheme/sonata/SonataAdmin/CRUD/base_list.html.twig' %}"));
        self::assertSame("{{ include('@VivaceAdminlteTheme/meta.html.twig') }}", $text->rewrite("{{ include('@ByteworksSonataTheme/sonata_meta.html.twig') }}"));
        self::assertSame('/bundles/vivaceadminltetheme/custom-colors.css', $text->rewrite('/bundles/byteworkssonatatheme/custom-colors.css'));
        self::assertSame(['ByteworksSonataThemeBundle/sonata' => 'VivaceAdminlteThemeBundle/vivace'], $profile->paths);
    }

    public function testOwnRulesAreAddedToTheCoreRules(): void
    {
        $profile = new MigrationProfile([], [], [], [], '^1.0', ['classes' => ['AcmeSonataBundle' => 'AcmeVivaceBundle']]);

        $rules = $profile->rules(TestRules::create(['classes' => ['SonataExampleBundle' => 'VivaceExampleBundle']]));

        self::assertSame(['SonataExampleBundle' => 'VivaceExampleBundle', 'AcmeSonataBundle' => 'AcmeVivaceBundle'], $rules->replacements['classes']);
    }

    public function testAnOwnRuleThatContradictsTheCoreRulesIsRejected(): void
    {
        $profile = new MigrationProfile([], [], [], [], '^1.0', ['classes' => ['SonataExampleBundle' => 'OtherBundle']]);

        $this->expectException(MigrationException::class);
        $this->expectExceptionMessage('maps "SonataExampleBundle" to "OtherBundle", the core rules to "VivaceExampleBundle"');

        $profile->rules(TestRules::create(['classes' => ['SonataExampleBundle' => 'VivaceExampleBundle']]));
    }

    public function testAPathRuleWithAnEmptySegmentIsRejected(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'profile');
        file_put_contents($file, "constraint: '^1.0'\npaths:\n  'AcmeThemeBundle//sonata': AcmeThemeBundle/vivace\n");

        try {
            $this->expectException(MigrationException::class);
            $this->expectExceptionMessage('"paths" must map relative paths');

            MigrationProfile::load($file);
        } finally {
            unlink($file);
        }
    }

    public function testAnUnknownRuleKindIsRejected(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'profile');
        file_put_contents($file, "constraint: '^1.0'\nrules:\n  words:\n    a: b\n");

        try {
            $this->expectException(MigrationException::class);
            $this->expectExceptionMessage('unknown rule kind "words"');

            MigrationProfile::load($file);
        } finally {
            unlink($file);
        }
    }

    public function testDroppingARuleThatDoesNotExistIsRejected(): void
    {
        $profile = new MigrationProfile(['sonata_', 'missing_'], [], [], [], '^1.0');

        $this->expectException(MigrationException::class);
        $this->expectExceptionMessage('drops rules that do not exist: missing_');

        $profile->rules(TestRules::create(['prefixes' => ['sonata_' => 'vivace_']]));
    }

    public function testAKeepEntryThatWouldBlockARuleIsRejected(): void
    {
        $profile = new MigrationProfile([], [], ['sonata_page'], [], '^1.0');

        $this->expectException(MigrationException::class);
        $this->expectExceptionMessage('"sonata_page" of the migration profile is part of the rule "sonata_page_content"');

        $profile->rules(TestRules::create(['identifiers' => ['sonata_page_content' => 'vivace_page_content']]));
    }
}
