<?php

namespace App\Enums\Dropshipping;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum DropshippingOrderStatus: string implements HasColor, HasLabel
{
    case AwaitingPayment = 'ceka_uplatu';
    case AwaitingApproval = 'ceka_odobrenje';
    case Queued = 'u_redu';
    case Sending = 'salje_se';
    case Created = 'kreirana';
    case Processing = 'u_obradi';
    case Shipped = 'poslana';
    case Delivered = 'isporucena';
    case Failed = 'greska';
    case Cancelled = 'otkazana';

    public function getLabel(): string
    {
        return match ($this) {
            self::AwaitingPayment => 'Čeka uplatu kupca',
            self::AwaitingApproval => 'Čeka odobrenje',
            self::Queued => 'U redu za slanje',
            self::Sending => 'Šalje se',
            self::Created => 'Kreirana, treba platiti dobavljaču',
            self::Processing => 'Dobavljač obrađuje',
            self::Shipped => 'Poslana kupcu',
            self::Delivered => 'Isporučena',
            self::Failed => 'Treba pregled',
            self::Cancelled => 'Otkazana',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::AwaitingPayment, self::AwaitingApproval, self::Created => 'warning',
            self::Queued, self::Sending, self::Processing, self::Shipped => 'info',
            self::Delivered => 'success',
            self::Failed => 'danger',
            self::Cancelled => 'gray',
        };
    }

    /** Dobavljač još nema narudžbu, pa se može otkazati bez posljedica. */
    public function isBeforeSupplier(): bool
    {
        return in_array($this, [self::AwaitingPayment, self::AwaitingApproval, self::Queued], true);
    }

    /** @return self[] narudžbe koje dobavljač ima, a kupac još nije primio */
    public static function open(): array
    {
        return [self::Created, self::Processing, self::Shipped];
    }

    /** @return self[] */
    public static function waiting(): array
    {
        return [self::AwaitingPayment, self::AwaitingApproval, self::Queued, self::Sending, self::Created, self::Failed];
    }
}
