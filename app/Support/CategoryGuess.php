<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Str;

/**
 * Kategorija novog artikla prema najsličnijim nazivima koji su već razvrstani.
 * Pravila za robu koju trgovina prodaje su u config/olx.php.
 */
class CategoryGuess
{
    private const NEIGHBOURS = 7;

    private const MIN_SHARE = 0.7;

    private const MIN_SIMILARITY = 0.25;

    /** @var array<int, array{category: int, words: string[], norm: float}> */
    private array $items = [];

    /** @var array<string, int[]> riječ => redni brojevi artikala */
    private array $index = [];

    public function __construct()
    {
        $rows = Product::query()->join('category_product', 'products.id', '=', 'category_product.product_id')
            ->join('categories', 'categories.id', '=', 'category_product.category_id')
            ->where('category_product.is_primary', true)->whereNotNull('categories.parent_id')
            // Artikli koji čekaju provjeru kategorije ne smiju učiti druge.
            ->where(fn ($query) => $query->whereNull('products.review_note')->orWhere('products.review_note', 'not like', '%kategorij%'))
            ->toBase()->get(['products.name', 'category_product.category_id']);

        foreach ($rows as $i => $row) {
            $this->items[$i] = ['category' => (int) $row->category_id, 'words' => self::features($row->name), 'norm' => 0.0];
            foreach ($this->items[$i]['words'] as $word) {
                $this->index[$word][] = $i;
            }
        }

        foreach ($this->items as &$item) {
            $item['norm'] = $this->norm($item['words']);
        }
    }

    /** @return array{0: ?int, 1: bool} kategorija i da li je sigurna */
    public function for(string $name, string $olxCategory = ''): array
    {
        $words = self::features($name);
        $accessory = config('olx.accessory_word');
        $isAccessory = in_array($accessory, $words, true);

        foreach (config('olx.category_rules') as $rule) {
            if (! Str::contains($olxCategory, $rule['contains'], true) || (($rule['accessory'] ?? false) && ! $isAccessory)) {
                continue;
            }
            if ($id = Category::where('slug', $rule['to'][1])->whereRelation('parent', 'slug', $rule['to'][0])->value('id')) {
                return [$id, true];
            }
        }

        $scores = [];
        foreach ($words as $word) {
            foreach ($this->index[$word] ?? [] as $i) {
                if (in_array($accessory, $this->items[$i]['words'], true) === $isAccessory) {
                    $scores[$i] = ($scores[$i] ?? 0) + $this->weight($word) ** 2;
                }
            }
        }
        if ($scores === []) {
            return [null, false];
        }

        $norm = $this->norm($words);
        foreach ($scores as $i => &$score) {
            $score /= $norm * $this->items[$i]['norm'];
        }
        unset($score);
        arsort($scores);

        $votes = [];
        foreach (array_slice($scores, 0, self::NEIGHBOURS, true) as $i => $score) {
            $category = $this->items[$i]['category'];
            $votes[$category] = ($votes[$category] ?? 0) + $score ** 2;
        }
        arsort($votes);

        return [array_key_first($votes), reset($votes) / array_sum($votes) >= self::MIN_SHARE && reset($scores) >= self::MIN_SIMILARITY];
    }

    /** OLX kategorija za koju webshop vjerovatno nema odgovarajuću. */
    public static function isUnknown(string $olxCategory): bool
    {
        return $olxCategory !== '' && ! Str::contains(Str::afterLast($olxCategory, ' > '), config('olx.known_categories'), true);
    }

    /** @return string[] riječi iz naziva, uz početak oznake (~np za NP-FW50) i vrstu mjere (#v za 18V) */
    private static function features(string $name): array
    {
        $words = [];
        foreach (preg_split('/[^a-z0-9.,]+/', Str::lower(Str::ascii($name))) as $word) {
            $word = trim($word, '.,');
            if ($word === '') {
                continue;
            }
            $words[] = config('olx.synonyms')[$word] ?? $word;
            if (preg_match('/^([a-z]{2,})\d/', $word, $m)) {
                $words[] = "~$m[1]";
            }
            if (preg_match('/^[\d.,]+(v|ah|mah|wh|w|a)$/', $word, $m)) {
                $words[] = "#$m[1]";
            }
        }

        return array_values(array_unique($words));
    }

    /** Rijetka riječ govori više od česte. */
    private function weight(string $word): float
    {
        return log(1 + count($this->items) / max(1, count($this->index[$word] ?? [])));
    }

    /** @param string[] $words */
    private function norm(array $words): float
    {
        return sqrt(array_sum(array_map(fn (string $word) => $this->weight($word) ** 2, $words))) ?: 1.0;
    }
}
