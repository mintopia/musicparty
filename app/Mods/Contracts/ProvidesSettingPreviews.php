<?php

namespace App\Mods\Contracts;

interface ProvidesSettingPreviews
{
    /**
     * @return array<string, array<string, mixed>> Preview data for the settings screen, keyed by setting code.
     */
    public function settingPreviews(): array;
}
