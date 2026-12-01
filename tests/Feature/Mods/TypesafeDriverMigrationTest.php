<?php

use App\Enums\AiReviewCriterion;
use App\Models\AiReview;
use App\Models\Mod;
use App\Models\ModSetting;
use App\Models\Party;
use App\Models\PartyModSetting;
use App\Mods\AiRequestReview\AiRequestReviewMod;
use App\Mods\AiRequestReview\DecisionModelReviewer;
use App\Mods\PartyMods;
use App\Services\ModSettingsStore;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

function typesafeMigration(): object
{
    return require database_path('migrations/2026_11_26_110000_move_typesafe_ai_review_parties_to_decision_model.php');
}

function storeRawAiSetting(Party $party, string $code, string $value): void
{
    $modId = Mod::whereCode(AiRequestReviewMod::CODE)->value('id');
    $setting = ModSetting::whereMod_id($modId)->whereCode($code)->firstOrFail();
    PartyModSetting::query()->insert(['party_id' => $party->id, 'mod_setting_id' => $setting->id, 'value' => serialize($value), 'created_at' => now(), 'updated_at' => now()]);
}

function aiReviewValue(Party $party, string $code): mixed
{
    app(ModSettingsStore::class)->forget($party);

    return app(ModSettingsStore::class)->value($party->fresh(), AiRequestReviewMod::CODE, $code);
}

beforeEach(function () {
    Artisan::call('mods:sync');
});

it('moves typesafe parties to the decision model driver pointing at direct TypeSafe', function () {
    $party = Party::factory()->create();
    storeRawAiSetting($party, 'driver', 'typesafe');
    storeRawAiSetting($party, 'model', 'jev-1.2');
    app(PartyMods::class)->enable($party, AiRequestReviewMod::CODE);

    typesafeMigration()->up();

    expect(aiReviewValue($party, 'driver'))->toBe('decision-model')
        ->and(aiReviewValue($party, 'decision_endpoint'))->toBe('https://api.typesafe.ai/v1/systemone')
        ->and(aiReviewValue($party, 'decision_model'))->toBe('jev-1.2');
});

it('keeps the api key and falls back to jev-latest without a model', function () {
    $party = Party::factory()->create();
    storeRawAiSetting($party, 'driver', 'typesafe');
    app(ModSettingsStore::class)->set($party, AiRequestReviewMod::CODE, 'api_key', 'sk-keep-me');

    typesafeMigration()->up();

    expect(aiReviewValue($party, 'decision_model'))->toBe('jev-latest')
        ->and(aiReviewValue($party, 'api_key'))->toBe('sk-keep-me');
});

it('treats an enabled party with no stored driver as typesafe because that was the default', function () {
    $party = Party::factory()->create();
    app(PartyMods::class)->enable($party, AiRequestReviewMod::CODE);

    typesafeMigration()->up();

    expect(aiReviewValue($party, 'driver'))->toBe('decision-model')
        ->and(aiReviewValue($party, 'decision_endpoint'))->toBe('https://api.typesafe.ai/v1/systemone');
});

it('leaves other drivers and disabled parties alone', function () {
    $chat = Party::factory()->create();
    storeRawAiSetting($chat, 'driver', 'openai-compatible');
    storeRawAiSetting($chat, 'decision_endpoint', 'https://example.test/decisions');
    $disabled = Party::factory()->create();

    typesafeMigration()->up();

    expect(aiReviewValue($chat, 'driver'))->toBe('openai-compatible')
        ->and(aiReviewValue($chat, 'decision_endpoint'))->toBe('https://example.test/decisions')
        ->and(PartyModSetting::query()->where('party_id', $disabled->id)->exists())->toBeFalse();
});

function confidenceMigration(): object
{
    return require database_path('migrations/2026_11_27_110000_convert_ai_review_confidence_threshold_to_percentage.php');
}

it('converts a stored confidence fraction to a percentage and back', function () {
    $party = Party::factory()->create();
    $modId = Mod::whereCode(AiRequestReviewMod::CODE)->value('id');
    ModSetting::whereMod_id($modId)->whereCode('confidence_percentage')->update(['code' => 'confidence_threshold']);
    storeRawAiSetting($party, 'confidence_threshold', 0.65);

    confidenceMigration()->up();

    expect(aiReviewValue($party, 'confidence_percentage'))->toBe(65);

    confidenceMigration()->down();

    expect(ModSetting::whereMod_id($modId)->whereCode('confidence_threshold')->exists())->toBeTrue()
        ->and(DB::table('party_mod_settings')->where('party_id', $party->id)->value('value'))->toBe(serialize(0.65));
});

function guidelinesMigration(): object
{
    return require database_path('migrations/2026_12_01_120000_overwrite_ai_review_guidelines_with_default_prompt.php');
}

it('overwrites custom guidelines and sets the default for enabled parties', function () {
    $custom = Party::factory()->create();
    storeRawAiSetting($custom, 'guidelines', 'Only polka');
    $enabled = Party::factory()->create();
    app(PartyMods::class)->enable($enabled, AiRequestReviewMod::CODE);
    $untouched = Party::factory()->create();

    guidelinesMigration()->up();

    expect(aiReviewValue($custom, 'guidelines'))->toBe(DecisionModelReviewer::DEFAULT_GUIDELINES)
        ->and(aiReviewValue($enabled, 'guidelines'))->toBe(DecisionModelReviewer::DEFAULT_GUIDELINES)
        ->and(PartyModSetting::query()->where('party_id', $untouched->id)->exists())->toBeFalse();
});

it('overwrites a deliberately emptied guidelines setting too', function () {
    $party = Party::factory()->create();
    app(PartyMods::class)->enable($party, AiRequestReviewMod::CODE);
    app(ModSettingsStore::class)->set($party, AiRequestReviewMod::CODE, 'guidelines', '');

    guidelinesMigration()->up();

    expect(aiReviewValue($party, 'guidelines'))->toBe(DecisionModelReviewer::DEFAULT_GUIDELINES);
});

it('renames the explicit review criterion to offensive', function () {
    $party = Party::factory()->create();
    $explicit = AiReview::factory()->for($party)->create();
    $vibe = AiReview::factory()->for($party)->create();
    DB::table('ai_reviews')->where('id', $explicit->id)->update(['criterion' => 'explicit']);
    DB::table('ai_reviews')->where('id', $vibe->id)->update(['criterion' => 'vibe']);

    (require database_path('migrations/2026_12_01_120100_rename_explicit_ai_review_criterion_to_offensive.php'))->up();

    expect(AiReview::find($explicit->id)->criterion)->toBe(AiReviewCriterion::Offensive)
        ->and(AiReview::find($vibe->id)->criterion)->toBe(AiReviewCriterion::Vibe);
});
