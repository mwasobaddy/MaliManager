<?php

namespace App\Console\Commands;

use App\Models\ApiKey;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Mint a partner API key: the plaintext is printed once and never
 * stored — only its hash and lookup prefix persist. Hand the output
 * to the partner; it cannot be recovered later, only rotated.
 */
class CreateApiKey extends Command
{
    protected $signature = 'api:key {--user= : Owner user id} {--name=Partner} {--scopes=listings:read} {--quota=1000 : Requests per rolling day} {--days=365 : Lifetime in days, 0 for no expiry}';

    protected $description = 'Mint a scoped, quota-counted partner API key';

    public function handle(): int
    {
        $user = $this->option('user')
            ? User::query()->whereKey((int) $this->option('user'))->first()
            : User::query()->orderBy('id')->first();

        if ($user === null) {
            $this->error('No user to own the key.');

            return self::FAILURE;
        }

        $scopes = array_values(array_intersect(
            array_map(trim(...), explode(',', (string) $this->option('scopes'))),
            ApiKey::SCOPES,
        ));

        if ($scopes === []) {
            $this->error('No valid scopes. Available: '.implode(', ', ApiKey::SCOPES));

            return self::FAILURE;
        }

        $plain = 'mm_'.Str::random(40);

        $key = ApiKey::create([
            'user_id' => $user->id,
            'name' => (string) $this->option('name'),
            'prefix' => mb_substr($plain, 0, 8),
            'token_hash' => hash('sha256', $plain),
            'scopes' => $scopes,
            'quota_per_day' => max(1, (int) $this->option('quota')),
            'expires_at' => ((int) $this->option('days')) > 0 ? now()->addDays((int) $this->option('days')) : null,
        ]);

        $this->info("Key #{$key->id} minted for {$user->email} (scopes: ".implode(',', $scopes).', quota: '.$key->quota_per_day.'/day).');
        $this->line('Store this now — it is shown once and never again:');
        $this->line($plain);

        return self::SUCCESS;
    }
}
