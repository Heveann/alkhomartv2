<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        // Get active products with stock > 0 if needed, or all. We return all for catalog.
        // Assuming products table has deleted_at or similar. If not, just all.
        $query = Product::with('category')
            ->withAvg('reviews', 'rating')
            ->withCount('reviews');
        
        // Optional category filter
        if ($request->has('category_id')) {
            // Assuming category_id exists from previous view of migration files
            $query->where('category_id', $request->category_id);
        }

        if ($request->has('search')) {
            $query->where('nama_produk', 'like', '%' . $request->search . '%');
        }

        $products = $query->orderBy('created_at', 'desc')->get();

        return response()->json([
            'status' => 'success',
            'data' => $products
        ]);
    }

    public function show($id)
    {
        $product = Product::with([
            'category',
            'reviews' => fn ($query) => $query->with('user:id,name')->latest(),
        ])
            ->withAvg('reviews', 'rating')
            ->withCount('reviews')
            ->find($id);

        if (!$product) {
            return response()->json([
                'status' => 'error',
                'message' => 'Produk tidak ditemukan'
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'data' => $product
        ]);
    }
}
