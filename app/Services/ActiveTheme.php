<?php

namespace App\Services;

use App\Models\Theme;
use Illuminate\Support\Facades\Cache;

class ActiveTheme
{
    public const CACHE_KEY = 'theme.active';

    private bool $resolved = false;

    private ?Theme $theme = null;

    public function current(): ?Theme
    {
        if (! $this->resolved) {
            $cached = Cache::rememberForever(self::CACHE_KEY, fn (): Theme|false => Theme::whereActive(true)->first() ?? false);
            $this->theme = $cached instanceof Theme ? $cached : null;
            $this->resolved = true;
        }

        return $this->theme;
    }

    public function darkMode(): bool
    {
        return (bool) $this->current()?->dark_mode;
    }

    /**
     * The primary colour as the integer Discord embeds take, expanding #RGB shorthand and dropping any alpha.
     */
    public function primaryAsInt(): int
    {
        $hex = ltrim($this->current()?->validTokens()['primary'] ?? Theme::COLOUR_DEFAULTS['primary'], '#');
        if (strlen($hex) <= 4) {
            $hex = implode('', array_map(fn (string $c): string => $c.$c, str_split(substr($hex, 0, 3))));
        }

        return (int) hexdec(substr($hex, 0, 6));
    }

    /**
     * @return array{tokens: array<string, string>, stylesheet: string, darkMode: bool}|null
     */
    public function shared(): ?array
    {
        $theme = $this->current();
        if ($theme === null) {
            return null;
        }

        return [
            'tokens' => $theme->validTokens(),
            'stylesheet' => $theme->stylesheetUrl(),
            'darkMode' => $theme->dark_mode,
        ];
    }
}
