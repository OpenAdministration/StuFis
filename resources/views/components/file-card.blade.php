@blaze

@props([
    'icon' => null,
    'filetype' => null,
    'invalid' => false,
    'actions' => null,
    'heading' => null,
    'inline' => false,
    'image' => null,
    'text' => null,
    'size' => null,
    'href' => null,
    'preview' => null,
])

@php
    $classes = Flux::classes()
        ->add('overflow-hidden') // Overflow hidden is here to prevent the button from growing when selected text is too long.
        ->add('flex items-start')
        ->add('shadow-xs')
        ->add('bg-white hover:bg-gray-100 dark:bg-white/10 dark:disabled:bg-white/[7%]')
        // Make the placeholder match the text color of standard input placeholders...
        ->add('disabled:shadow-none')
        ->add('min-h-10 text-base sm:text-sm rounded-lg block w-full')
        ->add($invalid
            ? 'border border-red-500'
            : 'border border-zinc-200 border-b-zinc-300/80 dark:border-white/10'
        )
        ;

    $figureWrapperClasses = Flux::classes()
        ->add('p-[calc(0.75rem-1px)] flex items-baseline')
        ->add('[&:has([data-slot=image])]:p-[calc(0.5rem-1px)]')
        ;

    $imageWrapperClasses = Flux::classes()
        ->add('relative mr-1 size-11 rounded-sm overflow-hidden')
        ->add([
            'after:absolute after:inset-0 after:inset-ring-[1px] after:inset-ring-black/7 dark:after:inset-ring-white/10',
            'after:rounded-sm',
        ])
        ;

    if ($size) {
        if ($size < 1024) {
            $text = round($size) . ' B';
        } elseif ($size < 1024 * 1024) {
            $text = round($size / 1024) . ' KB';
        } elseif ($size < 1024 * 1024 * 1024) {
            $text = round($size / 1024 / 1024) . ' MB';
        } else {
            $text = round($size / 1024 / 1024 / 1024) . ' GB';
        }
    }

    // An explicit $icon is a heroicon name and always wins ('name' → <flux:icon>).
    // Otherwise the icon is derived to a coloured FontAwesome file glyph below.
    // The file EXTENSION (from $heading, the filename) is the primary signal:
    // finfo reports both .ods and .odt as "application/zip" (ODF is a ZIP), so
    // $filetype alone can't tell a spreadsheet from a document. MIME is only a
    // fallback for entries without a usable extension. Branches match the upload
    // allow-list (pdf, xlsx, ods, jpg/png, docx, odt, pptx, odp); anything else → 'file'.
    $extension = strtolower(pathinfo((string) $heading, PATHINFO_EXTENSION));
    $mime = (string) $filetype;
    $iconKind = match (true) {
        $icon !== null => 'name', // explicit heroicon name, pass through
        $extension === 'pdf', str_contains($mime, 'pdf') => 'pdf',
        in_array($extension, ['xlsx', 'xls', 'ods'], true), str_contains($mime, 'sheet') => 'spreadsheet',
        in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true), str_contains($mime, 'image/') => 'image',
        in_array($extension, ['docx', 'doc', 'odt'], true),
        str_contains($mime, 'word'),
        str_contains($mime, 'opendocument.text') => 'word',
        in_array($extension, ['pptx', 'ppt', 'odp'], true),
        str_contains($mime, 'presentation') => 'presentation',
        default => 'file',
    };

    $iconVariant = $text ? 'solid' : 'micro';

    // Clicking the card opens <x-file-preview-modal> instead of navigating, but only
    // for the kinds a browser can actually render in a frame. Office formats would
    // just trigger a download or show a blank frame, so they keep the plain $href.
    // The $href stays on the anchor either way, so ctrl/middle-click still opens the
    // file in a new tab and the card degrades to a normal link without JS.
    $canPreview = $preview !== null && in_array($iconKind, ['pdf', 'image'], true);
@endphp
<div {{ $attributes->class($classes) }}>
    <a href="{{ $href }}" target="_blank" class="cursor-pointer flex-1 min-w-0 flex items-start"
        @if($canPreview)
            x-data
            x-on:click.prevent="$dispatch('file-preview', {
                src: @js($preview),
                name: @js($heading),
                kind: @js($iconKind),
            })"
        @endif
    >
        <div class="{{ $figureWrapperClasses }}">
            @if($iconKind === 'pdf')
                <x-fas-file-pdf class="size-8 text-red-400 [&:has(+[data-slot=image])]:hidden"/>
            @elseif($iconKind === 'spreadsheet')
                <x-fas-file-excel class="size-8 text-emerald-500 [&:has(+[data-slot=image])]:hidden"/>
            @elseif($iconKind === 'word')
                <x-fas-file-word class="size-8 text-blue-400 [&:has(+[data-slot=image])]:hidden"/>
            @elseif($iconKind === 'presentation')
                <x-fas-file-powerpoint class="size-8 text-orange-500 [&:has(+[data-slot=image])]:hidden"/>
            @elseif($iconKind === 'image')
                <x-fas-file-image class="size-8 text-amber-500 [&:has(+[data-slot=image])]:hidden"/>
            @elseif($iconKind === 'file')
                <x-fas-file-lines class="size-8 text-zinc-400 [&:has(+[data-slot=image])]:hidden"/>
            @else
                <flux:icon name="{{ $icon }}" variant="{{ $iconVariant }}"
                           class="text-zinc-400 [&:has(+[data-slot=image])]:hidden"/>
            @endif

            @php
if ($image) {
@endphp
            <div class="{{ $imageWrapperClasses }}" data-slot="image">
                <img class="h-full w-full object-cover" src="{{ $image }}" alt="">
            </div>
            @php
}
@endphp
        </div>

        <div class="flex-1 overflow-hidden py-2.25 me-3 flex flex-col justify-center gap-1"
             data-slot="content">
            @php
if ($heading) {
@endphp
            <div title="{{ $heading }}"
                class="text-sm font-medium text-zinc-700 dark:text-white/80 whitespace-nowrap overflow-hidden text-ellipsis">{{ $heading }}</div>
            @php
}
@endphp

            @php
if ($text) {
@endphp
            <div class="text-xs text-zinc-500">{{ $text }}</div>
            @php
}
@endphp
        </div>
    </a>

    @php
if ($actions) {
@endphp
    <div {{ $actions->attributes->class([
        'p-[calc(0.25rem-1px)]',
        'flex-shrink-0 self-start flex h-full items-center gap-2'
    ]) }} data-slot="actions">
        {{ $actions }}
    </div>
    @php
}
@endphp
</div>
