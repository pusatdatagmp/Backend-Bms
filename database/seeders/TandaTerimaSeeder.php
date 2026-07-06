<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\TransaksiPenjualan\TandaTerima;
use App\Models\TransaksiPenjualan\TandaTerimaItem;
use App\Models\MasterData\Sppg;
use App\Models\MasterData\Armada;
use App\Models\MasterData\Karyawan;
use App\Models\MasterData\Perusahaan;
use App\Models\TransaksiPenjualan\SuratJalan;
use Carbon\Carbon;
use Illuminate\Support\Str;

class TandaTerimaSeeder extends Seeder
{
    public function run(): void
    {
        $sppg = Sppg::first();
        $armada = Armada::first();
        $karyawan = Karyawan::first();
        $perusahaan = Perusahaan::first();
        $suratJalan = SuratJalan::first();

        if (
            !$sppg ||
            !$armada ||
            !$karyawan ||
            !$perusahaan ||
            !$suratJalan
        ) {
            $this->command->warn('Data master belum lengkap, seeder TandaTerima dilewati.');
            return;
        }

        for ($i = 1; $i <= 10; $i++) {

            $tandaTerima = TandaTerima::create([
                'nomor_tanda_terima' => 'TT/' . date('Y') . '/' . str_pad($i, 4, '0', STR_PAD_LEFT),
                'nomor_surat_jalan'  => $suratJalan->nomor_surat_jalan,
                'no_po'              => 'PO/' . strtoupper(Str::random(6)),
                'tanggal'           => Carbon::now()->subDays(rand(0, 30))->format('Y-m-d'),
                'sppg_id'           => $sppg->id,
                'armada_id'         => $armada->id,
                'akuntan_id'        => $karyawan->id,
                'driver_id'         => $karyawan->id,
                'perusahaan_id'     => $perusahaan->id,
                'status'            => rand(0, 1) ? 'draft' : 'selesai',
            ]);

            // Dummy items
            $items = [];

            for ($j = 1; $j <= rand(2, 5); $j++) {
                $items[] = [
                    'nama_barang' => 'Barang ' . $j,
                    'qty'         => rand(1, 20),
                    'satuan'      => 'pcs',
                    'keterangan'  => 'Item dummy ke-' . $j,
                ];
            }

            $tandaTerima->items()->createMany($items);
        }
    }
}
