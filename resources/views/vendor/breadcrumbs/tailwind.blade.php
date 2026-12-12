{{-- used by the breadcrumbs libary --}}
{{-- OP#642: the trail must fit the top bar on one line. Each crumb stays on a single line and is
     cut off with an ellipsis (full text as tooltip) instead of wrapping, and on compact screens
     (phones, landscape included) only Home and the last two crumbs are shown. --}}
@unless ($breadcrumbs->isEmpty())
    <flux:breadcrumbs class="min-w-0">
        @foreach ($breadcrumbs as $breadcrumb)
            @php
                $itemClass = ! $loop->first && $loop->remaining > 1 ? 'min-w-0 compact:hidden' : 'min-w-0';
            @endphp
            @if($loop->first)
                <flux:breadcrumbs.item :href="$breadcrumb->url" icon="home" icon:variant="outline" class="shrink-0">
                    {{ $breadcrumb->title }}
                </flux:breadcrumbs.item>
            @else
                <flux:breadcrumbs.item :href="$breadcrumb->url" :class="$itemClass">
                    <span class="block max-w-48 truncate" title="{{ $breadcrumb->title }}">{{ $breadcrumb->title }}</span>
                </flux:breadcrumbs.item>
            @endif
        @endforeach
    </flux:breadcrumbs>
@endunless
