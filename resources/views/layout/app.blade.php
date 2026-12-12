@props([
    'version' => config('stufis.version'),
    'title' => 'StuFiS - Finanzen',
    'size' => 'md', // xs | sm | md | lg | xl | full — controls content width
    'flush' => false,    // render the slot edge-to-edge with no container (full-bleed iframes etc.)
])

@php
    $profileSkeleton = [
     [
         'text' => config('stufis.profile_name'),
         'route' => ['name' => 'profile'],
     ], [
         'text' => 'Logout',
         'route' => ['name' => 'logout'],
     ],
 ];
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale())}}" class="h-full bg-gray-50">
<head>
    <title>{{ $title ?? 'StuFiS Finanzen' }}</title>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <link rel="icon" href="{{ asset('img/logo.svg') }}">
    @livewireStyles
    @vite('resources/css/app.css')
    @vite('resources/js/app.js')
</head>
<body class="h-full overflow-hidden">
<div x-data="{ mobileMenu : false }" class="h-full flex">
    {{-- Narrow sidebar: only where there is room for it. "compact"/"roomy" (resources/css/app.css)
         switch on height as well as width, so a phone in landscape gets the mobile menu (OP#642). --}}
    <div class="hidden w-28 bg-indigo-700 overflow-y-auto roomy:block">
        <div class="w-full h-full py-6 flex flex-col items-center justify-between">
            <div class="">
                <x-logo class="h-16 w-auto mx-auto"/>
                <div class="text-white center text-2xl text-bold mb-5 mt-1.5 text-center tracking-wider">{{ config('app.name') }}</div>
                <div class="w-full px-2 space-y-1">
                    <x-nav-item :href="route('home')"
                                :active="Route::is('legacy.dashboard')"
                                icon="heroicon-o-home"
                    >
                        Übersicht
                    </x-nav-item>
                    @can('finance', Auth::user())
                        <x-nav-item :href="route('legacy.todo.belege')"
                                    :active="Route::is('legacy.todo.*')"
                                    icon="heroicon-o-clipboard-document-check"
                        >
                            TODO
                        </x-nav-item>
                        <x-nav-item :href="route('legacy.booking')"
                                    :active="Route::is('legacy.booking*')"
                                    icon="heroicon-o-book-open"
                        >
                            Buchungen
                        </x-nav-item>
                        <x-nav-item :href="route('legacy.konto')"
                                    :active="Route::is('legacy.konto')"
                                    icon="heroicon-o-credit-card"
                        >
                            Konto
                        </x-nav-item>
                    @endcan
                    <x-nav-item :href="route('legacy.sitzung')"
                                :active="Route::is('legacy.sitzung')"
                                icon="heroicon-o-user-group"
                    >
                        Sitzung
                    </x-nav-item>
                    @can('admin', \App\Models\User::class)
                        <x-nav-item :href="route('legacy.hhp')"
                                    :active="Route::is('legacy.hhp')"
                                    icon="heroicon-o-table-cells"
                        >
                            {{ __('budget-plan.menu.legacy') }}
                        </x-nav-item>
                    @endcan
                    <x-nav-item :href="route('budget-plan.index')"
                                             :active="Route::is('budget-plan.*')"
                                             icon="heroicon-o-table-cells"
                    >
                        {{ __('budget-plan.menu.current') }}
                    </x-nav-item>
                </div>
            </div>
            <div class="flex flex-col items-center space-y-0.5 text-indigo-400 text-sm mt-6">
                <a href="{{ route('terms') }}" target="_blank">ToS</a>
                <a href="{{ route('privacy') }}" target="_blank">Datenschutz</a>
                <a href="{{ route('about') }}" target="_blank">Impressum</a>
                <a href="{{ route('changelog') }}">v{{ $version }}</a>
            </div>
        </div>
    </div>
    <!--
      Mobile menu

      Off-canvas menu for mobile, show/hide based on off-canvas menu state.
    -->
    <div x-show="mobileMenu" class="relative z-20 roomy:hidden" role="dialog" aria-modal="true">
        <div x-show="mobileMenu"
             x-transition:enter="transition-opacity ease-linear duration-300"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition-opacity ease-linear duration-300"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             class="fixed inset-0 bg-gray-600/75"></div>

        <div class="fixed inset-0 z-40 flex">
            <div x-show="mobileMenu"
                 x-transition:enter="transition ease-in-out duration-300 transform"
                 x-transition:enter-start="-translate-x-full"
                 x-transition:enter-end="translate-x-0"
                 x-transition:leave="transition ease-in-out duration-300 transform"
                 x-transition:leave-start="translate-x-0"
                 x-transition:leave-end="-translate-x-full"
                 @click.outside="mobileMenu = false"
                 class="relative max-w-xs w-full bg-indigo-700 pt-5 pb-4 flex-1 flex flex-col">
                <div x-show="mobileMenu"
                     x-transition:enter="ease-in-out duration-300"
                     x-transition:enter-start="opacity-0"
                     x-transition:enter-end="opacity-100"
                     x-transition:leave="ease-in-out duration-300"
                     x-transition:leave-start="opacity-100"
                     x-transition:leave-end="opacity-0"
                     class="absolute top-1 right-0 -mr-14 p-1">
                    <button @click="mobileMenu=false" type="button" class="h-12 w-12 rounded-full flex items-center justify-center focus:outline-hidden focus:ring-2 focus:ring-white">
                        <x-heroicon-o-x-mark class="h-6 w-6 text-white"/>
                        <span class="sr-only">Close sidebar</span>
                    </button>
                </div>

                <div class="shrink-0 px-4 flex items-center">
                    <!-- Mobile -->
                    <x-logo class="h-16 w-auto"/>
                    <span class="text-4xl text-white ml-4 tracking-wide">{{ config('app.name') }}</span>
                </div>
                <div class="mt-5 flex-1 h-0 px-2 overflow-y-auto">
                    <nav class="h-full flex flex-col">
                        <div class="space-y-1">
                            <x-nav-item mobile :href="route('legacy.dashboard', ['sub' => 'mygremium'])"
                                        :active="Route::is('legacy.dashboard')"
                                        icon="heroicon-o-home"
                            >
                                Übersicht
                            </x-nav-item>
                            @can('finance', Auth::user())
                                <x-nav-item mobile :href="route('legacy.todo.belege')"
                                            :active="Route::is('legacy.todo.*')"
                                            icon="heroicon-o-clipboard-document-check"
                                >
                                    TODO
                                </x-nav-item>
                                <x-nav-item mobile :href="route('legacy.booking')"
                                            :active="Route::is('legacy.booking*')"
                                            icon="heroicon-o-book-open"
                                >
                                    Buchungen
                                </x-nav-item>
                                <x-nav-item mobile :href="route('legacy.konto')"
                                            :active="Route::is('legacy.konto')"
                                            icon="heroicon-o-credit-card"
                                >
                                    Konto
                                </x-nav-item>
                            @endcan
                            <x-nav-item mobile :href="route('legacy.sitzung')"
                                        :active="Route::is('legacy.sitzung')"
                                        icon="heroicon-o-user-group"
                            >
                                Sitzung
                            </x-nav-item>
                            @can('admin', \App\Models\User::class)
                                <x-nav-item mobile :href="route('legacy.hhp')"
                                            :active="Route::is('legacy.hhp')"
                                            icon="heroicon-o-table-cells"
                                >
                                    {{ __('budget-plan.menu.legacy') }}
                                </x-nav-item>
                            @endcan
                            <x-nav-item mobile :href="route('budget-plan.index')"
                                        :active="Route::is('budget-plan.*')"
                                        icon="heroicon-o-table-cells"
                            >
                                {{ __('budget-plan.menu.current') }}
                            </x-nav-item>
                            <div class="h-4"></div>
                            <x-nav-item mobile :href="route('terms')">TOS</x-nav-item>
                            <x-nav-item mobile :href="route('git-repo')">Github</x-nav-item>
                            <x-nav-item mobile :href="route('about')">Impressum</x-nav-item>
                            <x-nav-item mobile :href="route('privacy')">Datenschutz</x-nav-item>
                        </div>
                    </nav>
                </div>
            </div>

            <div class="shrink-0 w-14" aria-hidden="true">
                <!-- Dummy element to force sidebar to shrink to fit close icon -->
            </div>
        </div>
    </div>

    <!-- Content area -->
    <div class="flex-1 flex flex-col overflow-hidden">
        <header class="w-full">
            <div class="relative z-10 shrink-0 h-16 compact:h-12 bg-white border-b border-gray-200 shadow-xs flex">
                <button @click="mobileMenu = true" type="button" class="border-r border-gray-200 px-4 text-gray-500 focus:outline-hidden focus:ring-2 focus:ring-inset focus:ring-indigo-500 roomy:hidden" x-transition>
                    <span class="sr-only">Open sidebar</span>
                    <!-- Heroicon name: outline/menu-alt-2 -->
                    <svg class="h-6 w-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h7" />
                    </svg>
                </button>
                <div class="flex-1 flex justify-between min-w-0 px-4 sm:px-6">
                    <div class="sm:flex items-center hidden min-w-0">
                        {{ Breadcrumbs::render() }}
                    </div>
                    <div class="flex-1 flex">
                        <!--
                        <form class="w-full flex md:ml-0" action="#" method="GET">
                            <label for="search-field" class="sr-only">Search all files</label>
                            <div class="relative w-full text-gray-400 focus-within:text-gray-600">
                                <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center">
                                    <x-heroicon-s-magnifying-glass class="shrink-0 h-5 w-5"/>
                                </div>
                                <input name="search-field" id="search-field" class="h-full w-full border-transparent py-2 pl-8 pr-3 text-base text-gray-900 placeholder-gray-500 focus:outline-hidden focus:ring-0 focus:border-transparent focus:placeholder-gray-400" placeholder="Search" type="search">

                            </div>
                        </form>-->
                    </div>
                    <div class="ml-2 flex shrink-0 items-center">
                        {{-- OP#642: a short "+ Projekt" on compact screens, so the breadcrumb trail keeps the width --}}
                        <span class="compact:hidden">
                            <flux:button :href="route('project.create')" icon="plus" variant="primary">
                                {{ __('general.new-project-button') }}
                            </flux:button>
                        </span>
                        <span class="hidden compact:inline-flex">
                            <flux:button :href="route('project.create')" icon="plus" variant="primary"
                                         :aria-label="__('general.new-project-button')">
                                {{ __('general.new-project-button-short') }}
                            </flux:button>
                        </span>
                    </div>
                    <div class="flex shrink-0 items-center sm:space-x-6 compact:space-x-0">
                        <a href="{{ config('stufis.docs_url') }}" class="mx-3 sm:mx-5 compact:mx-2 focus:outline-hidden focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500"
                           aria-label="{{ __('general.docs-button') }}">
                            <x-fas-book-open-reader class="size-5 text-indigo-500 overflow-visible"/>
                        </a>
                        @can('view-app-configuration', Auth::user())
                            <a href="{{ route('config') }}" class="mx-3 sm:mx-5 compact:mx-2 focus:outline-hidden focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500"
                                aria-label="{{ __('general.app-config-button') }}">
                                <x-fas-cog class="size-5 text-indigo-500"/>
                            </a>
                        @endcan
                        <!-- Profile dropdown -->
                        <div x-data="{ profile: false }" class="relative shrink-0" >
                            <div>
                                <button x-on:click="profile = ! profile" type="button" class="bg-white rounded-full flex text-sm focus:outline-hidden focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500" id="user-menu-button" aria-expanded="false" aria-haspopup="true">
                                    <span class="sr-only">Open user menu</span>
                                    <x-profile-pic/>
                                </button>
                            </div>

                            <div x-show="profile" x-on:click.outside="profile = false"
                                 x-transition:enter="transition ease-out duration-100"
                                 x-transition:enter-start="transform opacity-0 scale-95"
                                 x-transition:enter-end="transform opacity-100 scale-100"
                                 x-transition:leave="transition ease-in duration-75"
                                 x-transition:leave-start="transform opacity-100 scale-100"
                                 x-transition:leave-end="transform opacity-0 scale-95"

                                 class="origin-top-right absolute right-0 mt-2 w-48 rounded-md shadow-lg py-1 bg-white ring-1 ring-black ring-opacity-5 focus:outline-hidden " role="menu"
                                 aria-orientation="vertical" aria-labelledby="user-menu-button" tabindex="-1">
                                <a class="block px-4 py-2 text-black">{{ Auth::user()->name }}</a>
                                @foreach($profileSkeleton as $idx => $item)
                                    <!-- Active: "bg-gray-100", Not Active: "" -->
                                    <a href="{{ route(...$item['route']) ?? '' }}" class="block px-4 py-2 text-sm text-gray-700" role="menuitem" tabindex="-1" id="user-menu-item-{{ $idx }}">
                                        {{ $item['text'] }}
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        @isset($tabs)
            <div class="shrink-0 bg-gray-100 pt-1">
                {{ $tabs }}
            </div>
        @endisset

        <div class="relative z-0 flex flex-1 overflow-hidden">
            {{-- flush pages are a full-height iframe: as a flex column the iframe (flex-1) takes only
                 the room the message banner leaves, so main never overflows into a second scrollbar --}}
            <main {{ $attributes->merge(['class' => 'relative z-0 flex-1 overflow-y-auto focus:outline-hidden'.($flush ? ' flex flex-col' : '')]) }}>
                <livewire:message/>
                <!-- Start main area-->
                @if ($flush)
                    {{ $slot }}
                @else
                    <div @class([
                        'mx-auto w-full px-4 sm:px-6 lg:px-8 py-8 compact:px-3 compact:py-4',
                        match ($size) {
                            'xs' => 'max-w-3xl',                     // 48rem — focused forms
                            'sm' => 'max-w-4xl',                     // 56rem
                            'lg' => 'max-w-7xl',                     // 80rem — dashboards
                            'xl' => 'max-w-(--breakpoint-2xl)',      // 96rem — wide tables
                            'full' => 'max-w-none',                  // full bleed, no cap
                            default => 'max-w-5xl',                  // md — 64rem (default)
                        },
                    ])>
                        {{ $slot }}
                    </div>
                @endif
                <!-- End main area -->
            </main>
        </div>
    </div>
</div>
@livewireScriptConfig
@fluxScripts
@persist('toast')
    <flux:toast position="top right"/>
@endpersist
</body>
</html>
