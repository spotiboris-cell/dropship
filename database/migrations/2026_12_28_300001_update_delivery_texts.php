<?php

use App\Support\PageText;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Roba stiže iz Kine, pa obećanja o slanju isti dan i dostavi za 24 do 48 sati više ne vrijede. */
return new class extends Migration
{
    /** Adresa stranice => sha1 početnog teksta. Tekst koji je netko mijenjao ostaje isti. */
    private const OLD = [
        'dostava' => 'a4bd70b25dd0b88f3ccb002562bb4cd3cdadf1de',
        'o-nama' => 'bfb07cba6a750c444fcc22d53f6dc2f5679c281d',
        'uvjeti-kupnje' => '39b196e9381db373bb58dc587e9c1ccfbd831327',
    ];

    public function up(): void
    {
        foreach (self::OLD as $slug => $hash) {
            $page = DB::table('pages')->where('slug', $slug)->first(['id', 'body']);

            if ($page && sha1(trim((string) $page->body)) === $hash) {
                DB::table('pages')->where('id', $page->id)->update(['body' => PageText::prepared($slug), 'updated_at' => now()]);
            }
        }

        DB::table('settings')->where('key', 'delivery_time')->where('value', '24 do 48 sati')->update(['value' => 'najviše 30 dana']);
        Cache::forget('settings');
    }
};
