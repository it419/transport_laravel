<?php

namespace App\Livewire\Tour;

use App\Auth\StaffAcademies;
use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Tour\TourQuery;
use App\Rules\AllowedDocument;
use App\Rules\StorableText;
use App\Services\Tour\Tours;
use App\Support\LegacyUploads;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** Add / edit a tour (CI3 Specialtour::add_tour + save_tour + update_tour; decisions ST3–ST6, ST10, ST11). */
#[Layout('layouts.app')]
class TourForm extends Component
{
    use ReauthorizesOnUpdate;

    use WithFileUploads;

    /** Lengths of the tour columns (CI3 checked none). */
    public const MAX = ['fromTour' => 111, 'toTour' => 111, 'vehicleNo' => 55, 'vendor' => 111, 'vendorAccount' => 111, 'vendorBranch' => 111, 'remarks' => 111];

    #[Locked]
    public ?int $tourId = null;

    #[Locked]
    public ?string $currentDocument = null;

    /** The edited tour's academy: still accepted if it was closed since (review M7). */
    #[Locked]
    public ?int $currentAcademy = null;

    public ?int $academyId = null;

    public string $fromDate = '';

    public string $toDate = '';

    public ?int $typeId = null;

    public string $vehicleNo = '';

    public string $fromTour = '';

    public string $toTour = '';

    public string $distance = '';

    public string $seatCapacity = '';

    public string $vendor = '';

    public string $vendorContact = '';

    public ?int $vendorBankId = null;

    public string $vendorAccount = '';

    public string $vendorIfsc = '';

    public string $vendorBranch = '';

    public string $amount = '';

    public string $remarks = '';

    /** @var TemporaryUploadedFile|null */
    public $document = null;

    /** The page's access check, on open and on every later request (ReauthorizesOnUpdate, security review S14). */
    protected function authorizeAccess(): void
    {
        Gate::authorize('menu', $this->tourId === null ? 'add_tour' : 'update_tour');
    }

    public function mount(TourQuery $query, ?int $tour = null)
    {
        $this->tourId = $tour;
        $this->authorizeAccess();
        if ($tour === null) {
            return null;
        }

        $row = $query->find($tour, StaffAcademies::of(auth()->user())) ?? abort(404);
        if ((int) $row->approved === 1) {
            return redirect()->route('tour.show', $tour)->with('toast', ['message' => 'Approved tours cannot be edited.', 'tone' => 'info']);
        }

        $ymd = fn (string $stored) => TourQuery::parseTourDate($stored)?->toDateString() ?? '';
        $this->tourId = $tour;
        $this->academyId = (int) $row->academy_id ?: null;
        $this->currentAcademy = $this->academyId;
        $this->fromDate = $ymd((string) $row->from_date);
        $this->toDate = $ymd((string) $row->to_date);
        $this->typeId = (int) $row->type_id ?: null;
        $this->vehicleNo = trim((string) $row->vehicle_no);
        $this->fromTour = trim((string) $row->from_tour);
        $this->toTour = trim((string) $row->to_tour);
        $this->distance = trim((string) $row->distance);
        $this->seatCapacity = trim((string) $row->seat_capacity);
        $this->vendor = trim((string) $row->vendor);
        $this->vendorContact = trim((string) $row->vendor_contact);
        $this->vendorBankId = $row->bank_name !== null ? (int) $row->vendor_bank_id : null; // only a bank still in the list
        $this->vendorAccount = trim((string) $row->vendor_account);
        $this->vendorIfsc = strtoupper(trim((string) $row->vendor_ifsc));
        $this->vendorBranch = trim((string) $row->vendor_branch);
        $this->amount = trim((string) $row->amount);
        $this->remarks = trim((string) $row->remarks);
        $this->currentDocument = TourQuery::document($row->tour_document);

        return null;
    }

