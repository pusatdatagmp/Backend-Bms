<!DOCTYPE html>
<html>

<head>
    <style>
        body {
            font-family: Arial, sans-serif;
            font-size: 12px;
            color: #333;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 2px solid #000;
            padding-bottom: 10px;
        }

        .logo {
            height: 60px;
        }

        .title {
            text-align: center;
            margin-top: 10px;
            font-size: 20px;
            font-weight: bold;
        }

        .info {
            margin-top: 20px;
            display: table;
            width: 100%;
        }

        .info .left,
        .info .right {
            display: table-cell;
            width: 50%;
            vertical-align: top;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        table,
        th,
        td {
            border: 1px solid #333;
        }

        th,
        td {
            padding: 8px;
            text-align: center;
        }

        .total {
            text-align: right;
            margin-top: 10px;
            font-weight: bold;
        }

        .footer {
            margin-top: 50px;
            text-align: right;
        }
    </style>
</head>

<body>

    <div class="header">
        <img class="logo" src="{{ $invoice->perusahaan->logo_url ?? '' }}">
        <div>
            <h2>INVOICE</h2>
        </div>
    </div>

    <div class="info">
        <div class="left">
            <p>Nomor Invoice: {{ $invoice->nomor_invoice }}</p>
            <p>No PO: {{ $invoice->no_po }}</p>
            <p>SPPG: {{ $invoice->sppg }}</p>
            <p>Alamat: {{ $invoice->alamat }}</p>
        </div>

        <div class="right">
            <p>Tanggal Invoice: {{ $invoice->tanggal_invoice }}</p>
            <p>Bank: {{ $invoice->nama_bank }}</p>
            <p>No Rek: {{ $invoice->no_rek }}</p>
            <p>Atas Nama: {{ $invoice->atas_nama_bank }}</p>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th>No</th>
                <th>Nama Barang</th>
                <th>Qty</th>
                <th>Satuan</th>
                <th>Harga</th>
                <th>Total</th>
            </tr>
        </thead>

        <tbody>
            @foreach ($invoice->detailItems as $i => $item)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $item->nama_barang }}</td>
                <td>{{ $item->qty }}</td>
                <td>{{ $item->satuan }}</td>
                <td>{{ number_format($item->harga_satuan, 0, ',', '.') }}</td>
                <td>{{ number_format($item->harga_total, 0, ',', '.') }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <p class="total">
        Total: Rp {{ number_format($invoice->total_tagihan, 0, ',', '.') }}
    </p>

    <div class="footer">
        <p>Jombang, {{ $invoice->tanggal_invoice }}</p>
        <br><br><br>
        <p><b>({{ $invoice->pic }})</b></p>
    </div>

</body>

</html>