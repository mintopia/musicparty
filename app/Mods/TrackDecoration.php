<?php

namespace App\Mods;

// #region definition
final readonly class TrackDecoration
{
    public function __construct(
        public ?string $displayName = null,
        public ?string $label = null,
        public ?string $cssClass = null,
        public ?string $accent = null,
        public ?int $quietFrom = null,
        public ?int $quietUntil = null,
    ) {}
    // #endregion definition

    /**
     * @return array{displayName?: string, label?: string, class?: string, accent?: string, quietFrom?: int, quietUntil?: int}
     */
    public function toArray(): array
    {
        return array_filter([
            'displayName' => $this->displayName,
            'label' => $this->label,
            'class' => $this->cssClass,
            'accent' => $this->accent,
            'quietFrom' => $this->quietFrom,
            'quietUntil' => $this->quietUntil,
        ], fn (string|int|null $value): bool => $value !== null);
    }
}
