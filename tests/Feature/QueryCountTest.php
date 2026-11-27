<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * N+1 対策：データが増えても一覧取得のクエリ数が増えないことを確認する。
 */
class QueryCountTest extends TestCase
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

    /**
     * 指定画面を開いたときのクエリ数を返す。
     */
    private function countQueries(callable $request): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $request();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    /**
     * ユーザー・勤怠・休憩・修正申請を $count 件ずつ追加する。
     */
    private function addData(int $count, int $offset = 0): void
    {
        collect(range(1, $count))->each(function (int $i) use ($offset): void {
            $record = AttendanceRecord::factory()->create(['date' => Carbon::create(2026, 11, 1)->addDays($offset + $i)->toDateString()]);
            AttendanceBreak::factory()->for($record)->create();
            Application::factory()->for($record)->create();
        });
    }

    public function test_admin_application_list_does_not_run_n_plus_one(): void
    {
        $admin = User::factory()->admin()->create();
        $this->addData(2);
        $few = $this->countQueries(fn () => $this->actingAs($admin)->get('/stamp_correction_request/list')->assertOk());

        $this->addData(8, 2);
        $many = $this->countQueries(fn () => $this->actingAs($admin)->get('/stamp_correction_request/list')->assertOk());

        $this->assertSame($few, $many);
    }

    public function test_admin_daily_list_does_not_run_n_plus_one(): void
    {
        $admin = User::factory()->admin()->create();
        $this->addData(2);
        $few = $this->countQueries(fn () => $this->actingAs($admin)->get('/admin/attendance/list?date=2026-11-02')->assertOk());

        User::factory()->count(8)->create();
        $many = $this->countQueries(fn () => $this->actingAs($admin)->get('/admin/attendance/list?date=2026-11-02')->assertOk());

        $this->assertSame($few, $many);
    }

    public function test_monthly_list_does_not_run_n_plus_one(): void
    {
        $user = User::factory()->create();
        AttendanceRecord::factory()->for($user)->create(['date' => '2026-11-02']);
        $few = $this->countQueries(fn () => $this->actingAs($user)->get('/attendance/list')->assertOk());

        collect(range(3, 12))->each(fn (int $day) => AttendanceRecord::factory()->for($user)->create(['date' => "2026-11-{$day}"]));
        $many = $this->countQueries(fn () => $this->actingAs($user)->get('/attendance/list')->assertOk());

        $this->assertSame($few, $many);
    }

    public function test_api_index_does_not_run_n_plus_one(): void
    {
        $this->addData(2);
        $few = $this->countQueries(fn () => $this->getJson('/api/v1/attendance-records')->assertOk());

        $this->addData(8, 2);
        $many = $this->countQueries(fn () => $this->getJson('/api/v1/attendance-records')->assertOk());

        $this->assertSame($few, $many);
    }
}
