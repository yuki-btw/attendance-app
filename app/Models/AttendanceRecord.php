<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AttendanceRecord extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'date',
        'clock_in',
        'clock_out',
        'total_break_time',
        'total_time',
        'comment',
    ];

    protected $casts = [
        'date' => 'date',
    ];

    /**
     * この勤怠の持ち主（ユーザー）。
     *
     * @return BelongsTo
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * この勤怠の休憩（休憩入の早い順）。
     *
     * @return HasMany
     */
    public function breaks(): HasMany
    {
        return $this->hasMany(AttendanceBreak::class)->orderBy('break_in');
    }

    /**
     * この勤怠に対する修正申請。
     *
     * @return HasMany
     */
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    /**
     * 承認待ちの修正申請（申請休憩付き）を返す。無ければ null。
     *
     * @return ?Application 承認待ちの申請（なければ null）
     */
    public function pendingApplication(): ?Application
    {
        return $this->applications()
            ->with('proposalBreaks')
            ->where('approval_status', Application::STATUS_PENDING)
            ->latest()
            ->first();
    }

    /**
     * 休憩の合計と勤務の合計（退勤 − 出勤 − 休憩）を計算して保存する。
     * 退勤していない場合、勤務の合計は空にする。
     */
    public function recalculateTotals(): void
    {
        $this->load('breaks');

        $breakMinutes = $this->breaks
            ->filter(fn (AttendanceBreak $break): bool => $break->break_out !== null)
            ->sum(fn (AttendanceBreak $break): int => self::minutesBetween($break->break_in, $break->break_out));

        $this->total_break_time = self::minutesToTime($breakMinutes);
        $this->total_time = $this->clock_out === null
            ? null
            : self::minutesToTime(max(self::minutesBetween($this->clock_in, $this->clock_out) - $breakMinutes, 0));

        $this->save();
    }

    /**
     * 2つの時刻（H:i:s）の差を分で返す。
     *
     * @param  string  $from  開始時刻
     * @param  string  $to  終了時刻
     * @return int 数値
     */
    public static function minutesBetween(string $from, string $to): int
    {
        return (int) Carbon::createFromTimeString($from)->diffInMinutes(Carbon::createFromTimeString($to), false);
    }

    /**
     * 分を「HH:MM:00」形式の時刻文字列に変換する。
     *
     * @param  int  $minutes  分
     * @return string 文字列
     */
    public static function minutesToTime(int $minutes): string
    {
        return sprintf('%02d:%02d:00', intdiv($minutes, 60), $minutes % 60);
    }
}
