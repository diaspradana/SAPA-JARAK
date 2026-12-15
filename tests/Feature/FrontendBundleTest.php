<?php

namespace Tests\Feature;

use Tests\TestCase;

class FrontendBundleTest extends TestCase
{
    public function test_unknown_non_api_web_path_still_serves_the_spa(): void
    {
        $this->get('/halaman-acak')
            ->assertOk()
            ->assertSee('<div id="root"></div>', false);
    }

    public function test_home_page_references_existing_built_assets(): void
    {
        $response = $this->get('/');
        $response->assertOk();

        $html = $response->getContent();
        $this->assertSame(
            1,
            preg_match('/<script\b[^>]*\bsrc="([^"]+\.js)"[^>]*>/i', $html, $scriptMatch)
        );
        $this->assertSame(
            1,
            preg_match('/<link\b[^>]*\bhref="([^"]+\.css)"[^>]*>/i', $html, $styleMatch)
        );

        foreach ([$scriptMatch[1], $styleMatch[1]] as $assetUrl) {
            $assetPath = parse_url($assetUrl, PHP_URL_PATH);
            $this->assertIsString($assetPath);
            $this->assertFileExists(public_path(ltrim($assetPath, '/')));
        }
    }
}
