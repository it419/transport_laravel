# Interview Management (Pilot Module) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Move CI3's Interview Management module (candidate list, add/edit, view, approve/unapprove, CSV export) into Laravel, writing the same `interview_candidate` rows CI3 and the mobile app expect, and point the sidebar's Interview links at the new pages.

**Architecture:** Spec §9 layering: an Eloquent model for the table, a query class for listing/export SQL, a service for the writes (create, update, approve, unapprove), Livewire pages built from the `x-ui` design-system components, and a CSV controller. `App\Shell\PortedPages` maps the two CI3 menu paths to the new routes, so the sidebar and command palette open Laravel instead of the SSO bridge. A generic `migration:compare` command (spec §11.2) compares the legacy listing SQL with the new query on the real database.

**Tech Stack:** Laravel 13, PHP 8.3, Livewire 4 (`Route::livewire`, `WithPagination`), Pest 4, MariaDB (`transport2`, non-strict `sql_mode` on the `mysql` connection), the `x-ui` Blade components in `resources/views/components/ui/`.

**Spec:** `docs/superpowers/specs/2026-11-06-laravel-migration-design.md` (§6 database rules, §8 permissions, §9 module pattern, §10 phase 2, §11 parity). Module facts: `docs/migration/modules.md` (§ "Recommended pilot: Interview Management", § "1. Interview Management"). CI3 source: `legacy/application/controllers/Interview.php`, `legacy/application/views/admin/interview_management/*.php`, `legacy/application/controllers/api/Staff_api.php` (`get_interview_candidate`, `approve_interview_candidate`).

## Decisions to confirm before execution

CI3 behaviour that this plan does **not** copy, or that the spec leaves open. The plan is written with the **recommended** choice; change the task named if the user picks otherwise.

