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
        $profile = MigrationProfile::load($root.'/rules/migration.yaml')->forApplication(['byteworks/sonata-theme-bundle']);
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

    public function testTheRepositoryProfileMigratesTheAuditBundle(): void
    {
        $root = \dirname(__DIR__, 2);
        // also an application that already requires the new package and still has old names
        $profile = MigrationProfile::load($root.'/rules/migration.yaml')->forApplication(['vivace-project/audit-bundle']);
        $text = TextRewriter::fromRules($profile->rules((new CoreRules())->ruleSet()));

        self::assertSame(['byteworks/audit-bundle' => 'vivace-project/audit-bundle'], $profile->composerRenames());
        self::assertSame("Vivace\\AuditBundle\\VivaceAuditBundle::class => ['all' => true],", $text->rewrite("Byteworks\\AuditBundle\\AuditBundle::class => ['all' => true],"));
        self::assertSame('use Vivace\\AuditBundle\\Model\\AuditInterface;', $text->rewrite('use Byteworks\\AuditBundle\\Model\\AuditInterface;'));
        self::assertSame("{% include '@VivaceAudit/show_data.html.twig' %}", $text->rewrite("{% include '@Audit/show_data.html.twig' %}"));
        self::assertSame('@AuditLog/list.html.twig', $text->rewrite('@AuditLog/list.html.twig'));

        $steps = static fn (string $content): array => array_values(array_filter($profile->manual, static fn (string $pattern): bool => 1 === preg_match($pattern, $content), \ARRAY_FILTER_USE_KEY));
        self::assertCount(1, $steps("bin/console audit:archive --dry-run\n"));
        self::assertSame([], $steps("bin/console vivace:audit:archive --dry-run\n"));
        self::assertCount(1, $steps("audit: ~\n"));
        self::assertCount(1, $steps("\$container->extension('audit', []);\n"));
        self::assertSame([], $steps("vivace_audit:\n    admin: false\n"));
        self::assertCount(1, $steps("use Byteworks\\AuditBundle\\AuditBundle;\n"));
        self::assertCount(1, $steps("    App\\Admin\\Log:\n        class: Byteworks\\AuditBundle\\Admin\\AuditEntryAdmin\n"));
    }

    public function testABundleOutsideTheCoreAppliesOnlyToAnApplicationThatRequiresIt(): void
    {
        $base = MigrationProfile::load(\dirname(__DIR__, 2).'/rules/migration.yaml');
        $profile = $base->forApplication(['symfony/framework-bundle']);
        $text = TextRewriter::fromRules($profile->rules((new CoreRules())->ruleSet()));

        self::assertSame([], $profile->composerRenames());
        self::assertSame([], $profile->paths);
        self::assertSame($base->manual, $profile->manual);
        self::assertSame("{% include '@Audit/entry.html.twig' %}", $text->rewrite("{% include '@Audit/entry.html.twig' %}"));
    }

    public function testAllBundlesFitTheCoreRulesTogether(): void
    {
        $profile = MigrationProfile::load(\dirname(__DIR__, 2).'/rules/migration.yaml');
        $all = $profile->forApplication(array_keys($profile->bundles));

        TextRewriter::fromRules($all->rules((new CoreRules())->ruleSet()));

        self::assertCount(\count($profile->bundles), $all->composerRenames());
    }

    public function testAManualStepNeedsAValidExpression(): void
    {
        $this->expectProfileError("constraint: '^1.0'\nbundles:\n  acme/old-bundle:\n    package: acme/new-bundle\n    manual:\n      'audit:archive': 'Rename it.'\n", 'is not a valid regular expression with delimiters');
    }

    public function testABundleNeedsItsNewPackage(): void
    {
        $this->expectProfileError("constraint: '^1.0'\nbundles:\n  acme/old-bundle:\n    rules: {}\n", '"bundles.acme/old-bundle" needs the Composer name of its new "package"');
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

    private function expectProfileError(string $yaml, string $message): void
    {
        $file = tempnam(sys_get_temp_dir(), 'profile');
        file_put_contents($file, $yaml);

        try {
            $this->expectException(MigrationException::class);
            $this->expectExceptionMessage($message);

            MigrationProfile::load($file);
        } finally {
            unlink($file);
        }
    }
}
