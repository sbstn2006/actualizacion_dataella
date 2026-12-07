<?php

namespace Database\Seeders;

use App\Enums\RecordStatus;
use App\Models\Module;
use App\Models\Product;
use Illuminate\Database\Seeder;

class UrlShortenerDemoSeeder extends Seeder
{
    public function run(): void
    {
        $product = Product::query()->updateOrCreate(
            ['code' => Module::URL_SHORTENER_DEMO_CODE],
            [
                'name' => 'Acortador de URL (Demo)',
                'description' => 'Vista de demostración del producto acortador de URL.',
                'status' => RecordStatus::Active,
            ],
        );

        $module = Module::query()->updateOrCreate(
            ['code' => Module::URL_SHORTENER_DEMO_CODE],
            [
                'name' => 'Acortador de URL (Demo)',
                'description' => 'Demostración visual del acortamiento de enlaces.',
                'status' => RecordStatus::Active,
            ],
        );

        $product->modules()->syncWithoutDetaching([$module->getKey()]);
    }
}
