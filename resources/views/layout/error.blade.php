<x-layout::app>
    <div class="mx-auto w-full max-w-7xl px-6 pb-16 pt-10 sm:pb-24 lg:px-8">
        <div class="mx-auto mt-20 max-w-2xl text-center sm:mt-24">
            <p class="text-base font-semibold leading-8 text-indigo-600">{{ $code }}</p>
            <h1 class="mt-4 text-3xl font-bold tracking-tight text-gray-900 sm:text-5xl">{{ __("errors.$code.title") }}</h1>
            <p class="mt-4 text-base leading-7 text-gray-600 sm:mt-6 sm:text-lg sm:leading-8">{{ __("errors.$code.subtitle") }}</p>
        </div>
        <x-error-links/>
    </div>
</x-layout::app>
