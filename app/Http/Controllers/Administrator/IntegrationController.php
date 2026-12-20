<?php

namespace App\Http\Controllers\Administrator;

use App\Http\Controllers\Controller;
use App\Models\IntegrationConnection;
use App\Models\IntegrationJob;
use App\Services\Finance\LedgerService;
use App\Services\Integration\IntegrationRegistry;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class IntegrationController extends Controller
{
    public function __construct(
        private IntegrationRegistry $registry,
        private LedgerService $ledger,
    ) {}

    public function index(): View
    {
        abort_unless(request()->user('admin')?->canManageWebsiteSettings(), 403);

        return view('administrator.integrations.index', [
            'connections' => IntegrationConnection::query()->latest('id')->get(),
            'jobs' => IntegrationJob::query()->latest('id')->limit(25)->get(),
            'trial' => $this->ledger->trialBalance(),
        ]);
    }

    public function ping(IntegrationConnection $connection): RedirectResponse
    {
        abort_unless(request()->user('admin')?->canManageWebsiteSettings(), 403);
        $this->registry->healthCheck($connection);

        return back();
    }
}
