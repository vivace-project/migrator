<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Migrator\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Vivace\Migrator\CoreRules;
use Vivace\Migrator\Git\Git;
use Vivace\Migrator\Git\GitException;
use Vivace\Migrator\Migrate\ComposerMigration;
use Vivace\Migrator\Migrate\MigrationException;
use Vivace\Migrator\Migrate\MigrationProfile;
use Vivace\Migrator\Migrate\MigrationReport;
use Vivace\Migrator\Migrate\Migrator;
use Vivace\Migrator\Rules\RulesException;

/**
 * @phpstan-import-type Bundle from MigrationProfile
 */
#[AsCommand(name: 'migrate', description: 'Migrate an application from Sonata to Vivace with the same rules')]
final class MigrateCommand extends Command
{
    public function __construct(private readonly CoreRules $rules = new CoreRules())
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('target', 't', InputOption::VALUE_REQUIRED, 'Root directory of the application (a git working tree)', '.')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only report what would change')
            ->addOption('report', null, InputOption::VALUE_REQUIRED, 'Also write the report as Markdown to this file')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Apply the rules also to a project that requires neither the Sonata packages Vivace continues nor their Vivace successors')
            ->setHelp(<<<'HELP'
                Applies the rules that built Vivace to an application, so moving from Sonata to
                Vivace 1.0 is one mechanical step: PHP, YAML, XML, Twig, translations, CSS,
                JavaScript and the paths of every file git knows (tracked or untracked, not
                ignored), including directories such as templates/bundles/SonataAdminBundle/.
                composer.json gets the Vivace packages with the constraint of the profile in
                place of the six Sonata core packages.

                The migration profile of this package leaves out the catch-all rules of the
                core and its test data rules, keeps the names of Sonata bundles that Vivace
                does not take over and excludes vendor/, var/, lock files and installed assets.
                It also moves the bundles outside the core that continue in Vivace, in an
                application whose composer.json requires them.

                The report lists the changes, Sonata packages that cannot run next to Vivace
                (from composer.lock), uses of integrations Vivace removed, the manual steps text
                rules cannot do (roles and ACL entries in the database, commands outside the
                repository, silently falling back Twig blocks, assets of other bundles) and the
                Sonata names left in the application.

                A project whose composer.json requires neither the Sonata packages that Vivace
                continues nor their Vivace successors, such as a library or a tool, is left alone:
                its own code may name Sonata on purpose. --force applies the rules anyway.

                The working tree must have no uncommitted changes, so the result can be reviewed
                with git diff; migrate never commits. A second run changes nothing.

                Exit code 0 on success, 2 for invalid options and errors.
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $target = $input->getOption('target');
        if (!\is_string($target) || '' === $target) {
            $io->error('Option --target needs a directory.');

            return 2;
        }
        $target = rtrim(Path::makeAbsolute($target, (string) getcwd()), '/');
        if (!is_dir($target)) {
            $io->error(\sprintf('"%s" does not exist.', $target));

            return 2;
        }
        $dryRun = (bool) $input->getOption('dry-run');

        try {
            $composer = $target.'/composer.json';
            $requires = is_file($composer) ? ComposerMigration::requires((string) file_get_contents($composer)) : [];
            $profile = $this->rules->profile();
            if (!$input->getOption('force') && !$this->concerns($requires, $profile->bundles)) {
                $io->success('Nothing to migrate: composer.json requires neither the Sonata packages that Vivace continues nor their Vivace successors. --force applies the rules anyway.');

                return Command::SUCCESS;
            }
            // the bundles outside the core apply only to an application that requires them
            $profile = $profile->forApplication($requires);
            $migrator = new Migrator($profile->rules($this->rules->ruleSet()), $profile, $this->rules->composerRenames());
            $plan = $migrator->plan($target);

            if (!$dryRun) {
                if ('' !== (new Git($target))->run('status', '--porcelain', '--untracked-files=no')) {
                    throw new MigrationException(\sprintf('"%s" has uncommitted changes; commit or stash them first, so the migration can be reviewed on its own.', $target));
                }
                $migrator->apply($plan);
            }
        } catch (MigrationException|RulesException|GitException $exception) {
            $io->error($exception->getMessage());

            return 2;
        }

        $report = (new MigrationReport())->markdown($plan, $dryRun);
        $output->write($report, false, OutputInterface::OUTPUT_RAW);
        $file = $input->getOption('report');
        if (\is_string($file) && '' !== $file) {
            (new Filesystem())->dumpFile(Path::makeAbsolute($file, (string) getcwd()), $report);
        }

        if ($plan->isEmpty()) {
            $io->success('Nothing to migrate.');
        } else {
            $io->success($dryRun
                ? \sprintf('Dry run: %d files would change.', \count($plan->changes))
                : \sprintf('%d files changed. Review them with git diff, then follow the manual steps.', \count($plan->changes)));
        }

        return Command::SUCCESS;
    }

    /**
     * Whether the project uses the packages the migration is about: a Sonata application, or one on Vivace already,
     * which runs the migration again for code with the old names that came in later. Anything else, such as a tool
     * that lists the Sonata packages on purpose, is not an application to migrate.
     *
     * @param list<string>          $requires the packages of composer.json
     * @param array<string, Bundle> $bundles  the bundles outside the core, by their old name
     */
    private function concerns(array $requires, array $bundles): bool
    {
        $packages = [];
        foreach ($this->rules->composerRenames() as $sonata => $vivace) {
            $packages[] = $sonata;
            $packages[] = $vivace;
        }
        foreach ($bundles as $old => $bundle) {
            $packages[] = $old;
            $packages[] = $bundle['package'];
        }

        return [] !== array_intersect($requires, $packages);
    }
}
