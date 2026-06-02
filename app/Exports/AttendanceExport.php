<?php

namespace App\Exports;

use App\Models\Attendance;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class AttendanceExport implements FromCollection, WithHeadings
{
    /**
     * @var string
     */
    private $date;

    /**
     * AttendanceExport constructor.
     *
     * @param  string  $date
     */
    public function __construct($date)
    {
        $this->date = $date;
    }

    /**
     * Get the collection of attendance records.
     */
    public function collection()
    {
        $attendance = Attendance::with('employee')
            ->whereDate('date', $this->date)
            ->get();

        return $attendance->map(function ($record) {
            return [
                $record->employee->employee_id,
                $record->employee->name,
                $record->employee->department,
                $record->check_in?->format('H:i'),
                $record->check_out?->format('H:i'),
                $record->work_hours,
                $record->status,
                $record->late_minutes,
                $record->early_departure_minutes,
            ];
        });
    }

    /**
     * Get the headings for the Excel file.
     */
    public function headings(): array
    {
        return [
            'Employee ID',
            'Name',
            'Department',
            'Check In',
            'Check Out',
            'Work Hours',
            'Status',
            'Late Minutes',
            'Early Departure Minutes',
        ];
    }
}
