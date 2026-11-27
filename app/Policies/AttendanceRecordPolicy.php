<?php

namespace App\Policies;

use App\Models\AttendanceRecord;
use App\Models\User;

class AttendanceRecordPolicy
{
    /**
     * 管理者はすべての操作を許可する。
     *
     * @param  User  $user  操作するユーザー
     * @param  string  $ability  操作名
     * @return ?bool 許可なら true、判断しないなら null
     */
    public function before(User $user, string $ability): ?bool
    {
        return $user->isAdmin() ? true : null;
    }

    /**
     * 勤怠の更新は本人のみ許可する。
     *
     * @param  User  $user  操作するユーザー
     * @param  AttendanceRecord  $attendanceRecord  対象の勤怠
     * @return bool 判定結果
     */
    public function update(User $user, AttendanceRecord $attendanceRecord): bool
    {
        return $user->id === $attendanceRecord->user_id;
    }

    /**
     * 勤怠の削除は本人のみ許可する。
     *
     * @param  User  $user  操作するユーザー
     * @param  AttendanceRecord  $attendanceRecord  対象の勤怠
     * @return bool 判定結果
     */
    public function delete(User $user, AttendanceRecord $attendanceRecord): bool
    {
        return $user->id === $attendanceRecord->user_id;
    }
}
