<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\UserNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        $query = Order::with('user', 'items.product')->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('tipe')) {
            $query->where('tipe', $request->tipe);
        }

        $orders = $query->get();

        return response()->json([
            'status' => 'success',
            'data' => $orders
        ]);
    }

    public function show($id)
    {
        $order = Order::with('user', 'items.product')->findOrFail($id);

        return response()->json([
            'status' => 'success',
            'data' => $order
        ]);
    }

    public function updateStatus(Request $request, $id)
    {
        $order = Order::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'status' => 'required|in:pending,selesai,dibatalkan'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validasi gagal',
                'errors' => $validator->errors()
            ], 422);
        }

        $order->update(['status' => $request->status]);

        if ($order->user_id && $order->tipe === 'online') {
            $kode = $order->kode_transaksi ?? ('#' . $order->id);
            [$title, $message, $type] = match ($request->status) {
                'selesai' => [
                    "Pesanan {$kode} Selesai",
                    'Terima kasih telah berbelanja di Koperasi Sekolah Alkhomart.',
                    'order_done',
                ],
                'dibatalkan' => [
                    "Pesanan {$kode} Dibatalkan",
                    'Pesanan Anda dibatalkan oleh admin koperasi. Silakan hubungi petugas jika ada pertanyaan.',
                    'order_cancelled',
                ],
                default => [
                    "Status Pesanan {$kode} Diperbarui",
                    "Status pesanan Anda sekarang: {$request->status}.",
                    'order_pending',
                ],
            };

            UserNotification::create([
                'user_id' => $order->user_id,
                'order_id' => $order->id,
                'title' => $title,
                'message' => $message,
                'type' => $type,
            ]);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Status pesanan berhasil diperbarui',
            'data' => $order->fresh()
        ]);
    }
}
