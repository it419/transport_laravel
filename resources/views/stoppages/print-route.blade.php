<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Route of {{ $vehicle->rc_number }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: A4 landscape; margin: 10mm; }
        @media print { .no-print { display: none !important; } body { background: none; } }
    </style>
</head>
<body class="bg-surface text-ink antialiased">
    <main class="mx-auto max-w-none p-4 sm:p-6">
        <div class="no-print mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-line bg-surface-muted px-4 py-3 text-sm text-ink-muted">
            <span>Use the browser's print dialog and choose "Save as PDF" to keep a copy.</span>
            <button type="button" data-page-action="print" class="rounded-md bg-primary-700 px-3 py-1.5 font-medium text-white hover:bg-primary-800">Print or save as PDF</button>
        </div>

        <header class="mb-4 flex items-center gap-4">
            <img src="{{ asset('images/logo.png') }}" alt="" class="h-12 w-auto">
            <div>
                <h1 class="text-lg font-semibold">Stoppage listing for {{ $vehicle->academy ?? 'NA' }} – {{ $vehicle->rc_number }}</h1>
                <p class="text-xs text-ink-muted">{{ count($stops) }} {{ count($stops) === 1 ? 'stop' : 'stops' }} in route order · road distance {{ number_format($route['total_km'], 1) }} km{{ $route['measured'] < $route['legs'] ? ' (not every leg measured)' : '' }} · printed {{ now()->format('d M Y, H:i') }}</p>
            </div>
        </header>

        <table class="w-full border-collapse text-xs">
            <thead>
                <tr class="border-b border-line text-left">
                    @foreach (\App\Http\Controllers\Stoppages\StoppageFiles::ROUTE_HEADERS as $h)
                        <th class="px-2 py-1.5 font-semibold">{{ $h }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($stops as $i => $s)
                    <tr class="border-b border-line">
                        <td class="px-2 py-1 tabular-nums">{{ $i + 1 }}</td>
                        <td class="px-2 py-1">{{ $s->academy ?? 'NA' }}</td>
                        <td class="px-2 py-1">{{ $vehicle->rc_number }}</td>
                        <td class="px-2 py-1">{{ $s->state_name }}</td>
                        <td class="px-2 py-1">{{ $s->district_name }}</td>
                        <td class="px-2 py-1">{{ $s->block_name }}</td>
                        <td class="px-2 py-1">{{ $s->village_name }}</td>
                        <td class="px-2 py-1 font-medium">{{ $s->stoppage_name }}</td>
                        <td class="px-2 py-1 tabular-nums">{{ $s->latitude }}</td>
                        <td class="px-2 py-1 tabular-nums">{{ $s->longitude }}</td>
                        <td class="px-2 py-1 tabular-nums">{{ $s->distance_from_academy }}</td>
                    </tr>
                @empty
                    <tr><td colspan="11" class="px-2 py-4 text-center text-ink-muted">No stops on this vehicle.</td></tr>
                @endforelse
            </tbody>
        </table>
    </main>
    @include('partials.page-actions')
</body>
</html>
