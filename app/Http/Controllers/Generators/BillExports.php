<?php

namespace App\Http\Controllers\Generators;

use App\Livewire\Generators\BillList;
use App\Livewire\Generators\GeneratorAccess;
use App\Queries\Generators\GeneratorQuery;
use App\Support\CsvCell;
use Illuminate\Http\Request;

/**
 * CI3 csv_download (its 22 columns, one row per bill line) and pdf_download (a print-ready page titled "Generator
 * bills"; CI3's PDF said "Extra KM" and checked nothing), both with csv_download, the user's academies and the list's
 * filters; formula-safe.
 */
class BillExports
{
    public const CSV_HEADERS = ['SRNO', 'Zone', 'Academy', 'Type of Work', 'Bill Date', 'Bill No.', 'Quantity', 'Rate', 'Amount', 'Generator Number', 'Average',
        'Generator Type', 'Fuel Type', 'Agency Name', 'Account Number', 'Bank Name', 'Branch Name', 'IFSC Code', 'Approved by Inspactor', 'Inspactor Approval Date',
        'Approved by Maintenance Incharge', 'Created Date'];

    /** @return array{0: list<int>|null, 1: array{year: ?int, month: ?int, academy: ?int, approval: ?string}} */
    private static function scope(Request $request, GeneratorQuery $query): array
    {
        GeneratorAccess::authorize('csv_download');
        $academies = GeneratorAccess::academies();

        return [$academies, BillList::filters($request->query(), $query->academyChoices($academies))];
    }

    public function csv(Request $request, GeneratorQuery $query)
    {
        [$academies, $f] = self::scope($request, $query);
        $rows = $query->csvRows($academies, $f['year'], $f['month'], $f['academy'], $f['approval']);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}");
            fputcsv($out, self::CSV_HEADERS);
            foreach ($rows as $i => $row) {
                // the account keeps CI3's leading apostrophe (text in spreadsheets); the rest is made formula-safe
                fputcsv($out, [$i + 1, ...array_map(fn ($cell) => str_starts_with((string) $cell, "'") ? $cell : CsvCell::safe($cell), $row)]);
            }
            fclose($out);
        }, 'generator-bills-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function report(Request $request, GeneratorQuery $query)
    {
        [$academies, $f] = self::scope($request, $query);
        // user, 2026-11-27: with no month or year chosen the page prints the current month (every active bill was
        // 5.5 MB of HTML); ?all=1 prints every bill, as CI3's PDF did
        $defaulted = $f['year'] === null && $f['month'] === null && ! $request->boolean('all');
        if ($defaulted) {
            [$f['year'], $f['month']] = [now()->year, now()->month];
        }
        $months = collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => now()->setDate(2026, $m, 1)->format('F')])->all();
        $scope = array_filter([
            $f['academy'] !== null ? $query->academyChoices($academies)[$f['academy']] : 'All your academies',
            $f['month'] !== null ? $months[$f['month']].($f['year'] !== null ? ' '.$f['year'] : '') : ($f['year'] !== null ? (string) $f['year'] : null),
            $f['approval'] !== null ? GeneratorQuery::APPROVALS[$f['approval']] : null,
        ]);

        return view('generators.report', [
            'headers' => GeneratorQuery::REPORT_HEADERS,
            'rows' => $query->reportRows($academies, $f['year'], $f['month'], $f['academy'], $f['approval']),
            'scope' => implode(' · ', $scope),
            'allUrl' => $defaulted ? route('generators.bills.report', array_filter(['academy' => $f['academy'], 'approval' => $f['approval']]) + ['all' => 1]) : null,
        ]);
    }
}
