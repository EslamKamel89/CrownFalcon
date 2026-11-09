<!DOCTYPE html>
<html @include('core::components.document-attributes')>

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $label }} — CrownFalcon</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body>
    <main>
        @include('core::components.language-switcher')
        <h1>{{ $label }}</h1>
        <p>{{ __('core::messages.tenant_id', ['id' => $tenantId]) }}</p>
        <p>{{ __('core::messages.tenant_connected') }}</p>
    </main>
</body>

</html>
