<?php

namespace App\Console\Commands;

use App\Enums\AiFeature;
use App\Models\AiSetting;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('ai:platform-key {--provider=} {--model=} {--key=} {--limit= : Monthly token cap, 0 for unlimited} {--remove : Delete the platform credential}')]
#[Description('Provision the capped platform-default AI credential that powers zero-config orgs')]
class SetPlatformAiKey extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if ($this->option('remove')) {
            AiSetting::query()->where('owner_type', 'platform')->delete();
            $this->info('Platform AI credential removed: orgs without keys lose AI until they add their own.');

            return self::SUCCESS;
        }

        $provider = $this->option('provider') ?? $this->choice(
            'Provider',
            ['openai', 'anthropic', 'openrouter', 'groq', 'mistral', 'gemini', 'deepseek', 'nvidia'],
            0,
        );
        $model = $this->option('model') ?? $this->ask('Model (e.g. gpt-4o-mini)');
        $key = $this->option('key') ?? $this->secret('API key');
        $limit = (int) ($this->option('limit') ?? $this->ask('Monthly token cap (0 for unlimited)', '200000'));

        $validated = validator(
            ['provider' => $provider, 'model' => $model, 'key' => $key, 'limit' => $limit],
            [
                'provider' => ['required', 'string'],
                'model' => ['required', 'string', 'max:100'],
                'key' => ['required', 'string', 'min:20'],
                'limit' => ['required', 'integer', 'min:0'],
            ],
        )->validate();

        AiSetting::updateOrCreate(
            ['owner_type' => 'platform', 'owner_id' => 0],
            [
                'provider' => $validated['provider'],
                'model' => $validated['model'],
                // The encrypted cast handles encryption; never pre-encrypt.
                'api_key' => $validated['key'],
                'features' => array_map(fn (AiFeature $feature): string => $feature->value, AiFeature::cases()),
                'allow_all_members' => true,
                'allowed_user_ids' => null,
                'allowed_roles' => null,
                'monthly_token_limit' => $validated['limit'],
            ],
        );

        $this->info("Platform AI credential stored (cap: {$validated['limit']} tokens/month).");

        return self::SUCCESS;
    }
}
