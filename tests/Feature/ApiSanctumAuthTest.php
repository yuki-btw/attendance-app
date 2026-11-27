<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * テストケースID 19：★ Sanctum 認証
 */
class ApiSanctumAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_write_endpoints_return_401_when_unauthenticated(): void
    {
        $record = AttendanceRecord::factory()->create();

        $this->postJson('/api/v1/attendance-records', [])->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
        $this->putJson('/api/v1/attendance-records/'.$record->id, [])->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
        $this->deleteJson('/api/v1/attendance-records/'.$record->id)->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
        $this->assertDatabaseHas('attendance_records', ['id' => $record->id]);
    }

    public function test_unauthenticated_request_without_json_header_also_returns_401_json(): void
    {
        $this->post('/api/v1/attendance-records', [])->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_user_can_update_and_delete_own_record(): void
    {
        $user = User::factory()->create();
        $record = AttendanceRecord::factory()->for($user)->create();
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/attendance-records/'.$record->id, ['comment' => '自分の更新'])->assertOk();
        $this->deleteJson('/api/v1/attendance-records/'.$record->id)->assertNoContent();
    }

    public function test_user_gets_403_for_other_users_record(): void
    {
        $record = AttendanceRecord::factory()->create(['comment' => '他人の勤怠']);
        Sanctum::actingAs(User::factory()->create());

        $this->putJson('/api/v1/attendance-records/'.$record->id, ['comment' => '書き換え'])
            ->assertForbidden()
            ->assertExactJson(['error' => 'この操作を実行する権限がありません。']);
        $this->deleteJson('/api/v1/attendance-records/'.$record->id)
            ->assertForbidden()
            ->assertExactJson(['error' => 'この操作を実行する権限がありません。']);

        $this->assertDatabaseHas('attendance_records', ['id' => $record->id, 'comment' => '他人の勤怠']);
    }

    public function test_admin_can_update_and_delete_any_record(): void
    {
        $record = AttendanceRecord::factory()->create();
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->putJson('/api/v1/attendance-records/'.$record->id, ['comment' => '管理者の更新'])->assertOk();
        $this->deleteJson('/api/v1/attendance-records/'.$record->id)->assertNoContent();
    }

    public function test_personal_access_token_authenticates_requests(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/attendance-records', ['date' => '2026-11-02', 'clock_in' => '09:00:00'])
            ->assertCreated();
    }
}
