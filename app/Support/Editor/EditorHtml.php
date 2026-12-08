<?php

namespace App\Support\Editor;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Cleans rich text from flux:editor (project description, chat, NHHP justifications) down to what
 * the editor itself can write (OP#668). It cleans rather than rejects, so pasted formatting (e.g.
 * from Word) never blocks a save: common wrapper tags are unwrapped with their text kept, while
 * attributes, links and any other element (scripts, styles, embeds …) are removed.
 *
 * Runs on save and again on output, so rows written before OP#668 or by legacy code are covered.
 */
class EditorHtml
{
    /**
     * Every element the default flux:editor can emit, with the attributes it writes on it.
     * flux:editor boots TipTap with StarterKit plus TextAlign, Underline, Link, Highlight (single
     * colour, a bare <mark>), Subscript and Superscript; the markdown input rules reach some of
     * these without a toolbar button (e.g. "---" inserts an <hr>). <pre> code blocks are left out
     * on purpose: a typed "```" is unwrapped to its inline <code> (see OP#647).
     *
     * @var array<string, list<string>>
     */
    private const array ALLOWED = [
        'p' => ['style'], 'br' => [], 'hr' => [], 'blockquote' => [], 'code' => [],
        'strong' => [], 'em' => [], 's' => [], 'u' => [], 'mark' => [], 'sub' => [], 'sup' => [],
        'a' => ['href', 'target', 'rel'],
        'ul' => [], 'ol' => [], 'li' => [],
        'h1' => ['style'], 'h2' => ['style'], 'h3' => ['style'], 'h4' => ['style'], 'h5' => ['style'], 'h6' => ['style'],
    ];

    /**
     * Wrappers that pasted content brings along (Word, web pages, tables): the tag goes, its text
     * stays. Every element that is neither allowed nor listed here is dropped with its content —
     * the sanitizer's safe default, which also covers <script>, <style> and embeds.
     */
    private const array UNWRAPPED = [
        'div', 'span', 'font', 'pre', 'b', 'i', 'small', 'big', 'center', 'del', 'ins', 'q', 'cite',
        'abbr', 'time', 'kbd', 'samp', 'var', 'tt', 'address', 'label', 'form',
        'section', 'article', 'header', 'footer', 'main', 'aside', 'nav', 'figure', 'figcaption', 'details', 'summary',
        'table', 'caption', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th', 'dl', 'dt', 'dd',
    ];

    private static ?HtmlSanitizer $sanitizer = null;

    public function clean(?string $html): string
    {
        return $this->sanitizer()->sanitize((string) $html);
    }

    private function sanitizer(): HtmlSanitizer
    {
        if (! self::$sanitizer instanceof HtmlSanitizer) {
            $config = (new HtmlSanitizerConfig)
                ->allowLinkSchemes(['http', 'https', 'mailto'])
                ->allowRelativeLinks()
                ->withAttributeSanitizer(new TextAlignStyleSanitizer)
                ->withMaxInputLength(-1);

            foreach (self::ALLOWED as $element => $attributes) {
                $config = $config->allowElement($element, $attributes);
            }
            foreach (self::UNWRAPPED as $element) {
                $config = $config->blockElement($element);
            }

            self::$sanitizer = new HtmlSanitizer($config);
        }

        return self::$sanitizer;
    }
}
