<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Attendance Report - {{ $date }}</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 20px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        th, td {
            border: 1px solid #ddd;
            padding: 12px;
            text-align: left;
        }
        th {
            background-color: #4CAF50;
            color: white;
        }
        tr:nth-child(even) {
            background-color: #f2f2f2;
        }
        h1 {
            color: #333;
        }
        .date-info {
            color: #666;
            font-size: 14px;
        }
    </style>
</head>
<body>
    <h1>Attendance Report</h1>
    <p class="date-info">Date: {{ $date }}</p>

    <table>
        <thead>
            <tr>
                <th>Employee ID</th>
                <th>Name</th>
                <th>Department</th>
                <th>Check In</th>
                <th>Check Out</th>
                <th>Work Hours</th>
                <th>Status</th>
                <th>Late Minutes</th>
                <th>Early Departure Minutes</th>
            </tr>
        </thead>
        <tbody>
            @foreach($attendance as $record)
                <tr>
                    <td>{{ $record->employee->employee_id }}</td>
                    <td>{{ $record->employee->name }}</td>
                    <td>{{ $record->employee->department }}</td>
                    <td>{{ $record->check_in?->format('H:i') ?? '-' }}</td>
                    <td>{{ $record->check_out?->format('H:i') ?? '-' }}</td>
                    <td>{{ $record->work_hours }}</td>
                    <td>{{ $record->status }}</td>
                    <td>{{ $record->late_minutes }}</td>
                    <td>{{ $record->early_departure_minutes }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
