<?php

namespace App\Enums;

use App\Mods\AiRequestReview\AiRequestReviewRule;
use App\Services\Requests\RequestRule;
use App\Services\Requests\Rules\AcceptingRequestsRule;
use App\Services\Requests\Rules\BannedMemberRule;
use App\Services\Requests\Rules\ExplicitRule;
use App\Services\Requests\Rules\MaxLengthRule;
use App\Services\Requests\Rules\MinLengthRule;
use App\Services\Requests\Rules\ModerationRule;
use App\Services\Requests\Rules\NextTrackRule;
use App\Services\Requests\Rules\QueueMixLimitRule;
use App\Services\Requests\Rules\RecentlyPlayedRule;
use App\Services\Requests\Rules\ReservedTrackRule;
use App\Services\Requests\Rules\SimilarTrackRule;
use App\Services\Requests\Rules\TooManyRequestsRule;

/**
 * Why a submitted Request was refused; a fixed list so the metric label stays bounded.
 */
enum RequestRefusalReason: string
{
    case NotAccepting = 'not_accepting';
    case RequestLimit = 'request_limit';
    case QueueMixLimit = 'queue_mix_limit';
    case Banned = 'banned';
    case TooShort = 'too_short';
    case TooLong = 'too_long';
    case Explicit = 'explicit';
    case Moderation = 'moderation';
    case Similar = 'similar';
    case RecentlyPlayed = 'recently_played';
    case PlayingNext = 'playing_next';
    case Reserved = 'reserved';
    case AiReview = 'ai_review';
    case ModRule = 'mod_rule';

    public static function fromRule(RequestRule $rule): self
    {
        return match ($rule::class) {
            AcceptingRequestsRule::class => self::NotAccepting,
            TooManyRequestsRule::class => self::RequestLimit,
            QueueMixLimitRule::class => self::QueueMixLimit,
            BannedMemberRule::class => self::Banned,
            MinLengthRule::class => self::TooShort,
            MaxLengthRule::class => self::TooLong,
            ExplicitRule::class => self::Explicit,
            ModerationRule::class => self::Moderation,
            SimilarTrackRule::class => self::Similar,
            RecentlyPlayedRule::class => self::RecentlyPlayed,
            NextTrackRule::class => self::PlayingNext,
            ReservedTrackRule::class => self::Reserved,
            AiRequestReviewRule::class => self::AiReview,
            default => self::ModRule,
        };
    }
}
