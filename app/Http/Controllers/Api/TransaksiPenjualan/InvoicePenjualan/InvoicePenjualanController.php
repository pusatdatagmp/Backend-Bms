<?php

namespace App\Http\Controllers\Api\TransaksiPenjualan\InvoicePenjualan;

use App\Http\Controllers\Controller;
use App\Models\MasterData\BankRekening;
use App\Models\MasterData\Perusahaan;
use App\Models\MasterData\Sppg;
use App\Models\TransaksiPembelian\OrderPenawaranItem;
use App\Models\TransaksiPenjualan\InvoicePenjualan;
use App\Models\TransaksiPenjualan\Penjualan;
use App\Models\TransaksiPenjualan\PenjualanItem;
use App\Models\TransaksiPenjualan\TandaTerima;
use App\Models\WarehouseSystem\WarehouseStokBasah;
use App\Models\WarehouseSystem\WarehouseStokKering;
use App\Support\CacheInvalidation;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Models\MasterData\TemplateSurat;
use PhpOffice\PhpWord\TemplateProcessor;
use Illuminate\Support\Facades\File;
use Barryvdh\DomPDF\Facade\Pdf;

class InvoicePenjualanController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string'],
            'sort_field' => ['nullable', Rule::in(['id', 'nomor_invoice', 'tanggal_invoice', 'total_tagihan', 'status_pembayaran'])],
            'sort_order' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $search = isset($filters['search']) ? mb_strtolower(trim($filters['search'])) : null;
        $sortField = $filters['sort_field'] ?? 'tanggal_invoice';
        $sortOrder = $filters['sort_order'] ?? 'desc';
        $perPage = $filters['per_page'] ?? 10;

        $records = InvoicePenjualan::query()
            ->with([
                'penjualan:id,kode_penjualan,tanggal',
                'sppg:id,nama_sppg,alamat,no_penanggungjawab',
                'accounting:id,nama,jabatan,status',
                'bankRekening:id,nama_bank,no_rek,atas_nama,cabang',
                'perusahaan:id,nama_perusahaan,alamat,nama_pic,tema_invoice,logo_path',
            ])
            ->when($search, function ($query, string $keyword): void {
                $query->where(function ($subQuery) use ($keyword): void {
                    $subQuery
                        ->whereRaw('LOWER(CAST(id AS TEXT)) LIKE ?', ['%' . $keyword . '%'])
                        ->orWhereRaw('LOWER(nomor_invoice) LIKE ?', ['%' . $keyword . '%'])
                        ->orWhereRaw('LOWER(CAST(tanggal_invoice AS TEXT)) LIKE ?', ['%' . $keyword . '%'])
                        ->orWhereRaw('LOWER(CAST(total_tagihan AS TEXT)) LIKE ?', ['%' . $keyword . '%'])
                        ->orWhereRaw('LOWER(status_pembayaran) LIKE ?', ['%' . $keyword . '%'])
                        ->orWhereExists(function ($existsQuery) use ($keyword): void {
                            $existsQuery
                                ->select(DB::raw(1))
                                ->from('tanda_terima')
                                ->join('penjualan as invoice_search_penjualan', 'invoice_search_penjualan.id', '=', 'invoice_penjualan.penjualan_id')
                                ->whereColumn('tanda_terima.sppg_id', 'invoice_penjualan.sppg_id')
                                ->whereColumn('tanda_terima.tanggal', 'invoice_search_penjualan.tanggal')
                                ->whereRaw('LOWER(tanda_terima.no_po) LIKE ?', ['%' . $keyword . '%']);
                        })
                        ->orWhereHas('penjualan', function ($penjualanQuery) use ($keyword): void {
                            $penjualanQuery->where(function ($penjualanSubQuery) use ($keyword): void {
                                $penjualanSubQuery
                                    ->whereRaw('LOWER(kode_penjualan) LIKE ?', ['%' . $keyword . '%'])
                                    ->orWhereRaw('LOWER(CAST(tanggal AS TEXT)) LIKE ?', ['%' . $keyword . '%']);
                            });
                        })
                        ->orWhereHas('bankRekening', function ($bankQuery) use ($keyword): void {
                            $bankQuery->where(function ($bankSubQuery) use ($keyword): void {
                                $bankSubQuery
                                    ->whereRaw('LOWER(nama_bank) LIKE ?', ['%' . $keyword . '%'])
                                    ->orWhereRaw('LOWER(no_rek) LIKE ?', ['%' . $keyword . '%'])
                                    ->orWhereRaw('LOWER(atas_nama) LIKE ?', ['%' . $keyword . '%'])
                                    ->orWhereRaw('LOWER(cabang) LIKE ?', ['%' . $keyword . '%']);
                            });
                        })
                        ->orWhereHas('perusahaan', function ($perusahaanQuery) use ($keyword): void {
                            $perusahaanQuery->where(function ($perusahaanSubQuery) use ($keyword): void {
                                $perusahaanSubQuery
                                    ->whereRaw('LOWER(nama_perusahaan) LIKE ?', ['%' . $keyword . '%'])
                                    ->orWhereRaw('LOWER(alamat) LIKE ?', ['%' . $keyword . '%'])
                                    ->orWhereRaw('LOWER(nama_pic) LIKE ?', ['%' . $keyword . '%'])
                                    ->orWhereRaw('LOWER(tema_invoice) LIKE ?', ['%' . $keyword . '%']);
                            });
                        })
                        ->orWhereHas('sppg', function ($sppgQuery) use ($keyword): void {
                            $sppgQuery->where(function ($sppgSubQuery) use ($keyword): void {
                                $sppgSubQuery
                                    ->whereRaw('LOWER(nama_sppg) LIKE ?', ['%' . $keyword . '%'])
                                    ->orWhereRaw('LOWER(alamat) LIKE ?', ['%' . $keyword . '%'])
                                    ->orWhereRaw('LOWER(no_penanggungjawab) LIKE ?', ['%' . $keyword . '%']);
                            });
                        });
                });
            })
            ->orderBy($sortField, $sortOrder)
            ->paginate($perPage)
            ->withQueryString();

        $records->setCollection(
            $records->getCollection()->map(
                fn(InvoicePenjualan $invoicePenjualan): array => $this->serializeInvoice($invoicePenjualan)
            )
        );

        return response()->json([
            'message' => 'Data invoice penjualan berhasil diambil.',
            'data' => $records->items(),
            'meta' => [
                'current_page' => $records->currentPage(),
                'last_page' => $records->lastPage(),
                'per_page' => $records->perPage(),
                'total' => $records->total(),
                'from' => $records->firstItem(),
                'to' => $records->lastItem(),
            ],
        ]);
    }

    public function opsiSppgByTanggalKirim(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'tanggal_kirim' => ['required', 'date'],
        ]);

        $options = TandaTerima::query()
            ->with('sppg:id,nama_sppg,alamat,no_penanggungjawab')
            ->whereDate('tanggal', $filters['tanggal_kirim'])
            ->whereNotNull('sppg_id')
            ->orderBy('id')
            ->get()
            ->filter(fn(TandaTerima $tandaTerima): bool => $tandaTerima->sppg !== null)
            ->unique('sppg_id')
            ->map(function (TandaTerima $tandaTerima): array {
                $sppg = $tandaTerima->sppg;

                return [
                    'sppg_id' => $tandaTerima->sppg_id,
                    'nama_sppg' => $sppg?->nama_sppg,
                    'no_po' => $tandaTerima->no_po,
                    'alamat' => $sppg?->alamat,
                    'no_hp' => $sppg?->no_penanggungjawab,
                ];
            })
            ->values();

        return response()->json([
            'message' => 'Opsi SPPG invoice berhasil diambil.',
            'data' => $options,
        ]);
    }

    public function opsiBankRekening(): JsonResponse
    {
        $options = BankRekening::query()
            ->orderBy('nama_bank')
            ->orderBy('atas_nama')
            ->get(['id', 'nama_bank', 'no_rek', 'atas_nama', 'cabang']);

        return response()->json([
            'message' => 'Opsi bank dan rekening invoice berhasil diambil.',
            'data' => $options,
        ]);
    }

    public function opsiPerusahaan(): JsonResponse
    {
        $options = Perusahaan::query()
            ->orderBy('nama_perusahaan')
            ->get(['id', 'nama_perusahaan', 'alamat', 'nama_pic', 'tema_invoice', 'logo_path']);

        return response()->json([
            'message' => 'Opsi perusahaan invoice berhasil diambil.',
            'data' => $options,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $payload = $this->validatePayload($request);
        $record = DB::transaction(function () use ($payload): InvoicePenjualan {
            $record = InvoicePenjualan::query()->create($payload);
            $this->deductStockForInvoice($record);

            return $record;
        });

        CacheInvalidation::flushDashboardSummary();
        CacheInvalidation::flushLabaRugiTransaksional();
        CacheInvalidation::flushStockCaches();

        return response()->json([
            'message' => 'Invoice penjualan berhasil ditambahkan.',
            'data' => $this->serializeInvoice(
                $record->fresh([
                    'penjualan:id,kode_penjualan,tanggal',
                    'sppg:id,nama_sppg,alamat,no_penanggungjawab',
                    'accounting:id,nama,jabatan,status',
                    'bankRekening:id,nama_bank,no_rek,atas_nama,cabang',
                    'perusahaan:id,nama_perusahaan,alamat,nama_pic,tema_invoice,logo_path',
                ])
            ),
        ], 201);
    }

    public function show(InvoicePenjualan $invoicePenjualan): JsonResponse
    {
        $invoicePenjualan->load([
            'penjualan:id,kode_penjualan,tanggal,total_harga,status',
            'sppg:id,nama_sppg,alamat,no_penanggungjawab',
            'accounting:id,nama,jabatan,status',
            'bankRekening:id,nama_bank,no_rek,atas_nama,cabang',
            'perusahaan:id,nama_perusahaan,alamat,nama_pic,tema_invoice,logo_path',
        ]);

        return response()->json([
            'message' => 'Detail invoice penjualan berhasil diambil.',
            'data' => $this->serializeInvoice($invoicePenjualan, true),
        ]);
    }

    public function update(Request $request, InvoicePenjualan $invoicePenjualan): JsonResponse
    {
        $payload = $this->validatePayload($request, $invoicePenjualan);
        $updatedInvoice = DB::transaction(function () use ($invoicePenjualan, $payload): InvoicePenjualan {
            $this->restoreStockForInvoice($invoicePenjualan);
            $invoicePenjualan->update($payload);

            $freshInvoice = $invoicePenjualan->fresh(['penjualan', 'sppg']);
            $this->deductStockForInvoice($freshInvoice);

            return $freshInvoice;
        });

        CacheInvalidation::flushDashboardSummary();
        CacheInvalidation::flushLabaRugiTransaksional();
        CacheInvalidation::flushStockCaches();

        return response()->json([
            'message' => 'Invoice penjualan berhasil diperbarui.',
            'data' => $this->serializeInvoice(
                $updatedInvoice->fresh([
                    'penjualan:id,kode_penjualan,tanggal',
                    'sppg:id,nama_sppg,alamat,no_penanggungjawab',
                    'accounting:id,nama,jabatan,status',
                    'bankRekening:id,nama_bank,no_rek,atas_nama,cabang',
                    'perusahaan:id,nama_perusahaan,alamat,nama_pic,tema_invoice,logo_path',
                ])
            ),
        ]);
    }

    public function destroy(InvoicePenjualan $invoicePenjualan): JsonResponse
    {
        DB::transaction(function () use ($invoicePenjualan): void {
            $this->restoreStockForInvoice($invoicePenjualan);
            $invoicePenjualan->delete();
        });

        CacheInvalidation::flushDashboardSummary();
        CacheInvalidation::flushLabaRugiTransaksional();
        CacheInvalidation::flushStockCaches();

        return response()->json([
            'message' => 'Invoice penjualan berhasil dihapus.',
        ]);
    }

    private function validatePayload(Request $request, ?InvoicePenjualan $invoicePenjualan = null): array
    {
        $payload = $request->validate([
            'nomor_invoice' => [
                'required',
                'string',
                'max:50',
                Rule::unique('invoice_penjualan', 'nomor_invoice')->ignore($invoicePenjualan?->id),
            ],
            'tanggal_kirim' => ['required', 'date'],
            'sppg_id' => ['required', 'integer', 'exists:sppg,id'],
            'accounting_id' => ['nullable', 'integer'],
            'bank_rekening_id' => ['required', 'integer', 'exists:bank_rekening,id'],
            'perusahaan_id' => ['nullable', 'integer', 'exists:perusahaan,id'],
            'tanggal_invoice' => ['required', 'date'],
            'status_pembayaran' => ['required', Rule::in(['lunas', 'belum lunas'])],
        ]);

        $sppg = Sppg::query()->findOrFail($payload['sppg_id']);

        $tandaTerima = TandaTerima::query()
            ->whereDate('tanggal', $payload['tanggal_kirim'])
            ->where('sppg_id', $payload['sppg_id'])
            ->first();

        if ($tandaTerima === null) {
            throw ValidationException::withMessages([
                'sppg_id' => 'SPPG tersebut tidak memiliki tanda terima pada tanggal kirim yang dipilih.',
            ]);
        }

        $penjualanRecords = $this->findMatchingPenjualanRecords($payload['tanggal_kirim'], $sppg);

        if ($penjualanRecords->isEmpty()) {
            throw ValidationException::withMessages([
                'tanggal_kirim' => 'Belum ada detail penjualan untuk SPPG tersebut pada tanggal kirim yang dipilih.',
            ]);
        }

        $invalidStatus = $penjualanRecords->first(fn(Penjualan $penjualan): bool => $penjualan->status !== 'selesai');
        if ($invalidStatus !== null) {
            throw ValidationException::withMessages([
                'tanggal_kirim' => 'Invoice hanya boleh dibuat dari penjualan yang sudah selesai.',
            ]);
        }

        $representativePenjualan = $penjualanRecords->first();

        $duplicateInvoice = InvoicePenjualan::query()
            ->where('sppg_id', $payload['sppg_id'])
            ->whereHas('penjualan', function ($query) use ($payload): void {
                $query->whereDate('tanggal', $payload['tanggal_kirim']);
            })
            ->when($invoicePenjualan !== null, fn($query) => $query->where('id', '!=', $invoicePenjualan->id))
            ->exists();

        if ($duplicateInvoice) {
            throw ValidationException::withMessages([
                'sppg_id' => 'Invoice untuk SPPG dan tanggal kirim tersebut sudah ada.',
            ]);
        }

        BankRekening::query()->findOrFail($payload['bank_rekening_id']);

        return [
            'nomor_invoice' => $payload['nomor_invoice'],
            'penjualan_id' => $representativePenjualan->id,
            'sppg_id' => $payload['sppg_id'],
            'accounting_id' => null,
            'bank_rekening_id' => $payload['bank_rekening_id'],
            'perusahaan_id' => $payload['perusahaan_id'] ?? null,
            'tanggal_invoice' => $payload['tanggal_invoice'],
            'total_tagihan' => $penjualanRecords->sum(
                fn(Penjualan $penjualan): float => (float) $penjualan->total_harga
            ),
            'status_pembayaran' => $payload['status_pembayaran'],
        ];
    }

    private function serializeInvoice(InvoicePenjualan $invoicePenjualan, bool $includeDetailItems = false): array
    {
        $sppg = $invoicePenjualan->sppg;
        $tanggalKirim = $invoicePenjualan->penjualan?->tanggal?->format('Y-m-d');
        $detailItems = collect();
        $totalTagihan = (float) $invoicePenjualan->total_tagihan;
        $noPo = null;

        if ($sppg !== null && $tanggalKirim !== null) {
            $noPo = TandaTerima::query()
                ->whereDate('tanggal', $tanggalKirim)
                ->where('sppg_id', $sppg->id)
                ->value('no_po');

            $detailItems = $this->buildDetailItems($tanggalKirim, $sppg);
            $computedTotal = $detailItems->sum(fn(array $item): float => (float) $item['harga_total']);
            if ($computedTotal > 0) {
                $totalTagihan = $computedTotal;
            }
        }

        $data = [
            'id' => $invoicePenjualan->id,
            'nomor_invoice' => $invoicePenjualan->nomor_invoice,
            'penjualan_id' => $invoicePenjualan->penjualan_id,
            'no_po' => $noPo,
            'sppg_id' => $invoicePenjualan->sppg_id,
            'accounting_id' => $invoicePenjualan->accounting_id,
            'accounting' => $invoicePenjualan->perusahaan?->nama_pic ?? $invoicePenjualan->accounting?->nama,
            'pic' => $invoicePenjualan->perusahaan?->nama_pic,
            'bank_rekening_id' => $invoicePenjualan->bank_rekening_id,
            'nama_bank' => $invoicePenjualan->bankRekening?->nama_bank,
            'no_rek' => $invoicePenjualan->bankRekening?->no_rek,
            'atas_nama_bank' => $invoicePenjualan->bankRekening?->atas_nama,
            'cabang_bank' => $invoicePenjualan->bankRekening?->cabang,
            'perusahaan_id' => $invoicePenjualan->perusahaan_id,
            'perusahaan' => $invoicePenjualan->perusahaan?->nama_perusahaan,
            'perusahaan_logo_url' => $invoicePenjualan->perusahaan?->logo_url,
            'perusahaan_tema_invoice' => $invoicePenjualan->perusahaan?->tema_invoice ?? 'theme_01',
            'sppg' => $sppg?->nama_sppg,
            'alamat' => $sppg?->alamat,
            'no_hp' => $sppg?->no_penanggungjawab,
            'tanggal_kirim' => $tanggalKirim,
            'tanggal_invoice' => $invoicePenjualan->tanggal_invoice?->format('Y-m-d'),
            'total_tagihan' => number_format($totalTagihan, 2, '.', ''),
            'status_pembayaran' => $invoicePenjualan->status_pembayaran,
        ];

        if ($includeDetailItems) {
            $data['detail_items'] = $detailItems->values()->all();
            $data['perusahaan_logo_data_url'] = $this->resolvePerusahaanLogoDataUrl($invoicePenjualan->perusahaan?->getRawOriginal('logo_path'));
        }

        return $data;
    }

    private function buildDetailItems(string $tanggalKirim, Sppg $sppg): Collection
    {
        return $this->findMatchingPenjualanRecords($tanggalKirim, $sppg)
            ->flatMap(function (Penjualan $penjualan): Collection {
                $items = $this->resolvePenjualanItems($penjualan);

                return $items->map(fn($item): array => [
                    'id' => $item->id,
                    'perusahaan_id' => $item->perusahaan_id ?? null,
                    'perusahaan' => isset($item->perusahaan) && $item->perusahaan ? [
                        'id' => $item->perusahaan->id,
                        'nama_perusahaan' => $item->perusahaan->nama_perusahaan,
                        'nama_pic' => $item->perusahaan->nama_pic,
                        'tema_invoice' => $item->perusahaan->tema_invoice,
                        'logo_url' => $item->perusahaan->logo_url,
                        'logo_data_url' => $this->resolvePerusahaanLogoDataUrl($item->perusahaan->getRawOriginal('logo_path')),
                    ] : null,
                    'nama_barang' => $item->nama_barang,
                    'qty' => (float) $item->qty,
                    'satuan' => $item->satuan,
                    'harga_satuan' => (float) $item->harga_satuan,
                    'harga_total' => (float) ($item->total_harga ?? $item->harga_total ?? 0),
                ]);
            })
            ->values();
    }

    private function deductStockForInvoice(InvoicePenjualan $invoicePenjualan): void
    {
        if ($invoicePenjualan->stock_deducted_at !== null) {
            return;
        }

        $invoicePenjualan->loadMissing(['penjualan', 'sppg']);
        $sppg = $invoicePenjualan->sppg;
        $tanggalKirim = $invoicePenjualan->penjualan?->tanggal?->format('Y-m-d');

        if ($sppg === null || $tanggalKirim === null) {
            throw ValidationException::withMessages([
                'invoice' => 'Data penjualan invoice tidak lengkap untuk mengurangi stok.',
            ]);
        }

        $penjualanRecords = $this->findMatchingPenjualanRecords($tanggalKirim, $sppg);

        foreach ($penjualanRecords as $penjualan) {
            foreach ($this->resolvePenjualanItems($penjualan) as $item) {
                $this->deductStockForItem($invoicePenjualan, $item);
            }
        }

        $invoicePenjualan->forceFill(['stock_deducted_at' => now()])->save();
    }

    private function deductStockForItem(InvoicePenjualan $invoicePenjualan, object $item): void
    {
        $requiredQty = (float) ($item->qty ?? 0);
        if ($requiredQty <= 0) {
            return;
        }

        $namaBarang = trim((string) ($item->nama_barang ?? ''));
        if ($namaBarang === '') {
            return;
        }

        $satuan = trim((string) ($item->satuan ?? ''));
        $gudangId = isset($item->gudang_id) && $item->gudang_id !== null ? (int) $item->gudang_id : null;
        $stockGroups = collect();
        $availableQty = 0.0;

        foreach ($this->stockCandidatesForItem($item) as $candidate) {
            $rows = $candidate['model']::query()
                ->when($gudangId !== null, fn($query) => $query->where('gudang_id', $gudangId))
                ->whereRaw('LOWER(TRIM(nama_barang)) = ?', [Str::lower($namaBarang)])
                ->when($satuan !== '', function ($query) use ($satuan): void {
                    $query->whereRaw('LOWER(TRIM(satuan_terkecil)) = ?', [Str::lower($satuan)]);
                })
                ->where('qty', '>', 0)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $availableQty += (float) $rows->sum('qty');
            $stockGroups->push([
                'table' => $candidate['table'],
                'rows' => $rows,
            ]);

            if ($availableQty >= $requiredQty) {
                break;
            }
        }

        if ($availableQty < $requiredQty) {
            throw ValidationException::withMessages([
                'stok' => sprintf(
                    'Stok %s tidak mencukupi. Dibutuhkan %s, tersedia %s.',
                    $namaBarang,
                    rtrim(rtrim(number_format($requiredQty, 2, '.', ''), '0'), '.'),
                    rtrim(rtrim(number_format($availableQty, 2, '.', ''), '0'), '.')
                ),
            ]);
        }

        $remainingQty = $requiredQty;
        foreach ($stockGroups as $stockGroup) {
            foreach ($stockGroup['rows'] as $stockRow) {
                if ($remainingQty <= 0) {
                    break 2;
                }

                $deductedQty = min($remainingQty, (float) $stockRow->qty);
                $stockRow->update([
                    'qty' => (float) $stockRow->qty - $deductedQty,
                ]);

                DB::table('invoice_penjualan_stock_movements')->insert([
                    'invoice_penjualan_id' => $invoicePenjualan->id,
                    'stock_table' => $stockGroup['table'],
                    'stock_id' => $stockRow->id,
                    'gudang_id' => $stockRow->gudang_id,
                    'nama_barang' => $stockRow->nama_barang,
                    'satuan_terkecil' => $stockRow->satuan_terkecil,
                    'harga_beli' => $stockRow->harga_beli,
                    'qty' => $deductedQty,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $remainingQty -= $deductedQty;
            }
        }
    }

    private function restoreStockForInvoice(InvoicePenjualan $invoicePenjualan): void
    {
        $movements = DB::table('invoice_penjualan_stock_movements')
            ->where('invoice_penjualan_id', $invoicePenjualan->id)
            ->orderByDesc('id')
            ->lockForUpdate()
            ->get();

        foreach ($movements as $movement) {
            $modelClass = $this->stockModelForTable($movement->stock_table);
            $stockRow = $modelClass::query()
                ->whereKey($movement->stock_id)
                ->lockForUpdate()
                ->first();

            if ($stockRow) {
                $stockRow->update([
                    'qty' => (float) $stockRow->qty + (float) $movement->qty,
                ]);

                continue;
            }

            $modelClass::query()->create([
                'gudang_id' => $movement->gudang_id,
                'nama_barang' => $movement->nama_barang,
                'qty' => $movement->qty,
                'satuan_terkecil' => $movement->satuan_terkecil,
                'harga_beli' => $movement->harga_beli,
            ]);
        }

        if ($movements->isNotEmpty()) {
            DB::table('invoice_penjualan_stock_movements')
                ->where('invoice_penjualan_id', $invoicePenjualan->id)
                ->delete();
        }

        if ($invoicePenjualan->stock_deducted_at !== null) {
            $invoicePenjualan->forceFill(['stock_deducted_at' => null])->save();
        }
    }

    private function stockCandidatesForItem(object $item): array
    {
        $kategori = null;
        if ($item instanceof PenjualanItem) {
            $kategori = $item->produk?->kategori;
        } elseif (isset($item->produk) && is_object($item->produk)) {
            $kategori = $item->produk->kategori ?? null;
        }

        $normalizedKategori = Str::lower(trim((string) $kategori));

        if (str_contains($normalizedKategori, 'kering')) {
            return [
                ['table' => 'warehouse_stok_kering', 'model' => WarehouseStokKering::class],
            ];
        }

        if (str_contains($normalizedKategori, 'basah')) {
            return [
                ['table' => 'warehouse_stok_basah', 'model' => WarehouseStokBasah::class],
            ];
        }

        return [
            ['table' => 'warehouse_stok_basah', 'model' => WarehouseStokBasah::class],
            ['table' => 'warehouse_stok_kering', 'model' => WarehouseStokKering::class],
        ];
    }

    private function stockModelForTable(string $table): string
    {
        return match ($table) {
            'warehouse_stok_kering' => WarehouseStokKering::class,
            default => WarehouseStokBasah::class,
        };
    }

    private function resolvePenjualanItems(Penjualan $penjualan): Collection
    {
        $items = collect(
            $penjualan->relationLoaded('items')
                ? $penjualan->items
                : $penjualan->items()->orderBy('id')->get()
        );

        if ($items->isNotEmpty() || $penjualan->order_penawaran_id === null) {
            return $items;
        }

        return OrderPenawaranItem::query()
            ->where('order_penawaran_id', $penjualan->order_penawaran_id)
            ->orderBy('id')
            ->get()
            ->map(function (OrderPenawaranItem $item): object {
                return (object) [
                    'id' => $item->id,
                    'perusahaan_id' => null,
                    'perusahaan' => null,
                    'nama_barang' => $item->nama_barang,
                    'qty' => (float) $item->qty,
                    'satuan' => $item->satuan,
                    'harga_satuan' => (float) $item->harga_satuan,
                    'harga_total' => (float) $item->qty * (float) $item->harga_satuan,
                ];
            })
            ->values();
    }

    private function findMatchingPenjualanRecords(string $tanggalKirim, Sppg $sppg): EloquentCollection
    {
        return Penjualan::query()
            ->with(['items' => fn($query) => $query->with(['perusahaan', 'produk'])->orderBy('id')])
            ->whereDate('tanggal', $tanggalKirim)
            ->whereHas('orderPenawaran', function ($query) use ($sppg): void {
                $query->where('nama_pembeli', $sppg->nama_sppg);
            })
            ->orderBy('id')
            ->get();
    }

    private function resolvePerusahaanLogoDataUrl(?string $logoPath): ?string
    {
        if (! $logoPath || ! Storage::disk('public')->exists($logoPath)) {
            return null;
        }

        $extension = Str::lower(pathinfo($logoPath, PATHINFO_EXTENSION));
        $mime = match ($extension) {
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            default => 'image/png',
        };

        $binary = Storage::disk('public')->get($logoPath);

        return 'data:' . $mime . ';base64,' . base64_encode($binary);
    }

    public function exportTemplate(
        Request $request,
        int $id
    ) {
        $invoice = InvoicePenjualan::with([
            'perusahaan',
            'sppg',
            'penjualan.items',
            'bankRekening',
        ])->findOrFail($id);

        $tanggalKirim = $invoice->penjualan?->tanggal;

        $noPo = null;

        if ($tanggalKirim && $invoice->sppg_id) {
            $noPo = TandaTerima::query()
                ->whereDate('tanggal', $tanggalKirim)
                ->where('sppg_id', $invoice->sppg_id)
                ->value('no_po');
        }

        $template = TemplateSurat::findOrFail(
            $request->template_id
        );

        $templatePath = storage_path(
            'app/public/' . $template->file_path
        );

        if (!file_exists($templatePath)) {
            abort(404, 'File template tidak ditemukan');
        }

        $processor = new TemplateProcessor(
            $templatePath
        );

        // ======================
        // Header Invoice
        // ======================

        $processor->setValue(
            'invoice_number',
            $invoice->nomor_invoice
        );

        $processor->setValue(
            'invoice_date',
            \Carbon\Carbon::parse(
                $invoice->tanggal_invoice
            )
                ->locale('id')
                ->translatedFormat('d F Y')
        );

        $processor->setValue(
            'delivery_date',
            $tanggalKirim
                ? $tanggalKirim
                ->locale('id')
                ->translatedFormat('d F Y')
                : '-'
        );

        $processor->setValue(
            'company_name',
            $invoice->perusahaan?->nama_perusahaan ?? '-'
        );

        $processor->setValue(
            'sppg_name',
            $invoice->sppg?->nama_sppg ?? '-'
        );

        $processor->setValue(
            'po_number',
            $noPo ?? '-'
        );

        $processor->setValue(
            'address',
            $invoice->sppg?->alamat ?? '-'
        );

        $processor->setValue(
            'phone',
            $invoice->sppg?->no_penanggungjawab ?? '-'
        );

        $processor->setValue(
            'bank_name',
            $invoice->bankRekening?->nama_bank ?? '-'
        );

        $processor->setValue(
            'bank_account',
            $invoice->bankRekening?->no_rek ?? '-'
        );

        $processor->setValue(
            'bank_owner',
            $invoice->bankRekening?->atas_nama ?? '-'
        );

        $processor->setValue(
            'grand_total',
            'Rp ' . number_format(
                $invoice->total_tagihan,
                0,
                ',',
                '.'
            )
        );

        // ======================
        // Detail Barang
        // ======================

        $rows = [];

        $items = $invoice->penjualan?->items ?? collect();

        foreach ($items as $index => $item) {
            $qty = (float) $item->qty;
            $hargaSatuan = (float) $item->harga_satuan;

            $rows[] = [
                'no' => $index + 1,
                'nama_barang' => $item->nama_barang ?? '-',
                'qty' => $qty,
                'satuan' => $item->satuan ?? '-',
                'harga_satuan' => 'Rp ' . number_format(
                    $hargaSatuan,
                    0,
                    ',',
                    '.'
                ),
                'harga_total' => 'Rp ' . number_format(
                    $qty * $hargaSatuan,
                    0,
                    ',',
                    '.'
                ),
            ];
        }

        if (!empty($rows)) {
            $processor->cloneRowAndSetValues(
                'no',
                $rows
            );
        }

        // ======================
        // Temp Folder
        // ======================

        $tempDir = storage_path('app/temp');

        if (!File::exists($tempDir)) {
            File::makeDirectory(
                $tempDir,
                0755,
                true
            );
        }

        $fileName =
            'invoice-' .
            Str::slug(
                $invoice->nomor_invoice,
                '-'
            ) .
            '.docx';

        $tempFile = $tempDir . '/' . $fileName;

        $processor->saveAs($tempFile);

        return response()->download(
            $tempFile,
            $fileName
        )->deleteFileAfterSend(true);
    }
}
