<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Migrator\Tests\Rebrand;

use PHPUnit\Framework\TestCase;
use Vivace\Migrator\Rebrand\ComposerRewriter;
use Vivace\Migrator\Rebrand\RebrandException;

final class ComposerRewriterTest extends TestCase
{
    private ComposerRewriter $rewriter;

    protected function setUp(): void
    {
        $this->rewriter = new ComposerRewriter(['sonata-project/doctrine-extensions'], ['symfony/*' => ['^6.4']]);
    }

    public function testRemovesPackagesAndDropsConstraints(): void
    {
        $input = <<<'JSON'
            {
                "name": "sonata-project/admin-bundle",
                "require": {
                    "php": "^8.2",
                    "sonata-project/doctrine-extensions": "^2.1",
                    "symfony/config": "^6.4 || ^7.1 || ^8.0",
                    "twig/twig": "^6.4 || ^3.0"
                },
                "require-dev": {
                    "symfony/http-kernel": "^6.4|^7.1"
                },
                "conflict": {
                    "sonata-project/doctrine-extensions": "<1.0",
                    "symfony/config": "^6.4"
                },
                "suggest": {}
            }

            JSON;

        $expected = <<<'JSON'
            {
                "name": "sonata-project/admin-bundle",
                "require": {
                    "php": "^8.2",
                    "symfony/config": "^7.1 || ^8.0",
                    "twig/twig": "^6.4 || ^3.0"
                },
                "require-dev": {
                    "symfony/http-kernel": "^7.1"
                },
                "conflict": {
                    "symfony/config": "^6.4"
                },
                "suggest": {}
            }

            JSON;

        self::assertSame($expected, $this->rewriter->rewrite('composer.json', $input));
        self::assertSame($expected, $this->rewriter->rewrite('composer.json', $expected));
    }

    public function testUnchangedFileKeepsItsBytes(): void
    {
        $input = "{\n    \"name\": \"sonata-project/exporter\",\n    \"require\": {\n        \"php\": \"^8.2\"\n    }\n}\n";

        self::assertSame($input, $this->rewriter->rewrite('composer.json', $input));
    }

    public function testRefusesToReformat(): void
    {
        $this->expectException(RebrandException::class);
        $this->expectExceptionMessage('not formatted the way Composer writes it');

        $this->rewriter->rewrite('composer.json', "{\n  \"require\": {\n    \"symfony/config\": \"^6.4 || ^7.1\"\n  }\n}\n");
    }

    public function testRefusesToDropTheLastAlternative(): void
    {
        $this->expectException(RebrandException::class);
        $this->expectExceptionMessage('without a constraint');

        $this->rewriter->rewrite('composer.json', "{\n    \"require\": {\n        \"symfony/config\": \"^6.4\"\n    }\n}\n");
    }

    public function testWithoutRulesTheContentIsNotParsed(): void
    {
        self::assertSame('not json', (new ComposerRewriter([], []))->rewrite('composer.json', 'not json'));
    }
}
