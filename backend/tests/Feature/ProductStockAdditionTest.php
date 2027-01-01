<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductStockAdditionTest extends TestCase
{
    use RefreshDatabase;

    public function test_stock_additions_are_recorded_and_product_edits_leave_stock_intact(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $product = ['name' => 'Test product', 'price' => 100, 'benefit' => 'Test description', 'stock' => 2, 'batch' => 'BATCH-1'];
        $this->withSession(['admin_user_id' => $admin->id]);
        $id = $this->postJson('/api/products', $product)->assertCreated()->json('id');
        $url = "/api/products/{$id}/stock-additions";

        $this->postJson($url, ['quantity' => 0])->assertUnprocessable();
        $this->postJson($url, ['quantity' => 5, 'note' => 'Supplier delivery'])->assertCreated()->assertJsonPath('stock', 7);
        $this->putJson("/api/products/{$id}", $product)->assertOk()->assertJsonPath('stock', 7);
        $this->getJson($url)->assertOk()
            ->assertJsonPath('stock', 7)
            ->assertJsonPath('history.total', 2)
            ->assertJsonPath('history.data.0.admin_name', $admin->name)
            ->assertJsonPath('history.data.0.note', 'Supplier delivery')
            ->assertJsonPath('history.data.0.batch_number', 'BATCH-1');
    }

    public function test_customers_cannot_add_stock_or_read_stock_history(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create(['role' => 'client']);
        $id = $this->withSession(['admin_user_id' => $admin->id])->postJson('/api/products', [
            'name' => 'Test product', 'price' => 100, 'benefit' => 'Test description', 'stock' => 0,
        ])->assertCreated()->json('id');

        $this->flushSession()->withSession(['customer_user_id' => $customer->id]);
        $url = "/api/products/{$id}/stock-additions";
        $this->postJson($url, ['quantity' => 1])->assertUnauthorized();
        $this->getJson($url)->assertUnauthorized();
    }
}
