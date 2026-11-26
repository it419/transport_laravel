<?php

namespace App\Http\Controllers\Installments;

use App\Livewire\Installments\AdvanceAccess;
use App\Livewire\Installments\AdvanceList;
use App\Queries\Installments\AdvanceQuery;
use App\Support\CsvCell;
use Illuminate\Http\Request;

/** CI3 advance_csv (the bank's bulk-payment file): its 34 columns, approved advances with the list's filters; formula-safe. */
class ExportCsv
{
    public const HEADERS = ['Sr No', 'Beneficiary Code', 'Beneficiary Account Number', 'Amount to be transferred', 'Beneficiary Name', 'Drawee Location',
        'Print Location', 'Bene Address 1', 'Bene Address 2', 'Bene Address 3', 'Bene Address 4', 'Bene Address 5', 'Instruction Reference Number',
        'Customer Reference Number', 'Payment details 1', 'Payment details 2', 'Payment details 3', 'Payment details 4', 'Payment details 5',
        'Payment details 6', 'Payment details 7', 'Cheque Number', 'Transaction Date', 'MICR Number', 'IFSC Code', 'Beneficiary Bank Name',
        'Beneficiary Bank Branch Name', 'Beneficiary email', 'PAN Number', 'Vehicle No', 'Total Amount', 'TDS', 'Status', 'Remarks'];

    public function __invoke(Request $request, AdvanceQuery $query)
    {
        AdvanceAccess::authorize('advance_csv');
        $inspector = AdvanceAccess::inspector();
        $f = AdvanceList::filters($request->query());
        $rows = $query->csvRows($inspector, $f['date'], $inspector === null ? $f['staff'] : null, $f['vendor']);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}");
            fputcsv($out, self::HEADERS);
            foreach ($rows as $i => $row) {
                fputcsv($out, [$i + 1, ...array_map(fn ($cell) => CsvCell::safe($cell), $row)]);
            }
            fclose($out);
        }, 'advance-payments-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
