@php
    use App\Services\Interview\InterviewLists;
    $displayName = \App\Support\Name::display($r->name);
    $date = fn ($d) => $d && $d !== '0000-00-00' ? \Illuminate\Support\Carbon::parse($d)->format('d-m-Y') : '—';
    $aadhaar = (int) $r->aadhar_number === InterviewLists::AADHAAR_CLAMPED
        ? 'Can’t be stored: the database column is too small for a 12-digit Aadhaar'
        : ((int) $r->aadhar_number ?: '—');
    $fields = [
        'Role' => $r->role_name ?: '—',
        'Mobile number' => $r->mobile_no,
        'Aadhaar number' => $aadhaar,
        'Qualification' => $r->qualification ?: '—',
        'Experience' => $r->experience ?: '—',
        'Previous salary' => $r->prev_salary ?: '—',
        'Previous employer' => $r->prev_emp ?: '—',
        'Found us through' => InterviewLists::PLATFORMS[(int) $r->int_info] ?? '—',
        'Reference' => (int) $r->int_info === InterviewLists::PLATFORM_REFERENCE ? ($r->reference ?: '—') : null,
        'Added' => $date($r->added_date),
        'Last edited' => $date($r->updated_date) === '—' ? null : $date($r->updated_date),
    ];
@endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['People' => null, 'Interview Management' => route('interview.index'), $displayName => null]" :title="$displayName">
        @if ($canEdit)<x-ui.button variant="secondary" icon="wrench" :href="route('interview.edit', $r->int_id)">Edit</x-ui.button>@endif
    </x-ui.page-header>

    <div class="grid gap-5 lg:grid-cols-3">
        <x-ui.card title="Candidate" icon="user" class="lg:col-span-2" flush>
            <dl class="divide-y divide-line">
                @foreach ($fields as $label => $value)
                    @continue($value === null)
                    <div class="grid grid-cols-3 gap-4 px-4 py-3 text-sm">
                        <dt class="text-ink-subtle">{{ $label }}</dt>
                        <dd class="col-span-2 wrap-break-word text-ink">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        </x-ui.card>

        <x-ui.card title="Decision" icon="check-circle">
            @if ((int) $r->int_approval_status === 1)
                <x-ui.badge tone="success" dot>Approved</x-ui.badge>
                <dl class="mt-4 space-y-3 text-sm">
                    <div><dt class="text-ink-subtle">Salary</dt><dd class="tabular-nums text-ink">{{ $r->salary ? number_format($r->salary) : '—' }}</dd></div>
                    <div><dt class="text-ink-subtle">Remarks</dt><dd class="text-ink">{{ $r->remarks ?: '—' }}</dd></div>
                    <div><dt class="text-ink-subtle">Approved on</dt><dd class="text-ink">{{ $date($r->approval_date) }}</dd></div>
                </dl>
            @else
                <x-ui.badge tone="neutral" dot>Not approved</x-ui.badge>
                @if ((int) $r->unapprove_reason)
                    <dl class="mt-4 space-y-3 text-sm">
                        <div><dt class="text-ink-subtle">Reason</dt><dd class="text-ink">{{ InterviewLists::UNAPPROVE_REASONS[(int) $r->unapprove_reason] ?? '—' }}</dd></div>
                        <div><dt class="text-ink-subtle">Remarks</dt><dd class="text-ink">{{ $r->unapprove_remarks ?: '—' }}</dd></div>
                    </dl>
                @endif
            @endif
        </x-ui.card>
    </div>
</div>
