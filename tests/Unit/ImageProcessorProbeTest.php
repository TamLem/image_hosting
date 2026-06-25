<?php

namespace Tests\Unit;

use App\Services\System\ImageProcessorProbe;
use Tests\TestCase;

class ImageProcessorProbeTest extends TestCase
{
    public function test_a_supported_driver_can_round_trip_webp(): void
    {
        $result = app(ImageProcessorProbe::class)->inspect();

        $this->assertTrue($result['ready'], $result['detail'] ?? 'Image processor is not ready.');
        $this->assertContains($result['driver'], ['imagick', 'gd']);
        $this->assertTrue($result['webp']);
    }
}
