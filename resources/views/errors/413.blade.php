{{-- A 413 is thrown before routing and before the session starts, so the app layout (breadcrumbs,
     user menu) cannot render here; the guest shell can (OP#602). --}}
<x-layout::guest :title="__('errors.413.title')">
    <div class="max-w-2xl text-center">
        <p class="text-base font-semibold leading-8 text-indigo-600">413</p>
        <h1 class="mt-4 text-3xl font-bold tracking-tight text-gray-900 sm:text-5xl">{{ __('errors.413.title') }}</h1>
        <p class="mt-6 text-base leading-7 text-gray-600 sm:text-lg sm:leading-8">{{ __('errors.413.subtitle') }}</p>
        <a href="{{ url()->previous() }}" class="mt-10 inline-block text-sm font-semibold leading-6 text-indigo-600">
            <span aria-hidden="true">&larr;</span>
            {{ __('errors.back-link') }}
        </a>
    </div>
</x-layout::guest>
