<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <!-- CSRF Token -->
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', 'Laravel') }}</title>

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,600&display=swap" rel="stylesheet" />
    <link href="/css/material.blue-light_blue.min.css" rel="stylesheet" />

    <link href="/css/style.css" rel="stylesheet" />

    <link rel="stylesheet" href="/css/fontawesome.min.css" />
    <link rel="stylesheet" href="/css/brands.min.css" />
    <link rel="stylesheet" href="/css/regular.min.css" />
    <link rel="stylesheet" href="/css/solid.min.css" />
</head>
<body>
    <div class="mdl-layout mdl-js-layout mdl-layout--fixedheader">        
        <main class="mdl-layout__content">
            @yield('content')
        </main>
    </div>
</body>
</html>
