<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $onlyRejected ? 'Rejected & Not Done Tasks Report' : 'Task Performance Report' }} · {{ $name }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: A4 portrait; margin: 12mm; }
        @media print { .no-print { display: none !important; } body { background: none; } }
    </style>
</head>
<body class="bg-surface text-ink antialiased">
    <main class="mx-auto max-w-3xl p-4 sm:p-6">
        <div class="no-print mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-line bg-surface-muted px-4 py-3 text-sm text-ink-muted">
            <span>Use the browser's print dialog and choose "Save as PDF" to keep a copy.</span>
            <button type="button" data-page-action="print" class="rounded-md bg-primary-700 px-3 py-1.5 font-medium text-white hover:bg-primary-800">Print or save as PDF</button>
        </div>

        <header class="mb-5 flex flex-wrap items-start justify-between gap-4 border-b-2 border-ink pb-3">
            <div class="flex min-w-0 flex-wrap items-center gap-x-4 gap-y-2">
                <img src="{{ asset('images/logo.png') }}" alt="" class="h-12 w-auto">
                <div class="min-w-0">
                    <h1 class="text-lg font-semibold">{{ $onlyRejected ? 'Rejected & Not Done Tasks Report' : 'Task Performance Report' }}</h1>
                    <p class="text-sm">Staff: <strong>{{ $name }}</strong>@unless ($onlyRejected) · Total points: <strong class="tabular-nums">{{ $points }}</strong>@endunless</p>
                </div>
            </div>
            <p class="text-xs text-ink-muted">Date: {{ now()->format('d M Y') }}</p>
        </header>

        @php
            $total = count($details['approved']) + count($details['rejected']) + count($details['not_done']) + count($details['pending']);
            $sections = $onlyRejected
                ? ['rejected' => 'Rejected Tasks', 'not_done' => 'Not Done Tasks']
                : ['approved' => 'Approved Tasks', 'rejected' => 'Rejected Tasks', 'not_done' => 'Not Done Tasks', 'pending' => 'Pending Approval Tasks'];
        @endphp
        <div class="mb-5 grid grid-cols-2 gap-2 text-center sm:grid-cols-4 print:grid-cols-4">
            @foreach (['Total Assigned' => $total, 'Approved' => count($details['approved']), 'Rejected' => count($details['rejected']), 'Not Done' => count($details['not_done'])] as $label => $count)
                <div class="rounded border border-line bg-surface-muted px-2 py-2">
                    <div class="text-xs text-ink-muted">{{ $label }}</div>
                    <div class="text-lg font-bold tabular-nums">{{ $count }}</div>
                </div>
            @endforeach
        </div>

        @foreach ($sections as $key => $title)
            <section class="mb-5 break-inside-avoid-page">
                <h2 class="mb-2 border-b border-line-strong pb-1 text-sm font-semibold">{{ $title }} <span class="font-normal text-ink-muted">({{ count($details[$key]) }})</span></h2>
                @forelse ($details[$key] as $item)
                    <div class="mb-3 break-inside-avoid">
                        <p class="text-sm font-medium">{{ $loop->iteration }}. {{ is_array($item) ? $item['description'] : $item }}</p>
                        @if ($onlyRejected)
                            <p class="mt-1 text-[10px] text-ink-muted">Reason:</p>
                            <div class="h-8 rounded-sm border border-line-strong bg-surface-muted"></div>
                        @endif
                    </div>
                @empty
                    <p class="text-xs italic text-ink-muted">None</p>
                @endforelse
            </section>
        @endforeach
    </main>
    @include('partials.page-actions')
</body>
</html>
