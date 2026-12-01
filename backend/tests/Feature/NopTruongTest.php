<?php
namespace Tests\Feature;
use Tests\TestCase;
class NopTruongTest extends TestCase
{
    public function test_retired_submission_and_acceptance_routes_are_not_registered(): void
    {
        foreach (app('router')->getRoutes() as $route) {
            $this->assertStringNotContainsString('/lan-nop', $route->uri());
            $this->assertStringNotContainsString('thanh-toan/nghiem-thu', $route->uri());
        }
        $this->getJson('/api/ho-so-du-hoc/1/dang-ky-truong/1/lan-nop')->assertNotFound();
        $this->postJson('/api/thanh-toan/nghiem-thu', [])->assertNotFound();
    }
}
