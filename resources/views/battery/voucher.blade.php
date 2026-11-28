@php($when = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d-m-Y H:i') : '—')
@php($fields = fn ($b) => [
    'Model' => $b->battery_model ?? 'NA', 'Make' => $b->battery_make ?? 'NA', 'Serial number' => $b->battery_serial_number ?: 'NA',
    'Odometer' => $b->odo_meter ?: '—', 'Purchase date' => $b->purchase_date ?: 'Unknown',
])
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Battery change voucher · {{ $vehicle->rc_number }}</title>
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

        <header class="mb-6 flex items-center gap-4 border-b border-line pb-4">
            <img src="{{ asset('images/logo.png') }}" alt="" class="h-14 w-auto">
            <div>
                <h1 class="text-xl font-semibold tracking-tight">Battery change voucher</h1>
                <p class="text-sm text-ink-muted">Katebaa Rural Services and Solutions · change no. {{ $old->id }}</p>
            </div>
        </header>

        <dl class="mb-6 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
            <div><dt class="text-ink-subtle">Vehicle</dt><dd class="font-semibold">{{ $vehicle->rc_number }}</dd></div>
            <div><dt class="text-ink-subtle">Academy</dt><dd>{{ $vehicle->academy ?? 'NA' }}</dd></div>
            <div><dt class="text-ink-subtle">Changed on</dt><dd class="tabular-nums">{{ $when($old->created_at) }}</dd></div>
            <div><dt class="text-ink-subtle">Changed by</dt><dd>{{ $staff[(int) $old->created_by] ?? '—' }}</dd></div>
        </dl>

        <div class="grid gap-4 sm:grid-cols-2">
            <section class="rounded-lg border border-line p-4 break-inside-avoid">
                <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-ink-muted">Battery taken off</h2>
                <dl class="grid gap-2 text-sm">
                    @foreach ($fields($old) + ['Fitted on' => $when($old->old_added_date).(isset($staff[(int) $old->old_created_by]) ? ' · '.$staff[(int) $old->old_created_by] : '')] as $label => $value)
                        <div class="flex justify-between gap-3"><dt class="text-ink-subtle">{{ $label }}</dt><dd class="text-right tabular-nums">{{ $value }}</dd></div>
                    @endforeach
                </dl>
            </section>
            <section class="rounded-lg border border-line p-4 break-inside-avoid">
                <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-ink-muted">Battery fitted in its place</h2>
                @if ($new)
                    <dl class="grid gap-2 text-sm">
                        @foreach ($fields($new) as $label => $value)
                            <div class="flex justify-between gap-3"><dt class="text-ink-subtle">{{ $label }}</dt><dd class="text-right tabular-nums">{{ $value }}</dd></div>
                        @endforeach
                    </dl>
                    <p class="mt-3 text-xs text-ink-subtle">
                        @if ($newIsCurrent)
                            {{ (int) ($new->status ?? 1) === 1 ? 'The battery on the vehicle now · '.$approval.'.' : 'No longer active: taken off when the vehicle moved to another academy.' }}
                        @else
                            Itself changed later on {{ $when($new->created_at) }}.
                        @endif
                    </p>
                @else
                    <p class="text-sm text-ink-muted">Not shown: the battery is no longer there, or it is now on a vehicle outside your academies.</p>
                @endif
            </section>
        </div>

        <section class="mt-4 rounded-lg border border-line p-4 break-inside-avoid">
            <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-ink-muted">Reason for the change</h2>
            <p class="text-sm">{{ trim((string) $old->remarks) !== '' ? $old->remarks : 'None given (the battery was 1.5 years old or more, or the change was made by the old system).' }}</p>
        </section>

        <section class="mt-6">
            <h2 class="mb-2 text-sm font-semibold">Earlier changes of this vehicle</h2>
            <div class="overflow-x-auto print:overflow-visible">
            <table class="w-full min-w-120 border-collapse text-xs print:min-w-0">
                <thead>
                    <tr>
                        @foreach (['Changed', 'Model', 'Make', 'Serial number', 'Odometer', 'Purchased'] as $h)
                            <th scope="col" class="border border-line-strong bg-surface-muted px-2 py-1 text-left font-semibold">{{ $h }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($earlier as $e)
                        <tr class="break-inside-avoid">
                            <td class="border border-line px-2 py-1 tabular-nums">{{ $when($e->created_at) }}</td>
                            <td class="border border-line px-2 py-1">{{ $e->battery_model ?? 'NA' }}</td>
                            <td class="border border-line px-2 py-1">{{ $e->battery_make ?? 'NA' }}</td>
                            <td class="border border-line px-2 py-1 tabular-nums">{{ $e->battery_serial_number ?: 'NA' }}</td>
                            <td class="border border-line px-2 py-1 tabular-nums">{{ $e->odo_meter }}</td>
                            <td class="border border-line px-2 py-1 tabular-nums">{{ $e->purchase_date ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="border border-line px-2 py-3 text-center text-ink-muted">No earlier change.</td></tr>
                    @endforelse
                </tbody>
            </table>
            </div>
        </section>

        <p class="mt-8 text-center text-xs text-ink-subtle">Printed {{ now()->format('d-m-Y H:i') }} · for internal use only</p>
    </main>
    @include('partials.page-actions')
</body>
</html>
