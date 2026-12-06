<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Migrator\Tests\Rebrand;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Vivace\Migrator\Rebrand\RebrandException;
use Vivace\Migrator\Rebrand\TextRewriter;
use Vivace\Migrator\Tests\Support\TestRules;

final class TextRewriterTest extends TestCase
{
    private TextRewriter $rewriter;

    protected function setUp(): void
    {
        $this->rewriter = TextRewriter::fromRules(TestRules::create(
            [
                'namespaces' => [
                    'Sonata\Exporter\\' => 'Vivace\Exporter\\',
                    'Sonata\DoctrineORMAdminBundle\\' => 'Vivace\AdminORMBundle\\',
                ],
                'classes' => ['SonataExporterBundle' => 'VivaceExporterBundle'],
                'composer' => ['sonata-project/exporter' => 'vivace-project/exporter'],
                'identifiers' => ['sonata_exporter' => 'vivace_exporter'],
                'prefixes' => [
                    'sonata.admin.' => 'vivace.admin.',
                    'sonata.admin.orm.' => 'vivace.orm.',
                    'sonata_' => 'vivace_',
                ],
                'twig_namespaces' => ['@SonataAdmin' => '@VivaceAdmin'],
                'asset_paths' => ['bundles/sonataadmin' => 'bundles/vivaceadmin'],
                'frontend_prefixes' => ['sonata-' => 'vivace-'],
            ],
            keep: ['sonata_user_', 'Thomas Rabaix', 'vivace-project/sonata-fork'],
            pending: ['sonata_type_'],
        ));
    }

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function provideRewrites(): iterable
    {
        yield 'namespace declaration' => ['namespace Sonata\Exporter;', 'namespace Vivace\Exporter;'];
        yield 'use statement' => ['use Sonata\Exporter\Writer\CsvWriter;', 'use Vivace\Exporter\Writer\CsvWriter;'];
        yield 'fully qualified name' => ['\Sonata\Exporter\Exporter::class', '\Vivace\Exporter\Exporter::class'];
        yield 'escaped namespace' => ['"Sonata\\\\Exporter\\\\": "src/"', '"Vivace\\\\Exporter\\\\": "src/"'];
        yield 'namespace exception' => ['use Sonata\DoctrineORMAdminBundle\Admin\FieldDescription;', 'use Vivace\AdminORMBundle\Admin\FieldDescription;'];
        yield 'url-encoded namespace' => ['?_vivace_admin=Sonata%5CDoctrineORMAdminBundle%5CTests%5CBookAdmin&field=a', '?_vivace_admin=Vivace%5CAdminORMBundle%5CTests%5CBookAdmin&field=a'];
        yield 'url-encoded other namespace' => ['Sonata%5CExporterBundle%5CFoo', 'Sonata%5CExporterBundle%5CFoo'];
        yield 'other namespace with the same start' => ['Sonata\ExporterBundle\Foo', 'Sonata\ExporterBundle\Foo'];
        yield 'class' => ['new SonataExporterBundle()', 'new VivaceExporterBundle()'];
        yield 'class file name' => ['see SonataExporterBundle.php', 'see VivaceExporterBundle.php'];
        yield 'longer class name' => ['SonataExporterBundleTest', 'SonataExporterBundleTest'];
        yield 'class name with a prefix' => ['MySonataExporterBundle', 'MySonataExporterBundle'];
        yield 'composer name' => ['"name": "sonata-project/exporter"', '"name": "vivace-project/exporter"'];
        yield 'composer name in a URL' => ['https://github.com/sonata-project/exporter/issues', 'https://github.com/vivace-project/exporter/issues'];
        yield 'longer composer name' => ['sonata-project/exporter-bundle', 'sonata-project/exporter-bundle'];
        yield 'identifier' => ['sonata_exporter:', 'vivace_exporter:'];
        yield 'identifier before a dot' => ['sonata_exporter.writers', 'vivace_exporter.writers'];
        yield 'identifier inside a longer name' => ['my_sonata_exporter', 'my_sonata_exporter'];
        yield 'prefix' => ["'sonata.admin.pool'", "'vivace.admin.pool'"];
        yield 'prefix after @' => ['@sonata.admin.pool', '@vivace.admin.pool'];
        yield 'prefix inside a longer name' => ['app.sonata.admin.pool', 'app.sonata.admin.pool'];
        yield 'longest prefix wins' => ['sonata.admin.orm.manager', 'vivace.orm.manager'];
        yield 'twig namespace' => ["'@SonataAdmin/standard_layout.html.twig'", "'@VivaceAdmin/standard_layout.html.twig'"];
        yield 'twig namespace of the bundle itself' => ["{% extends '@!SonataAdmin/CRUD/base_list.html.twig' %}", "{% extends '@!VivaceAdmin/CRUD/base_list.html.twig' %}"];
        yield 'css class selector' => ['.sonata-ba-list > td{color:red}', '.vivace-ba-list > td{color:red}'];
        yield 'css class attribute' => ['<div class="box sonata-ba-list">', '<div class="box vivace-ba-list">'];
        yield 'data attribute' => ['<select data-sonata-select2="false">', '<select data-vivace-select2="false">'];
        yield 'stimulus identifier template' => ['definition.identifier = `sonata-${definition.identifier}`;', 'definition.identifier = `vivace-${definition.identifier}`;'];
        yield 'frontend prefix inside a word' => ['mysonata-list', 'mysonata-list'];
        yield 'composer name wins over the frontend prefix' => ['sonata-project/exporter', 'vivace-project/exporter'];
        yield 'kept repository name' => ['vivace-project/sonata-fork', 'vivace-project/sonata-fork'];
        yield 'vendor name is no frontend prefix' => ['https://github.com/sonata-project/SonataMediaBundle', 'https://github.com/sonata-project/SonataMediaBundle'];
        yield 'longer twig namespace' => ['@SonataAdminFoo/layout.html.twig', '@SonataAdminFoo/layout.html.twig'];
        yield 'asset path' => ['/bundles/sonataadmin/app.css', '/bundles/vivaceadmin/app.css'];
        yield 'keep' => ['sonata_user_admin and sonata_block', 'sonata_user_admin and vivace_block'];
        yield 'pending' => ['sonata_type_model_widget', 'sonata_type_model_widget'];
        yield 'keep outside of headers' => ['Thomas Rabaix', 'Thomas Rabaix'];
    }

