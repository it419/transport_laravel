<?php

namespace App\Http\Controllers\Tour;

use App\Livewire\Tour\TourList;
use App\Queries\Tour\TourQuery;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

/**
 * The tour report (CI3 Specialtour::pdf_download, decision ST7): CI3's table on an A4 landscape page with a fixed title
 * ("Special Tour Report"; CI3's header said "Extra KM"), the list's filters and the staff member's academies. It is a
 * print-ready page (the browser saves it as PDF) until a PDF library is installed.
 */
class PrintReport
{
    public function __invoke(Request $request, TourQuery $query)
    {
        Gate::authorize('menu', 'tour');
        [$allowed, $filters] = ExportFilters::from($request, $query);

        $scope = array_filter([
            $filters['academy'] !== null ? $query->academyOptions($allowed)[$filters['academy']] : 'All academies',
            $filters['year'] !== null && $filters['month'] !== null ? Carbon::create($filters['year'], $filters['month'], 1)->format('F Y') : null,
            TourList::APPROVAL[$filters['approval']] ?? null,
        ]);

        return view('tour.report', [
            'headers' => TourQuery::EXPORT_HEADERS,
            'rows' => $query->exportRows($allowed, $filters['academy'], $filters['year'], $filters['month'], $filters['approval']),
            'scope' => implode(' · ', $scope),
        ]);
    }
}
