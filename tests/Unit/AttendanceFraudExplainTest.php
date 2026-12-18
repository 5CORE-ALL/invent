<?php

namespace Tests\Unit;

use App\Models\AttendanceAiFlag;
use App\Support\AttendanceFraudAlerts;
use Tests\TestCase;

class AttendanceFraudExplainTest extends TestCase
{
    public function test_input_simulation_names_the_jiggler_and_gives_the_numbers(): void
    {
        $flag = new AttendanceAiFlag([
            'flag_type' => 'input_simulation',
            'severity' => 'high',
            'description' => 'raw',
            'evidence' => [
                'hours_sampled' => 6.2, 'idle_share_percent' => 0.4, 'max_os_idle_seconds' => 20,
                'input_tracked_hours' => 5.0, 'keystrokes' => 25, 'mouse_clicks' => 40, 'inputs_per_hour' => 13.0,
            ],
        ]);

        $e = AttendanceFraudAlerts::explain($flag);

        $this->assertSame('Likely mouse jiggler / auto-clicker', $e['verdict']);
        $this->assertCount(2, $e['facts']);
        $this->assertStringContainsString('Never paused', $e['facts'][0]);
        $this->assertStringContainsString('25 key presses and 40 clicks', $e['facts'][1]);
        $this->assertStringContainsString('not proof', $e['meaning']);
        $this->assertStringContainsString('screenshots', $e['check']);
    }

    public function test_only_one_signal_gives_a_softer_verdict(): void
    {
        $flag = new AttendanceAiFlag([
            'flag_type' => 'input_simulation',
            'severity' => 'medium',
            'evidence' => [
                'hours_sampled' => 4.0, 'idle_share_percent' => 10.0, 'max_os_idle_seconds' => 300,
                'input_tracked_hours' => 3.0, 'keystrokes' => 10, 'mouse_clicks' => 20, 'inputs_per_hour' => 10.0,
            ],
        ]);

        $e = AttendanceFraudAlerts::explain($flag);

        $this->assertStringContainsString('Possible mouse jiggler', $e['verdict']);
        $this->assertCount(1, $e['facts']);
        $this->assertStringContainsString('Almost no real input', $e['facts'][0]);
    }
}
