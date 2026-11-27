<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasApiTokens, HasFactory, Notifiable;

    public const STATUS_OFF_DUTY = '勤務外';

    public const STATUS_WORKING = '出勤中';

    public const STATUS_ON_BREAK = '休憩中';

    public const STATUS_FINISHED = '退勤済';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'admin_status',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'admin_status' => 'boolean',
    ];

    /**
     * このユーザーの勤怠。
     *
     * @return HasMany
     */
    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    /**
     * このユーザーが行った修正申請。
     *
     * @return HasMany
     */
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    /**
     * 管理者かどうかを返す。
     *
     * @return bool 判定結果
     */
    public function isAdmin(): bool
    {
        return $this->admin_status === true;
    }

    /**
     * 今日の勤怠から勤務状態（勤務外／出勤中／休憩中／退勤済）を返す。
     *
     * @return Attribute アクセサ
     */
    protected function attendanceStatus(): Attribute
    {
        return Attribute::make(
            get: function (): string {
                $todayRecord = $this->todayAttendanceRecord();

                if (! $todayRecord) {
                    return self::STATUS_OFF_DUTY;
                }

                if ($todayRecord->clock_out !== null) {
                    return self::STATUS_FINISHED;
                }

                if ($todayRecord->breaks->contains(fn (AttendanceBreak $break): bool => $break->break_out === null)) {
                    return self::STATUS_ON_BREAK;
                }

                return self::STATUS_WORKING;
            },
        );
    }

    /**
     * 今日の勤怠（休憩付き）を返す。まだ出勤していなければ null。
     *
     * @return ?AttendanceRecord 勤怠（なければ null）
     */
    public function todayAttendanceRecord(): ?AttendanceRecord
    {
        return $this->attendanceRecords()
            ->with('breaks')
            ->whereDate('date', today())
            ->first();
    }
}
