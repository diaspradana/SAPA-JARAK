<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 24mm 20mm 20mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10pt; color: #172033; }
        h1, h2 { margin: 0 0 8px; }
        h1 { font-size: 15pt; text-align: center; }
        h2 { font-size: 12pt; margin-top: 20px; border-bottom: 1px solid #8892a6; padding-bottom: 4px; }
        p { margin: 4px 0; line-height: 1.4; }
        table { width: 100%; border-collapse: collapse; margin: 8px 0; }
        th, td { border: 1px solid #aeb6c4; padding: 5px; text-align: left; vertical-align: top; }
        .letterhead { text-align: center; border-bottom: 3px double #172033; padding-bottom: 10px; margin-bottom: 20px; }
        .letterhead-title { font-weight: bold; font-size: 13pt; }
        .signature { width: 45%; margin-left: auto; margin-top: 28px; text-align: center; }
        .signature-name { margin-top: 56px; font-weight: bold; text-decoration: underline; }
        .watermark { position: fixed; top: 42%; left: 10%; transform: rotate(-28deg); font-size: 30pt; color: #d6dbe4; opacity: .45; }
        .attachment { page-break-inside: avoid; margin: 10px 0; }
        .attachment img { max-width: 150mm; max-height: 180mm; }
        .muted { color: #5b6472; }
    </style>
</head>
<body>
    @if ($preview)
        <div class="watermark">PRATINJAU - BELUM DITERUSKAN</div>
    @endif

    <div class="letterhead">
        <div class="letterhead-title">{{ $headerName }}</div>
        @if ($officeAddress !== '')
            <div>{{ $officeAddress }}</div>
        @endif
    </div>

    <h1>SURAT PENGANTAR PERMOHONAN BANTUAN</h1>
    <p><strong>Nomor:</strong> {{ $letterNumber }}</p>
    <p><strong>Tanggal:</strong> {{ $date }}</p>
    <p><strong>Tujuan:</strong> {{ $forwardedToName }}</p>
    <p><strong>Perihal:</strong> {{ $application->assistance_type?->label() }}</p>
    <p><strong>Nomor tiket:</strong> {{ $application->ticket_number }}</p>
    <p>{{ $application->description ?: $application->needs_description }}</p>

    <div class="signature">
        <p>{{ $signatoryTitle }}</p>
        <p class="signature-name">{{ $signatoryName }}</p>
    </div>

    <h2>Data Pemohon dan Penerima Manfaat</h2>
    <table>
        <tr><th>Nama pemohon</th><td>{{ $application->reporter_name }}</td></tr>
        <tr><th>Telepon pemohon</th><td>{{ $application->reporter_phone }}</td></tr>
        <tr><th>Hubungan</th><td>{{ $application->reporter_relationship }}</td></tr>
        <tr><th>Nama penerima</th><td>{{ $application->beneficiary?->name }}</td></tr>
        <tr><th>NIK</th><td>{{ $application->beneficiary?->nik }}</td></tr>
        <tr><th>Nomor KK</th><td>{{ $application->beneficiary?->kk_number }}</td></tr>
        <tr><th>Alamat</th><td>{{ $application->beneficiary?->address }}</td></tr>
        <tr><th>RT/RW</th><td>{{ $application->beneficiary?->rt }} / {{ $application->beneficiary?->rw }}</td></tr>
        <tr><th>Dusun</th><td>{{ $application->hamlet?->name }}</td></tr>
    </table>

    <h2>Hasil Survei Kasun Terbaru</h2>
    @if ($verification)
        <p><strong>Nama Kasun:</strong> {{ $verification->verifier?->name }}</p>
        <p><strong>Tanggal survei:</strong> {{ $verification->surveyed_at?->translatedFormat('d F Y H:i') }}</p>
        <p><strong>Rekomendasi:</strong> {{ $verification->recommendation?->label() }}</p>
        <p><strong>Koordinat:</strong> {{ $verification->latitude }}, {{ $verification->longitude }}</p>
        @if ($answers !== [])
            <table>
                <thead><tr><th>Kriteria</th><th>Jawaban</th></tr></thead>
                <tbody>
                    @foreach ($answers as $answer)
                        <tr><td>{{ $answer['label'] }}</td><td>{{ $answer['value'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        <p><strong>Catatan:</strong> {{ $verification->notes }}</p>
    @else
        <p class="muted">Hasil survei tidak tersedia.</p>
    @endif

    <h2>Lampiran Gambar</h2>
    @if ($imagesSkipped && $imageDocumentCount > 0)
        <p>Gambar tidak dapat disematkan pada PDF di lingkungan ini.</p>
    @elseif ($embeddedImages !== [])
        @foreach ($embeddedImages as $image)
            <div class="attachment">
                <p><strong>{{ $image['label'] }}</strong> — {{ $image['filename'] }}</p>
                <img src="{{ $image['data_uri'] }}" alt="{{ $image['label'] }}">
            </div>
        @endforeach
    @else
        <p class="muted">Tidak ada lampiran gambar.</p>
    @endif

    @if ($pdfAttachments !== [])
        <h2>Lampiran PDF</h2>
        <p>Dokumen PDF berikut terlampir terpisah:</p>
        <ul>
            @foreach ($pdfAttachments as $attachment)
                <li>{{ $attachment['label'] }} — {{ $attachment['filename'] }} (terlampir terpisah)</li>
            @endforeach
        </ul>
    @endif
</body>
</html>
