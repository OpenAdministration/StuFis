<?php

namespace Tests\Pest\Support;

use App\Support\Editor\EditorHtml;

/*
 * EditorHtml cleans flux:editor rich text instead of rejecting it (OP#668): what the editor can
 * write passes unchanged, everything else is removed while the text is kept.
 */

function cleanEditorHtml(?string $html): string
{
    return (new EditorHtml)->clean($html);
}

/*
 * One case per node/mark the default flux:editor has enabled, rendered the way TipTap serialises
 * it. If Flux ever enables another extension, add it here and to EditorHtml::ALLOWED together.
 */
it('keeps every tag and attribute the flux editor can produce', function (string $html): void {
    expect(cleanEditorHtml($html))->toBe($html);
})->with([
    'paragraph' => '<p>Text</p>',
    'hard break' => '<p>eine<br />Zeile</p>',
    // typing "---" in the editor inserts this, no toolbar button involved
    'horizontal rule' => '<p>oben</p><hr /><p>unten</p>',
    'blockquote' => '<blockquote><p>Zitat</p></blockquote>',
    'inline code' => '<p>ruf <code>artisan</code> auf</p>',
    'bold' => '<p><strong>fett</strong></p>',
    'italic' => '<p><em>kursiv</em></p>',
    'strike' => '<p><s>gestrichen</s></p>',
    'underline' => '<p><u>unterstrichen</u></p>',
    'highlight' => '<p><mark>markiert</mark></p>',
    'subscript' => '<p>H<sub>2</sub>O</p>',
    'superscript' => '<p>m<sup>2</sup></p>',
    'link' => '<p><a target="_blank" rel="noopener noreferrer nofollow" href="https://example.org">Link</a></p>',
    'relative link' => '<p><a href="/projekt/1">Projekt</a></p>',
    'bullet list' => '<ul><li><p>eins</p></li></ul>',
    'ordered list' => '<ol><li><p>eins</p></li></ol>',
    'headings' => '<h1>1</h1><h2>2</h2><h3>3</h3><h4>4</h4><h5>5</h5><h6>6</h6>',
    'text align' => '<p style="text-align: center">mittig</p>',
    'aligned heading' => '<h2 style="text-align: right">rechts</h2>',
    'nested marks' => '<p><strong><em><u>alles</u></em></strong> und <a target="_blank" rel="noopener noreferrer nofollow" href="https://example.org"><strong>fetter Link</strong></a></p>',
    'list with formatting' => '<ul><li><p><strong>eins</strong></p><ol><li><p><mark>a</mark></p></li></ol></li></ul>',
    'escaped text' => '<p>a &lt; b &amp; c</p>',
]);

it('removes markup that could inject script or overlays, keeping the text', function (string $html, string $expected): void {
    expect(cleanEditorHtml($html))->toBe($expected);
})->with([
    'javascript link' => ['<p><a href="javascript:alert(1)">x</a></p>', '<p><a>x</a></p>'],
    'event handler' => ['<p onclick="alert(1)">x</p>', '<p>x</p>'],
    'overlay style' => ['<p style="position: fixed; inset: 0">x</p>', '<p>x</p>'],
    'style smuggled after text-align' => ['<p style="text-align: center; position: fixed">x</p>', '<p>x</p>'],
    'script with its content' => ['<p>ok</p><script>alert(1)</script>', '<p>ok</p>'],
    'style element with its content' => ['<style>body{display:none}</style><p>ok</p>', '<p>ok</p>'],
    'iframe' => ['<iframe src="https://example.org"></iframe><p>ok</p>', '<p>ok</p>'],
    'img with onerror' => ['<p><img src="x" onerror="alert(1)">t</p>', '<p>t</p>'],
    'form' => ['<form action="/"><input name="a">Text</form>', 'Text'],
    // tables are shipped but disabled in flux:editor
    'table' => ['<table><tr><td>a</td></tr></table>', 'a'],
    // a typed "```" makes a code block: unwrapped to inline code instead of failing the save (OP#647)
    'code block' => ['<pre><code>composer fix</code></pre>', '<code>composer fix</code>'],
    // pasted from Word: wrappers and their styles go, the text stays
    'pasted formatting' => ['<div class="MsoNormal"><span style="color: red">Wort</span></div>', 'Wort'],
]);

it('treats null as empty', function (): void {
    expect(cleanEditorHtml(null))->toBe('');
});
