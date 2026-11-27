<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * テストケースID 17：★ 公開API 読み取り系
 */
class ApiAttendanceRecordReadTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_returns_json_with_data_and_meta(): void
    {
        $user = User::factory()->create();
        AttendanceRecord::factory()->for($user)->create(['date' => '2026-11-02']);
        AttendanceRecord::factory()->for($user)->create(['date' => '2026-11-03']);

        $response = $this->getJson('/api/v1/attendance-records');

        $response->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure(['data', 'meta' => ['current_page', 'last_page', 'per_page', 'total']])
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.date', '2026-11-03');
        $response->assertJsonMissingPath('data.0.user.email');
    }

    public function test_index_can_be_filtered_and_paginated(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        AttendanceRecord::factory()->for($userA)->create(['date' => '2026-11-02']);
        AttendanceRecord::factory()->for($userA)->create(['date' => '2026-10-02']);
        AttendanceRecord::factory()->for($userB)->create(['date' => '2026-11-02']);

        $this->getJson('/api/v1/attendance-records?user_id='.$userA->id)->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/attendance-records?date=2026-11-02')->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/attendance-records?month=2026-10')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/attendance-records?per_page=2&page=2')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.last_page', 2);
    }

    public function test_index_validates_query_parameters(): void
    {
        $this->getJson('/api/v1/attendance-records?per_page=101&date=2026/11/02')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['per_page', 'date']);
    }

    public function test_show_returns_detail_with_user_breaks_and_applications(): void
    {
        $record = AttendanceRecord::factory()->for(User::factory()->create(['name' => '詳細 太郎']))->create(['date' => '2026-11-02']);
        AttendanceBreak::factory()->for($record)->create(['break_in' => '12:00:00', 'break_out' => '13:00:00']);
        Application::factory()->for($record)->create(['comment' => '修正したい']);

        $this->getJson('/api/v1/attendance-records/'.$record->id)
            ->assertOk()
            ->assertJsonPath('data.id', $record->id)
            ->assertJsonPath('data.user.name', '詳細 太郎')
            ->assertJsonPath('data.breaks.0.break_in', '12:00:00')
            ->assertJsonPath('data.applications.0.comment', '修正したい')
            ->assertJsonPath('data.clock_in', '09:00:00');
    }

    public function test_show_returns_404_json_for_unknown_id(): void
    {
        $this->getJson('/api/v1/attendance-records/99999')
            ->assertNotFound()
            ->assertExactJson(['error' => '勤怠情報が見つかりませんでした。']);
    }
}
