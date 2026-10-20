<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }}</title>
</head>

<body>
    <main>
        @include('core::components.language-switcher')
        <h1>{{ __('core::messages.platform_home') }}</h1>
        <p>{{ __('core::messages.welcome', ['application' => config('app.name')]) }}</p>
    </main>
</body>

</html>