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
use Vivace\Migrator\Rebrand\PathRewriter;
use Vivace\Migrator\Tests\Support\TestRules;

final class PathRewriterTest extends TestCase
{
    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function providePaths(): iterable
    {
        yield 'class file' => ['src/SonataAdminBundle.php', 'src/VivaceAdminBundle.php'];
        yield 'class file at the root' => ['SonataAdminExtension.php', 'VivaceAdminExtension.php'];
        yield 'translation file' => ['src/Resources/translations/SonataAdminBundle.de.xliff', 'src/Resources/translations/VivaceAdminBundle.de.xliff'];
        yield 'longer class name' => ['tests/SonataAdminBundleTest.php', 'tests/SonataAdminBundleTest.php'];
        yield 'directory' => ['tests/SonataAdminBundle/README.md', 'tests/SonataAdminBundle/README.md'];
        yield 'other file' => ['src/Admin/Pool.php', 'src/Admin/Pool.php'];
        yield 'prefix rule' => ['src/Resources/views/Form/Type/sonata_type_model_autocomplete.html.twig', 'src/Resources/views/Form/Type/vivace_type_model_autocomplete.html.twig'];
        yield 'identifier rule' => ['src/Resources/config/routing/sonata_admin.xml', 'src/Resources/config/routing/vivace_admin.xml'];
        yield 'longer identifier' => ['src/Resources/config/sonata_admin_extra.xml', 'src/Resources/config/sonata_admin_extra.xml'];
        yield 'kept name' => ['src/Resources/views/sonata_type_legacy.html.twig', 'src/Resources/views/sonata_type_legacy.html.twig'];
        yield 'directory with a prefix' => ['src/sonata_type_dir/README.md', 'src/sonata_type_dir/README.md'];
    }

    #[DataProvider('providePaths')]
    public function testRewrite(string $path, string $expected): void
    {
        $rewriter = PathRewriter::fromRules(TestRules::create([
            'classes' => ['SonataAdminBundle' => 'VivaceAdminBundle', 'SonataAdminExtension' => 'VivaceAdminExtension'],
            'translation_domains' => ['SonataAdminBundle' => 'VivaceAdminBundle'],
            'identifiers' => ['sonata_admin' => 'vivace_admin'],
            'prefixes' => ['sonata_type_' => 'vivace_type_'],
        ], ['sonata_type_legacy']));

        self::assertSame($expected, $rewriter->rewrite($path));
    }
}
