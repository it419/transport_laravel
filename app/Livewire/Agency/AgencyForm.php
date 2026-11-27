<?php

namespace App\Livewire\Agency;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Agency\AgencyQuery;
use App\Rules\StorableText;
use App\Services\Agency\Agencies;
use App\Services\Agency\AgencyRefused;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Add / edit an agency (CI3 Agency::add_agency + saveagency + updateagency): CI3's fields; adding needs `add_agency`,
 * editing `add_agency` (what CI3 checked) or `edit_agency` (AG4). A name or mobile another agency has is refused (AG3).
 * Formats CI3 checked only in the browser are checked on new agencies and on changed values (AG4).
 */
#[Layout('layouts.app')]
class AgencyForm extends Component
{
    use ReauthorizesOnUpdate;

    public const PAN = '/^[A-Z]{5}[0-9]{4}[A-Z]$/';

    /** A GSTIN (state, PAN, entity, Z, check), or "NA" for an agency without GST. */
    public const GST = '/^(NA|[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z])$/';

    public const IFSC = '/^[A-Z]{4}0[A-Z0-9]{6}$/';

    #[Locked]
    public ?int $agencyId = null;

    /** The edited agency's stored values: a value left as it was is not re-checked (old rows hold much that does not fit). */
    #[Locked]
    public array $original = [];

    public ?int $typeId = null;

    public string $name = '';

    public string $gst = '';

    public string $mobile = '';

    public string $pan = '';

    public string $address = '';

    public string $bank = '';

    public string $branch = '';

    public string $account = '';

    public string $ifsc = '';

    public string $relativeWorking = 'No';

    public string $relativeWho = '';

    public string $childStudying = 'No';

    public string $childWho = '';

    /** Form property => CI3 column. */
    private const MAP = [
        'typeId' => 'agency_type_id', 'name' => 'agency_name', 'gst' => 'gst_number', 'mobile' => 'mobile_number', 'pan' => 'pan_no',
        'address' => 'address', 'bank' => 'bank_name', 'branch' => 'branch_name', 'account' => 'account_number', 'ifsc' => 'ifsc_code',
        'relativeWorking' => 'any_relative_working', 'relativeWho' => 'yes_any_relative_working',
        'childStudying' => 'any_child_studying', 'childWho' => 'yes_any_child_studying',
    ];

    private static function mayEdit(): bool
    {
        return AgencyList::allows('add_agency') || AgencyList::allows('edit_agency');
    }

    /** The page's access check, on open and on every later request (ReauthorizesOnUpdate, security review S14). */
    protected function authorizeAccess(): void
    {
        if ($this->agencyId === null) {
            Gate::authorize('menu', ['add_agency', AgencyList::GROUP]);
        } else {
            abort_unless(self::mayEdit(), 403);
        }
    }

    public function mount(AgencyQuery $query, ?int $agency = null): void
    {
        $this->agencyId = $agency;
        $this->authorizeAccess();
        if ($agency === null) {
            return;
        }
        $row = $query->find($agency) ?? abort(404);
        foreach (self::MAP as $property => $column) {
            $this->{$property} = $property === 'typeId' ? ((int) $row->{$column} ?: null) : (string) $row->{$column};
            $this->original[$property] = $this->{$property};
        }
        $this->relativeWorking = $this->relativeWorking === 'Yes' ? 'Yes' : 'No';
        $this->childStudying = $this->childStudying === 'Yes' ? 'Yes' : 'No';
    }

    /** PAN, GST and IFSC in capitals as typed (review: the field showed capitals while lowercase was sent). Only on change, so old values stay as stored. */
    public function updated(string $property): void
    {
        if (in_array($property, ['pan', 'gst', 'ifsc'], true)) {
            $this->{$property} = strtoupper(trim((string) $this->{$property}));
        }
    }

    private function changed(string $property): bool
    {
        return $this->agencyId === null || trim((string) $this->{$property}) !== trim((string) ($this->original[$property] ?? ''));
    }

    /** @return array{types: array<int, string>, banks: array<string, string>} with the edited agency's own values kept */
    private function choices(AgencyQuery $query): array
    {
        $types = $query->typeChoices();
        $banks = $query->bankChoices();
        $type = $this->original['typeId'] ?? null;
        if ($type !== null && ! isset($types[$type])) {
            $types[$type] = trim((string) DB::table('agency_type')->where('agency_type_id', $type)->value('agency_type')) ?: 'Type #'.$type;
        }
        $bank = (string) ($this->original['bank'] ?? '');
        if ($bank !== '' && ! isset($banks[$bank])) {
            $banks[$bank] = $bank;
        }

        return ['types' => $types, 'banks' => $banks];
    }

