<?php

namespace Tests\Feature;

use App\Models\Inventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BatchStockTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_returns_the_stock_for_each_requested_product(): void
    {
        Inventory::create([
            'product_id' => 42,
            'quantity' => 17,
        ]);

        $this->postJson('/api/inventory/batch', [
            'product_ids' => [42, 99],
        ])
            ->assertOk()
            ->assertJsonPath('data.42', 17)
            ->assertJsonPath('data.99', 0);
    }

    public function test_it_rejects_a_request_without_product_ids(): void
    {
        $this->postJson('/api/inventory/batch', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('product_ids');
    }

    public function test_it_creates_inventory_for_a_batch_and_keeps_existing_stock_on_retry(): void
    {
        $records = [
            ['product_id' => 42, 'quantity' => 17],
            ['product_id' => 99, 'quantity' => 8],
        ];

        $this->postJson('/api/inventory/stock/batch', ['records' => $records])
            ->assertOk()
            ->assertJsonPath('requested', 2)
            ->assertJsonPath('created', 2)
            ->assertJsonPath('already_present', 0)
            ->assertJsonPath('product_ids', [42, 99])
            ->assertJsonPath('missing_product_ids', []);

        $this->postJson('/api/inventory/stock/batch', [
            'records' => [
                ['product_id' => 42, 'quantity' => 500],
                ['product_id' => 99, 'quantity' => 500],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('created', 0)
            ->assertJsonPath('already_present', 2);

        $this->assertSame(2, Inventory::query()->count());
        $this->assertSame(17, Inventory::query()->where('product_id', 42)->value('quantity'));
        $this->assertSame(8, Inventory::query()->where('product_id', 99)->value('quantity'));
    }

    public function test_it_rejects_duplicate_product_ids_in_a_batch(): void
    {
        $this->postJson('/api/inventory/stock/batch', [
            'records' => [
                ['product_id' => 42, 'quantity' => 17],
                ['product_id' => 42, 'quantity' => 8],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('records.1.product_id');
    }
}
