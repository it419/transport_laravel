<?php

namespace App\Livewire\Vendor;

use App\Auth\StaffAcademies;
use App\Integrations\SurePass\PanCheck;
use App\Integrations\SurePass\SurePassClient;
use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Vendor\VendorQuery;
use App\Rules\AllowedDocument;
use App\Rules\StorableText;
use App\Services\Vendor\VendorRefused;
use App\Services\Vendor\Vendors;
use App\Support\LegacyUploads;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

/**
 * Add / edit a vendor (CI3 Vendor::add_vendor + savevendor + edit_vendor + updatevendor). "Check PAN" asks SurePass from
 * the server and keeps its answer here, where the browser cannot change it (VN1); it is saved only for the PAN it was made
 * for. Academies are the user's own; the zone comes from the academy. Formats and the duplicate PAN are checked on new
 * vendors and on changed values (old rows hold much that does not fit).
 */
#[Layout('layouts.app')]
class VendorForm extends Component
{
    use ReauthorizesOnUpdate;

    use WithFileUploads;

    /** PAN checks are paid: at most this many per person in 10 minutes. */
    public const CHECK_LIMIT = 10;

    public const PAN = '/^[A-Z]{5}[0-9]{4}[A-Z]$/';

    public const IFSC = '/^[A-Z]{4}0[A-Z0-9]{6}$/';

    /** Form property => CI3 column (Vendors::COLUMNS). */
    private const MAP = ['academyId' => 'academy_id', 'name' => 'vendor_name', 'address' => 'address', 'pan' => 'pan_no', 'gst' => 'gst_no',
        'mobile' => 'mobile_no', 'bank' => 'bank_name', 'branch' => 'bank_branchname', 'account' => 'account_no', 'ifsc' => 'ifsc_code',
        'relativeWorking' => 'any_relative_working', 'relativeWho' => 'yes_any_relative_working',
        'childStudying' => 'any_child_studying', 'childWho' => 'yes_any_child_studying'];

    /** Upload property => CI3 document column. */
    private const FILES = ['accountDocument' => 'account_document', 'panDocument' => 'pan_document', 'aadharDocument' => 'aadhar_document', 'otherDocument' => 'anyother_document'];

    #[Locked]
    public ?int $vendorId = null;

    #[Locked]
    public array $original = [];

    /** The server's PAN check: [pan, verified, name, category, message, response], or [] when none was made. */
    #[Locked]
    public array $check = [];

    /** Why the last check gave no answer (not set up, unreachable); shown only. */
    #[Locked]
    public string $checkNotice = '';

    public ?int $academyId = null;

    public string $name = '';

    public string $address = '';

    public string $pan = '';

    public string $gst = '';

    public string $mobile = '';

    public string $bank = '';

    public string $branch = '';

    public string $account = '';

    public string $ifsc = '';

    public string $relativeWorking = 'No';

    public string $relativeWho = '';

    public string $childStudying = 'No';

    public string $childWho = '';

    /** @var TemporaryUploadedFile|null */
    public $accountDocument = null;

    /** @var TemporaryUploadedFile|null */
    public $panDocument = null;

    /** @var TemporaryUploadedFile|null */
    public $aadharDocument = null;

    /** @var TemporaryUploadedFile|null */
    public $otherDocument = null;

    /** The page's access check, on open and on every later request (ReauthorizesOnUpdate, security review S14). */
    protected function authorizeAccess(): void
    {
        Gate::authorize('menu', [$this->vendorId === null ? 'add_vendor' : 'edit_vendor', VendorList::GROUP]);
    }

    public function mount(VendorQuery $query, ?int $vendor = null): void
    {
        $this->vendorId = $vendor;
        $this->authorizeAccess();
        if ($vendor === null) {
            return;
        }
        $row = $query->find($vendor, StaffAcademies::of(auth()->user())) ?? abort(404);
        foreach (self::MAP as $property => $column) {
            $this->{$property} = $property === 'academyId' ? ((int) $row->{$column} ?: null) : (string) $row->{$column};
            $this->original[$property] = $this->{$property};
        }
        $this->relativeWorking = $this->relativeWorking === 'Yes' ? 'Yes' : 'No';
        $this->childStudying = $this->childStudying === 'Yes' ? 'Yes' : 'No';
        foreach (self::FILES as $column) {
            $this->original[$column] = (string) $row->{$column};
        }
        $this->original['pan_verify'] = (int) $row->pan_verify;
    }

