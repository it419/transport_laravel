<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Special Tour Report</title>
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
                <h1 class="text-lg font-semibold">Special Tour Report</h1>
                <p class="text-xs text-ink-muted">{{ $scope }} · {{ count($rows) }} {{ count($rows) === 1 ? 'tour' : 'tours' }} · printed {{ now()->format('d M Y, H:i') }}</p>
            </div>
        </header>

        <div class="overflow-x-auto print:overflow-visible">
        <table class="w-full min-w-240 border-collapse text-[8px] leading-tight print:min-w-0">
            <thead>
                <tr>
                    @foreach (['SRNO', 'Academy', 'Tour From', 'Tour To', 'Tour Type', 'From', 'To', 'Vehicle', 'Distance', 'Seat Capacity', 'Vendor', 'Vendor Contact', 'Bank', 'Account', 'IFSC Code', 'Bank Branch', 'Amount', 'Added Date', 'Approval Status'] as $header)
                        <th scope="col" class="border border-line-strong bg-surface-muted px-1 py-1 text-left font-semibold">{{ $header }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr class="break-inside-avoid">
                        <td class="border border-line px-1 py-0.5 tabular-nums">{{ $loop->iteration }}</td>
                        @foreach ($row as $cell)
                            <td class="border border-line px-1 py-0.5">{{ $cell }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="19" class="border border-line px-2 py-4 text-center text-ink-muted">No tours for these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
        </div>
    </main>
    @include('partials.page-actions')
</body>
</html>
