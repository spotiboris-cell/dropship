<?php

namespace Tests\Feature\Dropshipping;

use App\Filament\Dropshipping\Pages\AgentOrders;
use App\Filament\Dropshipping\Pages\AgentSettings;
use App\Filament\Dropshipping\Pages\AiPage;
use App\Filament\Dropshipping\Pages\AutomationsPage;
use App\Filament\Dropshipping\Pages\CatalogPage;
use App\Filament\Dropshipping\Pages\CategoriesPage;
use App\Filament\Dropshipping\Pages\ImportPage;
use App\Filament\Dropshipping\Pages\LogsPage;
use App\Filament\Dropshipping\Pages\PricingPage;
use App\Filament\Dropshipping\Pages\SuppliersPage;
use App\Filament\Dropshipping\Pages\SyncPage;
use App\Models\Category;
use App\Models\Dropshipping\AuditLog;
use App\Models\Dropshipping\AutomationRule;
use App\Models\Dropshipping\ProductAiOptimization;
use App\Models\Dropshipping\ProductPriceRule;
use App\Models\Dropshipping\SupplierCategory;
use App\Models\Dropshipping\SupplierImport;
use App\Services\Dropshipping\Settings;
use App\Services\OrderService;
use App\Services\Payments;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;

class ScreensTest extends AgentTestCase
{
    public static function addresses(): array
    {
        return array_map(fn ($a) => [$a], ['', '/dobavljaci', '/uvoz', '/katalog', '/kategorije', '/marze', '/sinkronizacija', '/narudzbe', '/ai', '/automatizacije', '/logovi', '/postavke']);
    }

    #[DataProvider('addresses')]
    public function test_only_admin_opens_the_screen(string $address): void
    {
        $this->published();
        $this->actingAs($this->user('admin'))->get("/admin/agent$address")->assertOk()->assertDontSee('CJ-test-kljuc');
        $this->flushSession();
        $this->actingAs($this->user('operater'))->get("/admin/agent$address")->assertForbidden();
    }

    public function test_status_is_on_the_main_dashboard_for_admin_only(): void
    {
        $this->actingAs($this->user('admin'))->get('/admin')->assertOk()->assertSee('Otvori agenta');
        $this->flushSession();
        $this->actingAs($this->user('operater'))->get('/admin')->assertOk()->assertDontSee('Otvori agenta');
    }

    public function test_catalog_searches_filters_and_publishes(): void
    {
        $this->actingAs($this->user('admin'));
        $product = $this->import();
        $other = $this->import('P2');
        $page = Livewire::test(CatalogPage::class)->assertCanSeeTableRecords([$product, $other]);
        $page->searchTable('CJP2-01')->assertCanSeeTableRecords([$other])->assertCanNotSeeTableRecords([$product])->searchTable('');
        $page->mountTableAction('view', $product)->assertMountedActionModalSee(['Wireless Mouse P1', 'Nema naziv na hrvatskom'])->unmountTableAction();

        $page->callTableAction('publish', $product);
        $this->assertFalse($product->refresh()->isPublished());

        $category = Category::create(['slug' => 'misevi', 'name' => 'Miševi']);
        $page->callTableAction('edit', $product, ['name' => 'Bežični miš', 'category_id' => $category->id, 'description' => 'Miš.'])->assertHasNoTableActionErrors();
        $page->callTableAction('safety', $product, self::SAFETY)->assertHasNoTableActionErrors();
        $page->callTableAction('publish', $product);
        $this->assertTrue($product->refresh()->isPublished());
        $page->callTableAction('pause', $product);
        $this->assertFalse($product->refresh()->isPublished());
        $this->assertTrue(AuditLog::where('action', 'proizvod pauziran')->exists());
    }

