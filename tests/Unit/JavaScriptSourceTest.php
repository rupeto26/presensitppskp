<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class JavaScriptSourceTest extends TestCase
{
    public function test_browser_code_does_not_monkey_patch(): void
    {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(__DIR__.'/../../resources/js', RecursiveDirectoryIterator::SKIP_DOTS)
        );

        foreach ($files as $file) {
            if ($file->isFile()) {
                $this->assertStringNotContainsString('monkeyPatch', file_get_contents($file->getPathname()), $file->getPathname());
            }
        }
    }
}
