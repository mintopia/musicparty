<?php

namespace App\Enums;

enum AiReviewCriterion: string
{
    case None = 'none';
    case Guidelines = 'guidelines';
    case Offensive = 'offensive';
    case Vibe = 'vibe';
    case Troll = 'troll';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::None => 'Fits the party',
            self::Guidelines => 'Guidelines',
            self::Offensive => 'Offensive',
            self::Vibe => 'Vibe',
            self::Troll => 'Troll',
            self::Other => 'Other',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::None => 'Acceptable, fits the party',
            self::Guidelines => 'Breaks the party instructions',
            self::Offensive => 'Hateful, slur-laden or otherwise offensive content, or explicit content the party instructions rule out',
            self::Vibe => 'Genre or vibe clashes with what the party has been playing and rating',
            self::Troll => 'Joke, meme, troll, novelty or non-music request (sound effects, white noise, 10-hour loops, sped-up or nightcore edits of an unrelated track)',
            self::Other => 'Unsuitable for another reason',
        };
    }

    public static function prefixReason(?self $criterion, string $reason): string
    {
        return $criterion === null ? $reason : "{$criterion->label()}: {$reason}";
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return array<string, string>
     */
    public static function definitions(): array
    {
        $definitions = [];
        foreach (self::cases() as $case) {
            $definitions[$case->value] = $case->description();
        }

        return $definitions;
    }
}
