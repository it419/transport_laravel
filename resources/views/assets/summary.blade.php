@php($n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.'))
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Stock summary · {{ $academy }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: A4 portrait; margin: 12mm; }
        @media print { .no-print { display: none !important; } body { background: none; } }
    </style>
</head>
<body class="bg-surface text-ink antialiased">
    <main class="mx-auto max-w-4xl p-4 sm:p-6">
        <div class="no-print mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-line bg-surface-muted px-4 py-3 text-sm text-ink-muted">
            <span>Use the browser's print dialog and choose "Save as PDF" to keep a copy.</span>
            <button type="button" data-page-action="print" class="rounded-md bg-primary-700 px-3 py-1.5 font-medium text-white hover:bg-primary-800">Print or save as PDF</button>
        </div>

        <header class="mb-5 flex items-center gap-4">
            <img src="{{ asset('images/logo.png') }}" alt="" class="h-12 w-auto">
            <div>
                <h1 class="text-lg font-semibold">Stock summary: {{ $academy }}</h1>
                <p class="text-xs text-ink-muted">{{ array_sum(array_map(fn ($g) => count($g['rows']), $summary)) }} assets in {{ count($summary) }} types · printed {{ now()->format('d M Y, H:i') }} · cost as last entered</p>
            </div>
        </header>

        @forelse ($summary as $type => $group)
            <section class="mb-5 break-inside-avoid">
                <h2 class="mb-1 text-sm font-semibold">{{ $type }}</h2>
                <table class="w-full border-collapse text-xs">
                    <thead><tr>
                        @foreach (['Asset', 'Room', 'Quantity', 'Unit', 'Cost'] as $h)
                            <th scope="col" class="border border-line-strong bg-surface-muted px-2 py-1 text-left font-semibold">{{ $h }}</th>
                        @endforeach
                    </tr></thead>
                    <tbody>
                        @foreach ($group['rows'] as $r)
                            <tr>
                                <td class="border border-line px-2 py-1">{{ $r['asset'] }}</td>
                                <td class="border border-line px-2 py-1">{{ $r['room'] }}</td>
                                <td class="border border-line px-2 py-1 tabular-nums">{{ $n($r['quantity']) }}</td>
                                <td class="border border-line px-2 py-1">{{ $r['unit'] }}</td>
                                <td class="border border-line px-2 py-1 tabular-nums">{{ $r['cost'] }}</td>
                            </tr>
                        @endforeach
                        <tr><td colspan="2" class="border border-line px-2 py-1 text-right font-semibold">Total quantity</td>
                            <td class="border border-line px-2 py-1 font-semibold tabular-nums">{{ $n($group['quantity']) }}</td><td colspan="2" class="border border-line"></td></tr>
                    </tbody>
                </table>
            </section>
        @empty
            <p class="text-sm text-ink-muted">This academy has no asset in stock.</p>
        @endforelse
    </main>
    @include('partials.page-actions')
</body>
</html>
