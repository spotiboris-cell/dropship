<?php

namespace Tests\Feature;

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\Visits;
use App\Filament\Widgets\Visits\ViewedProducts;
use App\Filament\Widgets\Visits\VisitStats;
use App\Models\Page;
use App\Models\Visit;
use App\Services\VisitReport;
use App\Support\PageText;
use App\Support\Period;
use App\Support\Place;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class VisitTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 19_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1';

    private const COMPUTER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/140.0 Safari/537.36';

    private function visit(string $address, string $referrer = '', string $agent = self::COMPUTER, string $ip = '10.0.0.1'): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => $ip])->withHeader('User-Agent', $agent)
            ->post('/posjeta', ['adresa' => $address, 'izvor' => $referrer])->assertNoContent();
    }

    public function test_a_visit_from_arrival_to_order_is_counted_once(): void
    {
        $product = $this->product();
        $this->visit('/', 'https://www.google.com/');
        $this->visit("/products/$product->slug", 'http://localhost/');
        $this->visit("/products/$product->slug");
        $this->visit('/narudzba');
        $this->visit('/narudzba/0c5a4a4e-7a0f-4a43-9f9b-1d2f3a4b5c6d');
        $this->visit('/', '', self::PHONE, '10.0.0.2');

        $report = new VisitReport(Period::fromFilters(['period' => 'danas']));
        $this->assertSame(['visitors' => 2, 'views' => 6, 'depth' => 3.0, 'ordered' => 1], $report->totals());
        $this->assertEquals(['Google' => 1, 'Direktno' => 1], $report->sources()->all());
        $this->assertEquals(['Računalo' => 1, 'Telefon' => 1], $report->devices()->all());
        $this->assertSame([2, 1, 1, 1], $report->steps()->values()->all());
        $this->assertSame([$product->id, 2, 1], [$report->products()[0]->id, (int) $report->products()[0]->views, (int) $report->products()[0]->people]);
        $this->assertSame([2.0], array_values($report->daily()));
        $this->assertStringNotContainsString('10.0.0', Visit::all()->toJson());
    }

    #[TestWith(['5.133.0.5', 'Bosna i Hercegovina', null])]
    #[TestWith(['2.56.175.5', 'Hrvatska', 'Zagreb'])]
    #[TestWith(['2001:470:2c9::1', 'Hrvatska', 'Zagreb'])]
    #[TestWith(['127.0.0.1', 'Nepoznato', null])]
    #[TestWith(['fe80::1', 'Nepoznato', null])]
    #[TestWith(['nije adresa', 'Nepoznato', null])]
    public function test_country_and_city(string $ip, string $country, ?string $city): void
    {
        $this->assertSame(['country' => $country, 'city' => $city], Place::find($ip));
    }

    public function test_place_is_counted_once_per_visitor(): void
    {
        $this->visit('/', ip: '5.133.0.5');
        $this->visit('/kategorije', ip: '5.133.0.5');
        $this->visit('/', ip: '2.56.175.5');
        $report = new VisitReport(Period::fromFilters(['period' => 'danas']));

        $this->assertEquals(['Bosna i Hercegovina' => 1, 'Hrvatska' => 1], $report->countries()->all());
        $this->assertSame(['Zagreb' => 1], $report->cities()->all());
        $this->assertSame(1, Visit::whereNull('country')->count());
    }

    public function test_the_same_person_gets_a_new_mark_every_day(): void
    {
        $this->visit('/');
        $this->travel(1)->days();
        $this->visit('/');

        $this->assertCount(2, Visit::pluck('visitor')->unique());
    }

    #[TestWith(['/?fbclid=1', '', 'Facebook'])]
    #[TestWith(['/', 'https://lm.facebook.com/l.php', 'Facebook'])]
    #[TestWith(['/?gclid=1', 'https://www.google.com/', 'Google oglas'])]
    #[TestWith(['/?utm_source=letak', '', 'letak'])]
    #[TestWith(['/', 'https://olx.ba/artikal/1', 'OLX'])]
    #[TestWith(['/', 'https://www.nekiportal.ba/vijest', 'nekiportal.ba'])]
    #[TestWith(['/', 'http://localhost/kosarica', 'Direktno'])]
    #[TestWith(['/?utm_source[]=x', 'nije adresa', 'Direktno'])]
    public function test_source(string $address, string $referrer, string $source): void
    {
        $this->visit($address, $referrer);
        $this->assertSame($source, Visit::sole()->source);
    }

    public function test_robots_admins_and_unknown_pages_are_not_counted(): void
    {
        $this->visit('/', agent: 'Mozilla/5.0 (compatible; Googlebot/2.1)');
        $this->visit('/admin');
        $this->visit('/nema-ovoga');
        $this->visit('https://drugi.ba/');
        $this->visit('');
        $this->get('/')->assertSee('sendBeacon', false);

        $this->actingAs($this->user('operater'));
        $this->visit('/');
        $this->get('/')->assertDontSee('sendBeacon', false);

        $this->assertSame(0, Visit::count());
    }

    public function test_shop_works_before_the_database_is_updated(): void
    {
        RefreshDatabaseState::$migrated = false; // Brisanje tablice prekida transakciju, pa se baza poslije pravi ponovno.
        Schema::drop('visits');
        $this->visit('/');
        $this->actingAs($this->user('admin'));

        $this->get('/admin')->assertOk();
        $this->get('/admin/posjete')->assertRedirect('/admin');
    }

    public function test_admin_sees_visits_apart_from_sales(): void
    {
        $product = $this->product();
        $this->visit("/products/$product->slug");
        $this->actingAs($this->user('admin'));

        $this->get('/admin/posjete')->assertOk();
        Livewire::test(VisitStats::class, ['pageFilters' => ['period' => 'danas']])->assertSee('0 od 1 posjetitelja');
        Livewire::test(ViewedProducts::class, ['pageFilters' => ['period' => 'danas']])->assertSee($product->name);
        $this->assertNotContains(VisitStats::class, (new Dashboard)->getWidgets());
        $this->assertNotEmpty((new Dashboard)->getWidgets());
    }

    public function test_operator_does_not_see_visits(): void
    {
        $this->actingAs($this->user('operater'));
        $this->get(Visits::getUrl())->assertForbidden();
    }

    public function test_update_changes_only_the_untouched_privacy_page(): void
    {
        RefreshDatabaseState::$migrated = false;
        $migration = require database_path('migrations/2026_12_23_000003_create_visits_table.php');
        $page = Page::updateOrCreate(['slug' => 'privatnost'], ['title' => 'Privatnost', 'body' => 'Moj tekst', 'is_published' => true]);
        $migration->down();
        $migration->up();

        $this->assertSame('Moj tekst', $page->fresh()->body);
        $this->assertStringContainsString('Statistika posjeta', PageText::prepared('privatnost'));
    }
}