    /** PAN, IFSC in capitals as typed; a changed PAN no longer has the check that was made for the old one. */
    public function updated(string $property): void
    {
        if (in_array($property, ['pan', 'ifsc'], true)) {
            $this->{$property} = strtoupper(trim((string) $this->{$property}));
        }
    }

    private function changed(string $property): bool
    {
        return $this->vendorId === null || trim((string) $this->{$property}) !== trim((string) ($this->original[$property] ?? ''));
    }

    /** The check made for the PAN now in the form, or null. */
    private function currentCheck(): ?PanCheck
    {
        return ($this->check['pan'] ?? null) === $this->pan
            ? new PanCheck((bool) $this->check['verified'], $this->check['name'], $this->check['category'], (string) $this->check['message'], (string) $this->check['response'])
            : null;
    }

    /** CI3's "Fetch Data": SurePass's PAN and PAN–Aadhaar link, from the server; a verified PAN fills the vendor's name (as CI3). */
    public function checkPan(SurePassClient $surePass): void
    {
        abort_unless($this->vendorId === null ? VendorList::allows('add_vendor') : VendorList::allows('edit_vendor'), 403);
        $this->validateOnly('pan', ['pan' => ['required', 'regex:'.self::PAN]], ['pan.regex' => 'The PAN must look like ABCDE1234F.']);
        if (RateLimiter::hit('vendor-pan-check:'.auth()->id(), 600) > self::CHECK_LIMIT) {
            $this->addError('pan', 'Too many PAN checks in a short time; wait a few minutes.');

            return;
        }
        $result = $surePass->checkPan($this->pan);
        if ($result->response === '') {
            // No answer about the PAN (not set up, unreachable): nothing to save, an earlier verification stays (review).
            $this->check = [];
            $this->checkNotice = $result->message;

            return;
        }
        $this->checkNotice = '';
        $this->check = ['pan' => $this->pan, 'verified' => $result->verified, 'name' => $result->name, 'category' => $result->category,
            'message' => $result->message, 'response' => $result->response];
        if ($result->verified && $result->name) {
            $this->name = mb_substr($result->name, 0, 100);
        }
    }

    /** @return array<int, string> the user's academies, plus the edited vendor's own */
    private function academies(VendorQuery $query): array
    {
        $choices = $query->academyChoices(StaffAcademies::of(auth()->user()));
        $own = $this->original['academyId'] ?? null;
        if ($own !== null && ! isset($choices[$own])) {
            $choices[$own] = trim((string) DB::table('academy')->where('academy_id', $own)->value('academy')).' (no longer yours)';
        }

        return $choices;
    }

    protected function rules(): array
    {
        $query = app(VendorQuery::class);
        $format = fn (string $property, string $pattern) => $this->changed($property) ? ['regex:'.$pattern] : [];
        $banks = $query->bankChoices();
        if (($this->original['bank'] ?? '') !== '') {
            $banks[$this->original['bank']] = $this->original['bank'];
        }
        $file = fn (string $property) => [
            $this->vendorId === null && in_array($property, ['accountDocument', 'panDocument'], true) ? 'required' : 'nullable',
            'file', 'max:'.LegacyUploads::MAX_KB, 'extensions:pdf,jpg,jpeg,png', new AllowedDocument,
        ];

        return [
            'academyId' => ['required', 'integer', Rule::in(array_keys($this->academies($query)))],
            'name' => ['required', 'string', 'max:100', new StorableText],
            'address' => ['required', 'string', 'max:225', new StorableText],
            'pan' => ['required', 'string', 'max:11', ...$format('pan', self::PAN), function (string $a, mixed $value, \Closure $fail) use ($query) {
                if ($this->changed('pan') && ($other = $query->panTakenBy((string) $value, $this->vendorId)) !== null) {
                    $fail($other->vendor_name.' already has this PAN.');
                }
            }],
            'gst' => ['required', 'string', 'max:100', new StorableText],
            'mobile' => ['required', 'string', 'max:100', ...$format('mobile', '/^\d{10}$/')],
            'bank' => ['required', Rule::in(array_keys($banks))],
            'branch' => ['required', 'string', 'max:255', new StorableText],
            'account' => ['required', 'string', 'max:100', new StorableText],
            'ifsc' => ['required', 'string', 'max:100', ...$format('ifsc', self::IFSC)],
            'relativeWorking' => ['required', Rule::in(['Yes', 'No'])],
            'relativeWho' => ['required_if:relativeWorking,Yes', 'nullable', 'string', 'max:100', new StorableText],
            'childStudying' => ['required', Rule::in(['Yes', 'No'])],
            'childWho' => ['required_if:childStudying,Yes', 'nullable', 'string', 'max:100', new StorableText],
            'accountDocument' => $file('accountDocument'),
            'panDocument' => $file('panDocument'),
            'aadharDocument' => $file('aadharDocument'),
            'otherDocument' => $file('otherDocument'),
        ];
    }

