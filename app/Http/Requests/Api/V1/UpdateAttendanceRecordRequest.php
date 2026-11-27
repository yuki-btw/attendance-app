<?php

namespace App\Http\Requests\Api\V1;

use App\Models\AttendanceRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAttendanceRecordRequest extends FormRequest
{
    /**
     * 本人（または管理者）のみ更新できる。権限が無ければ 403 になる。
     *
     * @return bool 判定結果
     */
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->attendanceRecord());
    }

    /**
     * 送られてきた項目だけを検証する（部分更新）。
     * 退勤時刻は、出勤時刻が送られていなければ既存の出勤時刻と比較する。
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $record = $this->attendanceRecord();

        return [
            'date' => [
                'sometimes',
                'required',
                'date_format:Y-m-d',
                Rule::unique('attendance_records', 'date')->where('user_id', $record->user_id)->ignore($record->id),
            ],
            'clock_in' => ['sometimes', 'required', 'date_format:H:i:s'],
            'clock_out' => ['nullable', 'date_format:H:i:s', $this->has('clock_in') ? 'after:clock_in' : 'after:'.$record->clock_in],
            'comment' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'date.required' => '勤怠日は必須です。',
            'date.date_format' => '勤怠日は YYYY-MM-DD 形式で指定してください。',
            'date.unique' => 'この日付の勤怠は既に登録されています。',
            'clock_in.required' => '出勤時刻は必須です。',
            'clock_in.date_format' => '出勤時刻は HH:MM:SS 形式で指定してください。',
            'clock_out.date_format' => '退勤時刻は HH:MM:SS 形式で指定してください。',
            'clock_out.after' => '退勤時刻は出勤時刻より後の時刻を指定してください。',
            'comment.max' => '備考は 255 文字以内で入力してください。',
        ];
    }

    /**
     * ルートで指定された更新対象の勤怠を返す。
     *
     * @return AttendanceRecord
     */
    private function attendanceRecord(): AttendanceRecord
    {
        return $this->route('attendanceRecord');
    }
}
