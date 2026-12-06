<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Migrator\Git;

use Symfony\Component\Process\Process;

final class GitException extends \RuntimeException
{
    public static function fromProcess(Process $process): self
    {
        $output = trim($process->getErrorOutput());
        if ('' === $output) {
            $output = trim($process->getOutput());
        }

        return new self(\sprintf(
            "Git command failed with exit code %d: %s\n%s%s",
            $process->getExitCode() ?? -1,
            self::mask($process->getCommandLine()),
            self::mask($output),
            self::hint($output),
        ));
    }

    /**
     * Removes credentials embedded in URLs, so that they never end up in logs.
     */
    public static function mask(string $text): string
    {
        return preg_replace('#(https?://)[^/@\s\'"]+@#', '$1***@', $text) ?? $text;
    }

    private static function hint(string $output): string
    {
        if (str_contains($output, 'terminal prompts disabled') || str_contains($output, 'could not read Username')) {
            return "\n\nHint: HTTPS needs credentials that git could not find. Use --protocol=ssh, clone this repository via SSH (the protocol of origin is used by default) or configure a credential helper.";
        }
        if (str_contains($output, 'Permission denied (publickey)') || str_contains($output, 'Host key verification failed')) {
            return "\n\nHint: SSH access to GitHub failed. Load your key into ssh-agent (the tool runs git without a terminal, so it cannot ask for a passphrase) or use --protocol=https.";
        }

        return '';
    }
}