| # | CI3 today | Plan (recommended) | Task |
|---|---|---|---|
| D1 | Editing a candidate through the form overwrites `added_date` (today) and `created_by` (the editor), so edited records jump to the top of the list; `updated_date` is not set. | Edits keep `added_date` and `created_by`, and set `updated_date` to today. | 2 |
| D2 | `aadhar_number` is `int(12)`: every 12-digit Aadhaar is silently stored as `2147483647` (83 of 86 rows locally). The table cannot be altered (spec §6). | Keep CI3 storage (the value is lost exactly as in CI3), keep the field required with a 12-digit check, and show "Not stored (the old system's column is too small)" wherever the stored value is `2147483647`. Fix the column when CI3 is retired. | 2, 5 |
| D3 | Web approve never sets `approval_date` (all 86 rows `0000-00-00`); the mobile API's approve does. | Web approve sets `approval_date` to today, like the mobile API. | 2 |
| D4 | The CSV export ignores the role filter (the button sends `?id=`, the controller reads POST). | The export uses the role filter and search on screen. | 3 |
| D5 | n/a (spec §9 says listings and forms use Filament's standalone Table/Form packages). | Build with Livewire + the `x-ui` components (design system v1, `docs/ui/design-system.md`). Filament's CSS was removed from the base layout for speed (commit 2892036) and its look does not match the design system. Spec §9 gets a one-line amendment in Task 7. | 3–5, 7 |
| D6 | Saving a new candidate has no permission check; approve/unapprove endpoints have none either (only the buttons are hidden). | Server-side checks: create needs `add_interview`; edit needs `add_interview` **and** `update_interview` (CI3's effective rule: the edit page checks `add_interview`, the save checks `update_interview`); view needs `view_interview_candidate`; list and export need `interview`; approve/unapprove need role `admin`, `hr` or `office_assistant` (the roles CI3 shows the buttons to). | 2–5 |
| D7 | The list has no search and no link to the view page; sorting is off. | Add a search box (name or mobile), a View action (for `view_interview_candidate`), and sorting by name and added date. Default order stays `added_date DESC` (ties: newest id first). | 3 |
| D8 | `int_id` is the primary key; the local copy of the table has lost its `AUTO_INCREMENT`, so CI3 can add one more candidate locally (id 0) and then fails. | Laravel assigns `MAX(int_id) + 1` under a MySQL named lock. This also works where `AUTO_INCREMENT` still exists (an explicit id moves the counter on). | 2 |
| D9 | When "Where did the candidate find about us" is not "Reference", the hidden Reference field is still saved with whatever it held. | Reference is saved only when the platform is Reference (4); otherwise `''`. | 2 |

## Global Constraints

- Every migration declares `protected $connection = 'laravel';` and creates only `lv_` tables; **never alter a legacy table** (enforced by `tests/Feature/Setup/DatabaseSetupTest.php`). This plan adds **no** migration.
- All SQL uses bindings; never copy string-concatenated SQL from `legacy/`.
- Reads and writes of `interview_candidate` and `roles` go through the default `mysql` connection (non-strict `sql_mode`, like CI3). Columns CI3 leaves out on insert are left out here too, so MySQL fills the same implicit defaults (`0`, `''`, `0000-00-00`).
- Dates shown as `d-m-Y` (CI3). `added_date`, `updated_date`, `approval_date` are `DATE` columns: write `now()->toDateString()`.
- `int_approval_status`: `1` = Approved, `0` = Not approved (every new record starts at `0`, exactly as CI3's implicit default). The mobile app (`Staff_api`) reads `status = 1`, the `roles` join and `added_date`; keep all three valid on every write.
- Screens use `x-ui` components and semantic tokens only (no raw hex); show real data only; check light and dark mode, 390 px and 768 px, Firefox (`docs/ui/design-system.md` checklist).
- Permission checks use `Gate::allows('menu', '<slug>')` / `Gate::authorize(...)` (port of `CommonModel::accessauth`; role `admin` passes everything).
- Tests: `php artisan testdb:prepare --env=testing` once, then `./vendor/bin/pest`. Fixtures live in `tests/Support/Legacy.php`. Outbound HTTP is blocked in tests.
- After code changes: `npm run build` (views/CSS) and `graphify update .`.
- Commit messages end with `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.

## Review Focus

1. **Two people adding candidates at the same moment.** Expect two rows with different ids, never a duplicate-key error. Test: Task 2, "assigns the next id after the highest, even with gaps and a row at 0".
2. **The mobile app still sees candidates created or edited in Laravel.** Expect `Staff_api::get_interview_candidate`'s SQL to return them. Test: Task 2, "rows written by Laravel are returned by the mobile API's query".
3. **Names and searches with quotes or SQL characters** (CI3 concatenates SQL). Expect them saved and found literally. Test: Task 3, "searches names with quotes literally".
4. **Out-of-range numbers** (a salary of 99999999999 into `int(10)`, a 13-digit Aadhaar, a 20-digit mobile). Expect a validation message, not a 500 or a silently clamped value. Tests: Task 3 (approve salary), Task 4 (form fields).
5. **A role that can list but not edit or approve** (for example CTS with only `interview`). Expect no Edit/Approve/Unapprove actions, and 403 if the URL or Livewire action is called directly. Tests: Task 3, Task 4.

---

## File structure

| File | Responsibility |
|---|---|
| `app/Models/InterviewCandidate.php` | Table mapping for `interview_candidate` (key `int_id`, no timestamps). |
| `app/Services/Interview/InterviewLists.php` | The fixed option lists CI3 hard-codes in its views (platforms, unapprove reasons) and the approver roles. |
| `app/Queries/Interview/InterviewCandidateQuery.php` | Listing (filter, search, sort, paginate), export rows, one candidate with its role name, role and academy options. |
| `app/Services/Interview/InterviewCandidates.php` | Writes: create (id under lock), update, approve, unapprove. |
| `app/Livewire/Interview/CandidateList.php` + `resources/views/livewire/interview/candidate-list.blade.php` | List page with filter, search, sort, pagination, approve/unapprove dialogs. |
| `app/Livewire/Interview/CandidateForm.php` + `resources/views/livewire/interview/candidate-form.blade.php` | Add and edit form. |
| `app/Livewire/Interview/CandidateShow.php` + `resources/views/livewire/interview/candidate-show.blade.php` | View page. |
| `app/Http/Controllers/Interview/ExportCandidates.php` | CSV download. |
| `app/Shell/PortedPages.php` | CI3 menu path → Laravel route for ported pages. |
| `app/Shell/Navigation.php` (modify) | Use `PortedPages` for item URLs; area for interview routes; full URLs in the client JSON. |
| `resources/js/app.js` (modify) | `$store.nav.url()` returns full URLs unchanged. |
| `app/Migration/Parity/Comparison.php`, `app/Migration/Parity/InterviewListingComparison.php`, `app/Console/Commands/MigrationCompare.php` | `php artisan migration:compare interview` (spec §11.2). |
| `routes/web.php` (modify) | Interview routes. |
| `tests/Support/Legacy.php` (modify) | `interviewCandidate()`, `academyNamed()` fixtures. |
| `docs/migration/parity/interview.md` | Side-by-side review checklist (spec §11.3). |

---

### Task 1: Model, option lists, query class and fixtures

**Files:**
- Create: `app/Models/InterviewCandidate.php`, `app/Services/Interview/InterviewLists.php`, `app/Queries/Interview/InterviewCandidateQuery.php`
- Modify: `tests/Support/Legacy.php` (append two fixtures before the final `}`)
- Test: `tests/Feature/Interview/InterviewCandidateQueryTest.php`

**Interfaces:**
- Produces:
  - `App\Models\InterviewCandidate` (Eloquent, `$table = 'interview_candidate'`, `$primaryKey = 'int_id'`, `$incrementing = false`, `$timestamps = false`, `$guarded = []`).
  - `App\Services\Interview\InterviewLists::PLATFORMS: array<int,string>`, `::UNAPPROVE_REASONS: array<int,string>`, `::APPROVER_ROLES: list<string>`, `::AADHAAR_CLAMPED = 2147483647`.
  - `App\Queries\Interview\InterviewCandidateQuery`:
    - `listing(?int $roleId = null, string $search = '', string $sort = 'added_date', string $direction = 'desc'): \Illuminate\Database\Query\Builder` (rows: all `interview_candidate` columns as `ic.*` plus `role_name`).
    - `exportRows(?int $roleId = null, string $search = ''): \Illuminate\Support\Collection`
    - `find(int $id): ?object` (all columns plus `role_name`)
    - `roleOptions(): array<int,string>` (roles with `status = 1`, by id)
    - `academyOptions(): array<int,string>` (all academies, by `academy_id`, like CI3 `get_all_academies`)
    - `const PER_PAGE = 25`, `const SORTS = ['added_date', 'name']`
  - Fixtures: `Legacy::interviewCandidate(array $attrs = []): int` (returns `int_id`), `Legacy::academyNamed(string $name, int $status = 1): int` (returns `academy_id`).

- [ ] **Step 1: Add the fixtures**

Append to `tests/Support/Legacy.php` inside the class:

```php
    /** One interview_candidate row shaped like CI3 writes it (all NOT NULL columns filled). Returns int_id. */
    public static function interviewCandidate(array $attrs = []): int
    {
        $id = $attrs['int_id'] ?? ((int) DB::table('interview_candidate')->max('int_id') + 1);
        DB::table('interview_candidate')->insert(array_merge([
            'role_id' => 6, 'name' => 'Test Candidate', 'mobile_no' => '9876500000', 'aadhar_number' => 2147483647,
            'qualification' => 'B.Tech', 'experience' => '2 years', 'prev_salary' => '20000', 'prev_emp' => 'ABC Ltd',
            'int_info' => 5, 'reference' => '', 'created_by' => 1, 'added_date' => '2026-11-01', 'updated_date' => '0000-00-00',
            'status' => 1, 'remarks' => '', 'salary' => 0, 'academy_id' => 0, 'unapprove_reason' => 0, 'unapprove_remarks' => '',
            'int_approval_status' => 0, 'approval_date' => '0000-00-00',
        ], $attrs, ['int_id' => $id]));

        return (int) $id;
    }

    /** academy.id is the AUTO_INCREMENT key, but CI3 stores academy.academy_id (Interview.php L327). Returns academy_id. */
    public static function academyNamed(string $name, int $status = 1): int
    {
        $academyId = (int) DB::table('academy')->max('academy_id') + 1;
        DB::table('academy')->insert([
            'academy_id' => $academyId, 'erp_academy_id' => 0, 'academy' => $name, 'zone_id' => 1,
            'status' => $status, 'added_date' => '2026-01-01 00:00:00',
        ]);

        return $academyId;
    }
```

- [ ] **Step 2: Write the failing test**

`tests/Feature/Interview/InterviewCandidateQueryTest.php`:

```php
<?php

use App\Queries\Interview\InterviewCandidateQuery;
use Tests\Support\Legacy;

beforeEach(function () {
    Legacy::role(6, 'cts');
    Legacy::role(26, 'civil_engineer');
    \Illuminate\Support\Facades\DB::table('roles')->where('id', 6)->update(['role_name' => 'CTS']);
    \Illuminate\Support\Facades\DB::table('roles')->where('id', 26)->update(['role_name' => 'Civil Engineer']);
    $this->query = new InterviewCandidateQuery();
});

it('lists active candidates newest first, with the role name, like CI3 interview_listing', function () {
    $old = Legacy::interviewCandidate(['name' => 'Old', 'added_date' => '2026-10-01']);
    $new = Legacy::interviewCandidate(['name' => 'New', 'added_date' => '2026-11-05', 'role_id' => 26]);
    $sameDayLater = Legacy::interviewCandidate(['name' => 'Same day, higher id', 'added_date' => '2026-11-05']);
    Legacy::interviewCandidate(['name' => 'Deleted', 'status' => 0]);

    $rows = $this->query->listing()->get();

    expect($rows->pluck('int_id')->all())->toBe([$sameDayLater, $new, $old])
        ->and($rows->firstWhere('int_id', $new)->role_name)->toBe('Civil Engineer');
});

it('filters by role and searches name or mobile with bindings', function () {
    Legacy::interviewCandidate(['name' => "D'Souza", 'mobile_no' => '9811111111']);
    Legacy::interviewCandidate(['name' => 'Kaur', 'mobile_no' => '9822222222', 'role_id' => 26]);

    expect($this->query->listing(roleId: 26)->pluck('name')->all())->toBe(['Kaur'])
        ->and($this->query->listing(search: "D'Sou")->pluck('name')->all())->toBe(["D'Souza"])
        ->and($this->query->listing(search: '98222')->pluck('name')->all())->toBe(['Kaur'])
        ->and($this->query->listing(search: "' OR 1=1 --")->count())->toBe(0);
});

it('sorts only by allowed columns', function () {
    Legacy::interviewCandidate(['name' => 'Bala', 'added_date' => '2026-11-01']);
    Legacy::interviewCandidate(['name' => 'Amar', 'added_date' => '2026-10-01']);

    expect($this->query->listing(sort: 'name', direction: 'asc')->pluck('name')->all())->toBe(['Amar', 'Bala'])
        ->and($this->query->listing(sort: 'mobile_no; DROP TABLE x', direction: 'sideways')->pluck('name')->all())->toBe(['Bala', 'Amar']);
});

it('finds one candidate with its role name and gives the option lists', function () {
    $id = Legacy::interviewCandidate(['name' => 'Pargat']);
    $academy = Legacy::academyNamed('Baru Sahib');
    Legacy::academyNamed('Closed academy', status: 0);

    expect($this->query->find($id)->role_name)->toBe('CTS')
        ->and($this->query->find(999999))->toBeNull()
        ->and($this->query->roleOptions())->toMatchArray([6 => 'CTS', 26 => 'Civil Engineer'])
        ->and($this->query->academyOptions())->toHaveKey($academy) // CI3 lists all academies, closed ones too
        ->and(count($this->query->academyOptions()))->toBe(2);
});
```

- [ ] **Step 3: Run it to verify it fails**

Run: `./vendor/bin/pest tests/Feature/Interview/InterviewCandidateQueryTest.php`
Expected: FAIL with `Class "App\Queries\Interview\InterviewCandidateQuery" not found`.

- [ ] **Step 4: Write the model, the lists and the query**

`app/Models/InterviewCandidate.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Legacy table interview_candidate (CI3 Interview + Staff_api). int_id is assigned by InterviewCandidates::create. */
class InterviewCandidate extends Model
{
    protected $table = 'interview_candidate';

    protected $primaryKey = 'int_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];
}
```

`app/Services/Interview/InterviewLists.php`:

```php
<?php

namespace App\Services\Interview;

/** Fixed lists CI3 hard-codes in its interview views and controller. */
final class InterviewLists
{
    /** int_info: "Where did the Candidate find about us" (add_interview.php). */
    public const PLATFORMS = [1 => 'Naukri.com', 2 => 'Linkedin', 3 => 'Newspaper Ad', 4 => 'Reference', 5 => 'Walk In'];

    public const PLATFORM_REFERENCE = 4;

    /** unapprove_reason (Interview::unapprove_candidate). */
    public const UNAPPROVE_REASONS = [1 => 'Higher Salary Expectation', 2 => 'Skills not Satisfactory', 3 => 'Travel Issues', 4 => 'Other'];

    /** Roles CI3 shows Approve/Unapprove to (Interview::interview_listing L189-195). */
    public const APPROVER_ROLES = ['admin', 'hr', 'office_assistant'];

    /** aadhar_number is int(12): every 12-digit Aadhaar is stored as this (decision D2). */
    public const AADHAAR_CLAMPED = 2147483647;
}
```

`app/Queries/Interview/InterviewCandidateQuery.php`:

```php
<?php

namespace App\Queries\Interview;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reads for Interview Management. Base rule copied from CI3 Interview::interview_listing (L163-235):
 * status = 1, optional role filter, ORDER BY added_date DESC. Added (D7): search and a fixed sort list.
 */
final class InterviewCandidateQuery
{
    public const PER_PAGE = 25;

    public const SORTS = ['added_date', 'name'];

    public function listing(?int $roleId = null, string $search = '', string $sort = 'added_date', string $direction = 'desc'): Builder
    {
        $sort = in_array($sort, self::SORTS, true) ? $sort : 'added_date';
        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';
        $search = trim($search);

        return DB::table('interview_candidate as ic')
            ->leftJoin('roles as r', 'r.id', '=', 'ic.role_id')
            ->where('ic.status', 1)
            ->when($roleId !== null, fn ($q) => $q->where('ic.role_id', $roleId))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('ic.name', 'like', '%'.addcslashes($search, '%_\\').'%')
                ->orWhere('ic.mobile_no', 'like', '%'.addcslashes($search, '%_\\').'%')))
            ->orderBy('ic.'.$sort, $direction)
            ->orderBy('ic.int_id', 'desc') // ties (added_date is a DATE): newest id first
            ->select(['ic.*', 'r.role_name']);
    }

    public function exportRows(?int $roleId = null, string $search = ''): Collection
    {
        return $this->listing($roleId, $search)->get();
    }

    public function find(int $id): ?object
    {
        return DB::table('interview_candidate as ic')
            ->leftJoin('roles as r', 'r.id', '=', 'ic.role_id')
            ->where('ic.int_id', $id)
            ->first(['ic.*', 'r.role_name']);
    }

    /** @return array<int, string> */
    public function roleOptions(): array
    {
        return DB::table('roles')->where('status', 1)->orderBy('id')->pluck('role_name', 'id')->all();
    }

    /** @return array<int, string> all academies, as CI3 Academy_model::get_all_academies */
    public function academyOptions(): array
    {
        return DB::table('academy')->orderBy('academy_id')->pluck('academy', 'academy_id')->all();
    }
}
```

- [ ] **Step 5: Run the test to verify it passes**

Run: `./vendor/bin/pest tests/Feature/Interview/InterviewCandidateQueryTest.php`
Expected: PASS (4 tests).

- [ ] **Step 6: Commit**

```bash
git add app/Models/InterviewCandidate.php app/Services/Interview/InterviewLists.php app/Queries/Interview/InterviewCandidateQuery.php tests/Support/Legacy.php tests/Feature/Interview/InterviewCandidateQueryTest.php
git commit -m "feat(interview): model, option lists and listing query for interview_candidate"
```

---

### Task 2: Writes service (create, update, approve, unapprove)

**Files:**
- Create: `app/Services/Interview/InterviewCandidates.php`
- Test: `tests/Feature/Interview/InterviewCandidatesTest.php`

**Interfaces:**
- Consumes: `InterviewLists` (Task 1), fixtures (Task 1).
- Produces: `App\Services\Interview\InterviewCandidates` with:
  - `create(array $fields, int $staffId): int` — `$fields` keys: `role_id, name, mobile_no, aadhar_number, qualification, experience, prev_salary, prev_emp, int_info, reference`.
  - `update(int $id, array $fields): void` — same keys.
  - `approve(int $id, string $remarks, ?int $salary, ?int $academyId): void`
  - `unapprove(int $id, ?int $reason, string $remarks): void`
  - `static canApprove(\App\Models\Staff $user): bool`

- [ ] **Step 1: Write the failing test**

`tests/Feature/Interview/InterviewCandidatesTest.php`:

```php
<?php

