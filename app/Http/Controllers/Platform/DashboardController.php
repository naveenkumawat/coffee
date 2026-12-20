<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Models\Tenant;
use Illuminate\Contracts\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        return view('platform.dashboard', [
            'panel' => 'platform',
            'tenantCount' => Tenant::query()->withoutGlobalScopes()->count(),
            'openMerchantTickets' => SupportTicket::query()->withoutGlobalScopes()->where('channel', 'merchant')->where('status', 'open')->count(),
        ]);
    }
}
