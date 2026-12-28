<?php

namespace App\Models\Dropshipping;

use Illuminate\Database\Eloquent\Model;

/** Pravilo cijene. Marža je udio zarade u prodajnoj cijeni bez PDV-a, a markup dodatak na trošak. */
class ProductPriceRule extends Model
{
    public const MARGIN = 'marza';

    public const MARKUP = 'markup';

    public const PRODUCT = 'proizvod';

    public const CATEGORY = 'kategorija';

    public const SUPPLIER = 'dobavljac';

    public const GLOBAL = 'globalno';

    public const SCOPES = [self::PRODUCT => 'Proizvod', self::CATEGORY => 'Kategorija', self::SUPPLIER => 'Dobavljač', self::GLOBAL => 'Globalno'];

    public const TYPES = [self::MARGIN => 'Marža', self::MARKUP => 'Markup'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'cost_from' => 'float', 'percent' => 'float', 'min_profit' => 'float', 'min_price' => 'float', 'scope_id' => 'integer'];
    }
}