use App\Services\Interview\InterviewCandidates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

beforeEach(function () {
    Carbon::setTestNow('2026-11-11 10:30:00');
    Legacy::role(6, 'cts');
    $this->service = app(InterviewCandidates::class);
    $this->fields = [
        'role_id' => 6, 'name' => 'Pargat Singh', 'mobile_no' => '9876543210', 'aadhar_number' => '123412341234',
        'qualification' => 'B.Tech', 'experience' => '3 years', 'prev_salary' => '25000', 'prev_emp' => 'ABC Ltd',
        'int_info' => 4, 'reference' => 'Gurpreet (Baru Sahib)',
    ];
});
afterEach(fn () => Carbon::setTestNow());

function interviewRow(int $id): object
{
    return DB::table('interview_candidate')->where('int_id', $id)->first();
}

it('creates a candidate the way CI3 save_interview does', function () {
    $id = $this->service->create($this->fields, staffId: 221);
    $row = interviewRow($id);

    expect($row)->toMatchArray([
        'role_id' => 6, 'name' => 'Pargat Singh', 'mobile_no' => '9876543210', 'qualification' => 'B.Tech',
        'experience' => '3 years', 'prev_salary' => '25000', 'prev_emp' => 'ABC Ltd', 'int_info' => 4,
        'reference' => 'Gurpreet (Baru Sahib)', 'created_by' => 221, 'added_date' => '2026-11-11', 'status' => 1,
        // left out like CI3, so MySQL's implicit defaults apply: "Not approved" from the start
        'int_approval_status' => 0, 'salary' => 0, 'academy_id' => 0, 'remarks' => '', 'updated_date' => '0000-00-00',
    ])->and($row->aadhar_number)->toBe(2147483647); // D2: the int(12) column clamps, exactly as in CI3
});

it('assigns the next id after the highest, even with gaps and a row at 0 (D8)', function () {
    Legacy::interviewCandidate(['int_id' => 0]);
    Legacy::interviewCandidate(['int_id' => 761]);

    $first = $this->service->create($this->fields, 221);
    $second = $this->service->create($this->fields, 221);

    expect([$first, $second])->toBe([762, 763]);
});

it('saves the reference only when the platform is Reference (D9)', function () {
    $id = $this->service->create(['int_info' => 5, 'reference' => 'left over'] + $this->fields, 221);

    expect(interviewRow($id)->reference)->toBe('');
});

it('updates the fields and updated_date, keeping added_date and created_by (D1)', function () {
    $id = Legacy::interviewCandidate(['added_date' => '2026-10-01', 'created_by' => 7, 'int_approval_status' => 1]);

    $this->service->update($id, ['name' => 'New Name', 'experience' => '5 years'] + $this->fields);

    expect(interviewRow($id))->toMatchArray([
        'name' => 'New Name', 'experience' => '5 years', 'added_date' => '2026-10-01', 'created_by' => 7,
        'updated_date' => '2026-11-11', 'int_approval_status' => 1, 'status' => 1,
    ]);
});

it('approves with remarks, salary and academy, and records the date (D3)', function () {
    $id = Legacy::interviewCandidate();
    $academy = Legacy::academyNamed('Baru Sahib');

    $this->service->approve($id, 'Good fit', 18000, $academy);

    expect(interviewRow($id))->toMatchArray([
        'int_approval_status' => 1, 'remarks' => 'Good fit', 'salary' => 18000, 'academy_id' => $academy, 'approval_date' => '2026-11-11',
    ]);
});

it('approves with nothing filled in, like CI3 (blank becomes 0)', function () {
    $id = Legacy::interviewCandidate();

    $this->service->approve($id, '', null, null);

    expect(interviewRow($id))->toMatchArray(['int_approval_status' => 1, 'remarks' => '', 'salary' => 0, 'academy_id' => 0]);
});

it('unapproves with a reason and remarks', function () {
    $id = Legacy::interviewCandidate(['int_approval_status' => 1]);

    $this->service->unapprove($id, 2, 'Weak practical');

    expect(interviewRow($id))->toMatchArray(['int_approval_status' => 0, 'unapprove_reason' => 2, 'unapprove_remarks' => 'Weak practical']);
});

it('rows written by Laravel are returned by the mobile API query (Staff_api::get_interview_candidate)', function () {
    $created = $this->service->create($this->fields, 221);
    $edited = Legacy::interviewCandidate();
    $this->service->update($edited, $this->fields);

    // The mobile API's SQL, copied from legacy/application/controllers/api/Staff_api.php
    $api = DB::select('SELECT ic.int_id FROM interview_candidate AS ic JOIN roles AS r ON ic.role_id = r.id WHERE ic.status = 1 AND ic.added_date ORDER BY ic.int_id DESC');

    expect(array_column($api, 'int_id'))->toContain($created)->toContain($edited);
});

it('fails loudly for a candidate that does not exist', function () {
    $this->service->approve(999999, '', null, null);
})->throws(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

it('lets only admin, hr and office assistant approve', function (string $role, bool $allowed) {
    Legacy::role(50, $role);
    $staff = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 50]));

    expect(InterviewCandidates::canApprove($staff))->toBe($allowed);
})->with([['admin', true], ['hr', true], ['office_assistant', true], ['cts', false], ['driver', false]]);
```

- [ ] **Step 2: Run it to verify it fails**

Run: `./vendor/bin/pest tests/Feature/Interview/InterviewCandidatesTest.php`
Expected: FAIL with `Target class [App\Services\Interview\InterviewCandidates] does not exist.`

- [ ] **Step 3: Write the service**

`app/Services/Interview/InterviewCandidates.php`:

```php
<?php

namespace App\Services\Interview;

use App\Models\InterviewCandidate;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Writes to interview_candidate, ported from CI3 Interview::save_interview / update_interview /
 * save_approve_candidate / save_unapprove_candidate. Columns CI3 leaves out on insert are left out here
 * too (the mysql connection is non-strict like CI3), so the row looks the same. Differences from CI3 are
 * the plan's decisions D1, D3, D8 and D9 (docs/superpowers/plans/2026-11-11-interview-management-pilot.md).
 */
final class InterviewCandidates
{
    private const FIELDS = ['role_id', 'name', 'mobile_no', 'aadhar_number', 'qualification', 'experience', 'prev_salary', 'prev_emp', 'int_info', 'reference'];

    public function create(array $fields, int $staffId): int
    {
        return $this->withIdLock(function () use ($fields, $staffId): int {
            // D8: the local table has no AUTO_INCREMENT; an explicit id also moves the counter where one exists.
            $id = (int) DB::table('interview_candidate')->max('int_id') + 1;

            DB::table('interview_candidate')->insert(['int_id' => $id] + $this->clean($fields) + [
                'created_by' => $staffId,
                'added_date' => now()->toDateString(),
                'status' => 1,
            ]);

            return $id;
        });
    }

    public function update(int $id, array $fields): void
    {
        InterviewCandidate::query()->findOrFail($id);

        // D1: keep added_date and created_by; record the edit date.
        DB::table('interview_candidate')->where('int_id', $id)->update($this->clean($fields) + ['updated_date' => now()->toDateString()]);
    }

    public function approve(int $id, string $remarks, ?int $salary, ?int $academyId): void
    {
        InterviewCandidate::query()->findOrFail($id);

        DB::table('interview_candidate')->where('int_id', $id)->update([
            'remarks' => $remarks,
            'salary' => $salary ?? 0,
            'academy_id' => $academyId ?? 0,
            'int_approval_status' => 1,
            'approval_date' => now()->toDateString(), // D3, like Staff_api::approve_interview_candidate
        ]);
    }

    public function unapprove(int $id, ?int $reason, string $remarks): void
    {
        InterviewCandidate::query()->findOrFail($id);

        DB::table('interview_candidate')->where('int_id', $id)->update([
            'unapprove_reason' => $reason ?? 0,
            'unapprove_remarks' => $remarks,
            'int_approval_status' => 0,
        ]);
    }

    public static function canApprove(Staff $user): bool
    {
        return in_array($user->legacyRole(), InterviewLists::APPROVER_ROLES, true);
    }

    /** @return array<string, mixed> only the form columns; reference kept only for the Reference platform (D9) */
    private function clean(array $fields): array
    {
        $row = [];
        foreach (self::FIELDS as $field) {
            $row[$field] = is_string($fields[$field] ?? '') ? trim((string) ($fields[$field] ?? '')) : $fields[$field];
        }
        if ((int) $row['int_info'] !== InterviewLists::PLATFORM_REFERENCE) {
            $row['reference'] = '';
        }

        return $row;
    }

    private function withIdLock(callable $insert): int
    {
        $lock = DB::selectOne('SELECT GET_LOCK(?, 10) AS l', ['interview_candidate_id']);
        if ((int) ($lock->l ?? 0) !== 1) {
            throw new RuntimeException('Could not get the interview candidate id lock.');
        }

        try {
            return $insert();
        } finally {
            DB::select('SELECT RELEASE_LOCK(?)', ['interview_candidate_id']);
        }
    }
}
```

- [ ] **Step 4: Run the test to verify it passes**

Run: `./vendor/bin/pest tests/Feature/Interview/InterviewCandidatesTest.php`
Expected: PASS (all tests, including the 5 role cases).

- [ ] **Step 5: Commit**

```bash
git add app/Services/Interview/InterviewCandidates.php tests/Feature/Interview/InterviewCandidatesTest.php
git commit -m "feat(interview): create, update, approve and unapprove candidates like CI3"
```

---

### Task 3: List page, approve/unapprove dialogs and CSV export

**Files:**
- Create: `app/Livewire/Interview/CandidateList.php`, `resources/views/livewire/interview/candidate-list.blade.php`, `app/Http/Controllers/Interview/ExportCandidates.php`
- Modify: `routes/web.php` (inside the `auth` group)
- Test: `tests/Feature/Interview/CandidateListTest.php`

**Interfaces:**
- Consumes: `InterviewCandidateQuery` (Task 1), `InterviewCandidates`, `InterviewLists` (Task 2).
- Produces: routes `interview.index` (`/interview`), `interview.export` (`/interview/export`), plus placeholders used by later tasks: `interview.create`, `interview.edit` (`/interview/{candidate}/edit`), `interview.show` (`/interview/{candidate}`) — registered in this task pointing at the Task 4/5 components, so add those routes in Task 4/5 instead if executing tasks separately (see Step 3 note).

- [ ] **Step 1: Write the failing test**

`tests/Feature/Interview/CandidateListTest.php`:

```php
<?php

