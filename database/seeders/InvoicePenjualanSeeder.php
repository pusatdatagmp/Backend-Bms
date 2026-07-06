<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\TransaksiPenjualan\InvoicePenjualan;
use App\Models\TransaksiPenjualan\Penjualan;
use App\Models\MasterData\Sppg;
use App\Models\MasterData\Karyawan;
use App\Models\MasterData\BankRekening;
use App\Models\MasterData\Perusahaan;
use Carbon\Carbon;

class InvoicePenjualanSeeder extends Seeder
{
    public function run(): void
    {
        $penjualan = Penjualan::first();
        $sppg = Sppg::first();
        $accounting = Karyawan::first();
        $bankRekening = BankRekening::first();
        $perusahaan = Perusahaan::first();

        dump([
            'penjualan' => $penjualan?->id,
            'sppg' => $sppg?->id,
            'accounting' => $accounting?->id,
            'bank_rekening' => $bankRekening?->id,
            'perusahaan' => $perusahaan?->id,
        ]);

        if (
            !$penjualan ||
            !$sppg ||
            !$accounting ||
            !$bankRekening ||
            !$perusahaan
        ) {
            $this->command->warn(
                'Data master belum lengkap. Seeder InvoicePenjualan dilewati.'
            );

            return;
        }

        for ($i = 1; $i <= 10; $i++) {
            InvoicePenjualan::create([
                'nomor_invoice' => 'INV-' . date('Ymd') . '-' . str_pad($i, 4, '0', STR_PAD_LEFT),

                'penjualan_id' => $penjualan->id,
                'sppg_id' => $sppg->id,
                'accounting_id' => $accounting->id,
                'bank_rekening_id' => $bankRekening->id,
                'perusahaan_id' => $perusahaan->id,

                'tanggal_invoice' => Carbon::now()->subDays(rand(0, 30)),

                'total_tagihan' => rand(
                    1000000,
                    50000000
                ),

                'status_pembayaran' => collect([
                    'Belum Dibayar',
                    'Sebagian',
                    'Lunas'
                ])->random(),

                'stock_deducted_at' => now(),
            ]);
        }
    }
}
