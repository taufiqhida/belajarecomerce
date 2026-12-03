<?php

namespace App\Support;

use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Perhitungan laporan penjualan untuk rentang tanggal tertentu.
 * Pesanan "terjual" = pesanan yang sudah dikonfirmasi bayarnya (bukan pending/cancelled).
 */
class SalesReportQuery
{
    public const PAID_STATUSES = ['confirmed', 'processing', 'shipped', 'completed'];

    public function __construct(
        private readonly Carbon $from,
        private readonly Carbon $to,
    ) {
    }

    public function from(): Carbon
    {
        return $this->from;
    }

    public function to(): Carbon
    {
        return $this->to;
    }

    /** Pesanan dalam rentang tanggal, berdasarkan waktu pesan. */
    private function inRange(Builder $query): Builder
    {
        return $query->whereBetween('ordered_at', [
            $this->from->copy()->startOfDay(),
            $this->to->copy()->endOfDay(),
        ]);
    }

    private function paid(Builder $query): Builder
    {
        return $this->inRange($query)->whereIn('status', self::PAID_STATUSES);
    }

    public function summary(): array
    {
        $paid = $this->paid(Order::query());
        $orderCount = (clone $paid)->count();
        $revenue = (float) (clone $paid)->sum('total');

        $kg = (float) OrderItem::query()
            ->whereHas('order', fn (Builder $q) => $this->paid($q))
            ->sum('weight_kg');

        return [
            'revenue' => $revenue,
            'orders' => $orderCount,
            'average' => $orderCount > 0 ? $revenue / $orderCount : 0,
            'kg' => $kg,
            'cancelled' => $this->inRange(Order::query())->where('status', 'cancelled')->count(),
        ];
    }

    /** Pendapatan per hari, hanya hari yang punya pesanan. */
    public function daily(): Collection
    {
        return $this->paid(Order::query())
            ->selectRaw('DATE(ordered_at) as tanggal, COUNT(*) as jumlah, SUM(total) as pendapatan')
            ->groupBy('tanggal')
            ->orderBy('tanggal')
            ->get();
    }

    /** Produk terlaris berdasarkan omzet. Dikelompokkan dari nama snapshot agar produk yang dihapus tetap tercatat. */
    public function topProducts(int $limit = 10): Collection
    {
        return OrderItem::query()
            ->whereHas('order', fn (Builder $q) => $this->paid($q))
            ->selectRaw('product_name, SUM(weight_kg) as kg, SUM(subtotal) as omzet')
            ->groupBy('product_name')
            ->orderByDesc('omzet')
            ->limit($limit)
            ->get();
    }

    /** Pembagian pendapatan per metode pembayaran. */
    public function byPaymentMethod(): Collection
    {
        return $this->paid(Order::query())
            ->with('paymentMethod:id,name')
            ->selectRaw('payment_method_id, COUNT(*) as jumlah, SUM(total) as pendapatan')
            ->groupBy('payment_method_id')
            ->get();
    }

    /** Baris untuk ekspor CSV, dibaca bertahap agar hemat memori. */
    public function exportRows(): \Generator
    {
        $orders = $this->paid(Order::query())
            ->with('paymentMethod:id,name')
            ->orderBy('ordered_at')
            ->cursor();

        foreach ($orders as $order) {
            yield [
                $order->order_code,
                $order->ordered_at->format('d/m/Y H:i'),
                $order->customer_name,
                $order->paymentMethod?->name ?? '-',
                $order->status_label,
                (float) $order->subtotal,
                (float) $order->shipping_fee,
                (float) $order->discount_amount,
                (float) $order->total,
            ];
        }
    }
}