use App\Livewire\Interview\CandidateList;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

function interviewSignIn(string $role, array $slugs = []): int
{
    $roleId = ['admin' => 1, 'hr' => 13, 'cts' => 6][$role] ?? 30;
    Legacy::role($roleId, $role);
    if ($slugs !== []) {
        Legacy::managementType(42, 'Interview Management');
        Legacy::rolePermissions($roleId, ['management_type_id' => [42]] + array_fill_keys($slugs, '1'));
    }
    $id = Legacy::staff(['role_id' => $roleId]);
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}

it('shows the list to roles with "interview" and 403 to others', function () {
    interviewSignIn('cts');
    $this->get(route('interview.index'))->assertForbidden();
});

it('lists candidates with role, approval badge, experience, mobile and date', function () {
    interviewSignIn('admin');
    Legacy::role(6, 'cts');
    DB::table('roles')->where('id', 6)->update(['role_name' => 'CTS']);
    Legacy::interviewCandidate(['name' => 'Pargat', 'experience' => '3 years', 'mobile_no' => '9876543210', 'added_date' => '2026-11-05', 'int_approval_status' => 1]);
    Legacy::interviewCandidate(['name' => 'Simran', 'added_date' => '2026-11-01']);

    $this->get(route('interview.index'))
        ->assertOk()
        ->assertSeeInOrder(['Pargat', 'Approved', '3 years', '9876543210', '05-11-2026'])
        ->assertSeeInOrder(['Simran', 'Not approved']);
});

it('searches names with quotes literally and filters by role', function () {
    interviewSignIn('admin');
    Legacy::interviewCandidate(['name' => "D'Souza"]);
    Legacy::interviewCandidate(['name' => 'Kaur', 'role_id' => 26]);

    Livewire::test(CandidateList::class)->set('search', "D'Sou")->assertSee("D'Souza")->assertDontSee('Kaur');
    Livewire::test(CandidateList::class)->set('roleId', 26)->assertSee('Kaur')->assertDontSee("D'Souza");
});

it('shows Edit, View, Approve and Unapprove only to roles allowed to use them', function () {
    interviewSignIn('cts', ['interview']);
    $id = Legacy::interviewCandidate(['name' => 'Pargat']);

    $this->get(route('interview.index'))->assertOk()
        ->assertDontSee(route('interview.edit', $id), false)
        ->assertDontSee(route('interview.show', $id), false)
        ->assertDontSee('openApprove', false)
        ->assertDontSee('Approve candidate'); // the dialogs are only rendered for approvers

    Livewire::test(CandidateList::class)->call('openApprove', $id)->assertForbidden();
    Livewire::test(CandidateList::class)->call('openUnapprove', $id)->assertForbidden();
});

it('approves from the dialog with remarks, salary and academy', function () {
    interviewSignIn('hr', ['interview']);
    $id = Legacy::interviewCandidate();
    $academy = Legacy::academyNamed('Baru Sahib');

    Livewire::test(CandidateList::class)
        ->call('openApprove', $id)
        ->set('approveRemarks', 'Good fit')->set('approveSalary', '18000')->set('approveAcademyId', $academy)
        ->call('saveApprove')
        ->assertHasNoErrors()
        ->assertDispatched('toast');

    expect(DB::table('interview_candidate')->where('int_id', $id)->first())->toMatchArray(['int_approval_status' => 1, 'salary' => 18000, 'academy_id' => $academy]);
});

it('refuses a salary that does not fit the column', function () {
    interviewSignIn('admin');
    $id = Legacy::interviewCandidate();

    Livewire::test(CandidateList::class)->call('openApprove', $id)->set('approveSalary', '99999999999')->call('saveApprove')
        ->assertHasErrors(['approveSalary']);

    expect(DB::table('interview_candidate')->where('int_id', $id)->value('int_approval_status'))->toBe(0);
});

it('unapproves from the dialog with a reason and remarks', function () {
    interviewSignIn('admin');
    $id = Legacy::interviewCandidate(['int_approval_status' => 1]);

    Livewire::test(CandidateList::class)
        ->call('openUnapprove', $id)->set('unapproveReason', 3)->set('unapproveRemarks', 'Far away')
        ->call('saveUnapprove')->assertHasNoErrors();

    expect(DB::table('interview_candidate')->where('int_id', $id)->first())->toMatchArray(['int_approval_status' => 0, 'unapprove_reason' => 3, 'unapprove_remarks' => 'Far away']);
});

it('exports the filtered list as CSV with CI3 columns (D4: the role filter applies)', function () {
    interviewSignIn('admin');
    Legacy::role(6, 'cts');
    DB::table('roles')->where('id', 6)->update(['role_name' => 'CTS']);
    Legacy::interviewCandidate(['name' => 'Pargat', 'mobile_no' => '9876543210', 'qualification' => 'B.Tech', 'experience' => '3 years', 'prev_salary' => '25000']);
    Legacy::interviewCandidate(['name' => 'Other role', 'role_id' => 26]);

    $csv = $this->get(route('interview.export', ['role' => 6]))->assertOk()->streamedContent();

    expect(str_getcsv(explode("\n", trim($csv))[0]))->toBe(['SRNO', 'Name', 'Role', 'Mobile No', 'Qualification', 'Experience', 'Prev Salary'])
        ->and($csv)->toContain('1,Pargat,CTS,9876543210,B.Tech,"3 years",25000')
        ->and($csv)->not->toContain('Other role');
});

it('says "No result found." when the export would be empty, like CI3', function () {
    interviewSignIn('admin');

    $this->get(route('interview.export', ['role' => 6]))->assertRedirect(route('interview.index'))->assertSessionHas('toast');
});
```

- [ ] **Step 2: Run it to verify it fails**

Run: `./vendor/bin/pest tests/Feature/Interview/CandidateListTest.php`
Expected: FAIL with `Route [interview.index] not defined.`

- [ ] **Step 3: Add the routes**

The list links to the add, edit and view pages, so all five routes are registered now. Tasks 4 and 5 replace these two stubs (the route file needs the classes to exist):

`app/Livewire/Interview/CandidateForm.php` (stub, replaced in Task 4):

```php
<?php

namespace App\Livewire\Interview;

use Livewire\Component;

class CandidateForm extends Component
{
    public function render()
    {
        return '<div></div>';
    }
}
```

`app/Livewire/Interview/CandidateShow.php` (stub, replaced in Task 5): the same, with `class CandidateShow`.

In `routes/web.php`, inside `Route::middleware('auth')->group(function () { ... })`, add:

```php
    // Interview Management (ported from CI3 Interview, docs/superpowers/plans/2026-11-11-interview-management-pilot.md)
    Route::prefix('interview')->name('interview.')->group(function () {
        Route::livewire('/', \App\Livewire\Interview\CandidateList::class)->name('index');
        Route::get('/export', \App\Http\Controllers\Interview\ExportCandidates::class)->name('export');
        Route::livewire('/create', \App\Livewire\Interview\CandidateForm::class)->name('create');
        Route::livewire('/{candidate}/edit', \App\Livewire\Interview\CandidateForm::class)->whereNumber('candidate')->name('edit');
        Route::livewire('/{candidate}', \App\Livewire\Interview\CandidateShow::class)->whereNumber('candidate')->name('show');
    });
```

- [ ] **Step 4: Write the list component**

`app/Livewire/Interview/CandidateList.php`:

```php
<?php

namespace App\Livewire\Interview;

use App\Queries\Interview\InterviewCandidateQuery;
use App\Services\Interview\InterviewCandidates;
use App\Services\Interview\InterviewLists;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Interview candidates')]
class CandidateList extends Component
{
    use WithPagination;

    #[Url(as: 'role')]
    public ?int $roleId = null;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $sort = 'added_date';

    #[Url]
    public string $dir = 'desc';

    public ?int $approvingId = null;

    public string $approveRemarks = '';

    public string $approveSalary = '';

    public ?int $approveAcademyId = null;

    public ?int $unapprovingId = null;

    public ?int $unapproveReason = null;

    public string $unapproveRemarks = '';

