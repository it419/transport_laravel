<?php

namespace App\Livewire\Task;

use App\Queries\Task\TaskQuery;
use App\Services\Task\TaskAccess;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Task points (CI3 Task::points + points_listing + get_task_details): per staff member, tasks by outcome and the points
 * CI3 computes (+100 accepted, -50 rejected, -100 not done; TK2); filters role and staff; one staff member's tasks in a
 * dialog with its two reports (print-ready pages); CSV. Everything needs "points" (CI3's details checked nothing).
 */
#[Layout('layouts.app')]
#[Title('Task points')]
class TaskPoints extends Component
{
    #[Url]
    public ?int $role = null;

    #[Url]
    public ?int $staff = null;

    #[Locked]
    public ?int $detailsFor = null;

    public function mount(TaskAccess $access): void
    {
        abort_unless($access->allows(auth()->user(), 'points'), 403);
    }

    /** @return array{role: ?int, staff: ?int} the filters that apply (values outside the options are ignored; shared with the CSV) */
    public static function filters(array $input, TaskQuery $query): array
    {
        $int = fn ($v) => is_int($v) || (is_string($v) && ctype_digit($v)) ? (int) $v : null;
        $role = $int($input['role'] ?? null);
        $staff = $int($input['staff'] ?? null);

        return [
            'role' => $role !== null && isset($query->pointsRoleChoices()[$role]) ? $role : null,
            'staff' => $staff !== null && isset($query->pointsStaffChoices()[$staff]) ? $staff : null,
        ];
    }

    public function showDetails(int $staffId, TaskAccess $access): void
    {
        abort_unless($access->allows(auth()->user(), 'points'), 403);
        $this->detailsFor = $staffId;
        $this->dispatch('open-modal', 'task-details');
    }

    public function render(TaskQuery $query, TaskAccess $access)
    {
        abort_unless($access->allows(auth()->user(), 'points'), 403);
        $filters = self::filters(['role' => $this->role, 'staff' => $this->staff], $query);
        $details = $this->detailsFor !== null ? $query->details($this->detailsFor) : null;

        return view('livewire.task.task-points', [
            'rows' => $query->points($filters['staff'], $filters['role']),
            'roles' => $query->pointsRoleChoices(),
            'people' => $query->pointsStaffChoices(),
            'details' => $details,
            'detailsPoints' => $details ? self::detailsPoints($details) : 0,
            'csv' => route('task.points.csv', array_filter($filters, fn ($v) => $v !== null)),
        ]);
    }

    /** CI3's dialog total: accepted x 100, rejected x -50, not done x -100 (its own rule, slightly different from the list's). */
    public static function detailsPoints(array $details): int
    {
        return count($details['approved']) * 100 - count($details['rejected']) * 50 - count($details['not_done']) * 100;
    }
}
