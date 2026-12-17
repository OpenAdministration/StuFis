@props([
    // The "back"/"logout" footer needs a live request and session. Turn it off on
    // pages that are rendered once and then served without booting the framework
    // (the maintenance screen baked in by `artisan down --render`, see errors/503).
    'actions' => true,
])

{{-- Shared "where to go instead" block of the error pages: <x-layout::error> and
     the maintenance screen. Keep everything in here safe to prerender - no auth,
     no session, no request-dependent URLs outside the $actions branch. --}}
<div {{ $attributes->merge(['class' => 'mx-auto mt-16 flow-root max-w-lg sm:mt-20']) }}>
    <h2 class="sr-only">Popular pages</h2>
    <ul role="list" class="-mt-6 divide-y divide-gray-900/5 border-y border-gray-900/5">
        <li class="relative flex gap-x-6 py-6">
            <div class="flex h-10 w-10 flex-none items-center justify-center rounded-lg shadow-xs ring-1 ring-gray-900/10">
                <x-heroicon-c-book-open class="h-6 w-6 text-indigo-600" fill="currentColor" aria-hidden="true"/>
            </div>
            <div class="flex-auto">
                <h3 class="text-sm font-semibold leading-6 text-gray-900">
                    <a href="{{ config('stufis.docs_url') }}" target="_blank">
                        <span class="absolute inset-0" aria-hidden="true"></span>
                        {{ __('errors.doc-link.title') }}
                    </a>
                </h3>
                <p class="mt-2 text-sm leading-6 text-gray-600">{{ __('errors.doc-link.subtitle') }}</p>
            </div>
            <div class="flex-none self-center">
                <x-heroicon-s-chevron-right class="h-5 w-5 text-gray-400" aria-hidden="true"/>
            </div>
        </li>
        <li class="relative flex gap-x-6 py-6">
            <div class="flex h-10 w-10 flex-none items-center justify-center rounded-lg shadow-xs ring-1 ring-gray-900/10">
                <x-heroicon-s-rss class="h-6 w-6 text-indigo-600" aria-hidden="true"/>
            </div>
            <div class="flex-auto">
                <h3 class="text-sm font-semibold leading-6 text-gray-900">
                    <a href="{{ config('stufis.blog_url') }}" target="_blank">
                        <span class="absolute inset-0" aria-hidden="true"></span>
                        {{ __('errors.blog-link.title') }}
                    </a>
                </h3>
                <p class="mt-2 text-sm leading-6 text-gray-600">{{ __('errors.blog-link.subtitle') }}</p>
            </div>
            <div class="flex-none self-center">
                <x-heroicon-s-chevron-right class="h-5 w-5 text-gray-400" aria-hidden="true"/>
            </div>
        </li>
    </ul>
    @if ($actions)
        <div class="mt-10 flex items-center justify-center gap-x-6">
            <a href="{{ url()->previous() }}" class="text-sm font-semibold leading-6 text-indigo-600">
                <span aria-hidden="true">&larr;</span>
                {{ __('errors.back-link') }}
            </a>
            @auth
                <a href="{{ route('logout') }}" class="rounded-md bg-indigo-600 px-3.5 py-2.5 text-sm font-semibold text-white shadow-xs hover:bg-indigo-500 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600">
                    {{ __('errors.logout') }}
                </a>
            @endauth
        </div>
    @endif
</div>
