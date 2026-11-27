<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AttendanceCorrectionRequest extends FormRequest
{
    /**
     * リクエストを許可する。
     *
     * @return bool 判定結果
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 時刻の入力ゆれ（9:00・全角の０９：００・秒付きの 09:00:00）を HH:MM に揃えてから検証する。
     * 時刻として読み取れない値はそのまま残し、バリデーションでエラーにする。
     */
    protected function prepareForValidation(): void
    {
        $normalizeAll = fn (mixed $times): mixed => is_array($times)
            ? collect($times)->map(fn (mixed $time): mixed => self::normalizeTime($time))->all()
            : $times;

        $this->merge(array_filter([
            'new_clock_in' => self::normalizeTime($this->input('new_clock_in')),
            'new_clock_out' => self::normalizeTime($this->input('new_clock_out')),
            'new_break_in' => $normalizeAll($this->input('new_break_in')),
            'new_break_out' => $normalizeAll($this->input('new_break_out')),
        ], fn (mixed $value): bool => $value !== null));
    }

    /**
     * 時刻の文字列を HH:MM に整える。時刻の形式でなければ元の値を返す。
     *
     * @param  mixed  $time  入力された時刻
     * @return mixed 整えた時刻（HH:MM）、または元の値
     */
    private static function normalizeTime(mixed $time): mixed
    {
        if (! is_string($time)) {
            return $time;
        }

        $half = trim(str_replace('：', ':', mb_convert_kana($time, 'n')));

        return preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $half, $matches)
            ? sprintf('%02d:%s', $matches[1], $matches[2])
            : $time;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'new_clock_in' => ['required', 'date_format:H:i', 'before:new_clock_out'],
            'new_clock_out' => ['required', 'date_format:H:i'],
            'new_break_in' => ['nullable', 'array'],
            'new_break_out' => ['nullable', 'array'],
            'new_break_in.*' => ['nullable', 'date_format:H:i', 'required_with:new_break_out.*', 'after_or_equal:new_clock_in', 'before_or_equal:new_clock_out'],
            'new_break_out.*' => ['nullable', 'date_format:H:i', 'required_with:new_break_in.*', 'after:new_break_in.*', 'before_or_equal:new_clock_out'],
            'comment' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'new_clock_in.*' => '出勤時間もしくは退勤時間が不適切な値です',
            'new_clock_out.*' => '出勤時間もしくは退勤時間が不適切な値です',
            'new_break_in.*.*' => '休憩時間が不適切な値です',
            'new_break_out.*.before_or_equal' => '休憩時間もしくは退勤時間が不適切な値です',
            'new_break_out.*.*' => '休憩時間が不適切な値です',
            'comment.required' => '備考を記入してください',
            'comment.max' => '備考は255文字以内で入力してください',
        ];
    }

    /**
     * 入力された休憩のうち、開始・終了の両方が入っている行だけを返す（空欄の行は保存しない）。
     *
     * @return array<int, array{break_in: string, break_out: string}>
     */
    public function breaks(): array
    {
        $breakOuts = $this->input('new_break_out', []);

        return collect($this->input('new_break_in', []))
            ->map(fn (?string $breakIn, int|string $index): array => [
                'break_in' => (string) $breakIn,
                'break_out' => (string) ($breakOuts[$index] ?? ''),
            ])
            ->filter(fn (array $break): bool => $break['break_in'] !== '' && $break['break_out'] !== '')
            ->sortBy('break_in')
            ->values()
            ->all();
    }
}
