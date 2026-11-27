<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class AttendanceReportService
{
    private const REGULAR_WORK_MINUTES = 480;

    private const LONG_WORK_MINUTES = 600;

    private const START_OF_DUTY_MINUTES = 540;

    private const END_OF_DUTY_MINUTES = 1080;

    private const REPORT_MONTHS = 6;

    /**
     * 過去6か月（当月含む）の勤怠から、サマリー・月次推移・今月の異常検知を集計する。
     * すべて分単位で計算し、勤怠が1件もなくてもエラーにならない。
     *
     * @param  User  $user  対象のユーザー
     * @return array{
     *     summary: array{total_work_minutes: int, total_overtime_minutes: int, avg_work_minutes: int},
     *     monthlyTrend: array<int, array{month: string, work_minutes: int, overtime_minutes: int}>,
     *     anomalies: array{late_count: int, early_leave_count: int, long_work_count: int}
     * }
     */
    public function build(User $user): array
    {
        $firstMonth = today()->startOfMonth()->subMonthsNoOverflow(self::REPORT_MONTHS - 1);

        $days = $user->attendanceRecords()
            ->whereBetween('date', [$firstMonth->toDateString(), today()->endOfMonth()->toDateString()])
            ->whereNotNull('clock_out')
            ->get()
            ->map(fn (AttendanceRecord $record): array => [
                'month' => $record->date->format('Y-m'),
                'clock_in' => self::toMinutes($record->clock_in),
                'clock_out' => self::toMinutes($record->clock_out),
                'work' => self::workMinutes($record),
            ]);

        return [
            'summary' => $this->summarize($days),
            'monthlyTrend' => $this->monthlyTrend($days, $firstMonth),
            'anomalies' => $this->anomalies($days->where('month', today()->format('Y-m'))),
        ];
    }

    /**
     * 総労働・総残業・1日あたりの平均労働（分）を返す。
     *
     * @param  Collection<int, array{month: string, clock_in: int, clock_out: int, work: int}>  $days
     * @param  Collection  $days  日ごとの勤怠データ
     * @return array{total_work_minutes: int, total_overtime_minutes: int, avg_work_minutes: int}
     */
    private function summarize(Collection $days): array
    {
        $totalWork = $days->sum('work');

        return [
            'total_work_minutes' => $totalWork,
            'total_overtime_minutes' => $this->overtimeMinutes($days),
            'avg_work_minutes' => $days->isEmpty() ? 0 : intdiv($totalWork, $days->count()),
        ];
    }

    /**
     * 6か月分の月別の労働・残業（分）を返す。データのない月は0にする。
     *
     * @param  Collection<int, array{month: string, clock_in: int, clock_out: int, work: int}>  $days
     * @param  Collection  $days  日ごとの勤怠データ
     * @param  Carbon  $firstMonth  集計の最初の月
     * @return array<int, array{month: string, work_minutes: int, overtime_minutes: int}>
     */
    private function monthlyTrend(Collection $days, Carbon $firstMonth): array
    {
        $byMonth = $days->groupBy('month');

        return collect(range(0, self::REPORT_MONTHS - 1))
            ->map(fn (int $offset): string => $firstMonth->copy()->addMonthsNoOverflow($offset)->format('Y-m'))
            ->map(fn (string $month): array => [
                'month' => $month,
                'work_minutes' => $byMonth->get($month, collect())->sum('work'),
                'overtime_minutes' => $this->overtimeMinutes($byMonth->get($month, collect())),
            ])
            ->values()
            ->all();
    }

    /**
     * 今月の遅刻（9:00より後の出勤）・早退（18:00より前の退勤）・長時間労働（10時間超）の回数を返す。
     *
     * @param  Collection<int, array{month: string, clock_in: int, clock_out: int, work: int}>  $days
     * @param  Collection  $days  日ごとの勤怠データ
     * @return array{late_count: int, early_leave_count: int, long_work_count: int}
     */
    private function anomalies(Collection $days): array
    {
        return [
            'late_count' => $days->filter(fn (array $day): bool => $day['clock_in'] > self::START_OF_DUTY_MINUTES)->count(),
            'early_leave_count' => $days->filter(fn (array $day): bool => $day['clock_out'] < self::END_OF_DUTY_MINUTES)->count(),
            'long_work_count' => $days->filter(fn (array $day): bool => $day['work'] > self::LONG_WORK_MINUTES)->count(),
        ];
    }

    /**
     * 1日8時間を超えた分の合計（分）を返す。
     *
     * @param  Collection<int, array{month: string, clock_in: int, clock_out: int, work: int}>  $days
     * @param  Collection  $days  日ごとの勤怠データ
     * @return int 数値
     */
    private function overtimeMinutes(Collection $days): int
    {
        return $days->sum(fn (array $day): int => max($day['work'] - self::REGULAR_WORK_MINUTES, 0));
    }

    /**
     * 労働時間（退勤 − 出勤 − 休憩、分）を返す。
     *
     * @param  AttendanceRecord  $record  対象の勤怠
     * @return int 数値
     */
    private static function workMinutes(AttendanceRecord $record): int
    {
        return max(
            self::toMinutes($record->clock_out) - self::toMinutes($record->clock_in) - self::toMinutes($record->total_break_time),
            0,
        );
    }

    /**
     * 時刻（H:i または H:i:s）を0時からの分に変換する。空なら0を返す。
     *
     * @param  ?string  $time  時刻
     * @return int 数値
     */
    private static function toMinutes(?string $time): int
    {
        return $time ? (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2) : 0;
    }
}