    protected function messages(): array
    {
        return [
            'academyId.in' => 'Choose one of your academies.',
            'pan.regex' => 'The PAN must look like ABCDE1234F.',
            'mobile.regex' => 'The mobile number must be exactly 10 digits.',
            'ifsc.regex' => 'The IFSC must look like SBIN0001234.',
            'relativeWho.required_if' => 'Say who works in Kalgidhar Trust.',
            'childWho.required_if' => 'Say who studies in Akal Academy.',
        ];
    }

    protected function validationAttributes(): array
    {
        return ['academyId' => 'academy', 'name' => 'name of party', 'pan' => 'PAN', 'gst' => 'GST number', 'mobile' => 'mobile number',
            'branch' => 'branch name', 'account' => 'account number', 'ifsc' => 'IFSC', 'accountDocument' => 'account document', 'panDocument' => 'PAN document',
            'aadharDocument' => 'Aadhaar document', 'otherDocument' => 'other document'];
    }

    public function save(Vendors $vendors, LegacyUploads $uploads)
    {
        abort_unless($this->vendorId === null ? VendorList::allows('add_vendor') : VendorList::allows('edit_vendor'), 403);
        if ($this->vendorId !== null) {
            app(VendorQuery::class)->find($this->vendorId, StaffAcademies::of(auth()->user())) ?? abort(404);
        }
        $this->validate();
        if ($this->vendorId === null && ! Cache::add('vendor-form-saved:'.$this->getId(), true, 300)) {
            return redirect()->route('vendor.index'); // Save pressed twice: one vendor per form
        }

        $fields = [];
        foreach (self::MAP as $property => $column) {
            $fields[$column] = $this->{$property};
        }
        $stored = [];
        try {
            foreach (self::FILES as $property => $column) {
                if ($this->{$property}) {
                    $stored[$column] = $uploads->store($this->{$property}, Vendors::folder($column));
                }
            }
            if ($this->vendorId === null) {
                $vendors->create($fields, $stored, $this->currentCheck(), (int) auth()->id());
                $message = 'Vendor saved. It waits for approval.';
            } else {
                $vendors->update($this->vendorId, $fields, $stored, $this->currentCheck());
                $message = 'Vendor saved.';
                // The replaced files: no row points at them any more (CI3 deleted them too; review).
                foreach ($stored as $column => $name) {
                    $old = basename((string) ($this->original[$column] ?? ''));
                    if ($old !== '' && $old !== $name) {
                        $uploads->delete(Vendors::folder($column), $old);
                    }
                }
            }
        } catch (VendorRefused $e) {
            $this->forgetFiles($uploads, $stored);
            $this->addError('pan', $e->getMessage());

            return null;
        } catch (RecordNotFoundException) {
            $this->forgetFiles($uploads, $stored);
            abort(404);
        } catch (Throwable $e) {
            $this->forgetFiles($uploads, $stored);

            throw $e;
        }

        return redirect()->route('vendor.index')->with('toast', ['message' => $message, 'tone' => 'success']);
    }

    /** @param array<string, string> $stored files saved before the vendor could not be: nothing points at them */
    private function forgetFiles(LegacyUploads $uploads, array $stored): void
    {
        foreach ($stored as $column => $name) {
            $uploads->delete(Vendors::folder($column), $name);
        }
        Cache::forget('vendor-form-saved:'.$this->getId());
    }

    public function render(VendorQuery $query)
    {
        $check = $this->currentCheck();

        return view('livewire.vendor.vendor-form', [
            'academies' => $this->academies($query),
            'banks' => $query->bankChoices() + (($this->original['bank'] ?? '') !== '' ? [$this->original['bank'] => $this->original['bank']] : []),
            'panCheck' => $check,
            'storedVerified' => $check === null && ! $this->changed('pan') && ($this->original['pan_verify'] ?? 0) === 1,
            'surePassReady' => trim((string) config('services.surepass.token')) !== '',
        ])->title($this->vendorId ? 'Edit vendor' : 'Add vendor');
    }
}
