<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * テストケースID 18：★ 公開API 書き込み系
 */
class ApiAttendanceRecordWriteTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);
    }

    public function test_attendance_record_is_created(): void
    {
        $this->postJson('/api/v1/attendance-records', [
            'date' => '2026-11-02',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => 'API から登録',
        ])
            ->assertCreated()
            ->assertJsonPath('data.user_id', $this->user->id)
            ->assertJsonPath('data.date', '2026-11-02')
            ->assertJsonPath('data.total_time', '09:00:00');

        $this->assertDatabaseHas('attendance_records', [
            'user_id' => $this->user->id,
            'date' => '2026-11-02',
            'clock_in' => '09:00:00',
            'comment' => 'API から登録',
        ]);
    }

    public function test_validation_errors_are_returned_in_japanese(): void
    {
        $this->postJson('/api/v1/attendance-records', [])
            ->assertStatus(422)
            ->assertJsonPath('errors.date.0', '勤怠日は必須です。')
            ->assertJsonPath('errors.clock_in.0', '出勤時刻は必須です。');

        $this->postJson('/api/v1/attendance-records', [
            'date' => '2026/11/02', 'clock_in' => '9:00', 'clock_out' => 'abc', 'comment' => str_repeat('あ', 256),
        ])
            ->assertJsonPath('errors.date.0', '勤怠日は YYYY-MM-DD 形式で指定してください。')
            ->assertJsonPath('errors.clock_in.0', '出勤時刻は HH:MM:SS 形式で指定してください。')
            ->assertJsonPath('errors.clock_out.0', '退勤時刻は HH:MM:SS 形式で指定してください。')
            ->assertJsonPath('errors.comment.0', '備考は 255 文字以内で入力してください。');

        $this->postJson('/api/v1/attendance-records', ['date' => '2026-11-02', 'clock_in' => '18:00:00', 'clock_out' => '09:00:00'])
            ->assertJsonPath('errors.clock_out.0', '退勤時刻は出勤時刻より後の時刻を指定してください。');
    }

    public function test_same_user_and_date_cannot_be_registered_twice(): void
    {
        AttendanceRecord::factory()->for($this->user)->create(['date' => '2026-11-02']);

        $this->postJson('/api/v1/attendance-records', ['date' => '2026-11-02', 'clock_in' => '09:00:00'])
            ->assertStatus(422)
            ->assertJsonPath('errors.date.0', 'この日付の勤怠は既に登録されています。');

        Sanctum::actingAs(User::factory()->create());
        $this->postJson('/api/v1/attendance-records', ['date' => '2026-11-02', 'clock_in' => '09:00:00'])->assertCreated();
    }

    public function test_attendance_record_is_updated_partially(): void
    {
        $record = AttendanceRecord::factory()->for($this->user)->create(['date' => '2026-11-02', 'comment' => '元の備考']);

        $this->putJson('/api/v1/attendance-records/'.$record->id, ['comment' => '更新後の備考'])
            ->assertOk()
            ->assertJsonPath('data.comment', '更新後の備考')
            ->assertJsonPath('data.clock_in', '09:00:00');

        $this->patchJson('/api/v1/attendance-records/'.$record->id, ['clock_in' => '08:30:00', 'date' => '2026-11-02'])
            ->assertOk()
            ->assertJsonPath('data.clock_in', '08:30:00');

        $this->assertDatabaseHas('attendance_records', ['id' => $record->id, 'clock_in' => '08:30:00', 'comment' => '更新後の備考']);
    }

    public function test_update_compares_clock_out_with_existing_clock_in(): void
    {
        $record = AttendanceRecord::factory()->for($this->user)->create(['clock_in' => '09:00:00']);

        $this->putJson('/api/v1/attendance-records/'.$record->id, ['clock_out' => '08:00:00'])
            ->assertStatus(422)
            ->assertJsonPath('errors.clock_out.0', '退勤時刻は出勤時刻より後の時刻を指定してください。');
    }

    public function test_update_allows_own_date_but_rejects_duplicate_date(): void
    {
        $record = AttendanceRecord::factory()->for($this->user)->create(['date' => '2026-11-02']);
        AttendanceRecord::factory()->for($this->user)->create(['date' => '2026-11-03']);

        $this->putJson('/api/v1/attendance-records/'.$record->id, ['date' => '2026-11-02'])->assertOk();
        $this->putJson('/api/v1/attendance-records/'.$record->id, ['date' => '2026-11-03'])
            ->assertStatus(422)
            ->assertJsonPath('errors.date.0', 'この日付の勤怠は既に登録されています。');
    }

    public function test_update_returns_404_for_unknown_id(): void
    {
        $this->putJson('/api/v1/attendance-records/99999', ['comment' => 'x'])
            ->assertNotFound()
            ->assertExactJson(['error' => '勤怠情報が見つかりませんでした。']);
    }

    public function test_attendance_record_is_deleted(): void
    {
        $record = AttendanceRecord::factory()->for($this->user)->create();

        $this->deleteJson('/api/v1/attendance-records/'.$record->id)->assertNoContent();

        $this->assertDatabaseMissing('attendance_records', ['id' => $record->id]);
    }

    public function test_delete_returns_404_for_unknown_id(): void
    {
        $this->deleteJson('/api/v1/attendance-records/99999')
            ->assertNotFound()
            ->assertExactJson(['error' => '勤怠情報が見つかりませんでした。']);
    }
}