    public function test_quick_margin_changes_the_price_and_can_be_removed(): void
    {
        $this->actingAs($this->user('admin'));
        $product = $this->import();
        $before = $product->price_min;
        $page = Livewire::test(CatalogPage::class)->callTableAction('marginMenu', $product, ['type' => 'marza', 'percent' => 60])->assertHasNoTableActionErrors();
        $this->assertGreaterThan((float) $before, (float) $product->refresh()->price_min);
        $page->callTableAction('marginMenu', $product, ['type' => 'marza', 'percent' => null]);
        $this->assertSame($before, $product->refresh()->price_min);
        $page->callTableBulkAction('marginMany', [$product], ['type' => 'markup', 'percent' => 10]);
        $this->assertSame(1, ProductPriceRule::where('scope', 'proizvod')->count());
    }

    public function test_supplier_is_connected_without_showing_the_key(): void
    {
        config(['dropshipping.cj.key' => null]);
        $this->cjAnswers['/product/globalWarehouseList'] = [['countryCode' => 'DE']];
        $this->cjAnswers['/product/getCategory'] = [['categoryFirstName' => 'Computer', 'categoryFirstList' => [['categorySecondName' => 'Mouse', 'categorySecondList' => [['categoryId' => 'K1', 'categoryName' => 'Wireless']]]]]];
        $this->cj->update(['status' => 'nepovezan']);
        $this->actingAs($this->user('admin'));

        $page = Livewire::test(SuppliersPage::class)->callAction(TestAction::make('connect')->arguments(['id' => $this->cj->id]), ['key' => 'moj-tajni-kljuc'])->assertDontSee('moj-tajni-kljuc');
        $this->assertTrue($this->cj->refresh()->isConnected());
        $this->assertStringNotContainsString('moj-tajni', AuditLog::all()->toJson());
        $page->callAction(TestAction::make('loadCategories')->arguments(['id' => $this->cj->id]));
        $this->assertSame('Computer > Mouse > Wireless', SupplierCategory::sole()->path);
    }

    public function test_import_is_previewed_before_anything_is_saved(): void
    {
        $this->cjAnswers['/product/listV2'] = ['totalRecords' => 2, 'totalPages' => 1, 'content' => [['productList' => [['id' => 'P1', 'nameEn' => 'Mouse one', 'sku' => 'CJP1', 'sellPrice' => 5], ['id' => 'P2', 'nameEn' => 'Mouse two', 'sku' => 'CJP2', 'sellPrice' => 6]]]]];
        $this->import();
        $this->actingAs($this->user('admin'));

        $page = Livewire::test(ImportPage::class)->fillForm(['keyword' => 'mouse'])->call('search')->assertHasNoFormErrors()->assertSee('Mouse two')->assertSee('Uvezen');
        $this->assertSame(0, SupplierImport::count());
        $page->set('selected', ['P2'])->call('importSelected');
        $this->assertSame(['ids' => ['P2']], SupplierImport::sole()->filters);
        $page->callAction('importAll');
        $this->assertSame('mouse', SupplierImport::latest('id')->first()->filters['keyword']);
    }

