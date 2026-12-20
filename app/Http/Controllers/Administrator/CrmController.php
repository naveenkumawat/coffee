<?php

namespace App\Http\Controllers\Administrator;

use App\Http\Controllers\Controller;
use App\Models\CustomerCrmProfile;
use App\Models\User;
use App\Services\Crm\CrmAnalyticsService;
use App\Services\Crm\CrmService;
use Illuminate\Contracts\View\View;

class CrmController extends Controller
{
    public function __construct(
        private CrmService $crm,
        private CrmAnalyticsService $analytics,
    ) {}

    public function index(): View
    {
        $this->authorize('viewAny', User::class);

        return view('administrator.crm.index', [
            'profiles' => CustomerCrmProfile::query()->latest('id')->paginate(25),
            'analytics' => $this->analytics->snapshot(),
        ]);
    }

    public function show(User $user): View
    {
        $this->authorize('view', $user);

        return view('administrator.crm.show', [
            'managedUser' => $user,
            'snapshot' => $this->crm->customer360($user),
        ]);
    }
}
