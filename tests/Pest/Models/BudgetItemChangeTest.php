<?php

use App\Models\BudgetItemChange;

/**
 * OP#600: reasons are flux:editor HTML; the plan-tree tooltip needs them as plain text.
 */
it('converts the rich-text reason to plain text for tooltips', function (?string $reason, ?string $expected): void {
    expect(new BudgetItemChange(['reason' => $reason])->reasonAsPlainText())->toBe($expected);
})->with([
    'null' => [null, null],
    'empty markup' => ['<p></p>', null],
    'paragraphs, marks and entities' => ['<p>Mehr <strong>&amp;</strong>&nbsp;besser</p><p>neu</p>', 'Mehr & besser neu'],
]);
