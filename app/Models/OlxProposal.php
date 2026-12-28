<?php

namespace App\Models;

use App\Enums\ProductStatus;
use App\Support\Text;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Marka ili kategorija s OLX-a koje nema u webshopu. Pravi se tek kad je administrator potvrdi.
 * Potvrđen prijedlog ostaje zapisan, pa naredni oglasi idu na isto mjesto bez pitanja.
 */
class OlxProposal extends Model
{
    public const BRAND = 'marka';

    public const CATEGORY = 'kategorija';

    public const WAITING = 'ceka';

    public const ACCEPTED = 'prihvacen';

    public const REJECTED = 'odbijen';

    protected $guarded = [];

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function ads(): HasMany
    {
        return $this->hasMany(OlxAd::class, $this->isBrand() ? 'brand_proposal_id' : 'category_proposal_id');
    }

    /** @param string $name naziv marke, ili cijela putanja kategorije na OLX-u */
    public static function propose(string $type, string $name): self
    {
        $proposal = self::firstOrCreate(
            ['type' => $type, 'key' => $type === self::BRAND ? mb_substr(Text::normalize($name), 0, 190) : sha1(Text::normalize($name))],
            ['name' => mb_substr($name, 0, 500), 'status' => self::WAITING],
        );

        // Napravljena marka ili kategorija je u međuvremenu obrisana, pa treba nova odluka.
        if ($proposal->status === self::ACCEPTED && $proposal->targetId() === null) {
            $proposal->update(['status' => self::WAITING]);
        }

        return $proposal;
    }

    public function isBrand(): bool
    {
        return $this->type === self::BRAND;
    }

    public function targetId(): ?int
    {
        return $this->isBrand() ? $this->brand_id : $this->category_id;
    }

    /** Kratak naziv: marka, ili zadnji dio OLX putanje. */
    public function label(): string
    {
        return $this->isBrand() ? $this->name : Str::afterLast($this->name, ' > ');
    }

    /** Rečenica u bilješci proizvoda dok kategorija čeka odluku. */
    public function note(): string
    {
        return "Čeka potvrdu nove kategorije „{$this->label()}“.";
    }

    public function createBrand(string $name): Brand
    {
        $brand = Brand::all()->first(fn (Brand $brand) => Text::normalize($brand->name) === Text::normalize($name));
        if (! $brand) {
            $base = Str::slug($name) ?: 'marka';
            for ($slug = $base, $i = 2; Brand::where('slug', $slug)->exists(); $i++) {
                $slug = "$base-$i";
            }
            $brand = Brand::create(['name' => $name, 'slug' => $slug]);
        }
        $this->accept($brand->id);

        return $brand;
    }

    public function createCategory(string $name, ?int $parentId): Category
    {
        $slug = Str::slug($name) ?: 'kategorija';
        $category = Category::firstOrCreate(['parent_id' => $parentId, 'slug' => $slug], [
            'name' => $name,
            'position' => (int) Category::where('parent_id', $parentId)->max('position') + 1,
        ]);
        $this->accept($category->id);

        return $category;
    }

    /** Potvrđuje prijedlog i sređuje proizvode koji su ga čekali. */
    public function accept(int $targetId): void
    {
        DB::transaction(function () use ($targetId) {
            $this->update(['status' => self::ACCEPTED, $this->isBrand() ? 'brand_id' : 'category_id' => $targetId]);

            foreach ($this->ads()->with('product')->get() as $ad) {
                if ($ad->product) {
                    $this->isBrand() ? $this->applyBrand($ad->product) : $this->applyCategory($ad, $ad->product);
                }
            }
        });
    }

    /** Proizvod ostaje skriven, a kategorija mu se bira ručno. */
    public function reject(): void
    {
        DB::transaction(function () {
            $this->update(['status' => self::REJECTED]);

            if (! $this->isBrand()) {
                foreach ($this->ads()->with('product')->get() as $ad) {
                    if ($ad->product && str_contains((string) $ad->product->review_note, $this->note())) {
                        $ad->product->update(['review_note' => str_replace($this->note(), 'Provjeriti kategoriju.', $ad->product->review_note)]);
                        $ad->update(['note' => str_replace($this->note(), 'Provjeriti kategoriju.', (string) $ad->note)]);
                    }
                }
            }
        });
    }

    private function applyBrand(Product $product): void
    {
        if ($product->brand_id === null) {
            $product->update(['brand_id' => $this->brand_id]);
        }
    }

    /** Ako je bilješka ručno obrisana, neko je proizvod već sredio i on se ne dira. */
    private function applyCategory(OlxAd $ad, Product $product): void
    {
        if (! str_contains((string) $product->review_note, $this->note())) {
            return;
        }

        $product->categories()->sync([$this->category_id => ['is_primary' => true]]);
        $left = Str::squish(str_replace($this->note(), '', $product->review_note));
        $isDone = in_array($left, ['', 'S OLX-a.'], true);
        $product->update(['review_note' => $isDone ? null : $left] + ($isDone ? ['status' => ProductStatus::Active] : []));
        $ad->update(['note' => $isDone ? null : Str::squish(str_replace($this->note(), '', (string) $ad->note))]);
    }
}
