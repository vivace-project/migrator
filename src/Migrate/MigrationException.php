<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Migrator\Migrate;

/**
 * An application cannot be migrated, or the migration profile is invalid.
 */
final class MigrationException extends \RuntimeException
{
}
