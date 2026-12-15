<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class RestoreDemoImages extends Command
{
    protected $signature = 'demo:restore-images';

    protected $description = 'Fill missing marketplace demo images without replacing existing uploads';

    private const PRODUCTS = [
        'شاورما دجاج' => 'chicken_shawarma', 'شاورما لحم' => 'beef_shawarma',
        'بطاطا مقلية' => 'french_fries', 'تونة معلبة' => 'canned_tuna',
        'عصير برتقال' => 'orange_juice', 'أرز مصري 1كغ' => 'egyptian_rice',
        'زيت زيتون 1ل' => 'olive_oil', 'لمبة LED 12 واط' => 'led_lamp',
        'وصلة كهرباء 3 متر' => 'extension_cord', 'طماطم 1كغ' => 'fresh_red_tomatoes',
        'طماطم بلدي طازج' => 'fresh_red_tomatoes', 'خيار 1كغ' => 'cucumber',
        'خيار أحمر' => 'red_cucumber', 'بطاطس 1كغ' => 'potatoes',
        'بطاطس' => 'potatoes', 'باذنجان أسود' => 'eggplant',
        'بصل أحمر' => 'red_onion', 'فلفل أخضر' => 'green_peppers',
        'جزر' => 'carrots', 'خس' => 'lettuce', 'خضار' => 'vegetables',
    ];

    private const LOGOS = [
        'سوبرماركت النصر' => 'nasr_supermarket',
        'خضار أبو أحمد' => 'abu_ahmed',
        'كهرباء السلام' => 'salam_electrical',
        'أبو حنفي للسباكة' => 'plumbing',
    ];

    public function handle(): int
    {
        $disk = Storage::disk('public');
        $count = 0;
        foreach ([
            ['products', 'thumbnail', 'name', self::PRODUCTS],
            ['vendor_profiles', 'logo', 'store_name', self::LOGOS],
            ['vendor_profiles', 'cover', 'store_name', ['أبو حنفي للسباكة' => 'abu_hanafi']],
            ['vendor_sections', 'image', 'name', ['خضار' => 'vegetables']],
            ['users', 'avatar', 'name', 'avatar'],
            ['users', 'cover', 'name', 'coast'],
        ] as [$table, $field, $label, $assets]) {
            $query = DB::table($table)->select('id', $label, $field);
            if ($table === 'products') {
                $query->whereNull('deleted_at');
            }
            if ($table === 'users') {
                // Keep initials for accounts that never uploaded a picture.
                $query->whereNotNull($field)->where($field, '!=', '');
            }
            foreach ($query->lazyById() as $row) {
                $asset = is_array($assets) ? ($assets[trim($row->$label)] ?? null) : $assets;
                $old = $row->$field;
                if (! $asset || ($old && (str_contains($old, '://') || $disk->exists($old)))) {
                    continue;
                }

                // Independent paths allow users to replace or delete their own copy.
                $path = "demo/{$table}/{$row->id}/{$field}-{$asset}.webp";
                $source = resource_path("images/catalog/{$asset}.webp");
                if (! $disk->exists($path) && ! $disk->put($path, file_get_contents($source))) {
                    throw new RuntimeException("Could not write {$path}");
                }

                DB::table($table)->where('id', $row->id)->where($field, $old)->update([$field => $path]);
                $count++;
            }
        }

        $this->info("Restored {$count} images.");

        return self::SUCCESS;
    }
}
