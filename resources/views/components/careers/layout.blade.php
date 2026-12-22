@props(['title' => null, 'metaDescription' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ? $title.' · ' : '' }}Careers · {{ config('app.name') }}</title>
    <meta name="description" content="{{ $metaDescription ?? 'Open positions at '.config('app.name').'. Find your next role and apply online.' }}">
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-full bg-stone-50 font-sans text-stone-800 antialiased">
    <header class="border-b border-stone-200 bg-white">
        <div class="mx-auto flex max-w-5xl items-center justify-between px-4 py-4 sm:px-6">
            <a href="{{ route('careers.index') }}" class="text-lg font-semibold tracking-tight text-stone-900">
                {{ config('app.name') }} <span class="font-normal text-stone-500">Careers</span>
            </a>
            <nav class="flex gap-5 text-right">
                <a href="{{ route('careers.index') }}" class="text-sm font-medium text-stone-600 hover:text-stone-900">All openings</a>
                <a href="{{ route('careers.status') }}" class="text-sm font-medium text-stone-600 hover:text-stone-900">Application status</a>
            </nav>
        </div>
    </header>

    <main class="mx-auto max-w-5xl px-4 py-10 sm:px-6">
        {{ $slot }}
    </main>

    <footer class="border-t border-stone-200 py-8 text-center text-sm text-stone-500">
        &copy; {{ now()->year }} {{ config('app.name') }}
    </footer>
</body>
</html>
