<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Migrator\Tests\Command;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Vivace\Migrator\Command\MigrateCommand;
use Vivace\Migrator\Git\Git;
use Vivace\Migrator\Tests\Support\TemporaryDirectory;

/**
 * The migration of a small Sonata application with the rules of this package.
 */
final class MigrateCommandTest extends TestCase
{
    private TemporaryDirectory $directory;

    private Git $app;

    protected function setUp(): void
    {
        $this->directory = new TemporaryDirectory();
        $files = [
            'composer.json' => "{\n    \"require\": {\n        \"php\": \"^8.2\",\n        \"sonata-project/admin-bundle\": \"^4.30\",\n        \"sonata-project/doctrine-orm-admin-bundle\": \"^4.18\",\n        \"symfony/framework-bundle\": \"^6.4\"\n    }\n}\n",
            'src/Admin/OrderAdmin.php' => "<?php\n\nnamespace App\\Admin;\n\nuse Sonata\\AdminBundle\\Admin\\AbstractAdmin;\n\nfinal class OrderAdmin extends AbstractAdmin\n{\n}\n",
            'config/packages/sonata_admin.yaml' => "sonata_admin:\n    title: Shop\n",
            'templates/bundles/SonataAdminBundle/standard_layout.html.twig' => "{% extends '@!SonataAdmin/standard_layout.html.twig' %}\n",
        ];
        foreach ($files as $path => $content) {
            (new Filesystem())->dumpFile($this->directory->path('app/'.$path), $content);
        }
        $this->app = (new Git($this->directory->path('app')))->withEnv([
            'GIT_AUTHOR_NAME' => 'Test', 'GIT_AUTHOR_EMAIL' => 'test@example.com',
            'GIT_COMMITTER_NAME' => 'Test', 'GIT_COMMITTER_EMAIL' => 'test@example.com',
        ]);
        $this->app->run('init', '--quiet', '--initial-branch=main');
        $this->app->run('add', '--all');
        $this->app->run('commit', '--quiet', '-m', 'Sonata application');
    }

    protected function tearDown(): void
    {
        $this->directory->remove();
    }

    public function testADryRunReportsTheChangesWithoutMakingThem(): void
    {
        $tester = $this->execute(['--dry-run' => true]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('config/packages/sonata_admin.yaml` → `config/packages/vivace_admin.yaml', $tester->getDisplay());
        self::assertStringContainsString('sonata-project/admin-bundle ^4.30 => vivace-project/admin-bundle ^1.0', $tester->getDisplay());
        self::assertSame('', $this->app->run('status', '--porcelain'));
    }

    public function testTheApplicationIsMigratedOnceAndASecondRunChangesNothing(): void
    {
        $app = $this->directory->path('app');
        self::assertSame(0, $this->execute()->getStatusCode());

        $composer = (string) file_get_contents($app.'/composer.json');
        self::assertStringContainsString('"vivace-project/admin-bundle": "^1.0"', $composer);
        self::assertStringContainsString('"vivace-project/admin-orm-bundle": "^1.0"', $composer);
        self::assertStringContainsString('"symfony/framework-bundle": "^6.4"', $composer);
        self::assertStringContainsString('use Vivace\\AdminBundle\\Admin\\AbstractAdmin;', (string) file_get_contents($app.'/src/Admin/OrderAdmin.php'));
        self::assertSame("vivace_admin:\n    title: Shop\n", file_get_contents($app.'/config/packages/vivace_admin.yaml'));
        self::assertFileDoesNotExist($app.'/config/packages/sonata_admin.yaml');
        self::assertSame("{% extends '@!VivaceAdmin/standard_layout.html.twig' %}\n", file_get_contents($app.'/templates/bundles/VivaceAdminBundle/standard_layout.html.twig'));
        self::assertDirectoryDoesNotExist($app.'/templates/bundles/SonataAdminBundle');

        $this->app->run('add', '--all');
        $this->app->run('commit', '--quiet', '-m', 'Vivace');
        $second = $this->execute();
        self::assertSame(0, $second->getStatusCode());
        self::assertStringContainsString('Nothing to migrate.', $second->getDisplay());
        self::assertSame('', $this->app->run('status', '--porcelain'));
    }

    public function testTheCurrentDirectoryIsTheDefaultTarget(): void
    {
        $previous = (string) getcwd();
        chdir($this->directory->path('app'));
        try {
            $tester = new CommandTester(new MigrateCommand());
            $tester->execute(['--dry-run' => true]);
        } finally {
            chdir($previous);
        }

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('Dry run: 4 files would change.', $tester->getDisplay());
    }

    public function testUncommittedChangesStopTheMigration(): void
    {
        (new Filesystem())->appendToFile($this->directory->path('app/src/Admin/OrderAdmin.php'), "// changed\n");

        $tester = $this->execute();

        self::assertSame(2, $tester->getStatusCode());
        self::assertStringContainsString('uncommitted changes', $tester->getDisplay());
    }

    public function testAMissingTargetIsAnError(): void
    {
        $tester = new CommandTester(new MigrateCommand());
        $tester->execute(['--target' => $this->directory->path('missing')]);

        self::assertSame(2, $tester->getStatusCode());
    }

    /**
     * @param array<string, mixed> $options
     */
    private function execute(array $options = []): CommandTester
    {
        $tester = new CommandTester(new MigrateCommand());
        $tester->execute(['--target' => $this->directory->path('app'), ...$options]);

        return $tester;
    }
}
