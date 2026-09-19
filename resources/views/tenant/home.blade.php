<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $label }} — CrownFalcon</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body>
    <main>
        <h1>{{ $label }}</h1>
        <p>Tenant ID: {{ $tenantId }}</p>
        <p>Your tenant database is connected.</p>
    </main>
</body>

</html>