    public function mount(): void
    {
        Gate::authorize('menu', 'interview');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['roleId', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function sortBy(string $column): void
    {
        $this->dir = $this->sort === $column && $this->dir === 'asc' ? 'desc' : 'asc';
        $this->sort = in_array($column, InterviewCandidateQuery::SORTS, true) ? $column : 'added_date';
        $this->resetPage();
    }

    public function openApprove(int $id): void
    {
        abort_unless(InterviewCandidates::canApprove(auth()->user()), 403);
        $this->reset('approveRemarks', 'approveSalary', 'approveAcademyId');
        $this->resetValidation();
        $this->approvingId = $id;
        $this->dispatch('open-modal', 'approve-candidate');
    }

    public function saveApprove(InterviewCandidates $candidates): void
    {
        abort_unless(InterviewCandidates::canApprove(auth()->user()) && $this->approvingId !== null, 403);
        $data = $this->validate([
            'approveRemarks' => ['nullable', 'string', 'max:111'],
            'approveSalary' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
            'approveAcademyId' => ['nullable', 'integer', Rule::exists('academy', 'academy_id')],
        ], [], ['approveRemarks' => 'remarks', 'approveSalary' => 'salary', 'approveAcademyId' => 'academy']);

        $candidates->approve($this->approvingId, (string) $data['approveRemarks'],
            $data['approveSalary'] === null || $data['approveSalary'] === '' ? null : (int) $data['approveSalary'],
            $data['approveAcademyId'] ?? null);

        $this->approvingId = null;
        $this->dispatch('close-modal', 'approve-candidate');
        $this->dispatch('toast', message: 'Candidate approved.', tone: 'success');
    }

    public function openUnapprove(int $id): void
    {
        abort_unless(InterviewCandidates::canApprove(auth()->user()), 403);
        $this->reset('unapproveReason', 'unapproveRemarks');
        $this->resetValidation();
        $this->unapprovingId = $id;
        $this->dispatch('open-modal', 'unapprove-candidate');
    }

    public function saveUnapprove(InterviewCandidates $candidates): void
    {
        abort_unless(InterviewCandidates::canApprove(auth()->user()) && $this->unapprovingId !== null, 403);
        $data = $this->validate([
            'unapproveReason' => ['nullable', 'integer', Rule::in(array_keys(InterviewLists::UNAPPROVE_REASONS))],
            'unapproveRemarks' => ['nullable', 'string', 'max:111'],
        ], [], ['unapproveReason' => 'reason', 'unapproveRemarks' => 'remarks']);

        $candidates->unapprove($this->unapprovingId, $data['unapproveReason'] ?? null, (string) $data['unapproveRemarks']);

        $this->unapprovingId = null;
        $this->dispatch('close-modal', 'unapprove-candidate');
        $this->dispatch('toast', message: 'Candidate unapproved.', tone: 'success');
    }

    public function render(InterviewCandidateQuery $query)
    {
        $user = auth()->user();

        return view('livewire.interview.candidate-list', [
            'rows' => $query->listing($this->roleId, $this->search, $this->sort, $this->dir)->paginate(InterviewCandidateQuery::PER_PAGE),
            'roles' => $query->roleOptions(),
            'academies' => $query->academyOptions(),
            'canAdd' => Gate::allows('menu', 'add_interview'),
            'canEdit' => Gate::allows('menu', 'add_interview') && Gate::allows('menu', 'update_interview'),
            'canView' => Gate::allows('menu', 'view_interview_candidate'),
            'canApprove' => InterviewCandidates::canApprove($user),
        ]);
    }
}
```

`resources/views/livewire/interview/candidate-list.blade.php`:

```blade
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['People' => null, 'Interview Management' => null]" title="Interview candidates"
                      description="Candidates interviewed for a role; approve or unapprove them after the interview.">
        <x-ui.button variant="secondary" icon="file-text" :href="route('interview.export', array_filter(['role' => $roleId, 'q' => $search]))">Export CSV</x-ui.button>
        @if ($canAdd)
            <x-ui.button icon="user" :href="route('interview.create')">Add candidate</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.table sticky>
        <x-slot:toolbar>
            <div class="w-full sm:w-64"><x-ui.input icon="search" type="search" placeholder="Search name or mobile…" wire:model.live.debounce.300ms="search" aria-label="Search candidates" /></div>
            <x-ui.select class="w-full sm:w-52" wire:model.live="roleId" placeholder="All roles" :options="$roles" aria-label="Role" />
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col" class="w-12">#</th>
                <th scope="col">Role</th>
                <x-ui.th sortable :direction="$sort === 'name' ? $dir : null" wire:click="sortBy('name')">Name</x-ui.th>
                <th scope="col">Experience</th>
                <th scope="col">Mobile No</th>
                <x-ui.th sortable :direction="$sort === 'added_date' ? $dir : null" wire:click="sortBy('added_date')">Added</x-ui.th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $row)
                <tr wire:key="candidate-{{ $row->int_id }}">
                    <td class="tabular-nums text-ink-subtle">{{ $rows->firstItem() + $loop->index }}</td>
                    <td class="text-ink-muted">{{ $row->role_name }}</td>
                    <td>
                        <div class="font-medium">{{ $row->name }}</div>
                        @if ((int) $row->int_approval_status === 1)
                            <x-ui.badge tone="success" dot>Approved</x-ui.badge>
                        @elseif ((int) $row->int_approval_status === 0)
                            <x-ui.badge tone="neutral" dot>Not approved</x-ui.badge>
                        @endif
                    </td>
                    <td class="text-ink-muted">{{ $row->experience }}</td>
                    <td class="tabular-nums">{{ $row->mobile_no }}</td>
                    <td class="tabular-nums text-ink-muted">{{ \Illuminate\Support\Carbon::parse($row->added_date)->format('d-m-Y') }}</td>
                    <td class="w-px whitespace-nowrap text-right">
                        @if ($canApprove)
                            <x-ui.button size="sm" variant="secondary" wire:click="openApprove({{ $row->int_id }})">Approve</x-ui.button>
                            <x-ui.button size="sm" variant="ghost" wire:click="openUnapprove({{ $row->int_id }})">Unapprove</x-ui.button>
                        @endif
                        @if ($canView || $canEdit)
                            <x-ui.dropdown>
                                @if ($canView)<x-ui.dropdown-item icon="file-text" :href="route('interview.show', $row->int_id)">View</x-ui.dropdown-item>@endif
                                @if ($canEdit)<x-ui.dropdown-item icon="wrench" :href="route('interview.edit', $row->int_id)">Edit</x-ui.dropdown-item>@endif
                            </x-ui.dropdown>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><x-ui.empty-state icon="users" title="No candidates found">{{ $search !== '' || $roleId ? 'Try another search or role.' : 'Candidates added here or from the staff app appear in this list.' }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>

    @if ($canApprove)
    <x-ui.modal name="approve-candidate" title="Approve candidate" description="Record the offer for this candidate.">
        <div class="grid gap-4">
            <x-ui.field label="Remarks" for="approve-remarks" name="approveRemarks"><x-ui.textarea id="approve-remarks" name="approveRemarks" wire:model="approveRemarks" maxlength="111" /></x-ui.field>
            <x-ui.field label="Salary" for="approve-salary" name="approveSalary"><x-ui.input id="approve-salary" name="approveSalary" type="number" min="0" wire:model="approveSalary" /></x-ui.field>
            <x-ui.field label="Academy assigned" for="approve-academy" name="approveAcademyId"><x-ui.select id="approve-academy" name="approveAcademyId" wire:model="approveAcademyId" placeholder="Select academy" :options="$academies" /></x-ui.field>
        </div>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'approve-candidate')">Cancel</x-ui.button>
            <x-ui.button wire:click="saveApprove" wire:loading.attr="disabled" wire:target="saveApprove">Approve</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal name="unapprove-candidate" title="Unapprove candidate">
        <div class="grid gap-4">
            <x-ui.field label="Unapprove reason" for="unapprove-reason" name="unapproveReason"><x-ui.select id="unapprove-reason" name="unapproveReason" wire:model="unapproveReason" placeholder="Select reason" :options="\App\Services\Interview\InterviewLists::UNAPPROVE_REASONS" /></x-ui.field>
            <x-ui.field label="Remarks" for="unapprove-remarks" name="unapproveRemarks"><x-ui.textarea id="unapprove-remarks" name="unapproveRemarks" wire:model="unapproveRemarks" maxlength="111" /></x-ui.field>
        </div>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'unapprove-candidate')">Cancel</x-ui.button>
            <x-ui.button wire:click="saveUnapprove" wire:loading.attr="disabled" wire:target="saveUnapprove">Unapprove</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
    @endif
</div>
```

- [ ] **Step 5: Write the export controller**

`app/Http/Controllers/Interview/ExportCandidates.php`:

```php
<?php

namespace App\Http\Controllers\Interview;

use App\Queries\Interview\InterviewCandidateQuery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** CSV download, same columns as CI3 Interview::csv_download (L260-317); the role filter now applies (D4). */
class ExportCandidates
{
    public function __invoke(Request $request, InterviewCandidateQuery $query)
    {
        Gate::authorize('menu', 'interview');

        $roleId = $request->filled('role') ? (int) $request->query('role') : null;
        $rows = $query->exportRows($roleId, (string) $request->query('q', ''));

        if ($rows->isEmpty()) {
            return redirect()->route('interview.index')->with('toast', ['message' => 'No result found.', 'tone' => 'warning']);
        }

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['SRNO', 'Name', 'Role', 'Mobile No', 'Qualification', 'Experience', 'Prev Salary']);
            foreach ($rows->values() as $i => $row) {
                fputcsv($out, [$i + 1, $row->name, (string) $row->role_name, $row->mobile_no, $row->qualification, $row->experience, $row->prev_salary]);
            }
            fclose($out);
        }, 'interview'.time().'.csv', ['Content-Type' => 'text/csv']);
    }
}
```

- [ ] **Step 6: Run the test to verify it passes**

Run: `./vendor/bin/pest tests/Feature/Interview/CandidateListTest.php`
Expected: PASS.

- [ ] **Step 7: Build, look, commit**

Run: `npm run build`, open `https://localhost/transport2/interview` as an admin, check light/dark and 390 px.

```bash
git add app/Livewire/Interview/CandidateList.php app/Livewire/Interview/CandidateForm.php app/Livewire/Interview/CandidateShow.php resources/views/livewire/interview/candidate-list.blade.php app/Http/Controllers/Interview/ExportCandidates.php routes/web.php tests/Feature/Interview/CandidateListTest.php
git commit -m "feat(interview): candidate list with search, role filter, approve/unapprove dialogs and CSV export"
```

---

### Task 4: Add and edit form

**Files:**
- Create: `app/Livewire/Interview/CandidateForm.php`, `resources/views/livewire/interview/candidate-form.blade.php`
- Test: `tests/Feature/Interview/CandidateFormTest.php`

**Interfaces:**
- Consumes: `InterviewCandidates::create/update` (Task 2), `InterviewCandidateQuery::roleOptions/find` (Task 1), `InterviewLists::PLATFORMS`, route names from Task 3, its own sign-in helper `formSignIn()` (Pest loads every test file into one process, so global helper names must be unique).
- Produces: `App\Livewire\Interview\CandidateForm` (`mount(?int $candidate = null)`), public props `role_id, name, mobile_no, aadhar_number, qualification, experience, prev_salary, prev_emp, int_info, reference`, action `save()`.

- [ ] **Step 1: Write the failing test**

`tests/Feature/Interview/CandidateFormTest.php`:

```php
<?php

use App\Livewire\Interview\CandidateForm;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

function formSignIn(string $role, array $slugs = []): int
{
    $roleId = $role === 'admin' ? 1 : 6;
    Legacy::role($roleId, $role);
    if ($slugs !== []) {
        Legacy::managementType(42, 'Interview Management');
        Legacy::rolePermissions($roleId, ['management_type_id' => [42]] + array_fill_keys($slugs, '1'));
    }
    $id = Legacy::staff(['role_id' => $roleId]);
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}

function validCandidate(): array
{
    return ['role_id' => 6, 'name' => 'Pargat Singh', 'mobile_no' => '9876543210', 'aadhar_number' => '123412341234', 'int_info' => 5];
}

it('needs add_interview to add, and both add_interview and update_interview to edit (D6)', function () {
    formSignIn('cts', ['interview', 'update_interview']);
    $id = Legacy::interviewCandidate();

    $this->get(route('interview.create'))->assertForbidden();
    $this->get(route('interview.edit', $id))->assertForbidden();
});

it('adds a candidate and returns to the list', function () {
    $staff = formSignIn('admin');
    Legacy::role(6, 'cts');

    Livewire::test(CandidateForm::class)
        ->set(validCandidate() + ['qualification' => 'B.Tech'])
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('interview.index'));

    expect(DB::table('interview_candidate')->where('name', 'Pargat Singh')->first())->toMatchArray(['created_by' => $staff, 'qualification' => 'B.Tech', 'status' => 1]);
});

it('requires role, name, mobile, Aadhaar and platform, and a reference for "Reference"', function () {
    formSignIn('admin');

    Livewire::test(CandidateForm::class)->call('save')
        ->assertHasErrors(['role_id' => 'required', 'name' => 'required', 'mobile_no' => 'required', 'aadhar_number' => 'required', 'int_info' => 'required']);
    Livewire::test(CandidateForm::class)->set(array_merge(validCandidate(), ['int_info' => 4, 'reference' => '']))->call('save')
        ->assertHasErrors(['reference' => 'required_if']);
});

it('refuses values that do not fit the columns instead of silently cutting them', function () {
    formSignIn('admin');
    Legacy::role(6, 'cts');

    Livewire::test(CandidateForm::class)->set(array_merge(validCandidate(), [
        'mobile_no' => '98765432101234567890', 'aadhar_number' => '1234123412345', 'name' => str_repeat('a', 112), 'qualification' => str_repeat('q', 56),
    ]))->call('save')->assertHasErrors(['mobile_no', 'aadhar_number', 'name', 'qualification']);
});

it('edits a candidate, keeping the original date and creator', function () {
    formSignIn('admin');
    Legacy::role(6, 'cts');
    $id = Legacy::interviewCandidate(['name' => 'Old', 'added_date' => '2026-10-01', 'created_by' => 7]);

    Livewire::test(CandidateForm::class, ['candidate' => $id])
        ->assertSet('name', 'Old')
        ->set('name', 'New')->set('aadhar_number', '123412341234')
        ->call('save')->assertRedirect(route('interview.index'));

    expect(DB::table('interview_candidate')->where('int_id', $id)->first())->toMatchArray(['name' => 'New', 'added_date' => '2026-10-01', 'created_by' => 7]);
});

it('shows a clear note instead of the lost Aadhaar when editing an old record (D2)', function () {
    formSignIn('admin');
    $id = Legacy::interviewCandidate(['aadhar_number' => 2147483647]);

    Livewire::test(CandidateForm::class, ['candidate' => $id])
        ->assertSet('aadhar_number', '')
        ->assertSee('was not stored correctly');
});

it('returns 404 for a candidate that does not exist', function () {
    formSignIn('admin');
    $this->get(route('interview.edit', 999999))->assertNotFound();
});
```

- [ ] **Step 2: Run it to verify it fails**

Run: `./vendor/bin/pest tests/Feature/Interview/CandidateFormTest.php`
Expected: FAIL (component missing, or the Task 3 stub renders nothing).

- [ ] **Step 3: Write the component**

`app/Livewire/Interview/CandidateForm.php`:

```php
<?php

namespace App\Livewire\Interview;

use App\Queries\Interview\InterviewCandidateQuery;
use App\Services\Interview\InterviewCandidates;
use App\Services\Interview\InterviewLists;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Add / edit a candidate (CI3 Interview::add_interview + save_interview + update_interview). */
#[Layout('layouts.app')]
class CandidateForm extends Component
{
    #[Locked]
    public ?int $candidateId = null;

    public bool $aadhaarLost = false;

    public ?int $role_id = null;

    public string $name = '';

    public string $mobile_no = '';

    public string $aadhar_number = '';

    public string $qualification = '';

    public string $experience = '';

    public string $prev_salary = '';

    public string $prev_emp = '';

    public ?int $int_info = null;

    public string $reference = '';

    public function mount(InterviewCandidateQuery $query, ?int $candidate = null): void
    {
        Gate::authorize('menu', 'add_interview');

        if ($candidate === null) {
            return;
        }

        Gate::authorize('menu', 'update_interview');
        $row = $query->find($candidate) ?? abort(404);

        $this->candidateId = (int) $row->int_id;
        $this->role_id = (int) $row->role_id ?: null;
        foreach (['name', 'mobile_no', 'qualification', 'experience', 'prev_salary', 'prev_emp', 'reference'] as $field) {
            $this->{$field} = (string) $row->{$field};
        }
        $this->int_info = (int) $row->int_info ?: null;
        $this->aadhaarLost = (int) $row->aadhar_number === InterviewLists::AADHAAR_CLAMPED;
        $this->aadhar_number = $this->aadhaarLost || (int) $row->aadhar_number === 0 ? '' : (string) $row->aadhar_number;
    }

    protected function rules(): array
    {
        return [
            'role_id' => ['required', 'integer', Rule::exists('roles', 'id')],
            'name' => ['required', 'string', 'max:111'],
            'mobile_no' => ['required', 'digits_between:10,12'],
            'aadhar_number' => ['required', 'digits:12'],
            'qualification' => ['nullable', 'string', 'max:55'],
            'experience' => ['nullable', 'string', 'max:25'],
            'prev_salary' => ['nullable', 'string', 'max:11'],
            'prev_emp' => ['nullable', 'string', 'max:111'],
            'int_info' => ['required', 'integer', Rule::in(array_keys(InterviewLists::PLATFORMS))],
            'reference' => ['required_if:int_info,'.InterviewLists::PLATFORM_REFERENCE, 'nullable', 'string', 'max:111'],
        ];
    }

    protected function validationAttributes(): array
    {
        return ['role_id' => 'role', 'mobile_no' => 'mobile number', 'aadhar_number' => 'Aadhaar number', 'prev_salary' => 'previous salary',
            'prev_emp' => 'previous employer', 'int_info' => 'where the candidate found us'];
    }

    public function save(InterviewCandidates $candidates)
    {
        $fields = $this->validate();

        if ($this->candidateId === null) {
            $candidates->create($fields, (int) auth()->id());
            $message = 'Interview Candidate saved successfully';
        } else {
            Gate::authorize('menu', 'update_interview');
            $candidates->update($this->candidateId, $fields);
            $message = 'Interview Candidate record updated successfully';
        }

        return redirect()->route('interview.index')->with('toast', ['message' => $message, 'tone' => 'success']);
    }

    public function render(InterviewCandidateQuery $query)
    {
        return view('livewire.interview.candidate-form', ['roles' => $query->roleOptions()])
            ->title($this->candidateId ? 'Edit candidate' : 'Add candidate');
    }
}
```

`resources/views/livewire/interview/candidate-form.blade.php`:

```blade
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['People' => null, 'Interview Management' => route('interview.index'), ($candidateId ? 'Edit' : 'Add') => null]"
                      :title="$candidateId ? 'Edit candidate' : 'Add candidate'"
                      description="Fields marked * are required." />

    <x-ui.card>
        <form wire:submit="save" class="grid gap-4 md:grid-cols-2" x-data="{ platform: @entangle('int_info') }">
            <x-ui.field label="Role" for="role_id" name="role_id" required>
                <x-ui.select id="role_id" name="role_id" wire:model="role_id" placeholder="Select role" :options="$roles" />
            </x-ui.field>
            <x-ui.field label="Name" for="name" name="name" required>
                <x-ui.input id="name" name="name" wire:model="name" maxlength="111" autocomplete="off" />
            </x-ui.field>
            <x-ui.field label="Mobile number" for="mobile_no" name="mobile_no" required hint="10 digits">
                <x-ui.input id="mobile_no" name="mobile_no" wire:model="mobile_no" inputmode="numeric" maxlength="12" />
            </x-ui.field>
            <x-ui.field label="Aadhaar number" for="aadhar_number" name="aadhar_number" required hint="12 digits">
                <x-ui.input id="aadhar_number" name="aadhar_number" wire:model="aadhar_number" inputmode="numeric" maxlength="12" />
                @if ($aadhaarLost)
                    <p class="mt-1 text-xs text-amber-700 dark:text-amber-300">This candidate's Aadhaar was not stored correctly by the old system (its column is too small). Enter it again.</p>
                @endif
            </x-ui.field>
            <x-ui.field label="Qualification" for="qualification" name="qualification"><x-ui.input id="qualification" name="qualification" wire:model="qualification" maxlength="55" /></x-ui.field>
            <x-ui.field label="Experience" for="experience" name="experience"><x-ui.input id="experience" name="experience" wire:model="experience" maxlength="25" /></x-ui.field>
            <x-ui.field label="Previous salary" for="prev_salary" name="prev_salary"><x-ui.input id="prev_salary" name="prev_salary" wire:model="prev_salary" maxlength="11" /></x-ui.field>
            <x-ui.field label="Previous employer" for="prev_emp" name="prev_emp"><x-ui.input id="prev_emp" name="prev_emp" wire:model="prev_emp" maxlength="111" /></x-ui.field>
            <x-ui.field label="Where did the candidate find about us" for="int_info" name="int_info" required>
                <x-ui.select id="int_info" name="int_info" wire:model.live="int_info" placeholder="Select platform" :options="\App\Services\Interview\InterviewLists::PLATFORMS" />
            </x-ui.field>
            <x-ui.field label="Reference info" for="reference" name="reference" required x-show="platform == {{ \App\Services\Interview\InterviewLists::PLATFORM_REFERENCE }}" x-cloak>
                <x-ui.input id="reference" name="reference" wire:model="reference" maxlength="111" />
            </x-ui.field>
            <div class="flex justify-end gap-2 md:col-span-2">
                <x-ui.button variant="secondary" :href="route('interview.index')">Cancel</x-ui.button>
                <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">{{ $candidateId ? 'Save changes' : 'Save candidate' }}</x-ui.button>
            </div>
        </form>
    </x-ui.card>
</div>
```

- [ ] **Step 4: Run the test to verify it passes**

Run: `./vendor/bin/pest tests/Feature/Interview/CandidateFormTest.php`
Expected: PASS.

- [ ] **Step 5: Build, look, commit**

Run `npm run build`; open `/interview/create` and an edit page; check the Reference field appears only for "Reference", light/dark, 390 px.

```bash
git add app/Livewire/Interview/CandidateForm.php resources/views/livewire/interview/candidate-form.blade.php tests/Feature/Interview/CandidateFormTest.php
git commit -m "feat(interview): add and edit candidate form with server-side validation"
```