    #[DataProvider('provideRewrites')]
    public function testRewrite(string $input, string $expected): void
    {
        self::assertSame($expected, $this->rewriter->rewrite($input));
    }

    public function testOriginalHeaderBecomesTheImportedHeader(): void
    {
        $input = "<?php\n\ndeclare(strict_types=1);\n\n".TestRules::ORIGINAL_HEADER."\nnamespace Sonata\Exporter;\n";

        self::assertSame(
            "<?php\n\ndeclare(strict_types=1);\n\n".TestRules::IMPORTED_HEADER."\nnamespace Vivace\Exporter;\n",
            $this->rewriter->rewrite($input),
        );
    }

    public function testRewritingIsIdempotent(): void
    {
        $input = TestRules::ORIGINAL_HEADER.implode("\n", array_map(static fn (array $case): string => $case[0], iterator_to_array(self::provideRewrites())));
        $once = $this->rewriter->rewrite($input);

        self::assertNotSame($input, $once);
        self::assertSame($once, $this->rewriter->rewrite($once));
    }

    public function testContentWithoutMatchesIsReturnedUnchanged(): void
    {
        $input = "Line endings\r\nand bytes \xff\xfe stay as they are.\n";

        self::assertSame($input, $this->rewriter->rewrite($input));
    }

    public function testBinaryContentIsRejected(): void
    {
        $this->expectException(RebrandException::class);
        $this->rewriter->rewrite("sonata_exporter\0");
    }

    public function testReplacementContainingAnotherSourceIsRejected(): void
    {
        $this->expectException(RebrandException::class);
        $this->expectExceptionMessage('contains the rule source "sonata_a"');

        TextRewriter::fromRules(TestRules::create(['identifiers' => ['sonata_a' => 'vivace_a', 'sonata_b' => 'sonata_a_b']]));
    }

    public function testConflictingReplacementsAreRejected(): void
    {
        $this->expectException(RebrandException::class);
        $this->expectExceptionMessage('would be replaced by both');

        TextRewriter::fromRules(TestRules::create([
            'namespaces' => ['Sonata\Foo\\' => 'Vivace\Foo\\'],
            'classes' => ['Sonata\Foo' => 'Other'],
        ]));
    }
}
