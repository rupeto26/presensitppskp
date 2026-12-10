<?php

namespace Tests\Feature;

use Symfony\Component\Process\Process;
use Tests\TestCase;

class LivenessTest extends TestCase
{
    public function test_head_turn_challenge(): void
    {
        $this->assertNodeTestsPass('tests/js/liveness.test.js');
    }

    public function test_navigation_motion(): void
    {
        $this->assertNodeTestsPass('tests/js/nav-motion.test.js');
    }

    public function test_attendance_steps(): void
    {
        $this->assertNodeTestsPass('tests/js/attendance-steps.test.js');
    }

    public function test_login_map(): void
    {
        $this->assertNodeTestsPass('tests/js/login-map.test.js');
    }

    private function assertNodeTestsPass(string $file): void
    {
        $process = new Process(['node', '--test', $file], base_path());
        $process->run();

        $this->assertTrue($process->isSuccessful(), $process->getOutput().$process->getErrorOutput());
    }
}
