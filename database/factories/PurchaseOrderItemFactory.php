<?php

namespace Database\Factories;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PurchaseOrderItem>
 */
class PurchaseOrderItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'purchase_order_id' => PurchaseOrder::factory(),
            'product' => fake()->words(3, true),
            'amount' => fake()->randomFloat(2, 0, 100000),
            'start_date' => null,
            'end_date' => null,
            'status' => 'Activo',
            'observation' => null,
            'sort_order' => 0,
        ];
    }
}