    protected function rules(): array
    {
        $query = app(TourQuery::class);
        // utf8 connection: emoji would be stored as ???? (review M1).
        $text = fn (string $field) => ['required', 'string', 'max:'.self::MAX[$field], new StorableText];
        $academies = array_keys($query->academyOptions(StaffAcademies::of(auth()->user())));
        if ($this->currentAcademy !== null) {
            $academies[] = $this->currentAcademy; // find() already checked it is one of the staff member's
        }

        return [
            'academyId' => ['required', 'integer', Rule::in($academies)],
            'fromDate' => ['required', 'date_format:Y-m-d'],
            'toDate' => ['required', 'date_format:Y-m-d', 'after_or_equal:fromDate'],
            'typeId' => ['required', 'integer', Rule::in(array_keys($query->typeOptions()))],
            'vehicleNo' => $text('vehicleNo'),
            'fromTour' => $text('fromTour'),
            'toTour' => $text('toTour'),
            'distance' => ['required', 'regex:/^\d{1,6}(\.\d{1,2})?$/', 'not_regex:/^0+(\.0+)?$/'],
            'seatCapacity' => ['required', 'regex:/^\d{1,3}$/', 'integer', 'min:1', 'max:999'],
            'vendor' => $text('vendor'),
            'vendorContact' => ['required', 'regex:/^\d{10}$/'],
            'vendorBankId' => ['required', 'integer', Rule::in(array_keys($query->bankOptions()))],
            'vendorAccount' => $text('vendorAccount'),
            'vendorIfsc' => ['required', 'regex:/^[A-Za-z]{4}0[A-Za-z0-9]{6}$/'],
            'vendorBranch' => $text('vendorBranch'),
            'amount' => ['required', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'remarks' => $text('remarks'),
            // Required when adding, and when an old tour has none (CI3 saved tours whose upload failed).
            'document' => [$this->tourId === null || $this->currentDocument === null ? 'required' : 'nullable', 'file', 'extensions:jpg,jpeg,png,pdf', 'max:'.LegacyUploads::MAX_KB, new AllowedDocument],
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'academyId' => 'academy', 'fromDate' => 'from date', 'toDate' => 'to date', 'typeId' => 'tour type', 'vehicleNo' => 'vehicle number',
            'fromTour' => 'tour from', 'toTour' => 'tour to', 'seatCapacity' => 'seat capacity', 'vendorContact' => 'vendor mobile',
            'vendorBankId' => 'vendor bank', 'vendorAccount' => 'account number', 'vendorIfsc' => 'IFSC', 'vendorBranch' => 'bank branch',
        ];
    }

    protected function messages(): array
    {
        return [
            'academyId.in' => 'Choose one of your academies.',
            'toDate.after_or_equal' => 'The to date cannot be before the from date.',
            'distance.regex' => 'Enter the distance in km as a number (up to 2 decimals).',
            'distance.not_regex' => 'The distance must be more than 0.',
            'vendorContact.regex' => 'Enter the 10-digit mobile number, digits only.',
            'vendorBankId.in' => 'Choose a bank from the list (Software Management → Banks).',
            'vendorBankId.required' => 'Choose the vendor\'s bank from the list.',
            'vendorIfsc.regex' => 'An IFSC has 11 characters: 4 letters, a zero, then 6 letters or digits (e.g. PUNB0123400).',
            'amount.regex' => 'Enter the amount in rupees as a number (up to 2 decimals).',
            'document.extensions' => 'Upload a JPG, PNG or PDF.',
        ];
    }

    public function save(Tours $tours)
    {
        Gate::authorize('menu', $this->tourId === null ? 'add_tour' : 'update_tour');
        $this->vendorIfsc = strtoupper(trim($this->vendorIfsc));
        $this->validate();

        $fields = [
            'academy_id' => $this->academyId, 'from_date' => $this->fromDate, 'to_date' => $this->toDate, 'type_id' => $this->typeId,
            'from_tour' => $this->fromTour, 'to_tour' => $this->toTour, 'distance' => $this->distance, 'vehicle_no' => $this->vehicleNo,
            'seat_capacity' => $this->seatCapacity, 'vendor' => $this->vendor, 'vendor_contact' => $this->vendorContact,
            'vendor_bank_id' => $this->vendorBankId, 'vendor_account' => $this->vendorAccount, 'vendor_ifsc' => $this->vendorIfsc,
            'vendor_branch' => $this->vendorBranch, 'amount' => $this->amount, 'remarks' => $this->remarks,
        ];

        if ($this->tourId === null) {
            // Save pressed twice (or a repeated request): the tour is written once per form.
            if (! Cache::add('tour-form-saved:'.$this->getId(), true, 300)) {
                return redirect()->route('tour.index');
            }
            try {
                $tours->create($fields, $this->document, (int) auth()->id());
            } catch (\Throwable $e) {
                Cache::forget('tour-form-saved:'.$this->getId());

                throw $e;
            }

            return redirect()->route('tour.index')->with('toast', ['message' => 'Record saved successfully', 'tone' => 'success']);
        }

        app(TourQuery::class)->find($this->tourId, StaffAcademies::of(auth()->user())) ?? abort(404);
        try {
            $tours->update($this->tourId, $fields, $this->document);
        } catch (RecordNotFoundException) {
            return redirect()->route('tour.show', $this->tourId)
                ->with('toast', ['message' => 'This tour was approved meanwhile; it can no longer be edited.', 'tone' => 'info']);
        }

        return redirect()->route('tour.index')->with('toast', ['message' => 'Record updated successfully', 'tone' => 'success']);
    }

    public function render(TourQuery $query)
    {
        $academies = $query->academyOptions(StaffAcademies::of(auth()->user()));
        if ($this->currentAcademy !== null && ! isset($academies[$this->currentAcademy])) {
            $academies[$this->currentAcademy] = (TourQuery::clean(DB::table('academy')->where('academy_id', $this->currentAcademy)->value('academy')) ?: 'Academy').' (closed)';
        }
        $academy = $this->academyId !== null && isset($academies[$this->academyId]) ? $this->academyId : null;

        return view('livewire.tour.tour-form', [
            'academies' => $academies,
            'types' => $query->typeOptions(),
            'banks' => $query->bankOptions(),
            'academyName' => $academy !== null ? $academies[$academy] : null,
            'summary' => $academy !== null ? $query->summary($academy, $this->tourId) : null,
            'duplicates' => $academy !== null ? $query->duplicates($academy, $this->vehicleNo, $this->fromDate, $this->tourId) : [],
        ])->title($this->tourId ? 'Edit tour' : 'Add a tour');
    }
}
