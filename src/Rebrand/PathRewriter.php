<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Migrator\Rebrand;

use Vivace\Migrator\Rules\RuleSet;

/**
 * File renames that follow from the rules. The file name is rewritten with the
 * same TextRewriter as the content, so a renamed reference and the file it
 * points to always match: <Class>.php, <Domain>.<locale>.xliff,
 * routing/sonata_admin.xml, Form/Type/sonata_type_model_autocomplete.html.twig.
 * Directory names are never changed.
 */
final class PathRewriter
{
    public function __construct(private readonly TextRewriter $text)
    {
    }

    public static function fromRules(RuleSet $rules): self
    {
        return new self(TextRewriter::fromRules($rules));
    }

    public function rewrite(string $path): string
    {
        $slash = strrpos($path, '/');
        $directory = false === $slash ? '' : substr($path, 0, $slash + 1);
        $name = false === $slash ? $path : substr($path, $slash + 1);

        $renamed = $this->text->rewrite($name);
        if ('' === $renamed || str_contains($renamed, '/')) {
            throw new RebrandException(\sprintf('The rules turn the file name of "%s" into "%s", which is not a file name; fix the rules.', $path, $renamed));
        }

        return $directory.$renamed;
    }
}
