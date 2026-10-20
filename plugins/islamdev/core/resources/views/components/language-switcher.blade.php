@php
$locales = config('app.supported_locales');
$currentLocale = app()->getLocale();
@endphp

<nav wire:ignore aria-label="{{ __('core::messages.language') }}">
    <span>{{ __('core::messages.language') }}</span>
    <ul>
        @foreach ($locales as $code => $metadata)
        <li>
            <a
                href="{{ request()->fullUrlWithQuery(['lang' => $code]) }}"
                lang="{{ str_replace('_', '-', $code) }}"
                @if ($currentLocale===$code) aria-current="true" @endif>{{ $metadata['native'] }}</a>
        </li>
        @endforeach
    </ul>
</nav>