<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

class NikTerminologyTest extends TestCase
{
    public function test_legacy_identifier_is_absent_from_application_sources(): void
    {
        $root = dirname(__DIR__, 2);
        $sources = Finder::create()->files()->in([$root.'/resources', $root.'/app', $root.'/tests']);

        foreach ($sources as $file) {
            $this->assertStringNotContainsStringIgnoringCase('NI'.'P', $file->getContents(), $file->getPathname());
        }
    }
}
