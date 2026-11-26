<?php

namespace App\Http\Controllers\Installments;

use App\Livewire\Installments\AdvanceAccess;
use App\Livewire\Installments\AdvanceList;
use App\Queries\Installments\AdvanceQuery;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * The advance payment report (CI3 advance_pdf, IN4): CI3's table on an A4 landscape page, the list's filters. It needs
 * advance_csv (CI3's PDF checked nothing). A print-ready page (the browser saves it as PDF), as Special Tour's.
 */
class PrintReport
{
    public function __invoke(Request $request, AdvanceQuery $query)
    {
        AdvanceAccess::authorize('advance_csv');
        $inspector = AdvanceAccess::inspector();
        $f = AdvanceList::filters($request->query());
        $staff = $inspector === null ? $f['staff'] : null;

        $scope = array_filter([
            $f['date'] !== null ? 'Approved on '.Carbon::parse($f['date'])->format('d-m-Y') : 'All approved advances',
            $staff !== null ? $query->staffFilter()[$staff] ?? null : null,
            $f['vendor'] !== null ? $query->vendorChoices($inspector)[$f['vendor']] ?? null : null,
        ]);

        return view('installments.report', [
            'headers' => AdvanceQuery::REPORT_HEADERS,
            'rows' => $query->reportRows($inspector, $f['date'], $staff, $f['vendor']),
            'scope' => implode(' · ', $scope),
        ]);
    }
}
