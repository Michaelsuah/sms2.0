{{-- PDF export layout (ReportOutput / PdfWriter). Escaped content only; no remote assets. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $table->title }}</title>
    <style>
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10pt; color: #0f172a; }
        h1 { font-size: 14pt; margin: 0 0 8pt; }
        .header { margin-bottom: 10pt; border-collapse: collapse; }
        .header td { padding: 1pt 8pt 1pt 0; }
        .header td:first-child { font-weight: bold; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th, table.data td { border: 0.5pt solid #64748b; padding: 3pt 4pt; text-align: left; vertical-align: top; }
        table.data th { background: #e2e8f0; }
    </style>
</head>
<body>
    <h1>{{ $table->title }}</h1>
    <table class="header">
        @foreach ($header as $label => $value)
            <tr><td>{{ $label }}</td><td>{{ $value }}</td></tr>
        @endforeach
    </table>
    <table class="data">
        <thead><tr>@foreach ($table->columns as $column)<th>{{ $column }}</th>@endforeach</tr></thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>@foreach ($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>
            @empty
                <tr><td colspan="{{ count($table->columns) }}">No rows for this scope.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
