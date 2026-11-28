<?php

namespace App\Livewire\Generators;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Generators\GeneratorQuery;
use App\Rules\StorableText;
use App\Services\Generators\BillApprovals;
use App\Services\Generators\GeneratorBills;
use App\Services\Generators\GeneratorRefused;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A generator bill (CI3 view_generator_bill + verify_generator_bill + save_approved_ / save_unapproved_bill_maintenance
 * + delete_row): its details, lines, documents and approval history; the inspector's step with
 * verify_generator_bill, then maintenance's with verify_bill_maintenance and one of CI3's roles (GN1), each after a
 * confirm dialog; edit and delete until the inspector approves (GN3).
 */
#[Layout('layouts.app')]
class BillShow extends Component
{
    use ReauthorizesOnUpdate;

    #[Locked]
    public int $billId;

    /** What the open dialog will do: inspector / maintenance, and approve or not. */
    #[Locked]
    public ?string $pendingStep = null;

    #[Locked]
    public bool $pendingApprove = true;

    /** M1: the bill as it was when this page opened (BillApprovals::version); approving a changed bill is refused. */
    #[Locked]
    public string $seenVersion = '';

    public string $remarks = '';

    protected function authorizeAccess(): void
    {
        GeneratorAccess::authorize('view_generator_bill');
        $this->bill();
    }

    public function mount(int $bill): void
    {
        $this->billId = $bill;
        $this->authorizeAccess();
        $this->seenVersion = app(BillApprovals::class)->version($bill);
    }

    private function bill(): object
    {
        return app(GeneratorQuery::class)->findBill($this->billId, GeneratorAccess::academies()) ?? abort(404);
    }

    public function confirmInspector(bool $approve): void
    {
        GeneratorAccess::authorize('verify_generator_bill');
        $b = $this->bill();
        abort_unless($approve ? (int) $b->approved_by_inspactor !== 1 : (int) $b->approved_by_inspactor === 1 && (int) $b->approved_by_maintenance !== 1, 403);
        [$this->pendingStep, $this->pendingApprove] = ['inspector', $approve];
        $this->dispatch('open-modal', 'bill-decision');
    }

    public function confirmMaintenance(bool $approve): void
    {
        abort_unless(GeneratorAccess::mayMaintain(), 403);
        $b = $this->bill();
        // M3: maintenance approval is final
        abort_unless((int) $b->approved_by_inspactor === 1 && (int) $b->approved_by_maintenance !== 1 && (int) $b->approved_by_maintenance !== ($approve ? 1 : 2), 403);
        [$this->pendingStep, $this->pendingApprove] = ['maintenance', $approve];
        $this->remarks = '';
        $this->resetErrorBag();
        $this->dispatch('open-modal', 'bill-decision');
    }

    public function decide(BillApprovals $approvals): void
    {
        $this->bill();
        $step = $this->pendingStep ?? abort(403);
        if ($step === 'inspector') {
            GeneratorAccess::authorize('verify_generator_bill');
        } else {
            abort_unless(GeneratorAccess::mayMaintain(), 403);
            $this->validate(['remarks' => [$this->pendingApprove ? 'nullable' : 'required', 'string', 'max:111', new StorableText]],
                ['remarks.required' => 'Say why the bill is rejected.']);
        }
        try {
            $step === 'inspector'
                ? $approvals->inspector($this->billId, $this->pendingApprove, (int) auth()->id(), $this->seenVersion)
                : $approvals->maintenance($this->billId, $this->pendingApprove, $this->remarks, (int) auth()->id());
        } catch (GeneratorRefused $e) {
            $this->pendingStep = null;
            $this->dispatch('close-modal', 'bill-decision');
            $this->dispatch('toast', message: $e->getMessage(), tone: 'danger');
            // the page now shows the bill as it is; approving again is checked against what is shown
            $this->seenVersion = $approvals->version($this->billId);

            return;
        } catch (RecordNotFoundException) {
            abort(404);
        }
        $this->pendingStep = null;
        $this->dispatch('close-modal', 'bill-decision');
        $this->dispatch('toast', message: match (true) {
            $step === 'inspector' && $this->pendingApprove => 'Approved for the inspector. It now waits for maintenance.',
            $step === 'inspector' => 'The inspector\'s approval is taken back; the bill can be changed again.',
            $this->pendingApprove => 'Approved by maintenance.',
            default => 'Rejected by maintenance.',
        }, tone: 'success');
    }

    public function confirmDelete(): void
    {
        GeneratorAccess::authorize('delete_generator_bill');
        abort_unless(GeneratorBills::editable($this->bill()), 403);
        $this->dispatch('open-modal', 'bill-delete');
    }

    public function delete(GeneratorBills $bills)
    {
        GeneratorAccess::authorize('delete_generator_bill');
        $this->bill();
        try {
            $bills->delete($this->billId);
        } catch (GeneratorRefused $e) {
            $this->dispatch('toast', message: $e->getMessage(), tone: 'danger');

            return null;
        } catch (RecordNotFoundException) {
            abort(404);
        }

        return redirect()->route('generators.bills.index')->with('toast', ['message' => 'Bill deleted.', 'tone' => 'success']);
    }

    public function render(GeneratorQuery $query)
    {
        $b = $this->bill();
        $editable = GeneratorBills::editable($b);
        $history = DB::table(BillApprovals::LOG.' as h')->leftJoin('staff as s', 's.staff_id', '=', 'h.created_by')->where('h.bill_id', $this->billId)
            ->orderBy('h.id')->get(['h.*', DB::raw("TRIM(CONCAT(COALESCE(s.first_name,''),' ',COALESCE(s.last_name,''))) as by_name")]);

        return view('livewire.generators.bill-show', [
            'b' => $b,
            'about' => $query->describeBills([$b])[(int) $b->id],
            'lines' => $query->lines($this->billId),
            'history' => $history,
            'inspectorName' => (int) $b->ins_app_id ? trim((string) DB::table('staff')->where('staff_id', (int) $b->ins_app_id)->selectRaw("CONCAT(COALESCE(first_name,''),' ',COALESCE(last_name,'')) as n")->value('n')) : '',
            'canInspect' => GeneratorAccess::allows('verify_generator_bill'),
            'canMaintain' => GeneratorAccess::mayMaintain(),
            'canEdit' => $editable && GeneratorAccess::allows('edit_generator_bill'),
            'canDelete' => $editable && GeneratorAccess::allows('delete_generator_bill'),
        ])->title('Generator bill '.$b->bill_number);
    }
}
