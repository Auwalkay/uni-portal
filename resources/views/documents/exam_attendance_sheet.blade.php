<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Examination Hall Attendance Sheet</title>
    <style>
        @page { margin: 0.7cm; }
        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 9.5px;
            color: #0f172a;
            margin: 0;
            padding: 0;
        }
        .header {
            border-bottom: 2px solid #0f172a;
            padding-bottom: 8px;
            margin-bottom: 10px;
        }
        .title {
            font-size: 14px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .subtitle {
            font-size: 10px;
            color: #475569;
            margin-top: 2px;
        }
        .meta-grid {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            background: #f8fafc;
        }
        .meta-grid td {
            border: 1px solid #cbd5e1;
            padding: 5px 8px;
        }
        .meta-label {
            font-size: 8px;
            text-transform: uppercase;
            color: #64748b;
            font-weight: bold;
        }
        .meta-val {
            font-size: 10px;
            font-weight: bold;
        }
        table.roster {
            width: 100%;
            border-collapse: collapse;
        }
        table.roster th {
            background: #0f172a;
            color: #ffffff;
            text-align: left;
            padding: 6px;
            font-size: 8.5px;
            text-transform: uppercase;
            border: 1px solid #0f172a;
        }
        table.roster td {
            border: 1px solid #cbd5e1;
            padding: 5px 6px;
            vertical-align: middle;
        }
        table.roster tr:nth-child(even) td {
            background: #f8fafc;
        }
        .status-present {
            color: #047857;
            font-weight: bold;
        }
        .status-pending {
            color: #64748b;
        }
        .footer {
            margin-top: 14px;
            width: 100%;
            border-collapse: collapse;
        }
        .footer td {
            padding: 8px;
            border: 1px solid #cbd5e1;
            width: 33.3%;
            vertical-align: top;
        }
        .sig-line {
            border-bottom: 1px solid #334155;
            height: 22px;
            margin-bottom: 4px;
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="title">Examination Hall Attendance &amp; Sign-In Sheet</div>
        <div class="subtitle">
            {{ $exam->session?->name ?? 'Session' }} &bull; {{ $exam->semester?->name ?? 'Semester' }} Semester &bull; Ref: {{ $exam->reference_id }}
        </div>
    </div>

    <table class="meta-grid">
        <tr>
            <td style="width: 35%;">
                <div class="meta-label">Course</div>
                <div class="meta-val">{{ $exam->course?->code }} — {{ $exam->course?->title }}</div>
            </td>
            <td style="width: 25%;">
                <div class="meta-label">Venue / Hall</div>
                <div class="meta-val">{{ $exam->venue }} (Cap: {{ $exam->max_capacity ?? 'N/A' }})</div>
            </td>
            <td style="width: 22%;">
                <div class="meta-label">Date &amp; Time</div>
                <div class="meta-val">{{ $exam->exam_date?->format('d M Y') }} | {{ $exam->start_time }}–{{ $exam->end_time }}</div>
            </td>
            <td style="width: 18%;">
                <div class="meta-label">Registered / Verified</div>
                <div class="meta-val">{{ $registrations->count() }} / {{ $attendances->count() }}</div>
            </td>
        </tr>
    </table>

    <table class="roster">
        <thead>
            <tr>
                <th style="width: 5%;">#</th>
                <th style="width: 18%;">Matric Number</th>
                <th style="width: 27%;">Candidate Name</th>
                <th style="width: 20%;">Programme / Level</th>
                <th style="width: 12%;">QR Status</th>
                <th style="width: 18%;">Candidate Sign-In</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($registrations as $index => $reg)
                @php
                    $student = $reg->student;
                    $att = $student ? $attendances->get($student->id) : null;
                @endphp
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td style="font-weight: bold;">{{ $student?->matriculation_number ?? 'N/A' }}</td>
                    <td>{{ $student?->user?->name ?? 'Unknown' }}</td>
                    <td>{{ $student?->programme?->name ?? 'N/A' }} ({{ $student?->current_level ?? '' }})</td>
                    <td>
                        @if ($att)
                            <span class="status-present">{{ strtoupper($att->status) }}</span>
                        @else
                            <span class="status-pending">Pending</span>
                        @endif
                    </td>
                    <td></td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" style="text-align: center; padding: 14px; color: #64748b;">
                        No registered candidates found for this course in the selected session/semester.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <table class="footer">
        <tr>
            <td>
                <div class="sig-line"></div>
                <div class="meta-label">Chief Invigilator Name &amp; Signature</div>
            </td>
            <td>
                <div class="sig-line"></div>
                <div class="meta-label">Total Scripts Collected / Date</div>
            </td>
            <td>
                <div class="sig-line"></div>
                <div class="meta-label">Exams Office Receiving Officer</div>
            </td>
        </tr>
    </table>
</body>
</html>
