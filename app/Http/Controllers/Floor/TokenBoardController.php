<?php

namespace App\Http\Controllers\Floor;

use App\Http\Controllers\Controller;
use App\Services\Display\TokenBoardService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;

class TokenBoardController extends Controller
{
    public function __construct(private TokenBoardService $board) {}

    public function show(): View
    {
        return view('floor.token-board', [
            'tokens' => $this->board->snapshot(),
        ]);
    }

    public function json(): JsonResponse
    {
        return response()->json(['data' => $this->board->snapshot()]);
    }
}
