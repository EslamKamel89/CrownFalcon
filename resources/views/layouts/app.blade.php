<!DOCTYPE html>
<html @include('core::components.document-attributes')>

<head>
    <meta charset="utf-8">
    @include('core::components.presentation-styles')
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>{{ $title ?? config('app.name') }}</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    @livewireStyles
</head>

<body>
    {{ $slot }}

    @livewireScripts
</body>

</html>