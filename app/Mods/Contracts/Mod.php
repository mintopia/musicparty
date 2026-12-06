<?php

namespace App\Mods\Contracts;

use App\Models\Party;
use App\Mods\ScheduledAction;
use App\Mods\SettingDefinition;

// #region contract
interface Mod
{
    public function code(): string;

    public function name(): string;

    public function description(): string;

    /** @return list<SettingDefinition> */
    public function settings(): array;

    /** @return list<ScheduledAction> */
    public function scheduledActions(): array;

    public function onEnable(Party $party): void;

    public function onDisable(Party $party): void;
}
// #endregion contract