    protected function rules(): array
    {
        $c = $this->choices(app(AgencyQuery::class));
        $format = fn (string $property, string $pattern) => $this->changed($property) ? ['regex:'.$pattern] : [];
        $unique = fn (string $column) => function (string $attribute, mixed $value, \Closure $fail) use ($column) {
            $property = array_search($column, self::MAP, true);
            if (! $this->changed($property)) {
                return;
            }
            $other = app(AgencyQuery::class)->duplicateOf($column, (string) $value, $this->agencyId);
            if ($other !== null) {
                $fail($other->agency_name.' already has this '.($column === 'agency_name' ? 'name' : 'mobile number').'.');
            }
        };

        return [
            'typeId' => ['required', 'integer', Rule::in(array_keys($c['types']))],
            // CI3's Manual Audit puts the stored name into its SQL in double quotes: no " or \ in a new name (review)
            'name' => ['required', 'string', 'max:100', new StorableText, ...$format('name', '/^[^"\\\\]*$/'), $unique('agency_name')],
            'gst' => ['required', 'string', 'max:100', ...$format('gst', self::GST)],
            'mobile' => ['required', 'string', 'max:100', ...$format('mobile', '/^\d{10}$/'), $unique('mobile_number')],
            'pan' => ['required', 'string', 'max:111', ...$format('pan', self::PAN)],
            'address' => ['required', 'string', 'max:2000', new StorableText],
            'bank' => ['required', Rule::in(array_keys($c['banks']))],
            'branch' => ['required', 'string', 'max:100', new StorableText],
            'account' => ['required', 'string', 'max:100', new StorableText],
            'ifsc' => ['required', 'string', 'max:100', ...$format('ifsc', self::IFSC)],
            'relativeWorking' => ['required', Rule::in(['Yes', 'No'])],
            'relativeWho' => ['required_if:relativeWorking,Yes', 'nullable', 'string', 'max:100', new StorableText],
            'childStudying' => ['required', Rule::in(['Yes', 'No'])],
            'childWho' => ['required_if:childStudying,Yes', 'nullable', 'string', 'max:100', new StorableText],
        ];
    }

    protected function messages(): array
    {
        return [
            'name.regex' => 'The agency name cannot contain " or \\.',
            'mobile.regex' => 'The mobile number must be exactly 10 digits.',
            'pan.regex' => 'The PAN must look like ABCDE1234F (capital letters).',
            'gst.regex' => 'Enter a GST number such as 06ABBPR0950Q1ZB, or NA if the agency has none.',
            'ifsc.regex' => 'The IFSC must look like SBIN0001234 (capital letters).',
            'relativeWho.required_if' => 'Say who works in Kalgidhar Trust.',
            'childWho.required_if' => 'Say who studies in Akal Academy.',
        ];
    }

    protected function validationAttributes(): array
    {
        return ['typeId' => 'agency type', 'name' => 'agency name', 'gst' => 'GST number', 'mobile' => 'mobile number', 'pan' => 'PAN',
            'bank' => 'bank', 'branch' => 'branch name', 'account' => 'account number', 'ifsc' => 'IFSC'];
    }

    public function save(Agencies $agencies)
    {
        abort_unless($this->agencyId === null ? AgencyList::allows('add_agency') : self::mayEdit(), 403);
        $this->validate();
        $fields = [];
        foreach (self::MAP as $property => $column) {
            $fields[$column] = $this->{$property};
        }

        try {
            if ($this->agencyId !== null) {
                $agencies->update($this->agencyId, $fields);
                $message = 'Agency saved.';
            } else {
                // Save pressed twice: one agency per form.
                if (! Cache::add('agency-form-saved:'.$this->getId(), true, 300)) {
                    return redirect()->route('agency.index');
                }
                try {
                    $agencies->create($fields, (int) auth()->id());
                } catch (\Throwable $e) {
                    Cache::forget('agency-form-saved:'.$this->getId()); // the next press may try again

                    throw $e;
                }
                $message = 'Agency saved. It waits for approval.';
            }
        } catch (AgencyRefused $e) { // another agency took the name or number since the check
            $this->addError(str_contains($e->getMessage(), 'mobile') ? 'mobile' : 'name', $e->getMessage());

            return null;
        } catch (RecordNotFoundException) {
            abort(404);
        }

        return redirect()->route('agency.index')->with('toast', ['message' => $message, 'tone' => 'success']);
    }

    public function render(AgencyQuery $query)
    {
        $originalName = (string) ($this->original['name'] ?? '');

        return view('livewire.agency.agency-form', $this->choices($query) + [
            // AG3: Manual Audit links agencies by name, so a rename leaves its entries pointing at the old name
            'auditLinks' => $this->agencyId !== null && trim($this->name) !== trim($originalName) ? $query->manualAuditCount($originalName) : 0,
        ])->title($this->agencyId ? 'Edit agency' : 'Add agency');
    }
}
