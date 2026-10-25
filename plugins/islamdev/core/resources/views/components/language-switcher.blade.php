@inject('presentation', 'IslamDev\Core\Localization\Services\LocalePresentation')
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
                lang="{{ $presentation->languageTag($code) }}"
                dir="{{ $presentation->direction($code) }}"
                @if ($currentLocale===$code) aria-current="true" @endif><bdi>{{ $metadata['native'] }}</bdi></a>
        </li>
        @endforeach
    </ul>
</nav>