<?php

namespace App\Livewire;

use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Living style guide for the design system (docs/ui/design-system.md). Registered only in the local
 * environment; every row below is labelled sample data, never real records.
 */
#[Layout('layouts.app')]
#[Title('UI kit')]
class UiKit extends Component
{
    #[Url]
    public string $search = '';

    #[Url]
    public string $sort = 'number';

    #[Url]
    public string $dir = 'asc';

    #[Url]
    public int $page = 1;

    public string $rc = '';

    /** Sample for x-ui.search-select: typed text and the chosen sample stop. */
    public string $stopSearch = '';

    public ?int $stopId = null;

    private const STOPS = ['Gurdwara Chowk', 'Bus Stand', 'Civil Hospital', 'Grain Market', 'Railway Crossing', 'Old Post Office', 'Water Tank', 'Primary School'];

    public function chooseStop(int $id): void
    {
        $this->stopId = isset(self::STOPS[$id]) ? $id : null;
        $this->stopSearch = '';
    }

    private const ROWS = [
        ['number' => 'PB65-AB-1021', 'academy' => 'Baru Sahib', 'type' => 'Bus', 'seats' => 52, 'status' => 'On time'],
        ['number' => 'HP17-C-4410', 'academy' => 'Rajgarh', 'type' => 'Van', 'seats' => 14, 'status' => 'Late'],
        ['number' => 'PB10-GH-7781', 'academy' => 'Cheema', 'type' => 'Bus', 'seats' => 40, 'status' => 'Absent'],
        ['number' => 'HR26-D-3302', 'academy' => 'Fatehgarh', 'type' => 'Mini bus', 'seats' => 26, 'status' => 'On time'],
        ['number' => 'PB65-AC-0912', 'academy' => 'Baru Sahib', 'type' => 'E-bike', 'seats' => 2, 'status' => 'Not marked'],
        ['number' => 'PB13-BK-5520', 'academy' => 'Talwandi', 'type' => 'Bus', 'seats' => 52, 'status' => 'On time'],
        ['number' => 'HP12-F-1180', 'academy' => 'Rajgarh', 'type' => 'Van', 'seats' => 14, 'status' => 'On time'],
        ['number' => 'PB08-DX-6634', 'academy' => 'Cheema', 'type' => 'Bus', 'seats' => 40, 'status' => 'Late'],
    ];

    public function sortBy(string $column): void
    {
        $this->dir = $this->sort === $column && $this->dir === 'asc' ? 'desc' : 'asc';
        $this->sort = $column;
        $this->page = 1;
    }

    public function updatedSearch(): void
    {
        $this->page = 1;
    }

    public function save(): void
    {
        $this->validate(['rc' => ['required', 'regex:/^[A-Z]{2}\d{2}-[A-Z]{1,2}-\d{4}$/']], [
            'rc.required' => 'Enter the RC number.',
            'rc.regex' => 'Use the format PB65-AB-1021.',
        ]);
        $this->dispatch('toast', message: 'Vehicle saved (sample, nothing was stored).', tone: 'success');
    }

    public function render()
    {
        $rows = collect(self::ROWS)
            ->filter(fn ($r) => $this->search === '' || str_contains(strtolower(implode(' ', $r)), strtolower($this->search)))
            ->sortBy($this->sort, SORT_NATURAL, $this->dir === 'desc')
            ->values();

        $perPage = 5;
        $paginator = new LengthAwarePaginator($rows->forPage($this->page, $perPage)->values(), $rows->count(), $perPage, $this->page, [
            'path' => route('ui-kit'),
            'query' => array_filter(['search' => $this->search, 'sort' => $this->sort, 'dir' => $this->dir]),
        ]);

        $stops = collect(self::STOPS)->map(fn ($name, $id) => ['id' => $id, 'name' => $name, 'hint' => 'Sample'])
            ->filter(fn ($s) => $this->stopSearch === '' || str_contains(strtolower($s['name']), strtolower(trim($this->stopSearch))))->values()->all();

        return view('livewire.ui-kit', ['rows' => $paginator, 'stops' => $stops, 'stopChosen' => self::STOPS[$this->stopId] ?? null]);
    }
}
