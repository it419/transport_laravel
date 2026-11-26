@php
    use App\Queries\Fuel\FuelQuery;
    $target = $e->rc_number ?: ($e->engine_no ?: ($e->department ? \App\Queries\Tour\TourQuery::clean($e->department) : null));
    $fields = [
        'Voucher ID' => $e->issue_id,
        'Station' => $e->station_name ?: 'NA',
        'Issue Type' => 'Issue',
        'Fuel Type' => FuelQuery::FUELS[$e->fuel_type] ?? $e->fuel_type,
        'Issue To' => trim(($e->issue_to ?: 'Not recorded').($target ? ' · '.$target : '')),
        'Vehicle RC Number' => $e->rc_number ?: 'NA',
        'Meter Reading' => $e->odo_meter_reading !== '' && $e->odo_meter_reading !== null ? $e->odo_meter_reading : 'N/A',
        'Issue Quantity' => $e->qty_issue !== '' && $e->qty_issue !== null ? $e->qty_issue.' L' : 'N/A',
        'Date' => $e->added_date,
    ];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Fuel Issue Voucher {{ $e->issue_id }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: A4 portrait; margin: 15mm; }
        @media print { .no-print { display: none !important; } body { background: none; } }
    </style>
</head>
<body class="bg-surface text-ink antialiased">
    <main class="mx-auto max-w-2xl p-4 sm:p-8">
        <div class="no-print mb-6 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-line bg-surface-muted px-4 py-3 text-sm text-ink-muted">
            <span>Use the browser's print dialog and choose "Save as PDF" to keep a copy.</span>
            <button type="button" data-page-action="print" class="rounded-md bg-primary-700 px-3 py-1.5 font-medium text-white hover:bg-primary-800">Print or save as PDF</button>
        </div>

        <header class="mb-6 flex items-center gap-4">
            <img src="{{ asset('images/logo.png') }}" alt="" class="h-12 w-auto">
            <h1 class="flex-1 text-center text-xl font-semibold">Fuel Issue Voucher</h1>
        </header>

        <table class="w-full border-collapse text-sm">
            <thead>
                <tr><th scope="col" class="w-2/5 border border-line-strong bg-surface-muted px-3 py-2 text-left">Field</th><th scope="col" class="border border-line-strong bg-surface-muted px-3 py-2 text-left">Value</th></tr>
            </thead>
            <tbody>
                @foreach ($fields as $label => $value)
                    <tr><td class="border border-line px-3 py-2">{{ $label }}</td><td class="border border-line px-3 py-2 tabular-nums">{{ $value }}</td></tr>
                @endforeach
            </tbody>
        </table>

        <div class="mt-12 grid gap-10 text-sm sm:grid-cols-2">
            <p>Issued by: ___________________________</p>
            <p>Received by: ___________________________</p>
        </div>
    </main>
    @include('partials.page-actions')
</body>
</html>
