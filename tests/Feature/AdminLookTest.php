<?php

namespace Tests\Feature;

use App\Filament\Resources\Products\Pages\ListProducts;
use App\Support\Palette;
use Filament\Support\Colors\Color;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;
use Tests\TestCase;

class AdminLookTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_greets_by_time_of_day(): void
    {
        $this->actingAs($this->user('admin'));

        foreach (['08:00' => 'Dobro jutro, admin', '14:00' => 'Dobar dan, admin', '21:00' => 'Dobra večer, admin'] as $time => $greeting) {
            $this->travelTo("2026-12-23 $time:00");
            $this->get('/admin')->assertOk()->assertSee($greeting)->assertSee('css/administracija.css');
        }
        $this->get('/admin/posjete')->assertOk()->assertDontSee('Dobra večer');
    }

    public function test_product_opens_in_a_side_panel(): void
    {
        $product = $this->product(['name' => 'Lampa', 'description' => "Prvi red\n<script>zlo</script>"], 'KOD-1');
        $this->actingAs($this->user('operater'));

        Livewire::test(ListProducts::class)->mountTableAction('view', $product)
            ->assertMountedActionModalSee(['Lampa', '50,00', 'Baterije'])
            ->assertMountedActionModalSeeHtml('Prvi red<br>')->assertMountedActionModalDontSeeHtml('<script>zlo</script>');
    }

    public function test_tabs_narrow_the_list_and_the_export(): void
    {
        $active = $this->product();
        $hidden = $this->product(['status' => 'skriven']);
        $empty = $this->product(['stock' => 0]);
        $this->actingAs($this->user('admin'));

        Livewire::test(ListProducts::class)->assertCanSeeTableRecords([$active, $hidden, $empty])
            ->set('activeTab', 'skriveni')->assertCanSeeTableRecords([$hidden])->assertCanNotSeeTableRecords([$active, $empty])
            ->set('activeTab', 'bez-zalihe')->assertCanSeeTableRecords([$empty])->assertCanNotSeeTableRecords([$active, $hidden])
            ->tap(fn ($page) => $this->assertSame([$empty->id], $page->instance()->getFilteredTableQuery()->pluck('id')->all()));
    }

    public function test_shared_components_render(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-admin::bar><x-admin::bar-item label="Veza"><x-admin::status tone="success">Povezano</x-admin::status></x-admin::bar-item></x-admin::bar>
            <x-admin::compare label="Naslov" original="LED <b>Lamp</b>" optimized="Stolna lampa" :max="5" />
            <x-admin::compare label="Opis" original="x" busy />
            <x-admin::score :value="140" /><x-admin::progress label="Uvoz" :value="0" :max="0" /><x-admin::empty heading="Prazno" />
        BLADE);

        $this->assertStringContainsString('LED &lt;b&gt;Lamp', $html);
        $this->assertStringContainsString('12 od 5 zn.', $html);
        $this->assertStringContainsString('aria-label="SEO rezultat: 100 od 100"', $html);
        $this->assertStringContainsString('adm-skeleton', $html);
    }

    public function test_shop_color_is_kept_and_readable_with_white_text(): void
    {
        $palette = Palette::from(config('shop.admin_color'));

        $this->assertSame(Color::convertToOklch(config('shop.admin_color')), $palette[600]);
        $this->assertGreaterThan(4.5, Color::calculateContrastRatio($palette[600], 'oklch(1 0 0)'));
    }
}
