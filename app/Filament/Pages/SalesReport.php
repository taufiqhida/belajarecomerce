<?php

namespace App\Filament\Pages;

use App\Models\AdminUser;
use App\Support\SalesReportQuery;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SalesReport extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-chart-bar-square';
    protected static string $view = 'filament.pages.sales-report';
    protected static ?string $navigationLabel = 'Laporan Penjualan';
    protected static ?string $title = 'Laporan Penjualan';
    protected static ?string $navigationGroup = 'Toko';
    protected static ?int $navigationSort = 5;

    public string $from = '';
    public string $to = '';

    public function mount(): void
    {
        $this->from = $this->from ?: now()->startOfMonth()->toDateString();
        $this->to = $this->to ?: now()->toDateString();
    }

    public function getReportProperty(): SalesReportQuery
    {
        $from = Carbon::parse($this->from ?: now()->startOfMonth());
        $to = Carbon::parse($this->to ?: now());

        // Kalau tanggal terbalik, ditukar supaya rentang tetap masuk akal
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        return new SalesReportQuery($from, $to);
    }

    public function export(): StreamedResponse
    {
        $report = $this->report;
        $name = 'laporan-penjualan-' . $report->from()->toDateString() . '-sd-' . $report->to()->toDateString() . '.csv';

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            // BOM UTF-8 supaya huruf dan karakter Indonesia terbaca benar di Excel
            fwrite($out, "\xEF\xBB\xBF");
            // Pemisah ";" karena Excel versi Indonesia memakai ";" sebagai pemisah kolom
            fputcsv($out, ['Kode', 'Tanggal', 'Pelanggan', 'Metode bayar', 'Status', 'Subtotal', 'Ongkir', 'Diskon', 'Total'], ';');
            foreach ($report->exportRows() as $row) {
                fputcsv($out, $row, ';');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public static function canAccess(): bool
    {
        $admin = auth('admin')->user();
        return $admin instanceof AdminUser && $admin->hasPermission('manage_orders');
    }
}
