<?php

namespace App\Http\Controllers\Administrator;

use App\Http\Controllers\Controller;
use App\Services\Intelligence\AssistantService;
use App\Services\Intelligence\InsightService;
use App\Services\Intelligence\MetricRegistry;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class IntelligenceController extends Controller
{
    public function __construct(
        private MetricRegistry $metrics,
        private InsightService $insights,
        private AssistantService $assistant,
    ) {}

    public function index(): View
    {
        abort_unless(request()->user('admin')?->canManageWebsiteSettings(), 403);

        return view('administrator.intelligence.index', [
            'sales' => $this->metrics->get('sales_total'),
            'alerts' => $this->insights->anomalies(),
        ]);
    }

    public function ask(Request $request): RedirectResponse
    {
        abort_unless($request->user('admin')?->canManageWebsiteSettings(), 403);
        $validated = $request->validate(['question' => ['required', 'string', 'max:500']]);
        $result = $this->assistant->ask($request->user('admin'), $validated['question']);

        return redirect()
            ->route('administrator.intelligence.index')
            ->with('assistant', $result['answer'])
            ->with('blocked', $result['blocked']);
    }
}
