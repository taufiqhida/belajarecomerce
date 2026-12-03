<x-filament-panels::page>
    <style>
        .sr-card { background: white; border: 1px solid #e5e7eb; border-radius: 12px; padding: 1.25rem 1.5rem; margin-bottom: 1rem; }
        .sr-filter { display: flex; flex-wrap: wrap; gap: .75rem; align-items: flex-end; justify-content: space-between; }
        .sr-filter-fields { display: flex; flex-wrap: wrap; gap: .75rem; align-items: flex-end; }
        .sr-field label { display: block; font-size: .72rem; font-weight: 700; color: #6b7280; text-transform: uppercase; letter-spacing: .05em; margin-bottom: .35rem; }
        .sr-field input { border: 1px solid #d1d5db; border-radius: 8px; padding: .5rem .75rem; font-size: .9rem; }
        .sr-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 1rem; margin-bottom: 1rem; }
        .sr-stat-label { font-size: .75rem; color: #6b7280; text-transform: uppercase; letter-spacing: .04em; }
        .sr-stat-value { font-size: 1.35rem; font-weight: 700; margin-top: .25rem; }
        .sr-stat-sub { font-size: .8rem; color: #6b7280; margin-top: .15rem; }
        .sr-title { font-size: 1rem; font-weight: 700; margin: 0 0 .75rem; }
        .sr-table { width: 100%; border-collapse: collapse; font-size: .9rem; }
        .sr-table th { text-align: left; font-size: .72rem; text-transform: uppercase; letter-spacing: .04em; color: #6b7280; border-bottom: 1px solid #e5e7eb; padding: .5rem .25rem; }
        .sr-table td { border-bottom: 1px solid #f3f4f6; padding: .55rem .25rem; }
        .sr-table .num { text-align: right; white-space: nowrap; }
        .sr-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
        @media (max-width: 760px) { .sr-grid-2 { grid-template-columns: 1fr; } }
        .sr-empty { color: #6b7280; font-size: .9rem; padding: .5rem 0; }
    </style>

    @php
        $r = $this->report;
        $s = $r->summary();
        $rupiah = fn ($n) => 'Rp ' . number_format($n, 0, ',', '.');
        $daily = $r->daily();
        $top = $r->topProducts();
        $payments = $r->byPaymentMethod();
    @endphp

    <div class="sr-card">
        <div class="sr-filter">
            <div class="sr-filter-fields">
                <div class="sr-field">
                    <label for="sr-from">Dari tanggal</label>
                    <input id="sr-from" type="date" wire:model.live="from">
                </div>
                <div class="sr-field">
                    <label for="sr-to">Sampai tanggal</label>
                    <input id="sr-to" type="date" wire:model.live="to">
                </div>
            </div>
            <x-filament::button wire:click="export" icon="heroicon-m-arrow-down-tray" color="success">
                Unduh CSV
            </x-filament::button>
        </div>
        <p class="sr-stat-sub" style="margin-top:.75rem">
            Periode {{ $r->from()->translatedFormat('d M Y') }} sampai {{ $r->to()->translatedFormat('d M Y') }}.
            Pendapatan dihitung dari pesanan yang sudah dikonfirmasi bayarnya.
        </p>
    </div>

    <div class="sr-stats">
        <div class="sr-card" style="margin:0">
            <div class="sr-stat-label">Pendapatan</div>
            <div class="sr-stat-value">{{ $rupiah($s['revenue']) }}</div>
        </div>
        <div class="sr-card" style="margin:0">
            <div class="sr-stat-label">Pesanan terjual</div>
            <div class="sr-stat-value">{{ number_format($s['orders']) }}</div>
            <div class="sr-stat-sub">{{ number_format($s['cancelled']) }} pesanan dibatalkan</div>
        </div>
        <div class="sr-card" style="margin:0">
            <div class="sr-stat-label">Rata-rata per pesanan</div>
            <div class="sr-stat-value">{{ $rupiah($s['average']) }}</div>
        </div>
        <div class="sr-card" style="margin:0">
            <div class="sr-stat-label">Ikan terjual</div>
            <div class="sr-stat-value">{{ number_format($s['kg'], 2, ',', '.') }} kg</div>
        </div>
    </div>

    <div class="sr-grid-2">
        <div class="sr-card">
            <h3 class="sr-title">Pendapatan per hari</h3>
            @if ($daily->isEmpty())
                <p class="sr-empty">Belum ada penjualan pada periode ini.</p>
            @else
                <table class="sr-table">
                    <thead>
                        <tr><th>Tanggal</th><th class="num">Pesanan</th><th class="num">Pendapatan</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($daily as $row)
                            <tr>
                                <td>{{ \Illuminate\Support\Carbon::parse($row->tanggal)->translatedFormat('D, d M Y') }}</td>
                                <td class="num">{{ number_format($row->jumlah) }}</td>
                                <td class="num">{{ $rupiah((float) $row->pendapatan) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        <div class="sr-card">
            <h3 class="sr-title">Pembayaran</h3>
            @if ($payments->isEmpty())
                <p class="sr-empty">Belum ada pembayaran pada periode ini.</p>
            @else
                <table class="sr-table">
                    <thead>
                        <tr><th>Metode</th><th class="num">Pesanan</th><th class="num">Pendapatan</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($payments as $row)
                            <tr>
                                <td>{{ $row->paymentMethod?->name ?? 'Dihapus' }}</td>
                                <td class="num">{{ number_format($row->jumlah) }}</td>
                                <td class="num">{{ $rupiah((float) $row->pendapatan) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>

    <div class="sr-card">
        <h3 class="sr-title">Produk terlaris (berdasarkan omzet)</h3>
        @if ($top->isEmpty())
            <p class="sr-empty">Belum ada produk terjual pada periode ini.</p>
        @else
            <table class="sr-table">
                <thead>
                    <tr><th>#</th><th>Produk</th><th class="num">Terjual (kg)</th><th class="num">Omzet</th></tr>
                </thead>
                <tbody>
                    @foreach ($top as $i => $row)
                        <tr>
                            <td>{{ $i + 1 }}</td>
                            <td>{{ $row->product_name }}</td>
                            <td class="num">{{ number_format($row->kg, 2, ',', '.') }}</td>
                            <td class="num">{{ $rupiah($row->omzet) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</x-filament-panels::page>
