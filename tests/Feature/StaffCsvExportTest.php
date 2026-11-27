<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ★ CSV出力（FN045）
 */
class StaffCsvExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_csv_is_downloaded_with_bom_and_header(): void
    {
        $staff = User::factory()->create(['name' => 'スタッフ 太郎']);
        AttendanceRecord::factory()->for($staff)->create([
            'date' => '2026-11-02', 'clock_in' => '09:00:00', 'clock_out' => '18:00:00',
            'total_break_time' => '01:00:00', 'total_time' => '08:00:00',
        ]);

        $response = $this->actingAs(User::factory()->admin()->create())
            ->post('/export', ['user_id' => $staff->id, 'year_month' => '2026-11']);

        $response->assertOk();
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('2026-11', rawurldecode($response->headers->get('Content-Disposition')));

        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF日付,出勤,退勤,休憩,合計", $csv);
        $this->assertStringContainsString('11/02(月),09:00,18:00,1:00,8:00', $csv);
        $this->assertStringContainsString('11/30(月),,,,', $csv);
    }

    public function test_user_id_and_month_are_validated(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->from('/admin/staff/list')
            ->post('/export', ['user_id' => 9999, 'year_month' => '2026/11'])
            ->assertSessionHasErrors(['user_id', 'year_month']);
    }

    public function test_general_user_cannot_export(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/export', ['user_id' => 1, 'year_month' => '2026-11'])
            ->assertForbidden();
    }
}