    public function test_import_plan_creates_categories_and_separate_imports(): void
    {
        Queue::fake();
        $this->actingAs($this->user('admin'));
        $this->cjAnswers['/product/globalWarehouseList'] = [['countryCode' => 'DE']];
        foreach (['Pet Supplies > Pet Toys > Dog Toys', 'Pet Supplies > Pet Food > Dog Treats', 'Health, Beauty & Hair > Skin Care > Face Creams', 'Health, Beauty & Hair > Hair > Hair Brushes'] as $i => $path) {
            $this->cj->categories()->create(['external_id' => "K$i", 'name' => Str::afterLast($path, '> '), 'path' => $path]);
        }
        foreach (range(10, 49) as $i) {
            $this->cj->categories()->create(['external_id' => "S$i", 'name' => "Sport $i", 'path' => "Sports & Outdoors > Sport > Sport $i"]);
        }
        $forbidden = $this->cj->categories()->where('external_id', 'S10')->sole();
        $forbidden->update(['rule' => SupplierCategory::FORBIDDEN]);

        $row = fn (string $name, string $group, int $wanted, ?string $skip = null) => ['name' => $name, 'groups' => [$group], 'wanted' => $wanted, 'skip' => $skip];
        Livewire::test(ImportPage::class)->mountAction('plan')
            ->assertActionDataSet(fn (array $data) => array_sum(array_column($data['rows'], 'wanted')) === 198 && collect($data['rows'])->firstWhere('name', 'Kućni ljubimci')['groups'] === ['Pet Supplies'])
            ->setActionData(['rows' => [$row('Beauty i njega', 'Health, Beauty & Hair', 27, 'skin care'), $row('Sport i fitness', 'Sports & Outdoors', 30), $row('Hrana', 'Pet Supplies > Pet Food', 5, 'treat')]])
            ->callMountedAction()->assertHasNoActionErrors()->assertNotified('Dio plana nije pokrenut');

        [$beauty, $sport] = SupplierImport::orderBy('id')->get()->all();
        $this->assertSame([2, 27, 30, ['K3'], ['DE'], 'popular'], [SupplierImport::count(), $beauty->wanted, $sport->wanted, $beauty->filters['categories'], $beauty->filters['countries'], $beauty->filters['sort']]);
        $this->assertCount(25, array_unique($sport->filters['categories']));
        $this->assertNotContains('S10', $sport->filters['categories']);
        $this->assertSame(['beauty-i-njega', 'sport-i-fitness'], Category::orderBy('position')->pluck('slug')->all());
        $this->assertNull($this->cj->categories()->where('external_id', 'K2')->sole()->category_id);
        $this->assertSame(39, SupplierCategory::where('category_id', Category::where('slug', 'sport-i-fitness')->value('id'))->count());
    }

    public function test_safety_data_is_saved_for_one_and_many_products(): void
    {
        $this->actingAs($this->user('admin'));
        $first = $this->published();
        $second = $this->import('P2');

        Livewire::test(CatalogPage::class)
            ->callTableAction('safety', $first, ['manufacturer' => 'Bez kontakta'])->assertHasTableActionErrors(['manufacturer']);
        Livewire::test(CatalogPage::class)
            ->callTableAction('safety', $first, ['safety_warnings' => 'Držati dalje od djece.'] + self::SAFETY)->assertHasNoTableActionErrors()
            ->callTableBulkAction('safetyMany', [$first, $second], ['manufacturer' => null, 'eu_responsible' => 'Novi zastupnik, www.primjer.test', 'safety_warnings' => null])->assertHasNoTableBulkActionErrors();

        $this->assertSame(['Držati dalje od djece.', 'Novi zastupnik, www.primjer.test'], array_values($first->variants[0]->product->refresh()->only(['safety_warnings', 'eu_responsible'])));
        $this->assertSame([null, 'Novi zastupnik, www.primjer.test'], array_values($second->refresh()->only(['manufacturer', 'eu_responsible'])));
    }

    public function test_rules_settings_and_automations_are_saved(): void
    {
        $this->actingAs($this->user('admin'));
        $product = $this->import();

        Livewire::test(PricingPage::class)->fillForm(['vat_percent' => 20])->call('save')->assertHasNoFormErrors()->set('testCost', '20')->assertSee('Markup')
            ->callTableAction('create', data: ['scope' => 'globalno', 'cost_from' => 200, 'type' => 'marza', 'percent' => 20])->assertHasNoTableActionErrors()
            ->callTableAction('create', data: ['scope' => 'globalno', 'cost_from' => 200, 'type' => 'marza', 'percent' => 20])->assertHasTableActionErrors(['cost_from']);
        $this->assertSame([20, true], [(int) Settings::get('vat_percent'), $product->refresh()->needs_reprice]);

        Livewire::test(SyncPage::class)->fillForm(['sync_interval' => 15])->call('save')->assertHasNoFormErrors();
        Livewire::test(AgentSettings::class)->fillForm(['max_images' => 3])->call('save')->assertHasNoFormErrors();
        Livewire::test(AutomationsPage::class)->fillForm(['only_eu' => true, 'auto_import_filters.keyword' => 'lamp'])->call('save')->assertHasNoFormErrors()
            ->callAction(TestAction::make('toggle')->arguments(['key' => 'objava']));
        $this->assertSame([15, 3, true, 'lamp'], [(int) Settings::get('sync_interval'), (int) Settings::get('max_images'), Settings::get('only_eu'), Settings::get('auto_import_filters')['keyword']]);
        $this->assertTrue(AutomationRule::isOn(AutomationRule::PUBLISH));

        Livewire::test(AgentSettings::class)->callAction('backup')->assertFileDownloaded();
        $this->assertCount(1, Storage::disk('local')->files('agent-kopije'));
    }

