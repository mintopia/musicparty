<?php

namespace App\Mods\Whamageddon;

use App\Models\Party;
use App\Services\ModSettingsStore;

final readonly class QuietHours
{
    public function __construct(public bool $enabled, public int $from, public int $until) {}

    public static function forParty(Party $party, ModSettingsStore $settings): self
    {
        return new self(
            (bool) $settings->value($party, WhamageddonMod::CODE, 'quiet_hours', true),
            (int) $settings->value($party, WhamageddonMod::CODE, 'quiet_from_hour', 2),
            (int) $settings->value($party, WhamageddonMod::CODE, 'quiet_until_hour', 10),
        );
    }

    public function contains(int $hour): bool
    {
        if (! $this->enabled || $this->from === $this->until) {
            return false;
        }
        if ($this->from < $this->until) {
            return $hour >= $this->from && $hour < $this->until;
        }

        return $hour >= $this->from || $hour < $this->until;
    }

    public function isActive(): bool
    {
        return $this->enabled && $this->from !== $this->until;
    }
}
