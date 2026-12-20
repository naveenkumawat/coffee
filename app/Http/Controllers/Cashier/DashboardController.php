<?php

namespace App\Http\Controllers\Cashier;

use App\Http\Controllers\Controller;
use App\Services\Till\TillSessionServiceInterface;
use Illuminate\Contracts\View\View;

class DashboardController extends Controller
{
    public function __invoke(TillSessionServiceInterface $tills): View
    {
        return view('cashier.dashboard', [
            'panel' => 'cashier',
            'till' => $tills->currentOpen(),
        ]);
    }
}
