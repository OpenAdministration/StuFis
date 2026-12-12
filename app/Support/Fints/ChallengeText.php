<?php

namespace App\Support\Fints;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Cleans the TAN challenge text a bank sends before it is printed on the TAN page (OP#666). The
 * FinTS spec lets banks format it with a few tags, so it cannot simply be escaped; everything
 * beyond those tags — attributes, links, scripts — is removed, the text kept.
 */
class ChallengeText
{
    /** The formatting tags the FinTS spec allows in a challenge text. */
    private const array ALLOWED = ['br', 'p', 'b', 'i', 'u', 'ul', 'ol', 'li'];

    private static ?HtmlSanitizer $sanitizer = null;

    public function clean(?string $challenge): string
    {
        if (! self::$sanitizer instanceof HtmlSanitizer) {
            $config = (new HtmlSanitizerConfig)->withMaxInputLength(-1);
            foreach (self::ALLOWED as $element) {
                $config = $config->allowElement($element);
            }
            // anything else (e.g. a <span> or <font> wrapper) gives up its tag but keeps its text;
            // script, style and other head elements are dropped with their content by default
            foreach (['div', 'span', 'font', 'strong', 'em', 'a'] as $element) {
                $config = $config->blockElement($element);
            }
            self::$sanitizer = new HtmlSanitizer($config);
        }

        return self::$sanitizer->sanitize((string) $challenge);
    }
}
