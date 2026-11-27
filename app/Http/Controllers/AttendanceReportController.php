<?php

namespace App\Http\Controllers;

use App\Services\AttendanceReportService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AttendanceReportController extends Controller
{
    /**
     * ログインユーザーの勤怠統計（マイ勤怠レポート）を表示する。
     */
    public function index(Request $request, AttendanceReportService $service): View
    {
        return view('reports.index', $service->build($request->user()));
    }
}
