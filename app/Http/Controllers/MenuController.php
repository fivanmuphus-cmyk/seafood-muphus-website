<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\MenuItem;
use Illuminate\View\View;

class MenuController extends Controller
{
    public function index(): View
    {
        // Tiap daftar punya nomor urutnya sendiri; urutan di dalam daftar mengikuti nomor itu.
        $items = MenuItem::query()
            ->where('is_active', true)
            ->with(['parent', 'platings'])
            ->ordered()
            ->get();

        $induk = $items->where('kind', MenuItem::KIND_INDUK)->filter(fn (MenuItem $item) => filled($item->category))->values();
        $plating = $items->where('kind', MenuItem::KIND_PLATING)->values();

        // Menu andalan = hidangan plating berlabel (Terlaris atau Baru).
        $best = $plating->filter(fn (MenuItem $item) => filled($item->badge))->values();

        // Menu plating = hidangan plating tanpa label.
        $cards = $plating->reject(fn (MenuItem $item) => filled($item->badge))->values();

        // Tombol saringan mengikuti kategori yang benar-benar punya menu.
        $shown = $induk->concat($plating);
        $present = $shown->pluck('category')->unique()->all();
        $categories = collect(config('muphus.menu_categories'))->only($present);

        $subcategories = collect(config('muphus.menu_subcategories'))
            ->only($shown->where('category', 'seafood')->pluck('subcategory')->filter()->unique()->all());

        return view('menu', [
            'best' => $best,
            'cards' => $cards,
            'list' => $induk,
            'categories' => $categories,
            'subcategories' => $subcategories,
            'branchCount' => Branch::query()->active()->count(),
        ]);
    }
}