---

### Task 5: View page

**Files:**
- Create: `app/Livewire/Interview/CandidateShow.php`, `resources/views/livewire/interview/candidate-show.blade.php`
- Test: `tests/Feature/Interview/CandidateShowTest.php`

**Interfaces:**
- Consumes: `InterviewCandidateQuery::find` (Task 1), `InterviewLists` (Task 1), `InterviewCandidates::canApprove` (Task 2).
- Produces: `App\Livewire\Interview\CandidateShow` (`mount(int $candidate)`).

- [ ] **Step 1: Write the failing test**

`tests/Feature/Interview/CandidateShowTest.php`:

```php
<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

beforeEach(function () {
    Legacy::role(1, 'admin');
    Legacy::role(6, 'cts');
    DB::table('roles')->where('id', 6)->update(['role_name' => 'CTS']);
});

it('shows the candidate, including the role CI3 failed to show', function () {
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
    $id = Legacy::interviewCandidate(['name' => 'Pargat', 'mobile_no' => '9876543210', 'qualification' => 'B.Tech', 'experience' => '3 years',
        'prev_salary' => '25000', 'prev_emp' => 'ABC Ltd', 'int_info' => 4, 'reference' => 'Gurpreet', 'aadhar_number' => 2147483647, 'int_approval_status' => 1, 'salary' => 18000]);

    $this->get(route('interview.show', $id))->assertOk()
        ->assertSeeInOrder(['Pargat', 'CTS', '9876543210'])
        ->assertSee('Not stored (the old system')
        ->assertSee('Reference')->assertSee('Gurpreet')
        ->assertSee('Approved')->assertSee('18,000');
});

it('needs view_interview_candidate', function () {
    Legacy::managementType(42, 'Interview Management');
    Legacy::rolePermissions(6, ['management_type_id' => [42], 'interview' => '1']);
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 6])));

    $this->get(route('interview.show', Legacy::interviewCandidate()))->assertForbidden();
});

it('returns 404 for an unknown candidate', function () {
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
    $this->get(route('interview.show', 999999))->assertNotFound();
});
```

- [ ] **Step 2: Run it to verify it fails**

Run: `./vendor/bin/pest tests/Feature/Interview/CandidateShowTest.php`
Expected: FAIL.

- [ ] **Step 3: Write the component and view**

`app/Livewire/Interview/CandidateShow.php`:

```php
<?php

namespace App\Livewire\Interview;

use App\Queries\Interview\InterviewCandidateQuery;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** One candidate (CI3 Interview::view_interview_candidate; CI3's view never showed the role: fixed). */
#[Layout('layouts.app')]
#[Title('Interview candidate')]
class CandidateShow extends Component
{
    public object $row;

    public function mount(InterviewCandidateQuery $query, int $candidate): void
    {
        Gate::authorize('menu', 'view_interview_candidate');
        $this->row = $query->find($candidate) ?? abort(404);
    }

    public function render()
    {
        return view('livewire.interview.candidate-show', [
            'canEdit' => Gate::allows('menu', 'add_interview') && Gate::allows('menu', 'update_interview'),
        ]);
    }
}
```

`resources/views/livewire/interview/candidate-show.blade.php`:

```blade
@php
    use App\Services\Interview\InterviewLists;
    $r = $row;
    $date = fn ($d) => $d && $d !== '0000-00-00' ? \Illuminate\Support\Carbon::parse($d)->format('d-m-Y') : '—';
    $aadhaar = (int) $r->aadhar_number === InterviewLists::AADHAAR_CLAMPED ? 'Not stored (the old system\'s column is too small)' : ((int) $r->aadhar_number ?: '—');
    $fields = [
        'Role' => $r->role_name ?: '—', 'Mobile number' => $r->mobile_no, 'Aadhaar number' => $aadhaar,
        'Qualification' => $r->qualification ?: '—', 'Experience' => $r->experience ?: '—', 'Previous salary' => $r->prev_salary ?: '—',
        'Previous employer' => $r->prev_emp ?: '—', 'Found us through' => InterviewLists::PLATFORMS[(int) $r->int_info] ?? '—',
        'Reference' => (int) $r->int_info === InterviewLists::PLATFORM_REFERENCE ? ($r->reference ?: '—') : null, 'Added' => $date($r->added_date),
    ];
@endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['People' => null, 'Interview Management' => route('interview.index'), $r->name => null]" :title="$r->name">
        @if ($canEdit)<x-ui.button variant="secondary" icon="wrench" :href="route('interview.edit', $r->int_id)">Edit</x-ui.button>@endif
    </x-ui.page-header>

    <div class="grid gap-5 lg:grid-cols-3">
        <x-ui.card title="Candidate" icon="user" class="lg:col-span-2" flush>
            <dl class="divide-y divide-line">
                @foreach ($fields as $label => $value)
                    @continue($value === null)
                    <div class="grid grid-cols-3 gap-4 px-4 py-3 text-sm"><dt class="text-ink-subtle">{{ $label }}</dt><dd class="col-span-2 text-ink">{{ $value }}</dd></div>
                @endforeach
            </dl>
        </x-ui.card>
        <x-ui.card title="Decision" icon="check-circle">
            @if ((int) $r->int_approval_status === 1)
                <x-ui.badge tone="success" dot>Approved</x-ui.badge>
                <dl class="mt-4 space-y-2 text-sm">
                    <div><dt class="text-ink-subtle">Salary</dt><dd>{{ $r->salary ? number_format($r->salary) : '—' }}</dd></div>
                    <div><dt class="text-ink-subtle">Remarks</dt><dd>{{ $r->remarks ?: '—' }}</dd></div>
                    <div><dt class="text-ink-subtle">Approved on</dt><dd>{{ $date($r->approval_date) }}</dd></div>
                </dl>
            @else
                <x-ui.badge tone="neutral" dot>Not approved</x-ui.badge>
                @if ((int) $r->unapprove_reason)
                    <dl class="mt-4 space-y-2 text-sm">
                        <div><dt class="text-ink-subtle">Reason</dt><dd>{{ InterviewLists::UNAPPROVE_REASONS[(int) $r->unapprove_reason] ?? '—' }}</dd></div>
                        <div><dt class="text-ink-subtle">Remarks</dt><dd>{{ $r->unapprove_remarks ?: '—' }}</dd></div>
                    </dl>
                @endif
            @endif
        </x-ui.card>
    </div>
</div>
```

- [ ] **Step 4: Run the test to verify it passes**

Run: `./vendor/bin/pest tests/Feature/Interview/CandidateShowTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Livewire/Interview/CandidateShow.php resources/views/livewire/interview/candidate-show.blade.php tests/Feature/Interview/CandidateShowTest.php
git commit -m "feat(interview): candidate view page"
```

---

### Task 6: Sidebar and search open the new pages

**Files:**
- Create: `app/Shell/PortedPages.php`
- Modify: `app/Shell/Navigation.php` (item URLs L46-49, `ROUTE_AREAS` L14-16, `clientData` L93), `resources/js/app.js` (`url(path)`)
- Test: `tests/Feature/Shell/PortedPagesTest.php`

**Interfaces:**
- Consumes: routes `interview.*` (Task 3).
- Produces: `App\Shell\PortedPages::url(string $legacyPath): ?string`; navigation items gain `'ported' => bool`.

- [ ] **Step 1: Write the failing test**

`tests/Feature/Shell/PortedPagesTest.php`:

```php
<?php

use App\Shell\Navigation;
use App\Shell\PortedPages;
use Illuminate\Support\Facades\Auth;
use Tests\Support\Legacy;

it('maps ported CI3 menu paths to Laravel pages and leaves the rest to the bridge', function () {
    expect(PortedPages::url('interview/interview'))->toBe(route('interview.index'))
        ->and(PortedPages::url('interview/add_interview'))->toBe(route('interview.create'))
        ->and(PortedPages::url('admin/view_vehicle'))->toBeNull();
});

it('points the sidebar and the search data at the Laravel pages for ported items', function () {
    Legacy::role(6, 'cts');
    Legacy::managementType(42, 'Interview Management');
    Legacy::menu(42, 'Add Interview Candidate', 'add_interview', 'interview'); // LegacyMenu orders items by menu_id, like CI3 (391, 393)
    Legacy::menu(42, 'Interview Candidate Listing', 'interview', 'interview');
    Legacy::rolePermissions(6, ['management_type_id' => [42], 'interview' => '1', 'add_interview' => '1']);
    $user = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 6]));
    $navigation = app(Navigation::class);

    $nav = $navigation->forUser($user, 'interview.index');
    $people = collect($nav['areas'])->firstWhere('key', 'people');
    $items = $people['groups'][0]['items'];

    expect($nav['current'])->toBe('people')
        ->and($items[0])->toMatchArray(['label' => 'Add Interview Candidate', 'url' => route('interview.create'), 'ported' => true])
        ->and($navigation->clientData($nav)['areas'][1]['g'][0][1][0])->toBe(['Add Interview Candidate', route('interview.create')]);
});
```

- [ ] **Step 2: Run it to verify it fails**

Run: `./vendor/bin/pest tests/Feature/Shell/PortedPagesTest.php`
Expected: FAIL with `Class "App\Shell\PortedPages" not found`.

- [ ] **Step 3: Implement**

`app/Shell/PortedPages.php`:

```php
<?php

namespace App\Shell;

/**
 * CI3 pages that now live in Laravel: CI3 menu path (controller_name/slug) => Laravel route name.
 * The sidebar and the command palette open these directly instead of going through the SSO bridge.
 * Add each ported module's menu pages here.
 */
final class PortedPages
{
    private const PAGES = [
        'interview/interview' => 'interview.index',
        'interview/add_interview' => 'interview.create',
    ];

    public static function url(string $legacyPath): ?string
    {
        $route = self::PAGES[$legacyPath] ?? null;

        return $route === null ? null : route($route);
    }
}
```

In `app/Shell/Navigation.php`:

1. `ROUTE_AREAS` becomes:

```php
    private const ROUTE_AREAS = [
        'home' => 'home',
        'interview.index' => 'people',
        'interview.create' => 'people',
        'interview.edit' => 'people',
        'interview.show' => 'people',
    ];
```

2. The item mapping (`fn (array $item) => [...]`) becomes:

