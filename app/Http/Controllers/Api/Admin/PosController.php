<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PosController extends Controller
{
    public function store(Request $request)
    {
        $request->validate([
            'items' => 'required|array',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1',
            'uang_dibayar' => 'nullable|numeric|min:0',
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

            $uangDibayar = $request->input('uang_dibayar');
            if ($uangDibayar === null || trim($uangDibayar) === '') {
                $uangDibayar = $totalHarga;
            } else {
                $uangDibayar = (float)$uangDibayar;
            }

            if ($uangDibayar < $totalHarga) {
                throw new \Exception("Uang dibayar kurang dari total belanja.");
            }
            
            $kembalian = $uangDibayar - $totalHarga;

            // Generate a unique transaction code
            $kodeTransaksi = 'POS-' . date('Ymd') . '-' . strtoupper(Str::random(5));

            $order = Order::create([
                'user_id' => $request->user()->id, // Admin id
                'kode_transaksi' => $kodeTransaksi,
                'total_harga' => $totalHarga,
                'uang_dibayar' => $uangDibayar,
                'kembalian' => $kembalian,
                'status' => 'selesai',
                'tipe' => 'kasir'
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

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'Transaksi POS berhasil disimpan',
                'data' => [
                    'order' => $order,
                    'kembalian' => $kembalian,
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
}
