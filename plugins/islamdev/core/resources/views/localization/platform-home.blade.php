<!DOCTYPE html>
<html @include('core::components.document-attributes')>

<head>
    <meta charset="utf-8">
    @include('core::components.presentation-styles')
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