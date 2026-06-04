<?php

namespace LadeDevs\Apple\Tests\Feature;

use Illuminate\Support\Facades\Storage;
use LadeDevs\Apple\Tests\TestCase;

class AppleKeyGenerateTest extends TestCase
{
    /** @test */
    public function test_it_is_registered_as_an_artisan_command(): void
    {
        $this->artisan('socialite:apple --help')
            ->assertExitCode(0);
    }

    /** @test */
    public function test_it_fails_when_auth_key_file_is_missing(): void
    {
        Storage::fake('local');

        // File deliberately not created — command should report failure
        $this->artisan('socialite:apple --refresh')
            ->assertExitCode(1);
    }

    /** @test */
    public function test_it_fails_validation_when_redirect_is_not_a_url(): void
    {
        config(['services.apple.redirect' => 'not-a-url']);

        Storage::fake('local');

        $this->artisan('socialite:apple --refresh')
            ->assertExitCode(1);
    }

    /** @test */
    public function test_it_fails_validation_when_interval_exceeds_180_days(): void
    {
        config(['services.apple.refresh_token_interval_days' => 181]);

        Storage::fake('local');

        $this->artisan('socialite:apple --refresh')
            ->assertExitCode(1);
    }

    /** @test */
    public function test_service_provider_is_loaded(): void
    {
        $providers = array_map(
            fn ($p) => is_object($p) ? get_class($p) : $p,
            $this->app->getLoadedProviders()
                ? array_keys($this->app->getLoadedProviders())
                : []
        );

        $this->assertContains(
            \LadeDevs\Apple\AppleHelperServiceProvider::class,
            array_keys($this->app->getLoadedProviders())
        );
    }
}
