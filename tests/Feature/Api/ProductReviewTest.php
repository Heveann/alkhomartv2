<?php

namespace Tests\Feature\Api;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductReviewTest extends TestCase
{
    use RefreshDatabase;

    private function createProduct(string $name = 'Buku Tulis'): Product
    {
        return Product::create([
            'nama_produk' => $name,
            'harga' => 10000,
            'harga_modal' => 7000,
            'stok' => 50,
        ]);
    }

    private function createOrderWithProduct(User $user, Product $product, string $status = 'selesai'): Order
    {
        $order = Order::create([
            'user_id' => $user->id,
            'kode_transaksi' => Order::generateKode(),
            'total_harga' => $product->harga,
            'uang_dibayar' => $product->harga,
            'kembalian' => 0,
            'status' => $status,
            'tipe' => 'online',
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'nama_produk' => $product->nama_produk,
            'jumlah' => 1,
            'harga' => $product->harga,
            'harga_modal' => $product->harga_modal,
            'subtotal' => $product->harga,
        ]);

        return $order;
    }

    public function test_buyer_can_review_product_after_order_is_completed(): void
    {
        $user = User::factory()->create(['role' => 'pembeli']);
        $product = $this->createProduct();
        $order = $this->createOrderWithProduct($user, $product, 'selesai');

        Sanctum::actingAs($user);

        $response = $this->postJson("/api/products/{$product->id}/reviews", [
            'order_id' => $order->id,
            'rating' => 5,
            'review' => 'Produk bagus dan pengiriman cepat!',
        ]);

        $response->assertCreated()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.review.rating', 5)
            ->assertJsonPath('data.review.review', 'Produk bagus dan pengiriman cepat!')
            ->assertJsonPath('data.average_rating', 5)
            ->assertJsonPath('data.total_reviews', 1);

        $this->assertDatabaseHas('product_reviews', [
            'user_id' => $user->id,
            'product_id' => $product->id,
            'order_id' => $order->id,
            'rating' => 5,
        ]);
    }

    public function test_buyer_cannot_review_product_when_order_is_not_completed(): void
    {
        $user = User::factory()->create(['role' => 'pembeli']);
        $product = $this->createProduct();
        $order = $this->createOrderWithProduct($user, $product, 'pending');

        Sanctum::actingAs($user);

        $response = $this->postJson("/api/products/{$product->id}/reviews", [
            'order_id' => $order->id,
            'rating' => 4,
            'review' => 'Belum selesai',
        ]);

        $response->assertForbidden()
            ->assertJsonPath('status', 'error');
    }

    public function test_buyer_cannot_review_product_not_in_order(): void
    {
        $user = User::factory()->create(['role' => 'pembeli']);
        $boughtProduct = $this->createProduct('Pulpen');
        $otherProduct = $this->createProduct('Penghapus');
        $order = $this->createOrderWithProduct($user, $boughtProduct, 'selesai');

        Sanctum::actingAs($user);

        $response = $this->postJson("/api/products/{$otherProduct->id}/reviews", [
            'order_id' => $order->id,
            'rating' => 5,
            'review' => 'Tidak dibeli',
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('status', 'error');
    }

    public function test_buyer_cannot_submit_duplicate_review_for_same_order_and_product(): void
    {
        $user = User::factory()->create(['role' => 'pembeli']);
        $product = $this->createProduct();
        $order = $this->createOrderWithProduct($user, $product, 'selesai');

        ProductReview::create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'order_id' => $order->id,
            'rating' => 4,
            'review' => 'Bagus',
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson("/api/products/{$product->id}/reviews", [
            'order_id' => $order->id,
            'rating' => 5,
            'review' => 'Duplikat',
        ]);

        $response->assertStatus(409)
            ->assertJsonPath('status', 'error');
    }

    public function test_public_endpoints_return_product_reviews_and_summary(): void
    {
        $user1 = User::factory()->create(['role' => 'pembeli']);
        $user2 = User::factory()->create(['role' => 'pembeli']);
        $product = $this->createProduct();
        $order1 = $this->createOrderWithProduct($user1, $product, 'selesai');
        $order2 = $this->createOrderWithProduct($user2, $product, 'selesai');

        ProductReview::create([
            'user_id' => $user1->id,
            'product_id' => $product->id,
            'order_id' => $order1->id,
            'rating' => 5,
            'review' => 'Mantap',
        ]);

        ProductReview::create([
            'user_id' => $user2->id,
            'product_id' => $product->id,
            'order_id' => $order2->id,
            'rating' => 4,
            'review' => 'Oke',
        ]);

        $reviewsResponse = $this->getJson("/api/products/{$product->id}/reviews");
        $reviewsResponse->assertOk()
            ->assertJsonPath('data.average_rating', 4.5)
            ->assertJsonPath('data.total_reviews', 2)
            ->assertJsonPath('data.rating_breakdown.5', 1)
            ->assertJsonPath('data.rating_breakdown.4', 1);

        $productResponse = $this->getJson("/api/products/{$product->id}");
        $productResponse->assertOk()
            ->assertJsonPath('data.reviews_count', 2);
    }

    public function test_buyer_can_list_update_and_delete_own_review(): void
    {
        $user = User::factory()->create(['role' => 'pembeli']);
        $product = $this->createProduct();
        $order = $this->createOrderWithProduct($user, $product, 'selesai');

        $review = ProductReview::create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'order_id' => $order->id,
            'rating' => 3,
            'review' => 'Cukup',
        ]);

        Sanctum::actingAs($user);

        $this->getJson('/api/my-reviews')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->putJson("/api/reviews/{$review->id}", [
            'rating' => 5,
            'review' => 'Ternyata sangat bagus!',
        ])
            ->assertOk()
            ->assertJsonPath('data.rating', 5)
            ->assertJsonPath('data.review', 'Ternyata sangat bagus!');

        $this->deleteJson("/api/reviews/{$review->id}")
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseMissing('product_reviews', ['id' => $review->id]);
    }
}
