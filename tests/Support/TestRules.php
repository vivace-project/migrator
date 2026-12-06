<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Migrator\Tests\Support;

use Vivace\Migrator\Rules\RuleSet;

/**
 * Rule sets for tests, independent of the real files in rules/.
 */
final class TestRules
{
    public const ORIGINAL_HEADER = "/*\n * This file is part of the Sonata Project package.\n *\n * (c) Thomas Rabaix <thomas.rabaix@sonata-project.org>\n */\n";

    public const IMPORTED_HEADER = "/*\n * This file is part of the Vivace project.\n *\n * Originally part of the Sonata Project package.\n * (c) Thomas Rabaix <thomas.rabaix@sonata-project.org>\n */\n";

    public const NEW_HEADER = "/*\n * This file is part of the Vivace project.\n */\n";

    /**
     * @param array<string, array<string, string>> $replacements    kind => [source => target]
     * @param list<string>                         $keep
     * @param list<string>                         $pending
     * @param list<string>                         $composerRemove
     * @param array<string, list<string>>          $dropConstraints
     */
    public static function create(
        array $replacements = [],
        array $keep = [],
        array $pending = [],
        array $composerRemove = [],
        array $dropConstraints = [],
    ): RuleSet {
        return new RuleSet(
            array_merge(array_fill_keys(RuleSet::KINDS, []), $replacements),
            $keep,
            $pending,
            ['LICENSE', 'CHANGELOG.md'],
            ['png'],
            ['vendor/**'],
            self::ORIGINAL_HEADER,
            self::IMPORTED_HEADER,
            $composerRemove,
            $dropConstraints,
            newHeader: self::NEW_HEADER,
        );
    }
}
