<?php

namespace App\Http\Controllers\Floor;

use App\Http\Controllers\Controller;
use App\Services\Menu\MenuCatalogServiceInterface;
use Illuminate\Contracts\View\View;

class MenuBoardController extends Controller
{
    public function __construct(private MenuCatalogServiceInterface $catalog) {}

    public function show(): View
    {
        $categories = $this->catalog->publicCatalog();

        return view('floor.menu-board', [
            'categories' => $categories,
            'empty' => $categories->isEmpty(),
        ]);
    }
}
