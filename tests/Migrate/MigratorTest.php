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
use Symfony\Component\Filesystem\Filesystem;
use Vivace\Migrator\Git\Git;
use Vivace\Migrator\Migrate\ComposerMigration;
use Vivace\Migrator\Migrate\MigrationException;
use Vivace\Migrator\Migrate\MigrationProfile;
use Vivace\Migrator\Migrate\Migrator;
use Vivace\Migrator\Tests\Support\TemporaryDirectory;
use Vivace\Migrator\Tests\Support\TestRules;

final class MigratorTest extends TestCase
{
    private const COMPOSER = <<<'JSON'
        {
            "name": "acme/app",
            "require": {
                "php": ">=8.2",
                "sonata-project/example": "^4.2",
                "sonata-project/other-bundle": "^2.0"
            },
            "scripts": {
                "acl": "bin/console sonata:admin:setup-acl"
            }
        }

        JSON;

    private TemporaryDirectory $fixture;

    private Filesystem $filesystem;

    private Git $app;

    protected function setUp(): void
    {
        $this->fixture = new TemporaryDirectory();
        $this->filesystem = new Filesystem();
        $this->app = (new Git($this->fixture->path('app')))->withEnv([
            'GIT_AUTHOR_NAME' => 'App', 'GIT_AUTHOR_EMAIL' => 'app@example.com',
            'GIT_COMMITTER_NAME' => 'App', 'GIT_COMMITTER_EMAIL' => 'app@example.com',
        ]);
    }

    protected function tearDown(): void
    {
        $this->fixture->remove();
    }

    public function testContentPathsAndComposerAreMigratedAndASecondRunChangesNothing(): void
    {
        $this->createApp([
            'composer.json' => self::COMPOSER,
            'config/packages/sonata_example.yaml' => "sonata_example:\n    title: Shop\nsonata_other:\n    enabled: true\n",
            'src/Admin/ProductAdmin.php' => "<?php\n\nuse Sonata\\Example\\Admin\\AbstractAdmin;\nuse Sonata\\OtherBundle\\Thing;\n",
            'templates/bundles/SonataExampleBundle/layout.html.twig' => "{% extends '@!SonataExample/layout.html.twig' %}\n<div class=\"sonata-ba-list\"></div>\n",
            'bin/sonata-tool' => "#!/bin/sh\nbin/console sonata:admin:setup-acl\n",
            'public/sonata-logo.png' => "\x89PNG\0sonata_example",
            'vendor/x.php' => 'sonata_example',
            'composer.lock' => '{"packages": []}',
        ]);
        chmod($this->fixture->path('app/bin/sonata-tool'), 0755);
        $this->app->run('add', '--all', '--force');
        $this->app->run('commit', '--quiet', '-m', 'Sonata application');
        $migrator = $this->migrator();

        $plan = $migrator->plan($this->fixture->path('app'));

        self::assertSame([
            ['bin/sonata-tool', 'bin/vivace-tool'],
            ['config/packages/sonata_example.yaml', 'config/packages/vivace_example.yaml'],
            ['public/sonata-logo.png', 'public/vivace-logo.png'],
            ['templates/bundles/SonataExampleBundle/layout.html.twig', 'templates/bundles/VivaceExampleBundle/layout.html.twig'],
        ], $plan->renames());
        self::assertSame(['require: sonata-project/example ^4.2 => vivace-project/example ^1.0'], $plan->composer['composer.json']['replaced']);
        self::assertSame(['sonata-project/other-bundle'], $plan->composer['composer.json']['remaining']);
        self::assertSame(['bin/vivace-tool', 'composer.json'], $plan->commands);

        $migrator->apply($plan);

        $app = $this->fixture->path('app');
        self::assertSame(str_replace(['sonata-project/example": "^4.2', 'sonata:admin:'], ['vivace-project/example": "^1.0', 'vivace:admin:'], self::COMPOSER), file_get_contents($app.'/composer.json'));
        self::assertSame("vivace_example:\n    title: Shop\nsonata_other:\n    enabled: true\n", file_get_contents($app.'/config/packages/vivace_example.yaml'));
        self::assertSame("<?php\n\nuse Vivace\\Example\\Admin\\AbstractAdmin;\nuse Sonata\\OtherBundle\\Thing;\n", file_get_contents($app.'/src/Admin/ProductAdmin.php'));
        self::assertSame("{% extends '@!VivaceExample/layout.html.twig' %}\n<div class=\"vivace-ba-list\"></div>\n", file_get_contents($app.'/templates/bundles/VivaceExampleBundle/layout.html.twig'));
        self::assertDirectoryDoesNotExist($app.'/templates/bundles/SonataExampleBundle');
        self::assertSame("\x89PNG\0sonata_example", file_get_contents($app.'/public/vivace-logo.png'));
        self::assertSame(0755, fileperms($app.'/bin/vivace-tool') & 0777);
        self::assertSame('sonata_example', file_get_contents($app.'/vendor/x.php'));

        $this->app->run('add', '--all', '--force');
        $this->app->run('commit', '--quiet', '-m', 'Migrate to Vivace');
        self::assertTrue($migrator->plan($app)->isEmpty());
    }

    public function testRemovedIntegrationsRolesAndLeftoversAreReported(): void
    {
        $this->createApp([
            'config/blocks.yaml' => "blocks:\n    sonata.page.block.container: ~\n",
            'config/security.yaml' => "roles: [ROLE_SONATA_ADMIN, ROLE_SONATA_OTHER_EDIT]\n",
            'src/Thing.php' => "<?php\n// sonata_other and sonata_unknown\n",
        ]);

        $plan = $this->migrator()->plan($this->fixture->path('app'));

        self::assertSame(['Page integration removed' => ['config/blocks.yaml']], $plan->removed);
        self::assertSame(['ROLE_SONATA_ADMIN' => 'ROLE_VIVACE_ADMIN', 'ROLE_SONATA_OTHER_EDIT' => 'ROLE_SONATA_OTHER_EDIT'], $plan->roles);
        self::assertArrayHasKey('sonata_other', $plan->leftovers->tokens('keep'));
        self::assertArrayHasKey('sonata_unknown', $plan->leftovers->tokens('uncovered'));
    }

