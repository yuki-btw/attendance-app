<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IndexAttendanceRecordRequest;
use App\Http\Requests\Api\V1\StoreAttendanceRecordRequest;
use App\Http\Requests\Api\V1\UpdateAttendanceRecordRequest;
use App\Http\Resources\AttendanceRecordResource;
use App\Models\AttendanceRecord;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AttendanceRecordController extends Controller
{
    private const DEFAULT_PER_PAGE = 20;

    /**
     * 勤怠の一覧を新しい日付順に返す。user_id・date・month で絞り込み、ページネーションする。
     *
     * @param  IndexAttendanceRecordRequest  $request  リクエスト
     * @return AnonymousResourceCollection 勤怠のリソースの一覧
     */
    public function index(IndexAttendanceRecordRequest $request): AnonymousResourceCollection
    {
        $month = $request->filled('month') ? Carbon::createFromFormat('Y-m', $request->input('month')) : null;

        $attendanceRecords = AttendanceRecord::with(['user', 'breaks'])
            ->when($request->filled('user_id'), fn ($query) => $query->where('user_id', $request->integer('user_id')))
            ->when($request->filled('date'), fn ($query) => $query->whereDate('date', $request->input('date')))
            ->when($month, fn ($query) => $query->whereBetween('date', [
                $month->copy()->startOfMonth()->toDateString(),
                $month->copy()->endOfMonth()->toDateString(),
            ]))
            ->latest('date')
            ->paginate($request->integer('per_page', self::DEFAULT_PER_PAGE));

        return AttendanceRecordResource::collection($attendanceRecords);
    }

    /**
     * 勤怠の詳細（ユーザー・休憩・修正申請を含む）を返す。
     *
     * @param  AttendanceRecord  $attendanceRecord  対象の勤怠
     * @return AttendanceRecordResource 勤怠のリソース
     */
    public function show(AttendanceRecord $attendanceRecord): AttendanceRecordResource
    {
        return new AttendanceRecordResource($attendanceRecord->load(['user', 'breaks', 'applications']));
    }

    /**
     * 認証ユーザーの勤怠として登録する。
     *
     * @param  StoreAttendanceRecordRequest  $request  リクエスト
     * @return JsonResponse JSON レスポンス
     */
    public function store(StoreAttendanceRecordRequest $request): JsonResponse
    {
        $attendanceRecord = $request->user()->attendanceRecords()->create($request->validated());
        $attendanceRecord->recalculateTotals();

        return (new AttendanceRecordResource($attendanceRecord->load(['user', 'breaks'])))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * 送られてきた項目だけを更新する。
     *
     * @param  UpdateAttendanceRecordRequest  $request  リクエスト
     * @param  AttendanceRecord  $attendanceRecord  対象の勤怠
     * @return AttendanceRecordResource 勤怠のリソース
     */
    public function update(UpdateAttendanceRecordRequest $request, AttendanceRecord $attendanceRecord): AttendanceRecordResource
    {
        $attendanceRecord->update($request->validated());
        $attendanceRecord->recalculateTotals();

        return new AttendanceRecordResource($attendanceRecord->load(['user', 'breaks']));
    }

    /**
     * 勤怠を削除する。本人（または管理者）のみ可能。
     *
     * @param  Request  $request  リクエスト
     * @param  AttendanceRecord  $attendanceRecord  対象の勤怠
     * @return JsonResponse JSON レスポンス
     */
    public function destroy(Request $request, AttendanceRecord $attendanceRecord): JsonResponse
    {
        $this->authorize('delete', $attendanceRecord);

        $attendanceRecord->delete();

        return response()->json(null, 204);
    }
}
