<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\Setting;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function index(): View
    {
        $page = Page::with('sections')->where('slug', 'home')->where('is_published', true)->firstOrFail();

        $sections = $page->sections
            ->where('is_active', true)
            ->keyBy('section_key')
            ->map(fn ($section) => [
                'type' => $section->section_type,
                'content' => $section->content ?? [],
            ]);

        return view('home', [
            'page' => $page,
            'sections' => $sections,
            'brochureUrl' => Setting::current()->brochure_path ? route('brochure.download') : null,
        ]);
    }
}
