<?php

namespace App\Filament;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;

/** Početno slovo u krugu. Ime korisnika ne šalje se vanjskom servisu. */
class InitialAvatar implements AvatarProvider
{
    public function get(Model $record): string
    {
        $letter = e(mb_strtoupper(mb_substr(Filament::getNameForDefaultAvatar($record), 0, 1)));

        return 'data:image/svg+xml;base64,'.base64_encode(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 40 40"><rect width="40" height="40" fill="#1a1c1b"/><text x="20" y="27" font-family="sans-serif" font-size="19" font-weight="700" fill="#fff" text-anchor="middle">'.$letter.'</text></svg>'
        );
    }
}
