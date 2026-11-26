{{-- CI3 send_advance_payment_email's HTML (function_helper.php), values escaped. Email clients need inline styles. --}}
<!DOCTYPE html>
<html>
<head><meta charset="utf-8"></head>
<body style="font-family: Arial, sans-serif; background-color:#f8fafc; margin:0; padding:20px; color:#333;">
    <table width="100%" border="0" cellspacing="0" cellpadding="0" style="max-width:650px; margin:auto; background:#ffffff; border:1px solid #e2e8f0; border-radius:6px; padding:20px 24px;">
        <tr>
            <td>
                <table width="100%" border="0" cellspacing="0" cellpadding="0" style="margin-bottom:14px; padding-bottom:10px; border-bottom:1px solid #e2e8f0;">
                    <tr>
                        <td><h3 style="margin:0; font-size:16px; color:#1e293b;">Advance Payment {{ $approved ? 'Approved' : 'Request' }}</h3></td>
                        <td align="right">
                            @if ($approved)
                                <span style="background:#28a745;color:#fff;padding:4px 10px;border-radius:3px;font-size:12px;font-weight:bold;">Approved</span>
                            @else
                                <span style="background:#ffc107;color:#212529;padding:4px 10px;border-radius:3px;font-size:12px;font-weight:bold;">Pending Approval</span>
                            @endif
                        </td>
                    </tr>
                </table>
                <p style="margin:10px 0 14px 0; font-size:14px; line-height:1.5;">
                    @if ($approved)
                        The following Advance Payment request has been <strong>approved</strong>:
                    @else
                        A new Advance Payment request has been submitted and is pending review:
                    @endif
                </p>
                <table width="100%" border="0" cellspacing="0" cellpadding="8" style="border-collapse:collapse; font-size:13px; margin:14px 0;">
                    @php
                        $lines = [['Request ID:', '#'.$id], ['Advance To:', $advanceTo], [$beneficiaryLabel.':', $beneficiary], ['Advance Amount:', $amount]];
                        if (! $isAgency) {
                            $lines[] = ['No. of Installments:', $installments];
                        }
                        array_push($lines, ['Reason:', $reason ?: 'NA'], ['Due Date:', $dueDate ?: 'NA'], ['Remarks:', $remarks ?: 'None'], ['Requested By:', $requestedBy]);
                        if ($approved) {
                            $lines[] = ['Approved By:', $approvedBy];
                        }
                    @endphp
                    @foreach ($lines as $i => [$label, $value])
                        <tr style="{{ $i % 2 === 0 ? 'background:#f8fafc; ' : '' }}border-bottom:1px solid #edf2f7;">
                            <td width="35%" style="font-weight:bold; color:#475569;">{{ $label }}</td>
                            <td width="65%" style="color:#0f172a;{{ $label === 'Advance Amount:' ? ' font-size:14px; font-weight:bold;' : '' }}">{!! nl2br(e($value)) !!}</td>
                        </tr>
                    @endforeach
                </table>
                <div style="text-align:center; margin:20px 0 10px 0;">
                    <a href="{{ $viewUrl }}" style="background:#1e3a8a; color:#ffffff; padding:9px 20px; text-decoration:none; border-radius:4px; font-size:13px; font-weight:bold; display:inline-block;">View Advance Payment Details</a>
                </div>
                <div style="margin-top:18px; padding-top:10px; border-top:1px solid #edf2f7; text-align:center; font-size:11px; color:#94a3b8;">
                    This is an automated notification. Please do not reply directly to this email.
                </div>
            </td>
        </tr>
    </table>
</body>
</html>
