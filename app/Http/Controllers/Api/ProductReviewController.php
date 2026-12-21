<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductReview;
use Illuminate\Http\Request;

class ProductReviewController extends Controller
{
    public function index($productId)
    {
        $product = Product::find($productId);

        if (!$product) {
            return response()->json([
                'status' => 'error',
                'message' => 'Produk tidak ditemukan',
            ], 404);
        }

        $reviews = ProductReview::with('user:id,name')
            ->where('product_id', $product->id)
            ->latest()
            ->get();

        $totalReviews = $reviews->count();
        $averageRating = $totalReviews > 0 ? round($reviews->avg('rating'), 1) : 0;

        $breakdown = [];
        for ($star = 5; $star >= 1; $star--) {
            $breakdown[(string) $star] = $reviews->where('rating', $star)->count();
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'product_id' => $product->id,
                'average_rating' => $averageRating,
                'total_reviews' => $totalReviews,
                'rating_breakdown' => $breakdown,
                'reviews' => $reviews,
            ],
        ]);
    }

    public function store(Request $request, $productId)
    {
        $validated = $request->validate([
            'order_id' => 'required|integer|exists:orders,id',
            'rating' => 'required|integer|min:1|max:5',
            'review' => 'nullable|string|max:1000',
        ]);

        $product = Product::find($productId);

        if (!$product) {
            return response()->json([
                'status' => 'error',
                'message' => 'Produk tidak ditemukan',
            ], 404);
        }

        $userId = $request->user()->id;

        $order = Order::where('id', $validated['order_id'])
            ->where('user_id', $userId)
            ->first();

        if (!$order) {
            return response()->json([
                'status' => 'error',
                'message' => 'Pesanan tidak ditemukan',
            ], 404);
        }

        if ($order->status !== 'selesai') {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda hanya dapat memberi rating setelah pesanan selesai',
            ], 403);
        }

        $hasProductInOrder = $order->items()
            ->where('product_id', $product->id)
            ->exists();

        if (!$hasProductInOrder) {
            return response()->json([
                'status' => 'error',
                'message' => 'Produk tidak ditemukan dalam pesanan ini',
            ], 422);
        }

        $alreadyReviewed = ProductReview::where('user_id', $userId)
            ->where('product_id', $product->id)
            ->where('order_id', $order->id)
            ->exists();

        if ($alreadyReviewed) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda sudah memberikan ulasan untuk produk ini pada pesanan tersebut',
            ], 409);
        }

        $productReview = ProductReview::create([
            'user_id' => $userId,
            'product_id' => $product->id,
            'order_id' => $order->id,
            'rating' => $validated['rating'],
            'review' => $validated['review'] ?? null,
        ]);

        $productReview->load('user:id,name');

        return response()->json([
            'status' => 'success',
            'message' => 'Ulasan produk berhasil disimpan',
            'data' => [
                'review' => $productReview,
                'average_rating' => round((float) $product->reviews()->avg('rating'), 1),
                'total_reviews' => $product->reviews()->count(),
            ],
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'review' => 'nullable|string|max:1000',
        ]);

        $productReview = ProductReview::where('id', $id)
            ->where('user_id', $request->user()->id)
            ->first();

        if (!$productReview) {
            return response()->json([
                'status' => 'error',
                'message' => 'Ulasan tidak ditemukan',
            ], 404);
        }

        $productReview->update([
            'rating' => $validated['rating'],
            'review' => $validated['review'] ?? null,
        ]);

        $productReview->load('user:id,name');

        return response()->json([
            'status' => 'success',
            'message' => 'Ulasan produk berhasil diperbarui',
            'data' => $productReview,
        ]);
    }

    public function destroy(Request $request, $id)
    {
        $productReview = ProductReview::where('id', $id)
            ->where('user_id', $request->user()->id)
            ->first();

        if (!$productReview) {
            return response()->json([
                'status' => 'error',
                'message' => 'Ulasan tidak ditemukan',
            ], 404);
        }

        $productReview->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Ulasan produk berhasil dihapus',
        ]);
    }

    public function myReviews(Request $request)
    {
        $reviews = ProductReview::with([
            'product:id,nama_produk,gambar,harga',
            'order:id,kode_transaksi,status',
        ])
            ->where('user_id', $request->user()->id)
            ->latest()
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $reviews,
        ]);
    }
}
