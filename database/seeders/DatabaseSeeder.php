<?php

namespace Database\Seeders;

use App\Models\Label;
use App\Models\Page;
use App\Models\Setting;
use App\Support\PageText;
use Illuminate\Database\Seeder;

/** Početne postavke, stranice i oznake. Ponovno pokretanje ne mijenja ono što je već uređeno. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        Setting::addMissing();
        $this->pages();

        Label::firstOrCreate(['slug' => 'istaknuto'], ['name' => 'Istaknuto']);
        Label::firstOrCreate(['slug' => 'najprodavanije'], ['name' => 'Najprodavanije']);
        Label::firstOrCreate(['slug' => 'novo'], ['name' => 'Novo']);
    }

    private function pages(): void
    {
        foreach (array_keys(PageText::PAGES) as $position => $slug) {
            Page::firstOrCreate(['slug' => $slug], [
                'title' => PageText::PAGES[$slug],
                'body' => PageText::prepared($slug),
                'is_published' => true,
                'position' => $position,
            ]);
        }
    }
}
