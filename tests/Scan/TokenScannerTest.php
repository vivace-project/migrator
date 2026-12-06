<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Migrator\Tests\Scan;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Vivace\Migrator\CoreRules;
use Vivace\Migrator\Scan\ScanReport;
use Vivace\Migrator\Scan\TokenScanner;
use Vivace\Migrator\Tests\Support\TemporaryDirectory;

final class TokenScannerTest extends TestCase
{
    private TokenScanner $scanner;

    protected function setUp(): void
    {
        $this->scanner = new TokenScanner((new CoreRules())->ruleSet());
    }

    public function testClassification(): void
    {
        self::assertSame('covered', $this->scanner->classify('Sonata\AdminBundle\Admin\Pool'));
        self::assertSame('covered', $this->scanner->classify('Sonata\\\\AdminBundle\\\\Admin\\\\Pool'));
        self::assertSame('covered', $this->scanner->classify('Sonata\Form'));
        self::assertSame('covered', $this->scanner->classify('sonata.admin.pool'));
        self::assertSame('covered', $this->scanner->classify('@SonataAdmin'));
        self::assertSame('covered', $this->scanner->classify('sonata-project/exporter'));
        self::assertSame('keep', $this->scanner->classify('@SonataIntl'));
        self::assertSame('keep', $this->scanner->classify('SonataUserBundle'));
        // CSS and JavaScript names are renamed in 1.0 (frontend prefix sonata-).
        self::assertSame('covered', $this->scanner->classify('sonata-ba-list-field'));
        self::assertSame('keep', $this->scanner->classify('sonata-project/entity-audit-bundle'));
        self::assertSame('covered', $this->scanner->classify('sonata_type_model_widget'));
        self::assertSame('covered', $this->scanner->classify('admin_parent_sonata_type_native_collection'));
        self::assertSame('covered', $this->scanner->classify('sonata_wrapper'));
        self::assertSame('uncovered', $this->scanner->classify('SonataSomethingElse'));
    }

    public function testHeaderAndAttributionAreSeparated(): void
    {
        $header = (string) file_get_contents(\dirname(__DIR__, 2).'/rules/headers/sonata.txt');
        $report = new ScanReport();

        $this->scanner->scanContent('exporter', 'src/A.php', 'A.php', "<?php\n\n".$header."\nnamespace Sonata\\Exporter;\n", $report);
        $this->scanner->scanContent('exporter', 'LICENSE', 'LICENSE', "Uses sonata-project/exporter\n", $report);

        $totals = $report->totals();
        self::assertGreaterThan(0, $totals['header']);
        self::assertSame(1, $totals['covered']);
        self::assertSame(1, $totals['attribution']);
        self::assertSame(0, $totals['uncovered']);
    }

    public function testTokenListsKeepEveryCategoryAndMatchTheTotals(): void
    {
        $report = new ScanReport();

        // LICENSE sorts before src/, so the attribution occurrence comes first.
        $this->scanner->scanContent('exporter', 'LICENSE', 'LICENSE', "Added SonataSomethingElse\n", $report);
        $this->scanner->scanContent('exporter', 'src/A.php', 'A.php', "<?php\n// SonataSomethingElse SonataSomethingElse\n", $report);

        self::assertSame(['category' => 'attribution', 'count' => 1, 'file' => 'LICENSE'], $report->tokens('attribution')['SonataSomethingElse']);
        self::assertSame(['category' => 'uncovered', 'count' => 2, 'file' => 'src/A.php'], $report->tokens('uncovered')['SonataSomethingElse']);
        foreach (ScanReport::CATEGORIES as $category) {
            if ('header' !== $category) {
                self::assertSame($report->totals()[$category], array_sum(array_column($report->tokens($category), 'count')), $category);
            }
        }
    }

    public function testPathsAreRelativeToTheRoot(): void
    {
        $fixture = new TemporaryDirectory();
        try {
            mkdir($fixture->path('packages/alpha/src'), 0777, true);
            file_put_contents($fixture->path('packages/alpha/src/A.php'), "<?php\n// SonataSomethingElse\n");
            $packages = ['alpha' => $fixture->path('packages/alpha')];

            self::assertSame('packages/alpha/src/A.php', $this->scanner->scan($packages, root: $fixture->path())->tokens('uncovered')['SonataSomethingElse']['file']);
            self::assertSame('src/A.php', $this->scanner->scan($packages)->tokens('uncovered')['SonataSomethingElse']['file']);
        } finally {
            $fixture->remove();
        }
    }

    public function testExcludedFilesAndDirectoriesAreSkipped(): void
    {
        $fixture = new TemporaryDirectory();
        try {
            $files = [
                'CONTRIBUTING.md' => 'SonataSkipped',
                'docs/index.rst' => 'SonataSkipped',
                'src/A.php' => 'SonataCounted',
                'src/CONTRIBUTING.md' => 'SonataNested',
            ];
            foreach ($files as $file => $content) {
                (new Filesystem())->dumpFile($fixture->path('packages/alpha/'.$file), $content."\n");
            }

            $report = $this->scanner->scan(['alpha' => $fixture->path('packages/alpha')]);

            self::assertSame(['SonataCounted', 'SonataNested'], array_keys($report->tokens('uncovered')));
            self::assertSame(['alpha' => 2], $report->files());
        } finally {
            $fixture->remove();
        }
    }

    public function testTwigAndJavaScriptHeadersCountAsHeader(): void
    {
        $headers = \dirname(__DIR__, 2).'/rules/headers/';
        foreach (['sonata.twig.txt', 'imported.twig.txt', 'sonata.js.txt', 'imported.js.txt'] as $header) {
            $report = new ScanReport();

            $this->scanner->scanContent('admin-bundle', 'a', 'a', (string) file_get_contents($headers.$header)."\nbody\n", $report);

            self::assertGreaterThan(0, $report->totals()['header'], $header);
            self::assertSame(0, $report->totals()['uncovered'], $header);
            self::assertSame(0, $report->totals()['keep'], $header);
        }
    }

    public function testImportedHeaderCountsAsHeader(): void
    {
        $header = (string) file_get_contents(\dirname(__DIR__, 2).'/rules/headers/imported.txt');
        $report = new ScanReport();

        $this->scanner->scanContent('exporter', 'src/A.php', 'A.php', "<?php\n\n".$header."\nnamespace Vivace\\Exporter;\n", $report);

        $totals = $report->totals();
        self::assertGreaterThan(0, $totals['header']);
        self::assertSame(0, $totals['keep']);
        self::assertSame(0, $totals['uncovered']);
    }
}