    public function testAComposerFileInAnotherFormatIsOnlyReported(): void
    {
        $composer = "{\n  \"require\": {\n    \"sonata-project/example\": \"^4.2\"\n  },\n  \"scripts\": {\"acl\": \"sonata:admin:setup-acl\"}\n}\n";
        $this->createApp(['composer.json' => $composer]);

        $plan = $this->migrator()->plan($this->fixture->path('app'));

        self::assertTrue($plan->isEmpty());
        self::assertStringContainsString('not formatted the way Composer writes it', (string) $plan->composer['composer.json']['problem']);
        self::assertSame(['require: sonata-project/example ^4.2 => vivace-project/example ^1.0'], $plan->composer['composer.json']['replaced']);
    }

    public function testARenameOntoAnExistingFileIsRefused(): void
    {
        $this->createApp(['config/sonata_example.yaml' => "a\n", 'config/vivace_example.yaml' => "b\n"]);

        $this->expectException(MigrationException::class);
        $this->expectExceptionMessage('would overwrite "config/vivace_example.yaml"');

        $this->migrator()->plan($this->fixture->path('app'));
    }

    public function testAPathRuleRenamesASequenceOfDirectoriesAsAWhole(): void
    {
        $this->createApp([
            'templates/bundles/AcmeThemeBundle/sonata/SonataExample/list.html.twig' => "list\n",
            'templates/sonata/page.html.twig' => "page\n",
        ]);
        $profile = new MigrationProfile([], [], [], [], '^1.0', [], ['AcmeThemeBundle/sonata' => 'AcmeThemeBundle/vivace']);
        $migrator = new Migrator(TestRules::create(['identifiers' => ['SonataExample' => 'VivaceExample']]), $profile, []);

        $plan = $migrator->plan($this->fixture->path('app'));

        self::assertSame([
            ['templates/bundles/AcmeThemeBundle/sonata/SonataExample/list.html.twig', 'templates/bundles/AcmeThemeBundle/vivace/VivaceExample/list.html.twig'],
        ], $plan->renames());
    }

    public function testPackagesOfTheProfilesOwnRulesAreReplacedInComposerJson(): void
    {
        $this->createApp(['composer.json' => "{\n    \"require\": {\n        \"acme/sonata-theme\": \"^2.0\",\n        \"sonata-project/example\": \"^4.2\"\n    }\n}\n"]);
        $profile = new MigrationProfile([], ['composer.lock'], [], [], '^1.0', ['composer' => ['acme/sonata-theme' => 'vivace-project/theme']]);
        $migrator = new Migrator(
            $profile->rules(TestRules::create(['composer' => ['sonata-project/example' => 'vivace-project/example']])),
            $profile,
            ['sonata-project/example' => 'vivace-project/example'],
        );

        $plan = $migrator->plan($this->fixture->path('app'));

        self::assertSame([
            'require: acme/sonata-theme ^2.0 => vivace-project/theme ^1.0',
            'require: sonata-project/example ^4.2 => vivace-project/example ^1.0',
        ], $plan->composer['composer.json']['replaced']);
    }

    public function testComposerLockShowsSonataPackagesThatNeedTheCorePackages(): void
    {
        $composer = new ComposerMigration(['sonata-project/example' => 'vivace-project/example'], '^1.0');

        self::assertSame(['sonata-project/needs-example' => ['sonata-project/example']], $composer->blockers(json_encode([
            'packages' => [
                ['name' => 'sonata-project/example', 'require' => ['php' => '^8.2']],
                ['name' => 'sonata-project/needs-example', 'require' => ['sonata-project/example' => '^4.0']],
                ['name' => 'sonata-project/independent', 'require' => ['php' => '^8.2']],
            ],
            'packages-dev' => [],
        ], \JSON_THROW_ON_ERROR)));
    }

    private function migrator(): Migrator
    {
        $profile = new MigrationProfile(
            ['sonata_'],
            ['vendor/**', 'composer.lock'],
            ['sonata_other', 'ROLE_SONATA_OTHER', 'Sonata\OtherBundle'],
            ['sonata.page.' => 'Page integration removed'],
            '^1.0',
        );
        $rules = $profile->rules(TestRules::create([
            'namespaces' => ['Sonata\Example\\' => 'Vivace\Example\\'],
            'classes' => ['SonataExampleBundle' => 'VivaceExampleBundle'],
            'composer' => ['sonata-project/example' => 'vivace-project/example'],
            'identifiers' => ['sonata_example' => 'vivace_example', 'ROLE_SONATA_ADMIN' => 'ROLE_VIVACE_ADMIN'],
            'prefixes' => ['sonata:admin:' => 'vivace:admin:', 'sonata_' => 'vivace_'],
            'twig_namespaces' => ['@SonataExample' => '@VivaceExample'],
            'frontend_prefixes' => ['sonata-' => 'vivace-'],
        ]));

        return new Migrator($rules, $profile, ['sonata-project/example' => 'vivace-project/example']);
    }

    /**
     * @param array<string, string> $files
     */
    private function createApp(array $files): void
    {
        foreach ($files as $path => $content) {
            $this->filesystem->dumpFile($this->fixture->path('app/'.$path), $content);
        }
        $this->app->run('init', '--quiet', '--initial-branch=main');
    }
}
