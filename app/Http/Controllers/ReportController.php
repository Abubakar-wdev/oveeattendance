<?php

namespace App\Http\Controllers;

use App\Exports\AttendanceExport;
use App\Models\Attendance;
use App\Services\WorkdayService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class ReportController extends Controller
{
    /**
     * Export attendance to Excel.
     *
     * @param  string  $date
     * @return \Symfony\Component\HttpFoundation\BinaryFileResponse
     */
    public function exportExcel($date)
    {
        $fileName = "attendance-{$date}.xlsx";
        return Excel::download(new AttendanceExport($date), $fileName);
    }

    /**
     * Export attendance to PDF.
     *
     * @param  string  $date
     * @return \Illuminate\Http\Response
     */
    public function exportPdf($date)
    {
        $attendance = Attendance::with('employee')
            ->whereDate('date', $date)
            ->get();

        $pdf = Pdf::loadView('reports.attendance', [
            'attendance' => $attendance,
            'date' => $date,
        ]);

        return $pdf->download("attendance-{$date}.pdf");
    }

    /**
     * Get attendance summary for a month.
     *
     * @param  string  $month
     * @return \Illuminate\Http\JsonResponse
     */
    public function summary($month, WorkdayService $workdayService)
    {
        $attendance = Attendance::with('employee')
            ->forMonth($month)
            ->get()
            ->groupBy('employee_id');

        $summary = $attendance->map(function ($records) use ($workdayService) {
            $employee = $records->first()->employee;
            $workingDayRecords = $records->filter(
                fn ($record) => $employee && $workdayService->isWorkingDayForEmployee($record->date, $employee)
            );

            $presentDays = $workingDayRecords->where('status', 'Present')->count();
            $lateDays = $workingDayRecords->where('status', 'Late')->count();
            $absentDays = $workingDayRecords->where('status', 'Absent')->count();
            $halfDays = $workingDayRecords->where('status', 'Half Day')->count();
            $totalHours = $workingDayRecords->sum('work_hours');

            return [
                'employee_id' => $employee->id,
                'employee_name' => $employee->name,
                'present_days' => $presentDays,
                'late_days' => $lateDays,
                'absent_days' => $absentDays,
                'half_days' => $halfDays,
                'total_hours' => number_format($totalHours, 2),
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $summary->values(),
            'message' => "Attendance summary for $month",
        ]);
    }
}
