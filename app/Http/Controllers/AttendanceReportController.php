<?php

namespace App\Http\Controllers;

use App\Services\AttendanceReportService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AttendanceReportController extends Controller
{
    /**
     * ログインユーザーの勤怠統計（マイ勤怠レポート）を表示する。
     *
     * @param  Request  $request  リクエスト
     * @param  AttendanceReportService  $service  処理を行うサービス
     * @return View 表示する画面
     */
    public function index(Request $request, AttendanceReportService $service): View
    {
        return view('reports.index', $service->build($request->user()));
    }
}
