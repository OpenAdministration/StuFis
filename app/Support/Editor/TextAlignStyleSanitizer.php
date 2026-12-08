<?php

namespace App\Support\Editor;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * The only inline style flux:editor writes is TipTap's TextAlign (`style="text-align: center"`).
 * Any other style is removed, so a stored description cannot lay a styled overlay over the page
 * (OP#668).
 */
class TextAlignStyleSanitizer implements AttributeSanitizerInterface
{
    public function getSupportedElements(): ?array
    {
        return null;
    }

    public function getSupportedAttributes(): ?array
    {
        return ['style'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        if (preg_match('/^\s*text-align\s*:\s*(left|center|right|justify)\s*;?\s*$/i', $value, $match) !== 1) {
            return null;
        }

        return 'text-align: '.strtolower($match[1]);
    }
}
