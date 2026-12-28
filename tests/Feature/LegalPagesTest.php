<?php

namespace Tests\Feature;

use App\Filament\Widgets\PendingUpdate;
use App\Mail\OrderReceived;
use App\Models\Order;
use App\Models\Setting;
use App\Services\OrderService;
use App\Support\PageText;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_prepared_page_opens_without_leftover_marks(): void
    {
        $this->seed(DatabaseSeeder::class);

        foreach (array_keys(PageText::PAGES) as $slug) {
            $html = $this->get("/info/$slug")->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\{[a-z_]+\}/', strip_tags($html), $slug);
            preg_match_all('~href="(/info/[^"]+)"~', $html, $links);
            foreach (array_unique($links[1]) as $link) {
                $this->get($link)->assertOk();
            }
        }

        Setting::find('email')->update(['value' => 'info@primjer.test']);
        $this->get('/info/uslovi-kupovine')->assertSee('info@primjer.test')->assertSee('12 KM')->assertDontSee('JIB');
    }

    public function test_pages_follow_the_settings_and_escape_them(): void
    {
        $this->seed(DatabaseSeeder::class);
        Setting::find('jib')->update(['value' => '4400000000000']);
        Setting::find('delivery_fee')->update(['value' => '9.50']);
        Setting::find('company')->update(['value' => 'A & B <script>x</script>']);

        $this->get('/info/uslovi-kupovine')->assertSee('JIB: 4400000000000')->assertSee('9,50 KM')->assertSee('A &amp; B &lt;script&gt;', false);
    }

    public function test_only_admin_can_finish_an_update(): void
    {
        $dir = sys_get_temp_dir().'/webshop-migracije-'.Str::random(8);
        mkdir($dir);
        file_put_contents("$dir/2099_01_01_000000_primjer.php", '<?php return new class extends Illuminate\\Database\\Migrations\\Migration { public function up(): void { App\\Models\\Setting::addMissing(); } };');
        app('migrator')->path($dir);

        $this->actingAs($this->user('operater'));
        $this->assertFalse(PendingUpdate::canView());
        Livewire::test(PendingUpdate::class)->call('finish')->assertNotFound();
        $this->assertNull(Setting::find('phone'));

        $this->actingAs($this->user('admin'))->get('/admin')->assertSee('Završi nadogradnju');
        Livewire::test(PendingUpdate::class)->call('finish');
        $this->assertFalse(PendingUpdate::canView());
        $this->assertNotNull(Setting::find('phone'));
        unlink("$dir/2099_01_01_000000_primjer.php");
        rmdir($dir);
    }

    public function test_confirmation_mail_works_before_the_shop_email_is_filled(): void
    {
        $this->assertSame([], (new OrderReceived(new Order))->envelope()->replyTo);
    }

    public function test_confirmation_mail_carries_the_terms(): void
    {
        $this->seed(DatabaseSeeder::class);
        Setting::find('email')->update(['value' => 'info@primjer.test']);
        $order = app(OrderService::class)->place(['name' => 'Test Kupac', 'phone' => '065123456', 'email' => 'kupac@primjer.test', 'address' => 'Ulica 1', 'postal_code' => '78000', 'city' => 'Banja Luka', 'note' => null], [$this->product()->id => 1], (string) Str::uuid());

        $mail = new OrderReceived($order);
        $mail->assertHasReplyTo('info@primjer.test');
        $mail->assertSeeInHtml('Pravo na odustanak');
        $mail->assertSeeInHtml('Sporovi i pravo koje se primjenjuje');
        $mail->assertSeeInHtml(url('/info/privatnost'));
    }
}
