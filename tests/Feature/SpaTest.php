<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Single-folder setup: Laravel serves the React shell (public/app.html, built from /frontend) for every page route,
 * keeps the API and files as real 404s, and keeps the Blade interface under /legacy.
 */
class SpaTest extends TestCase
{
    use RefreshDatabase;

    private string $shell;

    private bool $createdShell = false;

    protected function setUp(): void
    {
        parent::setUp();

        // These tests only need *a* shell; create a stand-in when the frontend has not been built.
        $this->shell = public_path('app.html');
        if (! is_file($this->shell)) {
            file_put_contents($this->shell, '<!doctype html><html><body><div id="root"></div></body></html>');
            $this->createdShell = true;
        }
    }

    protected function tearDown(): void
    {
        if ($this->createdShell && is_file($this->shell)) {
            unlink($this->shell);
        }

        parent::tearDown();
    }

    public function test_home_and_every_react_page_return_the_shell(): void
    {
        foreach (['/', '/planifier', '/climat', '/explore', '/diagnostic', '/diagnostic-immobilier', '/a-propos', '/explore?profil=farmer&region=Souss-Massa'] as $url) {
            $response = $this->get($url);
            $response->assertOk();
            // The shell is streamed as a file: read it back from the response to check it is the React shell.
            $this->assertStringContainsString('<div id="root">', file_get_contents($response->baseResponse->getFile()->getPathname()), $url);
            $this->assertStringContainsString('text/html', (string) $response->headers->get('Content-Type'), $url);
            $this->assertStringContainsString('no-cache', (string) $response->headers->get('Cache-Control'), $url);
        }
    }

    public function test_the_shell_needs_no_session_or_cookie(): void
    {
        $this->assertEmpty($this->get('/')->headers->getCookies());
        $this->assertEmpty($this->get('/planifier')->headers->getCookies());
    }

    public function test_unknown_api_routes_and_missing_files_are_real_404s(): void
    {
        $this->getJson('/api/v1/does-not-exist')->assertNotFound();
        $this->get('/api/anything-else')->assertNotFound();
        $this->get('/assets/missing-file.js')->assertNotFound();
        $this->get('/data/missing.geojson')->assertNotFound();
    }

    public function test_the_blade_interface_moved_under_legacy_and_the_api_is_untouched(): void
    {
        $this->get('/legacy')->assertOk()->assertSee('Field Shift');
        $this->get('/legacy/planner')->assertOk();
        $this->getJson('/api/v1/meta')->assertOk();
        $this->assertSame('/legacy', route('home', [], false));
    }
}
