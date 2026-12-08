<?php

namespace Tests\Unit;

use App\Services\PythonRunner;
use PHPUnit\Framework\TestCase;

class PythonRunnerTest extends TestCase
{
    public function test_parses_last_json_line_after_logs(): void
    {
        $output = "Loading {model}...\nepoch 1: loss=0.5\n{\"accuracy\": 0.9, \"f1_score\": 0.8}";

        $this->assertSame(['accuracy' => 0.9, 'f1_score' => 0.8], PythonRunner::parseJsonOutput($output));
    }

    public function test_strips_ansi_codes(): void
    {
        $this->assertSame(['ok' => true], PythonRunner::parseJsonOutput("\x1b[32m{\"ok\": true}\x1b[0m\n"));
    }

    public function test_falls_back_to_brace_extraction_for_multiline_json(): void
    {
        $this->assertSame(['a' => [1, 2]], PythonRunner::parseJsonOutput("noise\n{\n  \"a\": [1, 2]\n}\n"));
    }

    public function test_returns_error_payload(): void
    {
        $this->assertSame(['error' => 'boom'], PythonRunner::parseJsonOutput('{"error": "boom"}'));
    }

    public function test_returns_null_without_json(): void
    {
        $this->assertNull(PythonRunner::parseJsonOutput("Traceback (most recent call last):\n  ValueError"));
        $this->assertNull(PythonRunner::parseJsonOutput(''));
    }
}
