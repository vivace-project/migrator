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
        self::assertStringNotContainsString('SonataDoctrineBundle', $tester->getDisplay());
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

    /**
     * The audit bundle's names are generic ("@Audit", "audit:archive"): its rules and manual steps apply only to an
     * application that requires it.
     */
    public function testABundleOutsideTheCoreIsMigratedOnlyWhereItIsRequired(): void
    {
        $this->commit([
            'templates/order/history.html.twig' => "{% include '@Audit/entry.html.twig' %}\n",
            'bin/cron.sh' => "bin/console audit:archive --before='1 year ago'\n",
        ]);

        $tester = $this->execute(['--dry-run' => true]);

        self::assertStringNotContainsString('history.html.twig', $tester->getDisplay());
        self::assertStringNotContainsString('audit', $tester->getDisplay());

        $this->commit([
            'composer.json' => "{\n    \"require\": {\n        \"php\": \"^8.2\",\n        \"byteworks/audit-bundle\": \"^2.0\",\n        \"sonata-project/admin-bundle\": \"^4.30\"\n    }\n}\n",
            'config/bundles.php' => "<?php\n\nreturn [\n    Byteworks\\AuditBundle\\AuditBundle::class => ['all' => true],\n];\n",
            'config/packages/audit.yaml' => "audit: ~\n",
            'src/Entity/Order.php' => "<?php\n\nnamespace App\\Entity;\n\nuse Byteworks\\AuditBundle\\Model\\AuditInterface;\n\nclass Order implements AuditInterface\n{\n}\n",
        ]);
        $app = $this->directory->path('app');

        $tester = $this->execute();

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('"vivace-project/audit-bundle": "^1.0"', (string) file_get_contents($app.'/composer.json'));
        self::assertStringContainsString('Vivace\\AuditBundle\\VivaceAuditBundle::class', (string) file_get_contents($app.'/config/bundles.php'));
        self::assertStringContainsString('use Vivace\\AuditBundle\\Model\\AuditInterface;', (string) file_get_contents($app.'/src/Entity/Order.php'));
        self::assertSame("{% include '@VivaceAudit/entry.html.twig' %}\n", file_get_contents($app.'/templates/order/history.html.twig'));
        self::assertStringContainsString('`audit:archive` is now `vivace:audit:archive`, also in cron jobs, deployment and CI outside this repository. Found in `bin/cron.sh`.', $tester->getDisplay());
        self::assertStringContainsString('The configuration root `audit` is now `vivace_audit`. Found in `config/packages/audit.yaml`.', $tester->getDisplay());

        // after the manual steps, a second run reports none of them
        (new Filesystem())->dumpFile($app.'/bin/cron.sh', "bin/console vivace:audit:archive --before='1 year ago'\n");
        (new Filesystem())->rename($app.'/config/packages/audit.yaml', $app.'/config/packages/vivace_audit.yaml');
        (new Filesystem())->dumpFile($app.'/config/packages/vivace_audit.yaml', "vivace_audit: ~\n");
        $this->app->run('add', '--all');
        $this->app->run('commit', '--quiet', '-m', 'Manual steps');

        $second = $this->execute();
        self::assertStringContainsString('Nothing to migrate.', $second->getDisplay());
        self::assertStringNotContainsString('Found in', $second->getDisplay());
    }

    public function testTheReportFlagsTheSonataDoctrineBundleRegistration(): void
    {
        $bundles = <<<'PHP'
            <?php

            return [
                Sonata\Doctrine\Bridge\Symfony\SonataDoctrineBundle::class => ['all' => true],
                Sonata\DoctrineORMAdminBundle\SonataDoctrineORMAdminBundle::class => ['all' => true],
            ];
            PHP;
        $this->commit(['config/bundles.php' => $bundles]);

        $tester = $this->execute();

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString(
            'If only Sonata Admin required `sonata-project/doctrine-extensions`, `composer update` removes the package. '
            .'Symfony cannot boot while the missing `SonataDoctrineBundle` is still registered. '
            .'Remove the registration, or require the package directly if your application uses the bundle. Found in `config/bundles.php`.',
            $tester->getDisplay(),
        );
        self::assertStringContainsString('Sonata\Doctrine\Bridge\Symfony\SonataDoctrineBundle::class', (string) file_get_contents($this->directory->path('app/config/bundles.php')));
        self::assertStringContainsString('Unchanged names of Sonata packages that Vivace does not take over:', $tester->getDisplay());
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

    /**
     * A tool that names the Sonata packages on purpose, such as a check for Sonata leftovers, is no application to
     * migrate: without --force, the rules leave it alone.
     */
    public function testAProjectWithoutSonataOrVivacePackagesIsLeftAlone(): void
    {
        $tool = "<?php\n\nconst SONATA = ['sonata-project/admin-bundle', 'sonata-project/block-bundle'];\n";
        $this->commit([
            'composer.json' => "{\n    \"require\": {\n        \"php\": \"^8.2\",\n        \"vivace-project/migrator\": \"^1.1\"\n    }\n}\n",
            'src/Doctor.php' => $tool,
        ]);
        $app = $this->directory->path('app');

        $tester = $this->execute();

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('Nothing to migrate: composer.json requires neither the Sonata packages', $tester->getDisplay());
        self::assertSame($tool, file_get_contents($app.'/src/Doctor.php'));
        self::assertSame('', $this->app->run('status', '--porcelain'));

        $forced = $this->execute(['--force' => true]);

        self::assertSame(0, $forced->getStatusCode());
        self::assertStringContainsString("'vivace-project/admin-bundle', 'vivace-project/block-bundle'", (string) file_get_contents($app.'/src/Doctor.php'));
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
     * @param array<string, string> $files
     */
    private function commit(array $files): void
    {
        foreach ($files as $path => $content) {
            (new Filesystem())->dumpFile($this->directory->path('app/'.$path), $content);
        }
        $this->app->run('add', '--all');
        $this->app->run('commit', '--quiet', '-m', 'Change');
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
