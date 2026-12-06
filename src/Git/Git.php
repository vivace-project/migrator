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

/**
 * Runs git with an argument list (never through a shell) and with settings that
 * keep local plumbing independent of the user's configuration.
 *
 * Network operations still use the user's configuration (credential helpers,
 * URL rewrites), because only the overrides below are forced.
 */
final class Git
{
    private const OVERRIDES = [
        '-c', 'core.autocrlf=false',
        '-c', 'core.safecrlf=false',
        '-c', 'core.hooksPath=/dev/null',
        '-c', 'commit.gpgSign=false',
        '-c', 'tag.gpgSign=false',
        '-c', 'gc.auto=0',
        '-c', 'advice.detachedHead=false',
    ];

    /**
     * @param array<string, string> $env
     */
    public function __construct(
        private readonly string $directory,
        private readonly array $env = [],
        private readonly ?float $timeout = 3600.0,
    ) {
    }

    public function directory(): string
    {
        return $this->directory;
    }

    /**
     * @param array<string, string> $env
     */
    public function withEnv(array $env): self
    {
        return new self($this->directory, array_merge($this->env, $env), $this->timeout);
    }

    /**
     * Runs a command and returns its output without the trailing newline.
     */
    public function run(string ...$args): string
    {
        return rtrim($this->execute(array_values($args), null), "\n");
    }

    /**
     * Runs a command and returns its output unchanged (for binary data).
     */
    public function runRaw(string ...$args): string
    {
        return $this->execute(array_values($args), null);
    }

    /**
     * Runs a command with the given standard input and returns its output without
     * the trailing newline.
     */
    public function runWithInput(string $input, string ...$args): string
    {
        return rtrim($this->execute(array_values($args), $input), "\n");
    }

    /**
     * Runs a command with the given standard input and returns its output unchanged.
     */
    public function runRawWithInput(string $input, string ...$args): string
    {
        return $this->execute(array_values($args), $input);
    }

    public function succeeds(string ...$args): bool
    {
        $process = $this->process(array_values($args), null);
        $process->run();

        return $process->isSuccessful();
    }

    /**
     * @param list<string> $args
     */
    private function execute(array $args, ?string $input): string
    {
        $process = $this->process($args, $input);
        $process->run();

        if (!$process->isSuccessful()) {
            throw GitException::fromProcess($process);
        }

        return $process->getOutput();
    }

    /**
     * @param list<string> $args
     */
    private function process(array $args, ?string $input): Process
    {
        $env = array_merge([
            'LC_ALL' => 'C',
            'LANG' => 'C',
            'GIT_TERMINAL_PROMPT' => '0',
        ], $this->env);

        return new Process(['git', ...self::OVERRIDES, ...$args], $this->directory, $env, $input, $this->timeout);
    }
}
