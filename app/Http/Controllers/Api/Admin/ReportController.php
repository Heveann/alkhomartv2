<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    public function index(Request $request)
    {
        $period = $request->input('period', 'weekly');
        $now = Carbon::now();

        switch ($period) {
            case 'daily':
                $startDate = $now->copy()->startOfDay();
                $endDate = $now->copy()->endOfDay();
                break;
            case 'monthly':
                $startDate = $now->copy()->startOfMonth();
                $endDate = $now->copy()->endOfMonth();
                break;
            case 'custom':
                $startDate = $request->filled('start_date')
                    ? Carbon::parse($request->start_date)->startOfDay()
                    : $now->copy()->subDays(6)->startOfDay();
                $endDate = $request->filled('end_date')
                    ? Carbon::parse($request->end_date)->endOfDay()
                    : $now->copy()->endOfDay();
                break;
            case 'weekly':
            default:
                $startDate = $now->copy()->subDays(6)->startOfDay();
                $endDate = $now->copy()->endOfDay();
                break;
        }

        $completedOrdersQuery = Order::where('status', 'selesai')
            ->whereBetween('created_at', [$startDate, $endDate]);

        $totalOmzet = (float) (clone $completedOrdersQuery)->sum('total_harga');
        $totalTransaksi = (int) (clone $completedOrdersQuery)->count();
        $onlineOmzet = (float) (clone $completedOrdersQuery)->where('tipe', 'online')->sum('total_harga');
        $posOmzet = (float) (clone $completedOrdersQuery)->where('tipe', 'kasir')->sum('total_harga');

        $itemsQuery = OrderItem::whereHas('order', function ($q) use ($startDate, $endDate) {
            $q->where('status', 'selesai')
              ->whereBetween('created_at', [$startDate, $endDate]);
        });

        $totalLaba = (float) (clone $itemsQuery)->sum(DB::raw('(harga - harga_modal) * jumlah'));
        $totalItemTerjual = (int) (clone $itemsQuery)->sum('jumlah');

        // Top products
        $topProducts = (clone $itemsQuery)
            ->select(
                'nama_produk',
                DB::raw('SUM(jumlah) as qty'),
                DB::raw('SUM(subtotal) as omzet'),
                DB::raw('SUM((harga - harga_modal) * jumlah) as laba')
            )
            ->groupBy('nama_produk')
            ->orderByDesc('qty')
            ->take(10)
            ->get()
            ->map(function ($row) {
                return [
                    'nama_produk' => $row->nama_produk,
                    'qty' => (int) $row->qty,
                    'omzet' => (float) $row->omzet,
                    'laba' => (float) $row->laba,
                ];
            });

        // Chart data grouped by date (or hour for daily)
        $chart = $this->buildChartData($period, $startDate, $endDate);

        return response()->json([
            'status' => 'success',
            'data' => [
                'period' => $period,
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
                'total_omzet' => $totalOmzet,
                'total_laba' => $totalLaba,
                'total_transaksi' => $totalTransaksi,
                'total_item_terjual' => $totalItemTerjual,
                'online_omzet' => $onlineOmzet,
                'pos_omzet' => $posOmzet,
                'chart' => $chart,
                'top_products' => $topProducts,
            ],
        ]);
    }

    private function buildChartData(string $period, Carbon $startDate, Carbon $endDate): array
    {
        if ($period === 'daily') {
            $rows = Order::where('status', 'selesai')
                ->whereBetween('created_at', [$startDate, $endDate])
                ->select(
                    DB::raw('HOUR(created_at) as bucket'),
                    DB::raw('SUM(total_harga) as omzet')
                )
                ->groupBy('bucket')
                ->orderBy('bucket')
                ->get();

            return $rows->map(fn ($r) => [
                'label' => str_pad((string) $r->bucket, 2, '0', STR_PAD_LEFT) . ':00',
                'omzet' => (float) $r->omzet,
            ])->values()->all();
        }

        $rows = Order::where('status', 'selesai')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->select(
                DB::raw('DATE(created_at) as tanggal'),
                DB::raw('SUM(total_harga) as omzet')
            )
            ->groupBy('tanggal')
            ->orderBy('tanggal')
            ->get()
            ->keyBy('tanggal');

        $chart = [];
        $daysDiff = $startDate->diffInDays($endDate);

        if ($daysDiff <= 7) {
            $cursor = $startDate->copy();
            $dayNames = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
            while ($cursor->lte($endDate)) {
                $key = $cursor->toDateString();
                $chart[] = [
                    'label' => $dayNames[$cursor->dayOfWeek],
                    'omzet' => isset($rows[$key]) ? (float) $rows[$key]->omzet : 0.0,
                ];
                $cursor->addDay();
            }
        } else {
            // Group into up to 4-5 buckets so bar chart stays clean on mobile
            $allDates = [];
            $cursor = $startDate->copy();
            while ($cursor->lte($endDate)) {
                $key = $cursor->toDateString();
                $allDates[] = [
                    'date' => $cursor->copy(),
                    'omzet' => isset($rows[$key]) ? (float) $rows[$key]->omzet : 0.0,
                ];
                $cursor->addDay();
            }

            $bucketSize = max(1, (int) ceil(count($allDates) / 5));
            foreach (array_chunk($allDates, $bucketSize) as $idx => $chunk) {
                $sum = array_sum(array_column($chunk, 'omzet'));
                $firstDate = $chunk[0]['date']->format('d/m');
                $chart[] = [
                    'label' => $period === 'monthly' ? 'Mgg ' . ($idx + 1) : $firstDate,
                    'omzet' => (float) $sum,
                ];
            }
        }

        return $chart;
    }
}
