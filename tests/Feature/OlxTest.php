<?php

namespace Tests\Feature;

use App\Enums\OlxAdStatus;
use App\Enums\ProductStatus;
use App\Filament\Pages\OlxAds;
use App\Models\Brand;
use App\Models\Category;
use App\Models\OlxAd;
use App\Models\OlxProposal;
use App\Models\Product;
use App\Models\Setting;
use App\Services\OlxReader;
use App\Services\OlxSync;
use App\Support\HostingCron;
use App\Support\Shop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class OlxTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, array<string, mixed>> oglasi na lažnom OLX-u */
    private array $ads = [];

    private bool $isDown = false;

    protected function setUp(): void
    {
        parent::setUp();
        config(['shop.currency' => 'BAM', 'shop.country' => 'BA']); // OLX radi samo u BiH.
        Storage::fake('local');
        Storage::fake('public');
        // Primjer popunjenih pravila, za trgovinu baterijama.
        config(['olx' => [
            'known_categories' => ['baterij', 'punja', 'romobil'],
            'category_rules' => [
                ['contains' => 'laptop', 'to' => ['laptop', 'punjaci'], 'accessory' => true],
                ['contains' => 'baterije za laptop', 'to' => ['laptop', 'baterije']],
                ['contains' => 'romobil', 'to' => ['romobili', 'dijelovi-gume-i-punjaci']],
            ],
            'accessory_word' => 'punjac',
            'synonyms' => ['baterije' => 'baterija', 'punjaci' => 'punjac', 'adapter' => 'punjac'],
            'brands' => ['Nokia'],
            'words' => ['baterija' => 'baterija'],
            'specs' => ['napon' => ['name' => 'Napon', 'units' => ['V']], 'kapacitet' => ['name' => 'Kapacitet', 'units' => ['mAh', 'Ah']]],
            'advice' => ['bater' => 'Prije narudžbe uporedi oznaku, napon i oblik s baterijom koju mijenjaš.'],
        ]]);
        Setting::addMissing();
        Setting::find('olx_shop')->update(['value' => 'https://olx.ba/shops/primjer']);
        Setting::find('company')->update(['value' => 'Primjer d.o.o.']);
        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => $this->answer($request->url()));

        foreach (['HP 250 G4', 'HP 255 G5', 'Dell E6320', 'Dell 7480', 'Asus X550'] as $model) {
            $this->product(['name' => "Baterija za laptop $model"]);
        }
    }

    private function answer(string $url): mixed
    {
        if ($this->isDown) {
            return Http::response('Greška', 503);
        }
        if (str_contains($url, 'cloudfront.net')) {
            ob_start();
            imagejpeg(imagecreatetruecolor(1600, 800));

            return Http::response(ob_get_clean());
        }
        if (str_contains($url, '/shops/')) {
            return Http::response('<html><body>'.($this->isFirst($url) ? implode('', array_map($this->card(...), array_keys($this->ads), $this->ads)) : '').'</body></html>');
        }

        preg_match('/-(\d+)$/', $url, $m);
        $ad = $this->ads[(int) $m[1]];

        return Http::response('<script type="application/ld+json">'.json_encode([
            '@type' => 'Product', 'name' => $ad['title'], 'description' => $ad['description'] ?? '', 'category' => $ad['category'] ?? 'Tehnika > Baterije i punjači',
            'brand' => isset($ad['brand']) ? ['@type' => 'Brand', 'name' => $ad['brand']] : null,
            'image' => $ad['images'] ?? ['https://abc.cloudfront.net/1.jpg'],
            'offers' => ['price' => $ad['price'], 'itemCondition' => 'https://schema.org/NewCondition'],
        ]).'</script>');
    }

    private function isFirst(string $url): bool
    {
        return str_ends_with($url, 'page=1');
    }

    private function card(int $id, array $ad): string
    {
        $price = $ad['price'] === null ? 'Na upit' : number_format($ad['price'], 2, ',', '.').' KM';
        $old = isset($ad['old']) ? "<del>{$ad['old']} KM</del>" : '';

        return "<article class=\"listing-card x\"><h3><a href=\"/artikal/oglas-$id\" class=\"listing-card__title-link\">".e($ad['title'])."</a></h3><div class=\"x listing-card__price\">$old<strong><span>Akcijska cijena: </span>$price</strong></div></article>";
    }

    private function check(): array
    {
        return app(OlxSync::class)->run();
    }

    public function test_new_ad_becomes_a_visible_product_in_the_right_category(): void
    {
        $this->ads[900001] = ['title' => 'Punjiva Baterija za laptop HP 240 G6 14.8V 2200mAh HS04', 'price' => 70, 'old' => 90, 'category' => 'Kompjuteri > Baterije za laptope', 'description' => "Odgovara za HP 240 📦\nGarancija 6 mjeseci\nPrimjer d.o.o. je registrovana\npoštarina gratis"];
        $this->product(['name' => 'Baterija', 'sku' => 'ART-00041']);

        $this->assertSame(['found' => 1, 'added' => 1, 'linked' => 0, 'failed' => 0], $this->check());

        $product = Product::where('sku', 'ART-00042')->firstOrFail();
        $this->assertSame(['90.00', '70.00', 5, ProductStatus::Active, null], [$product->price, $product->sale_price, $product->stock, $product->status, $product->review_note]);
        $this->assertSame('Baterije', $product->primaryCategory()->name);
        $this->assertStringStartsWith("Odgovara za HP 240\nJamstvo 12 mjeseci.", $product->description);
        $this->assertStringNotContainsStringIgnoringCase('poštarina', $product->description);
        $this->assertSame(['14.800', '2200.000'], $product->specs()->orderBy('attribute_id')->pluck('number')->map(fn ($n) => number_format((float) $n, 3, '.', ''))->all());
        $path = $product->images()->sole()->path;
        $this->assertSame([1200, 600, IMAGETYPE_WEBP], array_slice(getimagesizefromstring(Storage::disk('public')->get($path)), 0, 3));
        $this->get($product->url())->assertOk()->assertSee('70,00 KM');

        $this->assertSame(['found' => 0, 'added' => 0, 'linked' => 0, 'failed' => 0], $this->check());
        $this->assertSame(1, Product::where('sku', 'like', 'ART-00042')->count());
    }

    public function test_the_same_name_is_linked_and_its_price_is_not_changed(): void
    {
        $this->ads[900002] = ['title' => 'BATERIJA za laptop Dell-E6320', 'price' => 10];
        $before = Product::count();

        $this->assertSame(1, $this->check()['linked']);
        $this->assertSame($before, Product::count());
        $ad = OlxAd::sole();
        $this->assertSame([OlxAdStatus::Linked, '50.00'], [$ad->status, $ad->product->price]);

        $this->ads[900002]['price'] = 12.5;
        $this->check();
        $this->assertSame(['12.50', '50.00'], [$ad->refresh()->price, $ad->product->refresh()->price]);
    }

    public function test_unsure_product_stays_hidden(): void
    {
        $this->ads = [
            900003 => ['title' => 'Baterija za laptop HP 255 G7', 'price' => null],
            900004 => ['title' => 'Baterija za laptop HP 255 G8', 'price' => 80, 'images' => ['https://zlonamjerno.test/a.jpg', 'http://abc.cloudfront.net/1.jpg']],
            900005 => ['title' => 'Baterija nešto sasvim drugo XZ9', 'price' => 80],
        ];

        $this->assertSame(3, $this->check()['added']);
        $notes = OlxAd::with('product')->orderBy('olx_id')->get()->map(fn (OlxAd $ad) => [$ad->product->status, $ad->product->review_note])->all();
        $this->assertSame([ProductStatus::Hidden, 'S OLX-a. Upisati cijenu.'], $notes[0]);
        $this->assertSame([ProductStatus::Hidden, 'S OLX-a. Nema fotografije.'], $notes[1]);
        $this->assertSame(ProductStatus::Hidden, $notes[2][0]);
        $this->assertStringContainsString('Provjeriti kategoriju.', $notes[2][1]);
    }

    public function test_olx_category_decides_when_it_is_precise(): void
    {
        $main = Category::create(['name' => 'Romobili', 'slug' => 'romobili']);
        Category::create(['name' => 'Dijelovi', 'slug' => 'dijelovi-gume-i-punjaci', 'parent_id' => $main->id]);
        $this->ads[900006] = ['title' => 'Sasvim nov dio', 'price' => 30, 'category' => 'Rolanje > Dijelovi i oprema za romobile'];

        $this->check();
        $this->assertSame(['Dijelovi', ProductStatus::Active], [OlxAd::sole()->product->primaryCategory()->name, OlxAd::sole()->product->status]);
    }

    public function test_unreadable_olx_changes_nothing_and_is_reported(): void
    {
        $this->isDown = true;
        $this->artisan('shop:olx')->assertFailed();
        $this->assertStringContainsString('OLX se ne može pročitati', OlxSync::state()['error']);

        $this->isDown = false;
        $this->artisan('shop:olx')->assertFailed();
        $this->assertStringContainsString('nije pronađen nijedan oglas', OlxSync::state()['error']);

        $this->ads[900007] = ['title' => 'Baterija za laptop HP 250 G9', 'price' => 70];
        $this->artisan('shop:olx')->assertSuccessful();
        $this->assertNull(OlxSync::state()['error']);
    }

    public function test_a_flood_of_new_ads_is_not_added(): void
    {
        for ($i = 0; $i < 101; $i++) {
            $this->ads[910000 + $i] = ['title' => "Baterija za laptop HP $i", 'price' => 70];
        }

        $this->assertSame(['found' => 101, 'added' => 0, 'linked' => 0, 'failed' => 0], $this->check());
        $this->assertStringContainsString('dodaj ih ručno', OlxSync::state()['error']);
    }

    public function test_automatic_adding_can_be_turned_off(): void
    {
        OlxSync::remember(['auto' => false]);
        $this->ads[900008] = ['title' => 'Baterija za laptop HP 250 G9', 'price' => 70];

        $this->artisan('shop:olx')->assertSuccessful();
        $this->assertSame(0, OlxAd::count());
    }

    public function test_admin_page_adds_a_chosen_ad(): void
    {
        $this->ads[900009] = ['title' => 'Baterija za laptop HP 250 G9', 'price' => 70];
        $ad = OlxAd::create(['olx_id' => 900009, 'title' => 'Baterija za laptop HP 250 G9', 'url' => '/artikal/oglas-900009', 'price' => 70, 'status' => OlxAdStatus::Existing]);

        $this->actingAs($this->user('admin'))->get('/admin/olx')->assertOk()->assertSee(HostingCron::php().' '.base_path('artisan').' shop:olx');
        Livewire::test(OlxAds::class)->assertCanSeeTableRecords([$ad])->callTableAction('add', $ad)->assertNotified('Gotovo');
        $this->assertSame(OlxAdStatus::Added, $ad->refresh()->status);
        Livewire::test(OlxAds::class)->callAction('auto')->callAction('check')->assertNotified('Gotovo');
        $this->assertFalse(OlxSync::state()['auto']);
    }

    public function test_new_brand_is_proposed_and_created_only_after_confirmation(): void
    {
        Brand::create(['name' => 'HP', 'slug' => 'hp']);
        $this->ads = [
            900010 => ['title' => 'Baterija za laptop Medion HP 250 G9', 'price' => 70, 'brand' => 'Medion'],
            900011 => ['title' => 'Baterija za laptop Fujitsu A562', 'price' => 70, 'brand' => 'Fujitsu', 'category' => 'Kompjuteri > Baterije za laptope'],
            900012 => ['title' => 'Baterija za laptop model X551', 'price' => 70, 'brand' => 'Siemens'],
        ];
        $this->check();

        $proposal = OlxProposal::sole();
        $product = $proposal->ads()->sole()->product;
        $this->assertSame(['Fujitsu', 1, null, ProductStatus::Active], [$proposal->name, Brand::count(), $product->brand_id, $product->status]);

        $this->actingAs($this->user('admin'))->get('/admin/olx')->assertOk()->assertSee('Nova marka');
        Livewire::test(OlxAds::class)->callAction('createProposal', ['name' => 'Fujitsu'], ['id' => $proposal->id])->assertHasNoActionErrors()->assertDontSee('Nova marka');
        $this->assertSame('Fujitsu', $product->refresh()->brand->name);

        $this->ads[900013] = ['title' => 'Baterija za laptop Fujitsu A563', 'price' => 70, 'brand' => 'Fujitsu', 'category' => 'Kompjuteri > Baterije za laptope'];
        $this->check();
        $this->assertSame('Fujitsu', OlxAd::firstWhere('olx_id', 900013)->product->brand->name);
        $this->assertSame(0, OlxProposal::where('status', OlxProposal::WAITING)->count());
    }

    public function test_new_category_is_proposed_and_waiting_products_are_moved_into_it(): void
    {
        $this->ads = [
            900014 => ['title' => 'Umjetno drvo 150cm', 'price' => 90, 'category' => 'Moj dom > Dekoracije > Umjetno bilje'],
            900015 => ['title' => 'Umjetno drvo 200cm', 'price' => null, 'category' => 'Moj dom > Dekoracije > Umjetno bilje'],
        ];
        $this->check();

        $proposal = OlxProposal::sole();
        [$ready, $unpriced] = $proposal->ads()->with('product')->orderBy('olx_id')->get()->pluck('product')->all();
        $this->assertSame([ProductStatus::Hidden, 'S OLX-a. Čeka potvrdu nove kategorije „Umjetno bilje“.'], [$ready->status, $ready->review_note]);
        $this->assertFalse(Category::where('name', 'Umjetno bilje')->exists());

        $this->actingAs($this->user('admin'));
        Livewire::test(OlxAds::class)->assertSee('Umjetno drvo 150cm')->callAction('createProposal', ['name' => 'Umjetno cvijeće', 'parent' => 0], ['id' => $proposal->id])->assertHasNoActionErrors();
        $this->assertSame(['Umjetno cvijeće', ProductStatus::Active, null], [($ready = $ready->fresh())->primaryCategory()->name, $ready->status, $ready->review_note]);
        $this->assertSame(['Umjetno cvijeće', ProductStatus::Hidden, 'S OLX-a. Upisati cijenu.'], [($unpriced = $unpriced->fresh())->primaryCategory()->name, $unpriced->status, $unpriced->review_note]);
        $this->get('/kategorije/umjetno-cvijece')->assertOk()->assertSee('Umjetno drvo 150cm');

        $this->ads[900016] = ['title' => 'Fikus', 'price' => 90, 'category' => 'Moj dom > Dekoracije > Umjetno bilje'];
        $this->check();
        $this->assertSame(ProductStatus::Active, OlxAd::firstWhere('olx_id', 900016)->product->status);
    }

    public function test_proposal_can_use_an_existing_category_or_be_rejected(): void
    {
        $this->ads = [
            900017 => ['title' => 'Reflektor 100W', 'price' => 90, 'category' => 'Rasvjeta > Reflektori'],
            900018 => ['title' => 'Stolica plava', 'price' => 90, 'category' => 'Namještaj > Stolice'],
        ];
        $this->check();
        $product = fn (int $id) => OlxAd::firstWhere('olx_id', $id)->product;
        $existing = Category::where('name', 'Baterije')->firstOrFail();

        $this->actingAs($this->user('admin'));
        Livewire::test(OlxAds::class)
            ->callAction('useExisting', ['target' => $existing->id], ['id' => OlxProposal::firstWhere('name', 'like', '%Reflektori')->id])->assertHasNoActionErrors()
            ->callAction('rejectProposal', arguments: ['id' => OlxProposal::firstWhere('name', 'like', '%Stolice')->id]);
        $this->assertSame(['Baterije', ProductStatus::Active], [$product(900017)->primaryCategory()->name, $product(900017)->status]);
        $this->assertSame([ProductStatus::Hidden, 'S OLX-a. Provjeriti kategoriju.'], [$product(900018)->status, $product(900018)->review_note]);

        $this->ads[900019] = ['title' => 'Stolica crvena', 'price' => 90, 'category' => 'Namještaj > Stolice'];
        $this->check();
        $this->assertSame('S OLX-a. Provjeriti kategoriju.', $product(900019)->review_note);
        $this->assertSame(0, OlxProposal::where('status', OlxProposal::WAITING)->count());
    }

    public function test_import_of_all_known_ads_skips_unknown_brands_and_categories(): void
    {
        Brand::create(['name' => 'HP', 'slug' => 'hp']);
        $laptop = ['price' => 70, 'category' => 'Kompjuteri > Baterije za laptope'];
        $this->ads = [
            900030 => ['title' => 'Baterija za laptop HP 250 G9'] + $laptop,
            900031 => ['title' => 'Baterija za laptop Fujitsu A562', 'brand' => 'Fujitsu'] + $laptop,
            900032 => ['title' => 'Baterija za laptop X551'] + $laptop,
            900033 => ['title' => 'Stolica HP', 'price' => 70, 'category' => 'Namještaj > Stolice'],
            900034 => ['title' => 'Baterija za laptop HP 260'] + $laptop,
            900035 => ['title' => 'Baterija za laptop HP 250 G4'] + $laptop,
        ];
        foreach ($this->ads as $id => $ad) {
            OlxAd::create(['olx_id' => $id, 'title' => $ad['title'], 'url' => "/artikal/oglas-$id", 'price' => 70, 'status' => OlxAdStatus::Existing, 'note' => $id === 900034 ? 'Možda isti kao ART-00001' : null]);
        }
        $status = fn (int $id) => OlxAd::firstWhere('olx_id', $id)->status;
        $result = fn () => array_values(array_intersect_key(OlxSync::state()['import'], array_flip(['total', 'added', 'linked', 'failed', 'skipped', 'is_done'])));

        $this->actingAs($this->user('admin'));
        $page = Livewire::test(OlxAds::class)->callAction('import', ['unbranded' => false])->assertHasNoActionErrors()->assertSee('Uvoz traje')
            ->call('importStep')->assertSee('Uvoz je završen');
        $this->assertSame([5, 1, 1, 0, 3, true], $result());
        $this->assertSame([OlxAdStatus::Added, OlxAdStatus::Existing, OlxAdStatus::Existing], [$status(900030), $status(900031), $status(900034)]);
        $this->assertSame('Preskočen: nova marka „Fujitsu“ čeka potvrdu.', OlxAd::firstWhere('olx_id', 900031)->note);
        $this->assertSame('Preskočen: nema marke u nazivu.', OlxAd::firstWhere('olx_id', 900032)->note);

        $page->callAction('createProposal', ['name' => 'Fujitsu'], ['id' => OlxProposal::firstWhere('name', 'Fujitsu')->id]);
        OlxSync::startImport(true);
        $this->artisan('shop:olx')->assertSuccessful();
        $this->assertSame([3, 2, 0, 0, 1, true], $result());
        $this->assertSame('Fujitsu', OlxAd::firstWhere('olx_id', 900031)->product->brand->name);
        $this->assertSame([OlxAdStatus::Added, OlxAdStatus::Existing], [$status(900032), $status(900033)]);

        OlxAd::firstWhere('olx_id', 900033)->update(['title' => 'Stolica plava']);
        OlxProposal::where('type', OlxProposal::CATEGORY)->sole()->createCategory('Stolice', null);
        OlxSync::startImport(false);
        $this->artisan('shop:olx')->assertSuccessful();
        $this->assertSame('Stolice', OlxAd::firstWhere('olx_id', 900033)->product->primaryCategory()->name);
    }

    public function test_all_proposed_brands_can_be_created_at_once(): void
    {
        OlxProposal::propose(OlxProposal::BRAND, 'Varta');
        OlxProposal::propose(OlxProposal::BRAND, 'Ryobi');
        OlxProposal::propose(OlxProposal::CATEGORY, 'Namještaj > Stolice');

        $this->actingAs($this->user('admin'));
        Livewire::test(OlxAds::class)->callAction('createBrands')->assertNotified('Kreirano marki: 2');
        $this->assertSame(['Ryobi', 'Varta'], Brand::orderBy('name')->pluck('name')->all());
        $this->assertSame(1, OlxProposal::where('status', OlxProposal::WAITING)->count());
    }

    public function test_import_can_be_stopped(): void
    {
        OlxAd::create(['olx_id' => 900040, 'title' => 'Baterija za laptop HP', 'url' => '/artikal/oglas-900040', 'price' => 70, 'status' => OlxAdStatus::Existing]);
        OlxSync::startImport(true);
        $this->actingAs($this->user('admin'));
        Livewire::test(OlxAds::class)->call('stopImport')->call('importStep');
        $this->assertSame(OlxAdStatus::Existing, OlxAd::sole()->status);
    }

    public function test_products_added_by_the_previous_version_get_proposals_too(): void
    {
        $this->ads[900020] = ['title' => 'Stolica plava Ryobi', 'price' => 90, 'brand' => 'Ryobi', 'category' => 'Namještaj > Stolice'];
        $product = $this->product(['name' => 'Stolica plava Ryobi', 'status' => ProductStatus::Hidden, 'review_note' => 'S OLX-a. Provjeriti kategoriju.']);
        OlxAd::create(['olx_id' => 900020, 'title' => 'Stolica plava Ryobi', 'url' => '/artikal/oglas-900020', 'price' => 90, 'status' => OlxAdStatus::Added, 'product_id' => $product->id, 'note' => 'Skriven u webshopu. Provjeriti kategoriju.']);

        $this->check();
        $this->assertSame(['kategorija', 'marka'], OlxProposal::orderBy('type')->pluck('type')->all());
        $this->assertStringContainsString('Čeka potvrdu nove kategorije „Stolice“.', $product->refresh()->review_note);
    }

    public function test_without_rules_every_category_is_proposed_first(): void
    {
        config(['olx' => (require config_path('olx.php'))]);
        $this->ads[900050] = ['title' => 'Baterija za laptop HP 250 G9', 'price' => 70, 'category' => 'Kompjuteri > Baterije za laptope'];
        $this->check();

        $product = OlxAd::sole()->product;
        $this->assertSame([ProductStatus::Hidden, 'Baterije za laptope'], [$product->status, OlxProposal::sole()->label()]);
        OlxProposal::sole()->accept(Category::firstWhere('name', 'Baterije')->id);
        $this->assertSame(ProductStatus::Active, $product->refresh()->status);
    }

    public function test_module_is_off_without_an_olx_shop(): void
    {
        Setting::find('olx_shop')->update(['value' => null]);
        $this->actingAs($this->user('admin'))->get('/admin/olx')->assertForbidden();
        $this->get('/admin')->assertDontSee('OLX oglasi');
        $this->artisan('shop:olx')->assertSuccessful();
        Http::assertNothingSent();
    }

    #[TestWith(['https://olx.ba/shops/primjer', 'https://olx.ba/shops/primjer/aktivni'])]
    #[TestWith(['olx.ba/shops/moj-shop/aktivni?page=2', 'https://olx.ba/shops/moj-shop/aktivni'])]
    #[TestWith(['https://zlonamjerno.test/olx.ba/shops/primjer', null])]
    #[TestWith(['', null])]
    public function test_olx_address_is_checked(string $value, ?string $address): void
    {
        $this->assertSame($address, Shop::olxAddress($value));
    }

    public function test_operator_cannot_open_the_page(): void
    {
        $this->actingAs($this->user('operater'))->get('/admin/olx')->assertForbidden();
    }

    public function test_page_before_the_update_is_finished_sends_to_the_dashboard(): void
    {
        $this->actingAs($this->user('admin'));
        Schema::drop('olx_ads');
        Schema::drop('olx_proposals');
        RefreshDatabaseState::$migrated = false;

        $this->get('/admin/olx')->assertRedirect('/admin');
        $this->artisan('shop:olx')->assertFailed();
    }

    public function test_shared_olx_text_is_removed(): void
    {
        $this->assertSame("Napon: 3,7 V\nKod: WD52H", OlxReader::ownText("✅ Napon: 3,7 V\r\nPoštarina je 10 KM\nKod: WD52H\nWarranty: 6 months\nZa više informacija pošaljite nam poruku.\nZovi 066 111 222\nPrimjer d.o.o.\nAdresa"));
        $this->assertSame('', OlxReader::ownText('Displej Mi3 — Banja Luka. Pogledaj detalje oglasa i kontaktiraj prodavača na PIK-u.'));
    }
}
