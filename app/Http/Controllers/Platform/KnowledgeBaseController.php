<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\SupportKbArticle;
use App\Services\Support\SupportTicketServiceInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class KnowledgeBaseController extends Controller
{
    public function __construct(private SupportTicketServiceInterface $support) {}

    public function index(): View
    {
        return view('platform.kb.index', [
            'panel' => 'platform',
            'articles' => SupportKbArticle::query()->latest()->paginate(20),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user('platform')?->hasPermission('support.kb.publish') || $request->user('platform')?->isAdmin(), 403);
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string'],
            'audience' => ['required', 'in:customer,staff,merchant'],
        ]);

        $this->support->publishArticle([
            ...$validated,
            'slug' => Str::slug($validated['title']),
            'editor_id' => $request->user('platform')->getKey(),
        ]);

        return redirect()->route('platform.kb.index');
    }
}
