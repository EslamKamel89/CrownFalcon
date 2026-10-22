<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $resolvedLocale) }}">

<head>
    <meta charset="utf-8">
    <title>Core locale test fixture</title>
</head>

<body>
    <main>
        <section id="locale-selector">
            @include('core::components.language-switcher')
        </section>
        <output id="active-locale">{{ $resolvedLocale }}</output>
        <p id="localized-message">{{ __('core::messages.welcome', ['application' => 'CrownFalcon']) }}</p>
    </main>
</body>

</html>