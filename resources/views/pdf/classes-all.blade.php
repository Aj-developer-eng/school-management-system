<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>All Classes — {{ $school->school_name }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Helvetica', 'Arial', sans-serif; color: #333; font-size: 13px; line-height: 1.4; }
        .container { max-width: 1000px; margin: 0 auto; padding: 36px 24px; }
        .header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #4f46e5; padding-bottom: 18px; margin-bottom: 26px; }
        .school-info { display: flex; align-items: center; gap: 12px; }
        .school-info img { width: 48px; height: 48px; object-fit: contain; }
        .school-info h1 { font-size: 21px; color: #4f46e5; margin-bottom: 3px; }
        .school-info p { font-size: 11px; color: #666; line-height: 1.5; }
        .report-info { text-align: right; }
        .report-info h2 { font-size: 17px; color: #333; margin-bottom: 3px; }
        .report-info p { font-size: 11px; color: #666; }
        .summary-strip { display: flex; gap: 16px; margin-bottom: 26px; }
        .summary-card { flex: 1; border: 1px solid #e5e7eb; border-radius: 8px; padding: 14px 16px; background: #f9fafb; }
        .summary-card .label { font-size: 10px; font-weight: 700; text-transform: uppercase; color: #888; letter-spacing: 0.05em; margin-bottom: 6px; }
        .summary-card .value { font-size: 20px; font-weight: 800; color: #111827; }
        .section { margin-bottom: 24px; }
        .section-title { font-size: 11px; font-weight: 700; text-transform: uppercase; color: #4f46e5; margin-bottom: 10px; border-bottom: 1px solid #e5e7eb; padding-bottom: 6px; letter-spacing: 0.05em; }
        .data-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 12px; }
        .data-table th { text-align: left; padding: 10px 12px; background: #f3f4f6; font-size: 10.5px; font-weight: 700; text-transform: uppercase; color: #6b7280; border-bottom: 2px solid #e5e7eb; border-right: 1px solid #e5e7eb; }
        .data-table th:last-child { border-right: none; }
        .data-table th.text-center, .data-table td.text-center { text-align: center; }
        .data-table th.text-right, .data-table td.text-right { text-align: right; }
        .data-table td { padding: 9px 12px; border-bottom: 1px solid #f3f4f6; border-right: 1px solid #e5e7eb; }
        .data-table td:last-child { border-right: none; }
        .data-table tr:nth-child(even) td { background: #fafbfc; }
        .data-table tr:hover td { background: #eef2ff; }
        .badge { display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px; border-radius: 10px; font-size: 10px; font-weight: 700; text-transform: uppercase; }
        .badge-active { background: #d1fae5; color: #047857; }
        .badge-inactive { background: #fee2e2; color: #be123c; }
        .level-cell { font-weight: 700; color: #4f46e5; }
        .footer { margin-top: 36px; padding-top: 16px; border-top: 1px solid #e5e7eb; text-align: center; font-size: 10.5px; color: #9ca3af; }
        @page { margin: 18px 16px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <div class="school-info">
                @if ($logoBase64)
                    <img src="{{ $logoBase64 }}" alt="Logo">
                @endif
                <div>
                    <h1>{{ $school->school_name }}</h1>
                    @if ($school->address)
                        <p>{{ $school->address }}</p>
                    @endif
                    @if ($school->phone || $school->email)
                        <p>
                            @if ($school->phone) Phone: {{ $school->phone }} @endif
                            @if ($school->email) Email: {{ $school->email }} @endif
                        </p>
                    @endif
                </div>
            </div>
            <div class="report-info">
                <h2>All Classes</h2>
                <p>Generated: {{ $generatedAt }}</p>
                <p>Total classes: <strong>{{ $totalClasses }}</strong></p>
            </div>
        </div>

        <div class="summary-strip">
            <div class="summary-card">
                <div class="label">Total Classes</div>
                <div class="value">{{ $totalClasses }}</div>
            </div>
            <div class="summary-card">
                <div class="label">Total Students</div>
                <div class="value">{{ $totalStudents }}</div>
            </div>
            <div class="summary-card">
                <div class="label">Active Classes</div>
                <div class="value">{{ $classes->where('is_active', true)->count() }}</div>
            </div>
            <div class="summary-card">
                <div class="label">Inactive Classes</div>
                <div class="value">{{ $classes->where('is_active', false)->count() }}</div>
            </div>
        </div>

        <div class="section">
            <p class="section-title">Class Listing</p>
            @if ($classes->isNotEmpty())
                <table class="data-table">
                    <thead>
                        <tr>
                            <th style="width: 8%;">#</th>
                            <th style="width: 24%;">Class Name</th>
                            <th class="text-center" style="width: 12%;">Code</th>
                            <th class="text-center" style="width: 12%;">Level</th>
                            <th class="text-center" style="width: 16%;">Students</th>
                            <th class="text-center" style="width: 14%;">Status</th>
                            <th class="text-center" style="width: 14%;">Added On</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php $counter = 1; @endphp
                        @foreach ($classes as $class)
                            <tr>
                                <td class="text-center">{{ $counter++ }}</td>
                                <td>{{ $class['name'] }}</td>
                                <td class="text-center">{{ $class['code'] }}</td>
                                <td class="text-center level-cell">{{ $class['level'] }}</td>
                                <td class="text-center">{{ $class['students_count'] }}</td>
                                <td class="text-center">
                                    <span class="badge {{ $class['is_active'] ? 'badge-active' : 'badge-inactive' }}">
                                        {{ $class['is_active'] ? 'Active' : 'Inactive' }}
                                    </span>
                                </td>
                                <td class="text-center">{{ $class['created_at'] ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <p style="font-size: 12px; color: #999;">No classes found.</p>
            @endif
        </div>

        <div class="footer">
            {{ $school->footer_text ?? 'This is a computer-generated class roster and does not require a signature.' }}
        </div>
    </div>
</body>
</html>
