<?php

namespace Tests\Feature;

use App\Services\IncidentReporter;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use RuntimeException;
use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    public function test_health_check_runs_without_blade_or_a_web_session_during_maintenance(): void
    {
        $this->mock(MaintenanceMode::class)->shouldReceive('active')->andReturnTrue();
        Event::fake([DiagnosingHealth::class]);
        View::shouldReceive('file')->never();

        $response = $this->get('/up');

        $response->assertOk()->assertContent('OK')->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->assertFalse($response->headers->has('Set-Cookie'));
        Event::assertDispatched(DiagnosingHealth::class);
    }

    public function test_health_check_listener_failure_is_reported_with_a_plain_response(): void
    {
        $exception = new RuntimeException('Synthetic health check failure');
        Event::listen(DiagnosingHealth::class, fn () => throw $exception);
        $this->mock(IncidentReporter::class)->shouldReceive('report')->once()->with($exception);
        View::shouldReceive('file')->never();

        $this->get('/up')->assertStatus(500)->assertContent('Unavailable');
    }
}
