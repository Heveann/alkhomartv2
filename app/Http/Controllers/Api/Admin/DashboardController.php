<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index()
    {
        $totalProduk = Product::count();
        $totalTransaksi = Order::where('status', 'selesai')->count();
        $totalPendapatan = Order::where('status', 'selesai')->sum('total_harga');

        $totalLaba = OrderItem::whereHas('order', function ($q) {
            $q->where('status', 'selesai');
        })->sum(DB::raw('(harga - harga_modal) * jumlah'));

        $recentOrders = Order::with('user')
            ->latest()
            ->take(5)
            ->get();

        $transaksiHariIni = Order::where('status', 'selesai')
            ->whereDate('created_at', today())
            ->count();

        $pendapatanHariIni = Order::where('status', 'selesai')
            ->whereDate('created_at', today())
            ->sum('total_harga');

        // Low stock products
        $lowStockProducts = Product::where('stok', '<=', 5)->get();

        return response()->json([
            'status' => 'success',
            'data' => [
                'total_produk' => $totalProduk,
                'total_transaksi' => $totalTransaksi,
                'total_pendapatan' => $totalPendapatan,
                'total_laba' => $totalLaba,
                'transaksi_hari_ini' => $transaksiHariIni,
                'pendapatan_hari_ini' => $pendapatanHariIni,
                'recent_orders' => $recentOrders,
                'low_stock_products' => $lowStockProducts,
            ]
        ]);
    }
}
