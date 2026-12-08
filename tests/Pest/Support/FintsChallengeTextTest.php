<?php

namespace Tests\Pest\Support;

use App\Support\Fints\ChallengeText;

/*
 * The TAN challenge text comes from the bank and is printed as HTML, because the FinTS spec lets
 * banks format it with a few tags. Everything beyond those tags is removed (OP#666).
 */

it('keeps the formatting the FinTS spec allows', function (string $html): void {
    expect((new ChallengeText)->clean($html))->toBe($html);
})->with([
    'plain text' => 'Bitte bestätigen Sie den Auftrag in Ihrer App.',
    'line break' => 'Auftrag: Umsatzabruf<br />Konto: DE02…',
    'paragraphs and emphasis' => '<p><b>Wichtig:</b> Prüfen Sie die <i>Empfänger</i>-<u>IBAN</u>.</p>',
    'lists' => '<ul><li>eins</li></ul><ol><li>zwei</li></ol>',
]);

it('removes markup a bank could not legitimately send, keeping the text', function (string $html, string $expected): void {
    expect((new ChallengeText)->clean($html))->toBe($expected);
})->with([
    'script' => ['TAN<script>alert(1)</script>', 'TAN'],
    'event handler' => ['<p onclick="alert(1)">TAN</p>', '<p>TAN</p>'],
    'link' => ['<a href="https://phish.example">hier</a> bestätigen', 'hier bestätigen'],
    'image' => ['<img src="x" onerror="alert(1)">TAN', 'TAN'],
    'styled wrapper' => ['<div style="position:fixed"><span>TAN</span></div>', 'TAN'],
]);

it('treats a missing challenge as empty', function (): void {
    expect((new ChallengeText)->clean(null))->toBe('');
});
