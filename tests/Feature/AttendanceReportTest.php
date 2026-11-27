<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\AttendanceRecordSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * テストケースID 20：★ マイ勤怠レポート機能
 */
class AttendanceReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 11, 20, 10, 0));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function createRecord(User $user, string $date, string $in, string $out, string $break = '01:00:00'): void
    {
        AttendanceRecord::factory()->for($user)->create([
            'date' => $date,
            'clock_in' => $in,
            'clock_out' => $out,
            'total_break_time' => $break,
        ]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/attendance/report')->assertRedirect('/login');
    }

    public function test_statistics_are_calculated_for_authenticated_user(): void
    {
        $user = User::factory()->create();
        $this->createRecord($user, '2026-11-02', '09:00:00', '18:00:00');
        $this->createRecord($user, '2026-11-03', '09:30:00', '20:30:00');
        $this->createRecord($user, '2026-11-04', '09:00:00', '17:00:00');
        $this->createRecord($user, '2026-10-05', '09:00:00', '19:00:00');
        $this->createRecord($user, '2026-04-30', '09:00:00', '18:00:00');
        $this->createRecord(User::factory()->create(), '2026-11-02', '08:00:00', '23:00:00');

        $response = $this->actingAs($user)->get('/attendance/report');

        $response->assertOk();
        $response->assertViewHas('summary', [
            'total_work_minutes' => 480 + 600 + 420 + 540,
            'total_overtime_minutes' => 0 + 120 + 0 + 60,
            'avg_work_minutes' => intdiv(2040, 4),
        ]);
        $response->assertViewHas('anomalies', [
            'late_count' => 1,
            'early_leave_count' => 1,
            'long_work_count' => 0,
        ]);
        $trend = collect($response->viewData('monthlyTrend'));
        $this->assertSame(['2026-06', '2026-07', '2026-08', '2026-09', '2026-10', '2026-11'], $trend->pluck('month')->all());
        $this->assertSame([0, 0, 0, 0, 540, 1500], $trend->pluck('work_minutes')->all());
        $this->assertSame([0, 0, 0, 0, 60, 120], $trend->pluck('overtime_minutes')->all());
    }

    public function test_user_without_records_is_handled_safely(): void
    {
        $response = $this->actingAs(User::factory()->create())->get('/attendance/report');

        $response->assertOk();
        $response->assertViewHas('summary', ['total_work_minutes' => 0, 'total_overtime_minutes' => 0, 'avg_work_minutes' => 0]);
        $response->assertViewHas('anomalies', ['late_count' => 0, 'early_leave_count' => 0, 'long_work_count' => 0]);
        $this->assertCount(6, $response->viewData('monthlyTrend'));
        $this->assertSame([0], collect($response->viewData('monthlyTrend'))->pluck('work_minutes')->unique()->all());
    }

    public function test_seeded_user1_matches_expected_values(): void
    {
        $this->seed([UserSeeder::class, AttendanceRecordSeeder::class]);

        $response = $this->actingAs(User::where('email', 'user1@example.com')->first())->get('/attendance/report');

        $response->assertViewHas('summary', [
            'total_work_minutes' => 744 * 60,
            'total_overtime_minutes' => 10 * 60,
            'avg_work_minutes' => 485,
        ]);
        $response->assertViewHas('anomalies', ['late_count' => 2, 'early_leave_count' => 1, 'long_work_count' => 1]);
        $response->assertSee('744h 0m')->assertSee('10h 0m')->assertSee('8h 5m')->assertSee('2 回')->assertSee('1 日');
    }
}
