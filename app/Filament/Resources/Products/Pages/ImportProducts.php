<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Services\ProductExport;
use App\Services\ProductImport;
use App\Support\Text;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ImportProducts extends Page
{
    use WithFileUploads;

    private const FOLDER = 'uvoz-artikala';

    /** Koliko redova pokazuje pregled. */
    private const PREVIEW = 100;

    protected static string $resource = ProductResource::class;

    protected static ?string $title = 'Uvoz artikala iz Excela';

    protected static ?string $breadcrumb = 'Uvoz';

    protected string $view = 'filament.import-products';

    public ?TemporaryUploadedFile $file = null;

    #[Locked]
    public ?string $checked = null;

    /** @var array<string, mixed>|null */
    #[Locked]
    public ?array $preview = null;

    public static function canAccess(array $parameters = []): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    public function updatedFile(): void
    {
        $this->reset('checked', 'preview');
    }

    public function check(): void
    {
        $this->authorizeAdmin();
        $this->reset('checked', 'preview');
        $this->validate(['file' => ['required', 'file', 'extensions:xlsx', 'max:10240']], [
            'file.required' => 'Odaberi Excel datoteku.',
            'file.*' => 'Datoteka mora biti Excel (.xlsx), najviše 10 MB.',
        ]);
        set_time_limit(180);

        $name = Str::uuid().'.xlsx';
        Storage::disk('local')->putFileAs(self::FOLDER, $this->file, $name);
        $import = ProductImport::read(Storage::disk('local')->path(self::FOLDER."/$name"));
        $this->preview = $this->describe($import);

        if ($import->errors === [] && $import->items !== []) {
            $this->checked = $name;
        } else {
            Storage::disk('local')->delete(self::FOLDER."/$name");
        }
    }

    public function save(): void
    {
        $this->authorizeAdmin();
        $path = self::FOLDER."/$this->checked";
        abort_unless($this->checked && Storage::disk('local')->exists($path), 404);
        set_time_limit(180);

        // Ponovo se računa, jer je neko u međuvremenu mogao nešto promijeniti ili kupiti.
        $import = ProductImport::read(Storage::disk('local')->path($path));
        if ($import->errors !== []) {
            $this->preview = $this->describe($import);
            $this->checked = null;

            return;
        }

        $this->backup();
        $count = $import->save(auth()->id());
        Storage::disk('local')->delete($path);
        $this->reset('file', 'checked', 'preview');

        Notification::make()->success()->persistent()->title('Uvoz je završen')->body("Izmijenjeno: {$count['updated']}. Novih: {$count['created']}.")->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backup')->label('Preuzmi stanje prije zadnjeg uvoza')->color('gray')
                ->tooltip('Uvozom ove datoteke vraćaš stare vrijednosti, osim zalihe')
                ->visible(fn () => $this->backups() !== [])
                ->action(fn (): BinaryFileResponse => response()->download(Storage::disk('local')->path(last($this->backups())))),
        ];
    }

    private function backup(): void
    {
        Storage::disk('local')->makeDirectory(self::FOLDER);
        app(ProductExport::class)->write(Storage::disk('local')->path(self::FOLDER.'/prije-uvoza-'.now()->format('Y-m-d-His').'.xlsx'));

        // Čuva se zadnjih deset, a provjereni fajlovi koji nisu snimljeni brišu se poslije jednog dana.
        Storage::disk('local')->delete(array_slice($this->backups(), 0, -10));
        foreach (Storage::disk('local')->files(self::FOLDER) as $file) {
            if (! str_contains($file, 'prije-uvoza-') && Storage::disk('local')->lastModified($file) < now()->subDay()->timestamp) {
                Storage::disk('local')->delete($file);
            }
        }
    }

    /** @return string[] od najstarijeg do najnovijeg */
    private function backups(): array
    {
        return collect(Storage::disk('local')->files(self::FOLDER))->filter(fn ($file) => str_contains($file, 'prije-uvoza-'))->sort()->values()->all();
    }

    private function authorizeAdmin(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    private function describe(ProductImport $import): array
    {
        $items = collect($import->items);

        return [
            'errors' => array_slice($import->errors, 0, self::PREVIEW),
            'errorCount' => count($import->errors),
            'created' => $items->whereNull('product')->count(),
            'updated' => $items->whereNotNull('product')->count(),
            'unchanged' => $import->unchanged,
            // Prvo novi i oni s upozorenjem, jer se tu najlakše potkrade greška.
            'rows' => $items->sortBy(fn ($item) => $item['product'] ? ($item['warnings'] ? 1 : 2) : 0)->take(self::PREVIEW)->map(fn ($item) => [
                'title' => $item['product'] ? "{$item['product']->sku}  {$item['product']->name}" : 'NOVI: '.$item['data']['name'].', '.Text::km($item['data']['price']),
                'changes' => collect($item['changes'])->map(fn ($change, $key) => ProductExport::title($key).': '.$this->show($key, $change[0]).' → '.$this->show($key, $change[1]))->values()->all(),
                'warnings' => $item['warnings'],
            ])->values()->all(),
        ];
    }

    private function show(string $key, mixed $value): string
    {
        return match (true) {
            $value === null || $value === '' => 'prazno',
            in_array($key, ['price', 'sale_price'], true) => Text::km($value),
            default => Str::limit((string) $value, 80),
        };
    }
}
