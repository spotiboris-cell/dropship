<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Filament\Pages\Dashboard;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Widgets\OrdersChart;
use App\Filament\Widgets\RevenueChart;
use App\Filament\Widgets\SalesStats;
use App\Filament\Widgets\TopProducts;
use App\Models\Order;
use App\Services\OrderService;
use App\Services\SalesReport;
use App\Support\Period;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-23 12:00:00');
    }

    private function order(string $when, array $quantities, string $city = 'Banja Luka'): Order
    {
        $order = app(OrderService::class)->place([
            'name' => 'Test Kupac', 'phone' => '065123456', 'email' => null, 'address' => 'Ulica 1', 'postal_code' => '78000', 'city' => $city, 'note' => null,
        ], $quantities, (string) Str::uuid());
        $order->forceFill(['created_at' => $when])->save();

        return $order;
    }

    public function test_report_counts_only_real_sales_inside_the_period(): void
    {
        $a = $this->product(['price' => 50]);
        $b = $this->product(['price' => 20]);
        $this->order('2026-12-17 00:00:00', [$a->id => 1]);
        $this->order('2026-12-23 11:59:00', [$a->id => 1, $b->id => 2], ' banja  luka');
        $this->order('2026-12-16 23:59:59', [$a->id => 1]);
        app(OrderService::class)->changeStatus($this->order('2026-12-20 10:00:00', [$b->id => 1]), OrderStatus::Cancelled);

        $report = new SalesReport(Period::fromFilters(['period' => '7']));

        $this->assertSame(['revenue' => 140.0, 'orders' => 2, 'average' => 70.0, 'pieces' => 4], $report->totals());
        $this->assertEquals(['Laptop' => 140.0], $report->categories()->all());
        $this->assertSame(['Banja Luka' => 2], $report->cities()->all());
        $this->assertSame(1, $report->statuses()['Otkazana']);
        $this->assertEqualsCanonicalizing([$a->sku, $b->sku], $report->products()->pluck('sku')->all());
        $this->assertSame(1, (new SalesReport(Period::fromFilters(['period' => '7'])->previous()))->totals()['orders']);
    }

    public function test_periods_survive_wrong_input(): void
    {
        $range = fn (array $filters) => array_map(fn (CarbonImmutable $d) => $d->toDateString(), [Period::fromFilters($filters)->from, Period::fromFilters($filters)->to]);

        $this->assertSame(['2026-11-01', '2026-11-30'], $range(['period' => 'prosli']));
        $this->assertSame(['2026-12-01', '2026-12-05'], $range(['period' => 'datumi', 'od' => '2026-12-05', 'do' => '2026-12-01']));
        $this->assertSame(['2026-11-24', '2026-12-23'], $range(['period' => 'datumi', 'od' => 'xx', 'do' => ['a']]));
        $this->assertSame(['2021-12-23', '2026-12-23'], $range(['period' => 'datumi', 'od' => '0001-01-01', 'do' => '2026-12-23']));
    }

    public function test_grouping_keeps_the_sum(): void
    {
        foreach (['7' => 7, '90' => 13, 'godina' => 12] as $period => $groups) {
            $grouped = Period::fromFilters(['period' => (string) $period])->group(['2026-12-23' => 10, '2026-12-18' => 5]);
            $this->assertCount($groups, $grouped);
            $this->assertSame(15.0, array_sum($grouped));
        }
    }

    public function test_dashboard_and_widgets_follow_the_filter(): void
    {
        $this->order('2026-12-23 09:00:00', [$this->product(['name' => 'Danasnja baterija', 'price' => 50])->id => 1]);
        $this->order('2026-11-10 09:00:00', [$this->product(['name' => 'Novembarska baterija', 'price' => 30])->id => 1]);
        $this->actingAs($this->user('admin'));

        $this->get('/admin')->assertOk()->assertSee('Zadnjih 30 dana');
        Livewire::test(Dashboard::class)->fillForm(['period' => 'datumi'], 'filtersForm')->assertSee('Od')->assertHasNoErrors();
        Livewire::test(SalesStats::class, ['pageFilters' => ['period' => 'danas']])->assertSee('50,00 KM')->assertDontSee('80,00 KM');
        Livewire::test(TopProducts::class, ['pageFilters' => ['period' => 'prosli']])->assertSee('Novembarska baterija')->assertDontSee('Danasnja baterija');
        foreach ([RevenueChart::class, OrdersChart::class] as $chart) {
            Livewire::test($chart, ['pageFilters' => ['period' => 'godina']])->assertOk();
        }
    }

    public function test_orders_can_be_filtered_by_date(): void
    {
        $product = $this->product();
        $old = $this->order('2026-12-01 23:30:00', [$product->id => 1]);
        $new = $this->order('2026-12-22 08:00:00', [$product->id => 1]);
        $this->actingAs($this->user('admin'));

        Livewire::test(ListOrders::class)
            ->filterTable('date', ['od' => '2026-12-02', 'do' => '2026-12-22'])->assertCanSeeTableRecords([$new])->assertCanNotSeeTableRecords([$old])
            ->filterTable('date', ['od' => null, 'do' => '2026-12-01'])->assertCanSeeTableRecords([$old])->assertCanNotSeeTableRecords([$new]);
    }
}