    public function test_category_is_linked_and_restricted(): void
    {
        $this->actingAs($this->user('admin'));
        $product = $this->import();
        $category = Category::create(['slug' => 'misevi', 'name' => 'Miševi']);
        Livewire::test(CategoriesPage::class)->callTableAction('mapButton', SupplierCategory::sole(), ['category_id' => $category->id]);
        $this->assertSame($category->id, $product->refresh()->load('supplierCategory')->shopCategoryId());
        Livewire::test(CategoriesPage::class)->callTableBulkAction('ruleMany', [SupplierCategory::sole()], ['rule' => 'zabranjena']);
        $this->assertSame('zabranjena', SupplierCategory::sole()->rule);
    }

    public function test_ai_proposal_is_reviewed_and_edited_before_saving(): void
    {
        $this->actingAs($this->user('admin'));
        $product = $this->import();
        $draft = $product->optimizations()->create(['status' => ProductAiOptimization::READY, 'name' => 'Prijedlog', 'description' => 'Opis', 'seo_score' => 70, 'warnings' => ['Dobavljač ne navodi: CE'], 'keywords' => [], 'tags' => []]);

        Livewire::test(AiPage::class)->mountTableAction('review', $product)->assertMountedActionModalSee(['Wireless Mouse P1', 'Prijedlog', 'Dobavljač ne navodi: CE'])
            ->setTableActionData(['name' => 'Moj naziv'])->callMountedTableAction()->assertHasNoTableActionErrors();
        $this->assertSame(['Moj naziv', ProductAiOptimization::ACCEPTED], [$product->refresh()->name, $draft->refresh()->status]);
    }

    public function test_order_is_marked_paid_and_approved_from_the_screen(): void
    {
        $black = $this->published()->variants[0]->product;
        $order = app(OrderService::class)->place(['name' => 'Kupac', 'phone' => '0911234567', 'email' => null, 'address' => 'Ulica 1', 'postal_code' => '10000', 'city' => 'Zagreb', 'payment_method' => Payments::BANK], [$black->id => 1], (string) Str::uuid());
        $this->actingAs($this->user('admin'));
        $part = $order->dropshippingOrders()->sole();

        Livewire::test(AgentOrders::class)->assertCanSeeTableRecords([$part])->assertTableActionHidden('approve', $part)
            ->callTableAction('paid', $part)->mountTableAction('view', $part)->assertMountedActionModalSee('CJP1-01')->unmountTableAction()
            ->callTableAction('approve', $part->refresh());
        $this->assertSame('u_redu', $part->refresh()->status->value);
        Livewire::test(LogsPage::class)->call('show', 'administratori')->assertSee('narudžba odobrena');
    }

    /** Nove datoteke stignu na server prije klika na „Završi nadogradnju“. */
    public function test_admin_works_before_the_database_is_upgraded(): void
    {
        $product = $this->product();
        RefreshDatabaseState::$migrated = false; // Brisanje tablica prekida transakciju, pa se baza nakon testa pravi ponovo.
        (require database_path('migrations/2026_12_28_100002_add_product_safety_data.php'))->down();
        (require database_path('migrations/2026_12_28_100001_create_dropshipping_tables.php'))->down();
        $this->actingAs($this->user('admin'));

        $this->get('/admin')->assertOk();
        $this->get('/admin/products')->assertOk();
        $this->get('/')->assertOk();
        $this->get("/products/$product->slug")->assertOk();
        $this->postJson('/kosarica', ['id' => $product->id])->assertOk();
        $this->get('/narudzba')->assertOk();
        $this->artisan('shop:dropshipping')->assertSuccessful();
        foreach (self::addresses() as [$address]) {
            $this->get("/admin/agent$address")->assertRedirect('/admin');
        }
    }
}
