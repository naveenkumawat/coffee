<?php

namespace App\Http\Controllers\Administrator;

use App\Http\Controllers\Controller;
use App\Models\EdgeNode;
use App\Services\Edge\EdgeNodeService;
use App\Services\Edge\EdgeSyncService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class EdgeSyncController extends Controller
{
    public function __construct(
        private EdgeNodeService $nodes,
        private EdgeSyncService $sync,
    ) {}

    public function index(): View
    {
        abort_unless(request()->user('admin')?->canManageWebsiteSettings(), 403);
        $node = EdgeNode::query()->where('outlet_id', 1)->first()
            ?? $this->nodes->provision(1);

        return view('administrator.edge-sync.index', [
            'dashboard' => $this->nodes->dashboard($node),
            'node' => $node,
        ]);
    }

    public function reconnect(): RedirectResponse
    {
        abort_unless(request()->user('admin')?->canManageWebsiteSettings(), 403);
        $node = EdgeNode::query()->where('outlet_id', 1)->firstOrFail();
        $this->nodes->reconnect($node);
        $this->sync->sync($node);

        return redirect()->route('administrator.edge-sync.index');
    }
}
