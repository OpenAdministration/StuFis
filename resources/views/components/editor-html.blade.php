@props([
    /** Rich text from flux:editor; cleaned again on output so rows from before OP#668 or written by legacy code are safe too. */
    'html',
])
{!! (new \App\Support\Editor\EditorHtml)->clean($html) !!}