```php
                    function (array $item): array {
                        $ported = PortedPages::url($item['path']);

                        return [
                            'label' => $item['label'],
                            'url' => $ported ?? route('sso.to-legacy', ['path' => $item['path']]),
                            'ported' => $ported !== null,
                        ];
                    },
```

3. In `clientData`, the item line becomes:

```php
                    array_map(fn ($item) => [$item['label'], ($item['ported'] ?? false) ? $item['url'] : urldecode(substr($item['url'], strlen($base)))], $group['items']),
```

and the docblock's item shape gains `ported: bool`.

In `resources/js/app.js`, the store's `url(path)` and the palette's flat list both use full URLs as they are:

```js
        url(path) {
            return /^https?:\/\//.test(path) ? path : nav.base + encodeURIComponent(path);
        },
```

and in `allPages()` replace `url: nav.base + encodeURIComponent(path),` with `url: /^https?:\/\//.test(path) ? path : nav.base + encodeURIComponent(path),`.

- [ ] **Step 4: Run the shell tests**

Run: `./vendor/bin/pest tests/Feature/Shell`
Expected: PASS (the existing `NavigationTest` expectations still hold: un-ported items keep their SSO URL and path).

- [ ] **Step 5: Build, check in the browser, commit**

Run `npm run build`. Signed in as admin: People › Interview Management › "Interview Candidate Listing" opens `/transport2/interview` (no bridge hop); Ctrl K "interview" lists both pages with Laravel URLs.

```bash
git add app/Shell/PortedPages.php app/Shell/Navigation.php resources/js/app.js tests/Feature/Shell/PortedPagesTest.php
git commit -m "feat(shell): sidebar and search open ported pages in Laravel (Interview Management)"
```

---

### Task 7: Parity command, review checklist and docs

**Files:**
- Create: `app/Migration/Parity/Comparison.php`, `app/Migration/Parity/InterviewListingComparison.php`, `app/Console/Commands/MigrationCompare.php`, `docs/migration/parity/interview.md`
- Modify: `docs/migration/modules.md` (pilot status), `docs/superpowers/specs/2026-11-06-laravel-migration-design.md` (§9 note for D5), `CLAUDE.md` (Laravel app § Code layout: ported modules line)
- Test: `tests/Feature/Migration/MigrationCompareTest.php`

**Interfaces:**
- Consumes: `InterviewCandidateQuery::listing` (Task 1).
- Produces: `App\Migration\Parity\Comparison` interface with `name(): string` and `run(): list<array{case: string, legacy: int, laravel: int, match: bool}>`; command `migration:compare {comparison}` (exit 0 when every case matches, 1 otherwise).

- [ ] **Step 1: Write the failing test**

`tests/Feature/Migration/MigrationCompareTest.php`:

```php
<?php

use Tests\Support\Legacy;

it('compares the CI3 interview listing SQL with the Laravel query for all roles and each role in use', function () {
    Legacy::role(6, 'cts');
    Legacy::interviewCandidate(['role_id' => 6, 'added_date' => '2026-11-01']);
    Legacy::interviewCandidate(['role_id' => 26, 'added_date' => '2026-11-02']);
    Legacy::interviewCandidate(['role_id' => 6, 'status' => 0]);

    $this->artisan('migration:compare', ['comparison' => 'interview'])
        ->expectsOutputToContain('all roles')
        ->expectsOutputToContain('role 6')
        ->expectsOutputToContain('role 26')
        ->expectsOutputToContain('All 3 cases match.')
        ->assertSuccessful();
});

it('rejects an unknown comparison', function () {
    $this->artisan('migration:compare', ['comparison' => 'nope'])->expectsOutputToContain('Unknown comparison')->assertFailed();
});
```

- [ ] **Step 2: Run it to verify it fails**

Run: `./vendor/bin/pest tests/Feature/Migration/MigrationCompareTest.php`
Expected: FAIL with `The command "migration:compare" does not exist.`

- [ ] **Step 3: Implement**

`app/Migration/Parity/Comparison.php`:

```php
<?php

namespace App\Migration\Parity;

/** One report/listing compared between CI3's SQL and the Laravel query on the real database (spec §11.2). */
interface Comparison
{
    public function name(): string;

    /** @return list<array{case: string, legacy: int, laravel: int, match: bool}> */
    public function run(): array;
}
```

`app/Migration/Parity/InterviewListingComparison.php`:

```php
<?php

namespace App\Migration\Parity;

use App\Queries\Interview\InterviewCandidateQuery;
use Illuminate\Support\Facades\DB;

/** CI3 Interview::interview_listing / csv_download vs InterviewCandidateQuery::listing: same rows, same order. */
final class InterviewListingComparison implements Comparison
{
    public function __construct(private readonly InterviewCandidateQuery $query)
    {
    }

    public function name(): string
    {
        return 'interview';
    }

    public function run(): array
    {
        $cases = [['all roles', null]];
        foreach (DB::table('interview_candidate')->where('status', 1)->distinct()->orderBy('role_id')->pluck('role_id') as $roleId) {
            $cases[] = ['role '.$roleId, (int) $roleId];
        }

        return array_map(function (array $case): array {
            [$label, $roleId] = $case;
            // CI3's SQL (Interview.php L167-173), with a binding instead of concatenation; ties broken like ours.
            $legacy = collect(DB::select(
                'SELECT int_id FROM interview_candidate WHERE status = 1'.($roleId !== null ? ' AND role_id = ?' : '').' ORDER BY added_date DESC, int_id DESC',
                $roleId !== null ? [$roleId] : [],
            ))->pluck('int_id')->map(fn ($id) => (int) $id)->all();
            $laravel = $this->query->listing($roleId)->pluck('ic.int_id')->map(fn ($id) => (int) $id)->all();

            return ['case' => $label, 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];
        }, $cases);
    }
}
```

`app/Console/Commands/MigrationCompare.php`:

```php
<?php

namespace App\Console\Commands;

use App\Migration\Parity\Comparison;
use App\Migration\Parity\InterviewListingComparison;
use Illuminate\Console\Command;

/** php artisan migration:compare <name> — CI3 SQL vs Laravel query on the configured database (spec §11.2). */
class MigrationCompare extends Command
{
    protected $signature = 'migration:compare {comparison : One of: interview}';

    protected $description = 'Compare a ported listing/report with the CI3 SQL on the current database';

    /** @var list<class-string<Comparison>> */
    private const COMPARISONS = [InterviewListingComparison::class];

    public function handle(): int
    {
        $comparison = collect(self::COMPARISONS)->map(fn ($class) => app($class))
            ->first(fn (Comparison $c) => $c->name() === $this->argument('comparison'));

        if ($comparison === null) {
            $this->error('Unknown comparison "'.$this->argument('comparison').'".');

            return self::FAILURE;
        }

        $results = $comparison->run();
        $this->table(['Case', 'CI3 rows', 'Laravel rows', 'Same rows, same order'],
            array_map(fn ($r) => [$r['case'], $r['legacy'], $r['laravel'], $r['match'] ? 'yes' : 'NO'], $results));

        $failed = count(array_filter($results, fn ($r) => ! $r['match']));
        $failed === 0 ? $this->info('All '.count($results).' cases match.') : $this->error($failed.' of '.count($results).' cases differ.');

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
```

- [ ] **Step 4: Run the test, then the real comparison**

Run: `./vendor/bin/pest tests/Feature/Migration/MigrationCompareTest.php` → PASS.
Run: `php artisan migration:compare interview` (real `transport2`) → expected `All N cases match.` (N = 1 for "all roles" + one per distinct `role_id` among active candidates). Any `NO` row is a bug in `InterviewCandidateQuery::listing`: fix it before Task 7's commit.

- [ ] **Step 5: Write the side-by-side checklist and update the docs**

`docs/migration/parity/interview.md` (spec §11.3):

```markdown
# Interview Management: side-by-side review

Reviewer: a staff member who uses Interview Management daily. Open CI3 (`/transport/interview/interview`) and
Laravel (`/transport2/interview`) side by side on the same database. Tick each line or note the difference.

- [ ] List: same candidates, same order (newest added first), same role, name, experience, mobile, date.
- [ ] Approval badge: "Approved" / "Not approved" matches CI3's label for every row.
- [ ] Role filter: same rows as CI3 for 3 different roles.
- [ ] Add: a candidate added in Laravel shows in CI3's list and in the staff app's candidate list.
- [ ] Edit: a candidate edited in Laravel shows the change in CI3 (it keeps its place in the list: decision D1).
- [ ] Approve in Laravel with remarks, salary, academy: CI3 shows Approved; the staff app sees it.
- [ ] Unapprove in Laravel with a reason: CI3 shows Not Approved.
- [ ] CSV: same columns as CI3; with a role chosen, only that role (decision D4).
- [ ] Permissions: for admin, hr, office assistant, CTS and one office-staff role, the same people can open the list,
      add, edit, view, approve and unapprove as in CI3 (with D6: approve/unapprove only for admin, hr, office assistant).
- [ ] `php artisan migration:compare interview` reports "All … cases match."

Decisions D1–D9 (what deliberately differs from CI3): `docs/superpowers/plans/2026-11-11-interview-management-pilot.md`.
```

In `docs/migration/modules.md`, under "### 1. Interview Management", add the line:
`- **Status:** ported to Laravel (\`/interview\`), sidebar points at Laravel; side-by-side review: \`docs/migration/parity/interview.md\`.`

In the spec §9, after the "UI components" paragraph, add:
`> **Amendment (2026-11-11, pilot):** listings and forms are built with Livewire and the design-system \`x-ui\` components instead of Filament's Table/Form packages, so they match design system v1 and keep Filament's CSS out of the base layout (see the pilot plan, decision D5).`

In `CLAUDE.md`, in the "Code layout" list, after the "Modules get …" line, add:
`  - Ported so far: **Interview Management** (\`app/Livewire/Interview\`, \`app/Services/Interview\`, \`app/Queries/Interview\`, routes \`interview.*\`). \`App\Shell\PortedPages\` maps each ported CI3 menu path to its Laravel route; \`php artisan migration:compare <name>\` checks parity (spec §11.2).`

- [ ] **Step 6: Full verification, graph, commit**

Run: `./vendor/bin/pest` (all green), `npm run build`, `graphify update .`

```bash
git add app/Migration app/Console/Commands/MigrationCompare.php tests/Feature/Migration docs/migration CLAUDE.md docs/superpowers/specs/2026-11-06-laravel-migration-design.md
git commit -m "feat(migration): migration:compare parity command, interview review checklist and docs"
```
