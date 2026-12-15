<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $title }} {{ $tahun }}</title>
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; }
        .header { text-align: center; border-bottom: 2px solid #000; padding-bottom: 8px; margin-bottom: 12px; }
        .header h1 { margin: 0; font-size: 14px; }
        .header p { margin: 2px 0; font-size: 9px; }
        .header h2 { margin: 8px 0 0; font-size: 12px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #444; padding: 4px 6px; vertical-align: top; }
        th { background: #e8e8e8; text-align: left; }
        .footer { margin-top: 12px; font-size: 9px; text-align: right; }
    </style>
</head>
<body>
    <div class="header">
        <h1>RSGM UNIVERSITAS MUHAMMADIYAH SEMARANG</h1>
        <p>Jl. Kedungmundu Raya No. 18, Semarang</p>
        <h2>{{ $title }} Tahun {{ $tahun }}</h2>
    </div>

    <table>
        <thead>
            <tr>
                @foreach($headings as $heading)
                    <th>{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $row)
                <tr>
                    @foreach($row as $value)
                        <td>{{ $value }}</td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($headings) }}" style="text-align:center">Tidak ada data.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">Dicetak pada {{ $tanggalCetak }}</div>
</body>
</html>
