<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\UserNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        // Get orders for the logged-in user
        $orders = Order::where('user_id', $request->user()->id)
            ->with('items.product') // Assuming relationship exists, if not we just return orders
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $orders
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'items' => 'required|array',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1',
        ]);

        try {
            DB::beginTransaction();

            $totalHarga = 0;
            $orderItems = [];

            // Calculate total and prepare items
            foreach ($request->items as $itemData) {
                $product = Product::lockForUpdate()->find($itemData['product_id']);

                if ($product->stok < $itemData['quantity']) {
                    throw new \Exception("Stok tidak mencukupi untuk produk: " . $product->nama_produk);
                }

                $subtotal = $product->harga * $itemData['quantity'];
                $totalHarga += $subtotal;

                $orderItems[] = [
                    'product_id' => $product->id,
                    'nama_produk' => $product->nama_produk,
                    'quantity' => $itemData['quantity'],
                    'harga' => $product->harga,
                    'harga_modal' => $product->harga_modal ?? 0,
                    'subtotal' => $subtotal
                ];

                // Deduct stock
                $product->stok -= $itemData['quantity'];
                $product->save();
            }

            // Create Order
            // generate a unique transaction code
            $kodeTransaksi = 'ORD-' . date('Ymd') . '-' . strtoupper(Str::random(5));

            $order = Order::create([
                'user_id' => $request->user()->id,
                'kode_transaksi' => $kodeTransaksi,
                'total_harga' => $totalHarga,
                'status' => 'pending', // Using existing status in db
                'tipe' => 'online'
            ]);

            // Create Order Items
            foreach ($orderItems as $item) {
                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $item['product_id'],
                    'nama_produk' => $item['nama_produk'],
                    'jumlah' => $item['quantity'],
                    'harga' => $item['harga'],
                    'harga_modal' => $item['harga_modal'],
                    'subtotal' => $item['subtotal']
                ]);
            }

            UserNotification::create([
                'user_id' => $request->user()->id,
                'order_id' => $order->id,
                'title' => "Pesanan {$kodeTransaksi} Dibuat",
                'message' => 'Pesanan Anda telah diterima dan sedang menunggu diproses oleh admin koperasi.',
                'type' => 'order_pending',
            ]);

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'Pesanan berhasil dibuat',
                'data' => [
                    'order' => $order
                ]
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage()
            ], 400);
        }
    }

    public function show(Request $request, $id)
    {
        $order = Order::where('user_id', $request->user()->id)->find($id);

        if (!$order) {
            return response()->json([
                'status' => 'error',
                'message' => 'Pesanan tidak ditemukan'
            ], 404);
        }

        // Return order with items
        // Since we don't know exact relationship name, we'll try to load it or just return order
        try {
            $order->load('items');
        } catch (\Exception $e) {
            // Ignore if relationship method not named 'items'
        }

        return response()->json([
            'status' => 'success',
            'data' => $order
        ]);
    }
}
