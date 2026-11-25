<?php

namespace Database\Factories;

use App\Enums\RecordStatus;
use App\Models\Company;
use App\Models\CompanyProduct;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompanyProduct>
 */
class CompanyProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'product_id' => Product::factory(),
            'custom_name' => null,
            'configuration' => null,
            'status' => RecordStatus::Active->value,
        ];
    }
}
