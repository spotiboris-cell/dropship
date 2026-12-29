<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Page;
use App\Models\Redirect;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShopTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_open(): void
    {
        $this->seed(DatabaseSeeder::class);
        Category::create(['name' => 'Alati', 'slug' => 'alati']);
        $product = $this->product(['sale_price' => 40], 'L17L3P71');

        foreach (['/', '/kategorije', '/kategorije/laptop', '/kategorije/laptop/baterije', '/akcije', '/pretraga?q=test', '/narudzba', '/info/dostava', '/sitemap.xml', "/products/$product->slug"] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/ne-postoji')->assertNotFound();
        $this->get('/kategorije/laptop/ne-postoji')->assertNotFound();
    }

    public function test_no_page_promises_fast_delivery(): void
    {
        $this->seed(DatabaseSeeder::class);
        $product = $this->product();

        foreach (['/', "/products/$product->slug", '/info/dostava', '/info/uvjeti-kupnje', '/info/o-nama'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('isti dan')->assertDontSee('24 do 48')->assertDontSee('brzo stiže')->assertDontSee('brzom poštom');
        }
        $this->get('/info/dostava')->assertSee('najkasnije 30 dana')->assertSee('iz Kine');
    }

    public function test_category_pictures_come_from_admin_or_from_the_shop_files(): void
    {
        $file = public_path('slike-kategorija/probna-kategorija.webp');
        $made = ! is_dir(dirname($file)) && mkdir(dirname($file));
        file_put_contents($file, 'x');

        try {
            $category = Category::create(['name' => 'Probna kategorija', 'slug' => 'probna-kategorija']);
            foreach (['/', '/kategorije', '/kategorije/probna-kategorija'] as $url) {
                $this->get($url)->assertOk()->assertSee('/slike-kategorija/probna-kategorija.webp', false);
            }

            $category->update(['image' => 'kategorije/moja.webp']);
            $this->get('/')->assertSee('storage/kategorije/moja.webp', false)->assertDontSee('/slike-kategorija/probna-kategorija.webp', false);
        } finally {
            unlink($file);
            $made && rmdir(dirname($file));
        }

        $category->update(['image' => null]);
        $this->assertNull($category->imageUrl());
        $this->get('/')->assertOk()->assertSee('Probna kategorija');
    }

    public function test_slider_links_only_to_visible_categories(): void
    {
        $this->get('/')->assertOk()->assertSee('do tebe.')->assertDontSee('Pogledaj modu')->assertDontSee('Prethodna slika');

        $fashion = Category::create(['name' => 'Moda i modni dodaci', 'slug' => 'moda-i-modni-dodaci']);
        Category::create(['name' => 'Dom i organizacija', 'slug' => 'dom-i-organizacija']);
        $this->get('/')->assertSee('Pogledaj modu')->assertSee('Pogledaj za dom')->assertSee('Slika 3')->assertSee($fashion->url(), false);

        $fashion->update(['is_visible' => false]);
        $this->get('/')->assertDontSee('Pogledaj modu')->assertSee('Pogledaj za dom')->assertDontSee('Slika 3');
    }

    public function test_loading_sign_is_hidden_until_something_loads(): void
    {
        $product = $this->product();
        $this->get('/')->assertSee('id="cekanje" class="loading"', false)->assertDontSee('data-on', false);

        $this->postJson('/kosarica', ['id' => $product->id, 'quantity' => 1])->assertOk();
        $this->get('/narudzba')->assertSee('data-loading="Šaljemo tvoju narudžbu"', false);
    }

    public function test_search_ignores_spaces_dashes_and_accents(): void
    {
        $this->product(['name' => 'Baterija za laptop Lenovo T480S'], 'L17L3P71');
        $this->product(['name' => 'Punjač za usisivač Dyson'], 'SV-11');

        $this->get('/pretraga?q=l17-l3 p71')->assertSee('Lenovo T480S')->assertDontSee('Dyson');
        $this->get('/pretraga?q=punjac+usisivac')->assertSee('Dyson');
        $this->getJson('/pretraga/prijedlozi?q=sv11')->assertOk()->assertSee('Dyson');
        $this->get('/pretraga?q='.urlencode("%_'\"<script>"))->assertOk()->assertDontSee('<script>"', false);
    }

    public function test_exact_code_comes_first(): void
    {
        $this->product(['name' => 'Baterija AB12C duga'], 'AB12C');
        $this->product(['name' => 'Baterija AB12 tacna'], 'AB12');

        $this->get('/pretraga?q=ab12')->assertSeeInOrder(['AB12 tacna', 'AB12C duga']);
    }

    public function test_product_without_price_is_hidden(): void
    {
        $product = $this->product(['price' => 0]);

        $this->assertSame('skriven', $product->status->value);
        $this->get("/products/$product->slug")->assertNotFound();
        $this->postJson('/kosarica', ['id' => $product->id])->assertNotFound();
    }

    public function test_filters_and_bad_filter_values(): void
    {
        $this->product(['name' => 'Jeftina', 'price' => 20]);
        $this->product(['name' => 'Skupa', 'price' => 200]);

        $this->get('/kategorije/laptop?do=100')->assertSee('Jeftina')->assertDontSee('Skupa');
        $this->get('/kategorije/laptop?red=-cijena')->assertSeeInOrder(['Skupa', 'Jeftina']);
        $this->get('/kategorije/laptop?od=abc&red=x&marka[]=1&page=-2')->assertOk();
        $this->get('/pretraga?q[]=1')->assertOk();
    }

    public function test_old_addresses_redirect_permanently(): void
    {
        Redirect::create(['from' => '/stara-adresa', 'to' => '/info/kontakt']);

        $this->get('/stara-adresa')->assertStatus(301)->assertRedirect('/info/kontakt');
        $this->get('/robots.txt')->assertOk()->assertSee(route('sitemap'));
    }

    public function test_draft_page_is_not_public(): void
    {
        Page::create(['title' => 'Nacrt', 'slug' => 'nacrt', 'is_published' => false]);

        $this->get('/info/nacrt')->assertNotFound();
    }
}
