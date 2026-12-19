<?php

namespace App\Http\Controllers\Administrator;

use App\Enums\DiningSessionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Dining\DiningRoundCancelRequest;
use App\Models\DiningSession;
use App\Models\Order;
use App\Services\Dining\DiningSessionServiceInterface;
use App\Services\Invoice\DiningInvoiceServiceInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class DiningSessionController extends Controller
{
    public function __construct(
        protected DiningSessionServiceInterface $dining,
        protected DiningInvoiceServiceInterface $invoices,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', DiningSession::class);

        $status = $request->string('status')->toString();

        $sessions = DiningSession::query()
            ->with(['cafeTable', 'customer', 'openedBy'])
            ->when(
                $status !== '' && DiningSessionStatus::tryFrom($status),
                fn ($query) => $query->where('status', $status),
            )
            ->latest('opened_at')
            ->paginate(20)
            ->withQueryString();

        return view('administrator.dining-sessions.index', [
            'sessions' => $sessions,
            'status' => $status,
            'statusOptions' => collect(DiningSessionStatus::cases())
                ->mapWithKeys(fn (DiningSessionStatus $case): array => [$case->value => $case->label()])
                ->all(),
        ]);
    }

    public function show(DiningSession $diningSession): View
    {
        $this->authorize('view', $diningSession);

        $diningSession->load([
            'cafeTable',
            'customer',
            'openedBy',
            'paymentReceivedBy',
            'orders.items',
            'orders.preparations',
            'drafts.productVariant.product',
            'promotions',
        ]);

        return view('administrator.dining-sessions.show', [
            'session' => $diningSession,
            'bill' => $this->dining->displayBill($diningSession),
        ]);
    }

    public function close(Request $request, DiningSession $diningSession): RedirectResponse
    {
        $this->authorize('close', $diningSession);
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $this->dining->closeSession($diningSession, $request->user('admin'), $data['reason'] ?? null);

        return back()->with('status', 'Dining session closed.');
    }

    public function reopen(Request $request, DiningSession $diningSession): RedirectResponse
    {
        $this->authorize('reopen', $diningSession);

        $data = $request->validate([
            'note' => ['required', 'string', 'max:500'],
        ]);

        $this->dining->reopenSession(
            $diningSession,
            $request->user('admin'),
            $data['note'],
        );

        return back()->with('status', 'Dining session reopened.');
    }

    public function changePaymentMethod(Request $request, DiningSession $diningSession): RedirectResponse
    {
        $this->authorize('changePaymentMethod', $diningSession);

        $data = $request->validate([
            'payment_method' => ['required', 'string', 'in:cash,manual_upi'],
        ]);

        $this->dining->changePaymentMethod(
            $diningSession,
            $data['payment_method'],
            $request->user('admin'),
        );

        return back()->with('status', 'Payment method updated.');
    }

    public function confirmPayment(Request $request, DiningSession $diningSession): RedirectResponse
    {
        $this->authorize('confirmPayment', $diningSession);
        $this->dining->confirmPayment($diningSession, $request->user('admin'));

        return back()->with('status', 'Dining UPI payment confirmed.');
    }

    public function markCashReceived(Request $request, DiningSession $diningSession): RedirectResponse
    {
        $this->authorize('markCashReceived', $diningSession);
        $this->dining->markCashReceived($diningSession, $request->user('admin'));

        return back()->with('status', 'Dining cash marked as received.');
    }

    public function markRoundServed(Request $request, DiningSession $diningSession, Order $order): RedirectResponse
    {
        $this->authorize('markServed', $diningSession);
        $this->dining->markRoundServed($diningSession, $order, $request->user('admin'));

        return back()->with('status', 'Round marked as served.');
    }

    public function acceptRound(Request $request, DiningSession $diningSession, Order $order): RedirectResponse
    {
        $this->authorize('transition', $order);
        $this->dining->acceptRound($diningSession, $order, $request->user('admin'));

        return back()->with('status', 'Round accepted.');
    }

    public function cancelRound(
        DiningRoundCancelRequest $request,
        DiningSession $diningSession,
        Order $order,
    ): RedirectResponse {
        $data = $request->validated();
        $this->dining->cancelRound(
            $diningSession,
            $order,
            $request->user('admin'),
            $data['reason'] ?? null,
            $data['notes'] ?? null,
        );

        return back()->with('status', 'Round cancelled.');
    }

    public function rejectPaymentProof(Request $request, DiningSession $diningSession): RedirectResponse
    {
        $this->authorize('rejectPaymentProof', $diningSession);

        $data = $request->validate([
            'notes' => ['required', 'string', 'max:500'],
        ]);

        $this->dining->rejectPaymentProof(
            $diningSession,
            $request->user('admin'),
            $data['notes'],
        );

        return back()->with('status', 'Payment marked not verified. Customer may submit a new Transaction ID.');
    }

    public function paymentProof(DiningSession $diningSession): Response
    {
        $this->authorize('viewPaymentProof', $diningSession);

        $disk = $diningSession->payment_proof_disk ?: 'local';
        $path = (string) $diningSession->payment_proof_path;

        abort_unless($diningSession->hasPaymentProof(), 404);
        abort_unless(Storage::disk($disk)->exists($path), 404);

        return Storage::disk($disk)->response(
            $path,
            basename($path),
            [
                'Content-Type' => $diningSession->payment_proof_mime ?: 'application/octet-stream',
                'Content-Disposition' => 'inline; filename="'.basename($path).'"',
                'Cache-Control' => 'private, no-store, no-cache, must-revalidate',
                'Pragma' => 'no-cache',
            ],
        );
    }

    public function invoice(DiningSession $diningSession): Response
    {
        $this->authorize('view', $diningSession);

        return $this->invoices->downloadPdf($diningSession);
    }
}
