<?php

namespace App\Mods\AiRequestReview;

use App\Enums\AiReviewCriterion;
use App\Enums\SettingType;
use App\Jobs\RefreshPartyVibeSummary;
use App\Models\Party;
use App\Mods\Contracts\ContributesRequestRules;
use App\Mods\Contracts\Mod;
use App\Mods\Contracts\ProvidesSettingPreviews;
use App\Mods\Contracts\ValidatesSettings;
use App\Mods\SettingDefinition;
use App\Services\ModSettingsStore;
use App\Support\Outbound\EndpointGuard;
use App\Support\Outbound\UnsafeEndpointException;
use Illuminate\Support\Facades\Cache;

class AiRequestReviewMod implements ContributesRequestRules, Mod, ProvidesSettingPreviews, ValidatesSettings
{
    public const CODE = 'ai-request-review';

    public function code(): string
    {
        return self::CODE;
    }

    public function name(): string
    {
        return 'AI Request Review';
    }

    public function description(): string
    {
        return 'Asks an AI model to review each new Request, allowing it, flagging it for managers or rejecting it with a reason.';
    }

    public function settings(): array
    {
        return [
            new SettingDefinition('driver', 'Driver', SettingType::stChoice, AiRequestReviewRule::DRIVER_DECISION_MODEL, 'TypeSafe scores the request with a decision model through OpenRouter or direct TypeSafe; OpenAI-compatible asks a chat model.', options: [AiRequestReviewRule::DRIVER_DECISION_MODEL => 'TypeSafe', AiRequestReviewRule::DRIVER_OPENAI_COMPATIBLE => 'OpenAI-compatible']),
            new SettingDefinition('endpoint', 'Endpoint', SettingType::stString, null, 'Base URL of the OpenAI-compatible API. Must be a public address; private, loopback or docker-network hosts need Allow internal endpoints.', validation: ['url']),
            new SettingDefinition('api_key', 'API Key', SettingType::stSecret, null, 'Used by both engines. Stored encrypted and never shown again.'),
            new SettingDefinition('model', 'Model', SettingType::stString, null, 'OpenAI-compatible only. The chat model to ask.'),
            new SettingDefinition('decision_endpoint', 'TypeSafe endpoint', SettingType::stString, DecisionModelReviewer::OPENROUTER_ENDPOINT, 'TypeSafe only. An http or https URL; direct TypeSafe is https://api.typesafe.ai/v1/systemone. Checked when saved.', validation: ['url']),
            new SettingDefinition('decision_model', 'TypeSafe model', SettingType::stString, DecisionModelReviewer::DEFAULT_MODEL, 'TypeSafe only. Use jev-latest for direct TypeSafe.'),
            new SettingDefinition('confidence_percentage', 'Confidence threshold (%)', SettingType::stInteger, DecisionModelReviewer::DEFAULT_CONFIDENCE_PERCENTAGE, 'TypeSafe only. When the model is at least this confident, its rating is acted on; below it, the request is allowed.', validation: ['min:0', 'max:100']),
            new SettingDefinition('include_party_context', 'Include party context', SettingType::stBoolean, true, 'Sends the model a short music-only summary of this Party: recent, best-rated and most downvoted tracks, the most upvoted and downvoted requests, top artists and a few stats. No names or user data.'),
            new SettingDefinition('timeout', 'Timeout (seconds)', SettingType::stInteger, 10, 'Capped at 20 seconds.', validation: ['min:1', 'max:20']),
            new SettingDefinition('guidelines', 'Guidelines', SettingType::stText, DecisionModelReviewer::DEFAULT_GUIDELINES, 'Instructions for the AI reviewer: what this Party does and does not want. Starts with a sensible default you can edit.'),
            new SettingDefinition('allow_internal_endpoints', 'Allow internal endpoints', SettingType::stBoolean, false, 'Site admins only. Allows private, loopback or link-local endpoints, for self-hosted models. Off by default; otherwise a LAN IP or docker service name is refused when saving.', instanceOnly: true),
        ];
    }

    public function settingPreviews(): array
    {
        $levels = [];
        foreach (DecisionModelReviewer::CRITERIA as $level => $label) {
            $levels[] = ['key' => (string) $level, 'label' => $label];
        }
        $criteria = [];
        foreach (AiReviewCriterion::definitions() as $key => $description) {
            $criteria[] = ['key' => $key, 'label' => $description];
        }

        return ['guidelines' => [
            'prefix' => DecisionModelReviewer::PARTY_INSTRUCTIONS_PREFIX,
            'drivers' => [
                AiRequestReviewRule::DRIVER_DECISION_MODEL => [
                    ['title' => DecisionModelReviewer::QUESTION_ID, 'instructions' => DecisionModelReviewer::SCORE_STEM, 'options' => $levels],
                    ['title' => DecisionModelReviewer::CRITERION_QUESTION_ID, 'instructions' => DecisionModelReviewer::CRITERION_STEM, 'options' => $criteria],
                ],
                AiRequestReviewRule::DRIVER_OPENAI_COMPATIBLE => [
                    ['title' => 'System prompt', 'instructions' => RequestReviewAgent::fixedInstructions(), 'options' => []],
                ],
            ],
        ]];
    }

    public function validateSettings(array $submitted): array
    {
        $guard = app(EndpointGuard::class);
        $allowInternal = app(ModSettingsStore::class)->instanceValue(self::CODE, 'allow_internal_endpoints') === true;
        $errors = [];
        foreach (self::endpointCodesFor($submitted['driver'] ?? null) as $code) {
            $value = $submitted[$code] ?? null;
            if (! is_string($value) || $value === '') {
                continue;
            }
            try {
                $guard->assertSafe($value, $allowInternal);
            } catch (UnsafeEndpointException $e) {
                $errors[$code] = $e->getMessage().($allowInternal ? '.' : '. Self-hosted endpoints on private addresses need a site admin to enable Allow internal endpoints.');
            }
        }

        return $errors;
    }

    /**
     * @return list<string>
     */
    public static function endpointCodesFor(mixed $driver): array
    {
        return match ($driver) {
            AiRequestReviewRule::DRIVER_DECISION_MODEL => ['decision_endpoint'],
            AiRequestReviewRule::DRIVER_OPENAI_COMPATIBLE => ['endpoint'],
            default => ['endpoint', 'decision_endpoint'],
        };
    }

    public function modRequestRules(): array
    {
        return [];
    }

    public function aiRequestRules(): array
    {
        return [app(AiRequestReviewRule::class)];
    }

    public function scheduledActions(): array
    {
        return [];
    }

    public function onEnable(Party $party): void
    {
        if (! Cache::has(PartyVibeSummary::cacheKey($party))) {
            RefreshPartyVibeSummary::debounced($party);
        }
    }

    public function onDisable(Party $party): void {}
}
