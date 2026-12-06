<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Migrator\Tests\Support;

use Symfony\Component\Filesystem\Filesystem;

/**
 * A throwaway directory for a test.
 */
final class TemporaryDirectory
{
    private readonly string $root;

    private readonly Filesystem $filesystem;

    public function __construct()
    {
        $this->filesystem = new Filesystem();
        $this->root = sys_get_temp_dir().'/vivace-migrator-test-'.bin2hex(random_bytes(6));
        $this->filesystem->mkdir($this->root);
    }

    public function path(string $relative = ''): string
    {
        return '' === $relative ? $this->root : $this->root.'/'.$relative;
    }

    public function remove(): void
    {
        $this->filesystem->remove($this->root);
    }
}
