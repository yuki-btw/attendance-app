<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ExportRequest;
use App\Models\User;
use App\Services\MonthlyAttendanceService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StaffAttendanceController extends Controller
{
    /**
     * 選んだスタッフの勤怠を1か月分表示する。
     *
     * @param  Request  $request  リクエスト
     * @param  int  $id  対象のID
     * @param  MonthlyAttendanceService  $service  処理を行うサービス
     * @return View 表示する画面
     */
    public function index(Request $request, int $id, MonthlyAttendanceService $service): View
    {
        $user = User::where('admin_status', false)->findOrFail($id);
        $date = $service->resolveMonth($request->query('date'));

        return view('admin.staff-attendance-list', [
            'user' => $user,
            'date' => $date,
            'previousMonth' => $date->copy()->subMonth()->format('Y-m'),
            'nextMonth' => $date->copy()->addMonth()->format('Y-m'),
            'formattedAttendanceRecords' => $service->formatMonth($user, $date),
        ]);
    }

    /**
     * 選んだスタッフ・月の勤怠一覧を、ヘッダー行付き・BOM付きUTF-8のCSVでダウンロードする。
     *
     * @param  ExportRequest  $request  リクエスト
     * @param  MonthlyAttendanceService  $service  処理を行うサービス
     * @return StreamedResponse CSV ファイルのダウンロード
     */
    public function export(ExportRequest $request, MonthlyAttendanceService $service): StreamedResponse
    {
        $user = User::where('admin_status', false)->findOrFail($request->integer('user_id'));
        $yearMonth = $request->input('year_month');
        $month = Carbon::createFromFormat('Y-m', $yearMonth)->startOfMonth();

        $rows = collect($service->formatMonth($user, $month))
            ->map(fn (array $record): array => [
                $record['date'],
                $record['clock_in'],
                $record['clock_out'],
                $record['total_break_time'] ? Carbon::parse($record['total_break_time'])->format('G:i') : '',
                $record['total_time'] ? Carbon::parse($record['total_time'])->format('G:i') : '',
            ]);

        return response()->streamDownload(function () use ($rows): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            collect([['日付', '出勤', '退勤', '休憩', '合計']])
                ->merge($rows)
                ->each(fn (array $row): int|false => fputcsv($handle, $row));
            fclose($handle);
        }, $user->name.'_'.$yearMonth.'_勤怠.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
