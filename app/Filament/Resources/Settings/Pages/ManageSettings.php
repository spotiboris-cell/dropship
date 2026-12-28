<?php

namespace App\Filament\Resources\Settings\Pages;

use App\Filament\Resources\Settings\SettingResource;
use App\Support\Shop;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Throwable;

class ManageSettings extends ManageRecords
{
    protected static string $resource = SettingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('testMail')->label('Pošalji probni e-mail')->requiresConfirmation()
                ->modalDescription(fn () => 'Probna poruka ide na: '.implode(', ', Shop::orderEmails()))
                ->action(fn () => $this->sendTestMail()),
            Action::make('newKey')->label('Zamijeni APP_KEY')->color('gray')->requiresConfirmation()
                ->modalDescription('Upisuje novi tajni ključ u .env. Svi se moraju ponovno prijaviti, a kupcima se isprazni košarica. Narudžbe i proizvodi ostaju isti.')
                ->action(fn () => $this->replaceKey()),
        ];
    }

    private function replaceKey(): void
    {
        $old = config('app.key');
        Artisan::call('key:generate', ['--force' => true]);

        if (config('app.key') === $old || ! str_contains((string) file_get_contents(app()->environmentFilePath()), 'APP_KEY='.config('app.key'))) {
            Notification::make()->danger()->persistent()->title('Ključ nije zamijenjen')->body('Datoteka .env se ne može izmijeniti.')->send();

            return;
        }

        $this->redirect(filament()->getLoginUrl());
    }

    private function sendTestMail(): void
    {
        if (in_array(config('mail.default'), ['log', 'array'], true) && ! app()->runningUnitTests()) {
            Notification::make()->warning()->persistent()->title('Slanje e-maila još nije uključeno')->body('Upiši MAIL_ podatke u datoteku .env, pa pokušaj ponovno.')->send();

            return;
        }

        foreach (Shop::orderEmails() as $to) {
            $this->sendTestMailTo($to);
        }
    }

    private function sendTestMailTo(string $to): void
    {
        try {
            Mail::raw('Slanje e-maila iz trgovine radi.', fn ($message) => $message->to($to)->subject(Shop::name().': probni e-mail'));
            Notification::make()->success()->title("Poslano na $to")->body('Ako poruka ne stigne, pogledaj i Neželjenu poštu.')->send();
        } catch (Throwable $e) {
            report($e);
            Notification::make()->danger()->persistent()->title("E-mail na $to nije poslan")->body($e->getMessage())->send();
        }
    }
}
