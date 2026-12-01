<?php

namespace LadeDevs\Apple\Console\Commands;

use DateTimeImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Ecdsa\Sha256;
use Lcobucci\JWT\Signer\Key\InMemory;

class AppleKeyGenerate extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'socialite:apple
                            {--refresh : Refresh an existing client secret without re-entering credentials}';

    /**
     * The console command description.
     */
    protected $description = 'Generate (or refresh) the Apple Sign-In client secret for Laravel Socialite';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (! $this->option('refresh')) {
            return $this->setup();
        }

        return $this->generateClientSecret() ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Interactively collect Apple credentials and write them to .env.
     */
    protected function setup(): int
    {
        $teamId       = trim((string) $this->ask('Enter Team ID'));
        $keyId        = trim((string) $this->ask('Enter Key ID'));
        $clientId     = trim((string) $this->ask('Enter Client ID'));
        $authKey      = trim((string) $this->anticipate(
            'Enter Auth Key filename (located in storage/app/)',
            ['AuthKey_' . $keyId . '.p8'],
            'AuthKey_' . $keyId . '.p8'
        ));
        $callbackUrl  = trim((string) $this->ask(
            'Enter Redirect URI (fully-qualified HTTPS URL)',
            config('app.url') . '/socialite/apple/callback'
        ));
        $intervalDays = (int) $this->ask('Enter client secret refresh interval (days, max 180)', 180);

        // Temporarily set runtime config so buildJwt() can read it
        config([
            'services.apple.redirect'                    => $callbackUrl,
            'services.apple.key_id'                      => $keyId,
            'services.apple.team_id'                     => $teamId,
            'services.apple.auth_key'                    => $authKey,
            'services.apple.client_id'                   => $clientId,
            'services.apple.refresh_token_interval_days' => $intervalDays,
        ]);

        $clientSecret = $this->buildJwt();

        if ($clientSecret === null) {
            return self::FAILURE;
        }

        $this->writeEnv([
            'APPLE_REDIRECT_URI'                => $callbackUrl,
            'APPLE_KEY_ID'                      => $keyId,
            'APPLE_TEAM_ID'                     => $teamId,
            'APPLE_AUTH_KEY'                    => $authKey,
            'APPLE_CLIENT_ID'                   => $clientId,
            'APPLE_CLIENT_SECRET'               => $clientSecret,
            'APPLE_REFRESH_TOKEN_INTERVAL_DAYS' => (string) $intervalDays,
        ]);

        return self::SUCCESS;
    }

    /**
     * Refresh the client secret using credentials already stored in .env / config.
     */
    protected function generateClientSecret(): bool
    {
        $clientSecret = $this->buildJwt();

        if ($clientSecret === null) {
            return false;
        }

        $this->writeEnv(['APPLE_CLIENT_SECRET' => $clientSecret]);

        return true;
    }

    /**
     * Validate the Apple config values and build a signed ES256 JWT client secret.
     *
     * Compatible with lcobucci/jwt ^4.1 and ^5.0.
     */
    protected function buildJwt(): ?string
    {
        $validator = Validator::make(config('services.apple') ?? [], [
            'redirect'                    => 'required|url',
            'key_id'                      => 'required|string',
            'team_id'                     => 'required|string',
            'auth_key'                    => 'required|string',
            'client_id'                   => 'required|string',
            'refresh_token_interval_days' => 'required|numeric|min:1|max:180',
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->reportError($error);
            }

            return null;
        }

        /** @var string $authKeyFilename */
        $authKeyFilename = config('services.apple.auth_key');

        if (! Storage::disk('local')->exists($authKeyFilename)) {
            $this->reportError(
                "{$authKeyFilename} — file not found in the local storage driver path ("
                    . config('filesystems.disks.local.root') . ').'
            );

            return null;
        }

        $privateKey = Storage::disk('local')->get($authKeyFilename);

        try {
            $signer        = new Sha256();
            $signingKey    = InMemory::plainText((string) $privateKey);
            $configuration = Configuration::forSymmetricSigner($signer, $signingKey);
            $now           = new DateTimeImmutable();

            $token = $configuration->builder()
                ->issuedBy((string) config('services.apple.team_id'))
                ->permittedFor('https://appleid.apple.com')
                ->issuedAt($now)
                ->expiresAt($now->modify('+' . config('services.apple.refresh_token_interval_days') . ' days'))
                ->relatedTo((string) config('services.apple.client_id'))
                ->withHeader('kid', config('services.apple.key_id'))
                ->getToken($configuration->signer(), $configuration->signingKey());

            return $token->toString();
        } catch (\Throwable $e) {
            $this->reportError('JWT generation failed: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * Write (or update) a set of key=value pairs in the application's .env file
     * and clear the config cache.
     *
     * @param  array<string, string>  $vars
     */
    protected function writeEnv(array $vars): void
    {
        // Set the updated-at timestamp one day behind so the scheduler's window
        // check doesn't immediately trigger another refresh cycle.
        $vars['APPLE_CLIENT_SECRET_UPDATED_AT'] = (string) (time() - 86400);

        foreach ($vars as $key => $value) {
            $this->setEnvKey($key, $value);
        }

        Artisan::call('config:clear');
        $this->info('Apple configuration written to .env and config cache cleared.');
    }

    /**
     * Set or update a single key=value pair in the .env file.
     */
    protected function setEnvKey(string $key, string $value): void
    {
        $envPath  = app()->environmentFilePath();
        $contents = file_get_contents($envPath);

        if ($contents === false) {
            $this->reportError("Could not read .env file at {$envPath}.");
            return;
        }

        if (str_contains($value, ' ')) {
            $value = '"' . $value . '"';
        }

        $pattern = '/^' . preg_quote($key, '/') . '=.*/m';

        if (preg_match($pattern, $contents)) {
            // Replace ALL occurrences, keeping only one
            $replaced = 0;
            $contents = preg_replace_callback($pattern, function () use ($key, $value, &$replaced) {
                $replaced++;
                return $replaced === 1 ? "{$key}={$value}" : ''; // blank out duplicates
            }, $contents);

            // Clean up blank lines left by removed duplicates
            $contents = preg_replace('/^\s*[\r\n]/m', '', $contents);

            $this->info("Updated  {$key}.");
        } else {
            $contents .= PHP_EOL . "{$key}={$value}";
            $this->info("Added    {$key}.");
        }

        file_put_contents($envPath, $contents);
    }

    /**
     * Return the current raw value for a given key in the .env file contents,
     * or an empty string when the key is absent.
     */
    protected function getExistingEnvValue(string $envContents, string $key): string
    {
        preg_match('/^' . preg_quote($key, '/') . '=[^\r\n]*/m', $envContents, $matches);

        if (isset($matches[0])) {
            return substr($matches[0], strlen($key) + 1);
        }

        return '';
    }

    protected function reportError(string $message): void
    {
        $this->error($message);
        Log::error('[socialite:apple] ' . $message);
    }
}
