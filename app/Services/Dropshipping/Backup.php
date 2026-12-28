<?php

namespace App\Services\Dropshipping;

use App\Models\Dropshipping\SupplierSyncLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Dnevna kopija podataka agenta. Pristupni podaci dobavljača se ne kopiraju. */
class Backup
{
    public const FOLDER = 'agent-kopije';

    private const TABLES = ['suppliers', 'supplier_categories', 'supplier_products', 'supplier_product_variants', 'product_price_rules', 'dropshipping_orders', 'supplier_orders', 'dropshipping_settings', 'automation_rules'];

    public function run(): string
    {
        $disk = Storage::disk('local');
        $disk->makeDirectory(self::FOLDER);
        $name = self::FOLDER.'/agent-'.now()->format('Y-m-d-His').'.jsonl.gz';
        $file = gzopen($disk->path("$name.tmp"), 'wb6') ?: throw new RuntimeException('Kopija podataka se ne može napraviti.');

        // Red po red, da 20.000 proizvoda ne zauzme memoriju.
        foreach (self::TABLES as $table) {
            $key = $table === 'dropshipping_settings' ? 'key' : 'id';
            foreach (DB::table($table)->orderBy($key)->lazy(500) as $row) {
                unset($row->credentials);
                gzwrite($file, json_encode(['tabela' => $table, 'red' => $row], JSON_UNESCAPED_UNICODE)."\n");
            }
        }
        gzclose($file);
        $disk->move("$name.tmp", $name);

        foreach (array_slice(collect($disk->files(self::FOLDER))->filter(fn ($path) => str_ends_with($path, '.gz'))->sortDesc()->values()->all(), config('dropshipping.keep_backups')) as $old) {
            $disk->delete($old);
        }
        SupplierSyncLog::write('sistem', 'Napravljena je kopija podataka agenta.');

        return $name;
    }
}
