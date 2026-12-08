<?php

use framework\Singleton;

/**
 * The legacy embed is a full-height iframe under the message banner (e.g. the update notice).
 * It must share main's height with the banner instead of taking 100% of it, otherwise main
 * overflows by the banner's height and shows a second scrollbar beside the iframe's.
 */
beforeEach(function (): void {
    if (class_exists(Singleton::class, false)) {
        new ReflectionProperty(Singleton::class, 'instances')->setValue(null, []);
    }
    $this->actingAs(cashOfficer());
});

it('lets the legacy iframe fill only the room the update banner leaves', function (): void {
    $this->withSession(['message' => ['text' => 'Neue Version', 'type' => 'update']])
        ->get('/konto')
        ->assertOk()
        // the banner itself (VersionChangeNotification may swap in its own text)
        ->assertSeeHtml('bg-teal-100')
        ->assertSeeHtml('focus:outline-hidden flex flex-col')
        ->assertSeeHtml('class="min-h-0 flex-1" id="legacy-iframe"')
        ->assertDontSeeHtml('height="100%" id="legacy-iframe"');
});
