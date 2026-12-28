<?php

namespace Tests\Feature\Dropshipping;

use App\Models\Category;
use App\Models\Dropshipping\AutomationRule;
use App\Models\Dropshipping\ProductAiOptimization as Optimization;
use App\Models\Dropshipping\SupplierProduct;
use App\Services\Dropshipping\AiOptimizer;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

class AiOptimizerTest extends AgentTestCase
{
    private array $answer;

    private string $stop = 'end_turn';

    protected function setUp(): void
    {
        parent::setUp();
        config(['dropshipping.ai.key' => 'sk-ant-test']);
        $category = Category::create(['slug' => 'misevi', 'name' => 'Miševi']);
        $this->answer = ['name' => 'Bežični miš s 1600 DPI', 'description' => 'Precizan bežični miš za rad i igru.', 'seo_title' => 'Bežični miš 1600 DPI za rad i igru', 'seo_description' => 'Miš', 'keywords' => ['bežični miš', 'miš', 'dpi'], 'tags' => ['miš', 'Novo'], 'category_id' => $category->id];
        Http::fake(['api.anthropic.com/*' => fn () => Http::response(['model' => 'claude-opus-5-6', 'stop_reason' => $this->stop, 'usage' => ['input_tokens' => 10, 'output_tokens' => 20], 'content' => [['type' => 'thinking', 'thinking' => ''], ['type' => 'text', 'text' => json_encode($this->answer)]]])]);
    }

    private function automatic(): SupplierProduct
    {
        AutomationRule::set(AutomationRule::AI, true);
        $product = $this->import();
        $this->artisan('shop:dropshipping', ['--seconds' => 20])->assertSuccessful();

        return $product->refresh();
    }

    public function test_clean_proposal_is_accepted_and_original_kept(): void
    {
        $product = $this->automatic();
        $draft = $product->optimizations()->sole();

        $this->assertSame([Optimization::ACCEPTED, []], [$draft->status, $draft->warnings]);
        $this->assertSame(['Bežični miš s 1600 DPI', 'Wireless Mouse P1'], [$product->name, $product->original_name]);
        $this->assertNotNull($product->category_id);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'anthropic') && $r->hasHeader('x-api-key', 'sk-ant-test') && $r['output_config']['format']['type'] === 'json_schema' && ! str_contains($r->body(), 'x()'));

        // Isti proizvod se ne plaća dva puta.
        $this->artisan('shop:dropshipping', ['--seconds' => 20]);
        $this->assertSame(1, Optimization::count());
    }

    public function test_invented_facts_wait_for_the_administrator(): void
    {
        $this->answer['description'] = 'Vodootporan miš s CE certifikatom i 3200 DPI.';
        $product = $this->automatic();
        $draft = $product->optimizations()->sole();

        $this->assertSame(Optimization::READY, $draft->status);
        $this->assertNull($product->name);
        $this->assertStringContainsString('3200', implode(' ', $draft->warnings));
        $this->assertStringContainsString('vodootpornost', implode(' ', $draft->warnings));

        app(AiOptimizer::class)->accept($draft, ['description' => 'Miš.']);
        $this->assertSame('Miš.', $product->refresh()->description);
    }

    public function test_refusal_is_recorded_as_failure(): void
    {
        $this->stop = 'refusal';
        $this->assertSame(Optimization::FAILED, $this->automatic()->optimizations()->sole()->status);
    }

    public function test_score_rewards_complete_texts(): void
    {
        $this->assertSame(0, AiOptimizer::score('', '', '', '', []));
        $this->assertSame(100, AiOptimizer::score('Bežični miš za rad', str_repeat('Bežični miš. ', 30), 'Bežični miš za rad i igru kod kuće', str_repeat('a', 120), ['bežični miš', 'b', 'c']));
    }

    public function test_supplier_html_becomes_plain_text(): void
    {
        $this->assertSame("Prvi & drugi\nred", AiOptimizer::plain('<p>Prvi &amp; drugi</p><script>alert(1)</script><p> red</p>'));
    }
}
