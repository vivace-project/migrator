<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Migrator\Tests\Rules;

use PHPUnit\Framework\TestCase;
use Vivace\Migrator\CoreRules;
use Vivace\Migrator\Rebrand\TextRewriter;
use Vivace\Migrator\Rules\RuleSet;

final class RuleSetTest extends TestCase
{
    private RuleSet $rules;

    protected function setUp(): void
    {
        $this->rules = (new CoreRules())->ruleSet();
    }

    public function testNamespacesFollowTheDecidedMapping(): void
    {
        self::assertSame([
            'Sonata\AdminBundle\\' => 'Vivace\AdminBundle\\',
            'Sonata\DoctrineORMAdminBundle\\' => 'Vivace\AdminORMBundle\\',
            'Sonata\BlockBundle\\' => 'Vivace\BlockBundle\\',
            'Sonata\Exporter\\' => 'Vivace\Exporter\\',
            'Sonata\Form\\' => 'Vivace\Form\\',
            'Sonata\Twig\\' => 'Vivace\Twig\\',
        ], $this->rules->replacements['namespaces']);
    }

    public function testSourcesAreOrderedLongestFirst(): void
    {
        $sources = $this->rules->sources();
        $lengths = array_map(strlen(...), $sources);
        $sorted = $lengths;
        rsort($sorted);

        self::assertSame($sorted, $lengths);
        self::assertLessThan(
            array_search('sonata.admin.', $sources, true),
            array_search('sonata.admin_doctrine_orm.', $sources, true),
        );
    }

    public function testRulesAreIdempotent(): void
    {
        foreach ($this->rules->replacements as $map) {
            foreach ($map as $source => $target) {
                self::assertStringNotContainsString((string) $source, $target);
            }
        }
    }

    public function testComposerSettingsAndHeadersAreLoaded(): void
    {
        self::assertSame(['sonata-project/doctrine-extensions', 'doctrine/mongodb-odm'], $this->rules->composerRemove);
        self::assertSame(['symfony/*' => ['^6.4']], $this->rules->dropConstraints);
        self::assertStringContainsString('This file is part of the Sonata Project package.', $this->rules->originalHeader);
        self::assertStringContainsString('This file is part of the Vivace project.', $this->rules->importedHeader);
    }

    public function testRulesCompileWithoutConflicts(): void
    {
        $rewriter = TextRewriter::fromRules($this->rules);

        self::assertSame('use Vivace\AdminORMBundle\Admin\FieldDescription;', $rewriter->rewrite('use Sonata\DoctrineORMAdminBundle\Admin\FieldDescription;'));
    }

    public function testHeaderVariantsAreReplacedOnce(): void
    {
        $root = \dirname(__DIR__, 2);
        $rewriter = TextRewriter::fromRules($this->rules);
        $cases = [
            'twig' => ["{% block content %}{% endblock %}\n", 'sonata.twig.txt', 'imported.twig.txt'],
            'js' => ["import Config from './core/config';\n", 'sonata.js.txt', 'imported.js.txt'],
        ];

        self::assertCount(2, $this->rules->headerVariants);
        foreach ($cases as $name => [$body, $original, $imported]) {
            $original = (string) file_get_contents($root.'/rules/headers/'.$original);
            $imported = (string) file_get_contents($root.'/rules/headers/'.$imported);

            $rewritten = $rewriter->rewrite($original."\n".$body);

            self::assertSame($imported."\n".$body, $rewritten, $name);
            self::assertSame($rewritten, $rewriter->rewrite($rewritten), $name.' is idempotent');
        }
    }

    public function testAttributionFiles(): void
    {
        self::assertTrue($this->rules->isAttributionFile('LICENSE'));
        // The origin is described in README.md; there is no NOTICE or UPSTREAM.md.
        self::assertFalse($this->rules->isAttributionFile('README.md'));
        // Sonata's release history and upgrade guides are not taken over at all.
        self::assertFalse($this->rules->isAttributionFile('UPGRADE-5.0.md'));
        self::assertContains('UPGRADE-*.md', $this->rules->exclude);
        self::assertContains('CHANGELOG.md', $this->rules->exclude);
    }
}
