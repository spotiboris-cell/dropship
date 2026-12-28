<?php

namespace Tests\Feature;

use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Settings\Pages\ManageSettings;
use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Models\Product;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\OrderService;
use App\Support\Shop;
use Database\Seeders\DatabaseSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN_PAGES = ['categories', 'brands', 'pages', 'banners', 'settings', 'redirects', 'users'];

    public function test_guest_must_log_in(): void
    {
        $this->get('/admin/orders')->assertRedirect('/admin/login');
        $this->get('/admin/login')->assertOk();
    }

    public function test_admin_opens_everything(): void
    {
        $this->seed(DatabaseSeeder::class);
        $product = $this->product();
        $this->actingAs($this->user('admin'));

        foreach (['', '/orders', '/products', '/products/create', "/products/$product->id/edit", ...array_map(fn ($p) => "/$p", self::ADMIN_PAGES)] as $page) {
            $this->get("/admin$page")->assertOk();
        }
    }

    public function test_operator_has_limited_access(): void
    {
        $this->actingAs($this->user('operater'));

        $this->get('/admin/orders')->assertOk();
        foreach (self::ADMIN_PAGES as $page) {
            $this->get("/admin/$page")->assertForbidden();
        }
    }

    public function test_admin_can_create_and_promote_administrators(): void
    {
        $this->actingAs($this->user('admin'));
        Livewire::test(ManageUsers::class)
            ->callAction('create', ['name' => 'Nova', 'email' => 'nova@primjer.test', 'password' => 'dovoljno-duga-lozinka', 'role' => 'admin'])
            ->assertHasNoFormErrors();
        $this->assertTrue(User::firstWhere('email', 'nova@primjer.test')->isAdmin());

        $operator = $this->user('operater');
        Livewire::test(ManageUsers::class)->callAction(TestAction::make('edit')->table($operator), ['role' => 'admin'])->assertHasNoFormErrors();
        $this->assertTrue($operator->refresh()->isAdmin());

        Livewire::test(ManageUsers::class)->callAction('create', ['name' => 'X', 'email' => 'x@primjer.test', 'password' => 'dovoljno-duga-lozinka', 'role' => 'vlasnik'])->assertHasFormErrors(['role']);
    }

    public function test_key_is_replaced_only_in_its_own_line(): void
    {
        $dir = sys_get_temp_dir().'/webshop-env';
        @mkdir($dir);
        file_put_contents("$dir/.env", 'APP_NAME=x'.PHP_EOL.'APP_KEY='.config('app.key').PHP_EOL.'DB_PASSWORD="a=b"'.PHP_EOL);
        $this->app->useEnvironmentPath($dir)->loadEnvironmentFrom('.env');
        $old = config('app.key');

        $this->actingAs($this->user('admin'));
        Livewire::test(ManageSettings::class)->callAction('newKey')->assertRedirect();

        $this->assertNotSame($old, config('app.key'));
        $this->assertSame('APP_NAME=x'.PHP_EOL.'APP_KEY='.config('app.key').PHP_EOL.'DB_PASSWORD="a=b"'.PHP_EOL, file_get_contents("$dir/.env"));
    }

    public function test_missing_settings_are_shown_until_they_are_filled(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->actingAs($this->user('admin'))->get('/admin')->assertSee('Prije otvaranja trgovine')->assertSee('Radno vrijeme');

        Setting::whereNull('value')->whereNotIn('key', Setting::OPTIONAL)->get()->each->update(['value' => 'upisano']);
        $this->get('/admin')->assertDontSee('Prije otvaranja trgovine');
    }

    public function test_operator_is_not_asked_for_missing_settings(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->actingAs($this->user('operater'))->get('/admin')->assertOk()->assertDontSee('Prije otvaranja trgovine');
    }

    public function test_unknown_role_is_refused(): void
    {
        $this->actingAs($this->user('kupac'))->get('/admin')->assertForbidden();
    }

    public function test_product_can_be_created_and_edited(): void
    {
        $category = $this->product()->categories->first();
        $this->actingAs($this->user('admin'));

        Livewire::test(CreateProduct::class)->fillForm([
            'name' => 'Nova baterija', 'slug' => 'nova-baterija', 'sku' => 'N-1', 'category_id' => $category->id, 'price' => 30, 'stock' => 5,
        ])->call('create')->assertHasNoFormErrors();
        $product = Product::where('sku', 'N-1')->sole();
        $this->assertTrue($product->primaryCategory()->is($category));

        Livewire::test(EditProduct::class, ['record' => $product->id])->assertFormSet(['category_id' => $category->id])
            ->fillForm(['sale_price' => 40])->call('save')->assertHasFormErrors(['sale_price'])
            ->fillForm(['sale_price' => 25])->call('save')->assertHasNoFormErrors();
        $this->assertSame('25.00', $product->refresh()->sale_price);
    }

    public function test_stock_change_in_table_is_recorded(): void
    {
        $product = $this->product();
        $this->actingAs($this->user('admin'));

        Livewire::test(ListProducts::class)->call('updateTableColumnState', 'stock', (string) $product->id, '9');

        $this->assertSame(9, $product->refresh()->stock);
        $this->assertSame(4, StockMovement::sole()->change);
    }

    public function test_order_status_action_returns_stock(): void
    {
        $product = $this->product();
        $order = app(OrderService::class)->place([
            'name' => 'Test Kupac', 'phone' => '065123456', 'email' => null, 'address' => 'Ulica 1', 'postal_code' => '78000', 'city' => 'Banja Luka', 'note' => null,
        ], [$product->id => 2], (string) Str::uuid());
        $this->actingAs($this->user('operater'));

        $this->get("/admin/orders/$order->id")->assertOk()->assertSee('Test Kupac');
        Livewire::test(ViewOrder::class, ['record' => $order->id])->callAction('status', ['status' => 'otkazana'])->assertHasNoActionErrors();

        $this->assertSame('otkazana', $order->refresh()->status->value);
        $this->assertSame(5, $product->refresh()->stock);
    }

    public function test_order_mail_accepts_several_addresses(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->actingAs($this->user('admin'));

        foreach (['a@primjer.test, nije-adresa', ' , ', implode(',', array_map(fn ($i) => "a$i@primjer.test", range(1, 11)))] as $wrong) {
            Livewire::test(ManageSettings::class)->callTableAction('edit', 'order_email', ['value' => $wrong])->assertHasTableActionErrors(['value']);
        }
        Livewire::test(ManageSettings::class)->callTableAction('edit', 'order_email', ['value' => 'a@primjer.test, b@primjer.test'])->assertHasNoTableActionErrors();
        $this->assertSame(['a@primjer.test', 'b@primjer.test'], Shop::orderEmails());

        Mail::shouldReceive('raw')->twice();
        Livewire::test(ManageSettings::class)->callAction('testMail')->assertNotified('Poslano na b@primjer.test');
    }

    public function test_settings_reject_negative_delivery_fee(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->actingAs($this->user('admin'));

        Livewire::test(ManageSettings::class)
            ->callTableAction('edit', 'delivery_fee', ['value' => '-5'])->assertHasTableActionErrors(['value']);
        Livewire::test(ManageSettings::class)
            ->callTableAction('edit', 'delivery_fee', ['value' => '10'])->assertHasNoTableActionErrors();
        $this->assertSame('10', Setting::get('delivery_fee'));
    }
}
