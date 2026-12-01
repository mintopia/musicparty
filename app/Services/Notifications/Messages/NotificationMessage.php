<?php

namespace App\Services\Notifications\Messages;

use App\Models\Party;

/**
 * One event's content in each destination format. Implementations hold their own subject.
 */
abstract class NotificationMessage
{
    /**
     * @param  int  $subjectId  The id of the record that triggered the event
     * @param  array<string, mixed>  $context  Details that cannot be re-read later, such as a deleted record
     */
    final public function __construct(protected readonly Party $party, protected readonly int $subjectId = 0, protected readonly array $context = []) {}

    /**
     * A made-up message in the same shape as the real one, for Send test, with no database record behind it.
     */
    abstract public static function sample(Party $party): static;

    /**
     * False when the subject was superseded or removed while the delivery waited, so nothing should be posted.
     */
    abstract public function isCurrent(): bool;

    /**
     * The `data` member of the JSON envelope.
     *
     * @return array<string, mixed>
     */
    abstract public function data(): array;

    /**
     * The Discord embed, without the Party footer; null fields are dropped.
     *
     * @return array<string, mixed>
     */
    abstract protected function embed(): array;

    /**
     * The JSON `event` when it differs from the Notification's event, such as problem.started and problem.cleared.
     */
    public function eventName(): ?string
    {
        return null;
    }

    /**
     * The Discord webhook body, with mentions switched off.
     *
     * @return array<string, mixed>
     */
    public function discord(): array
    {
        $embed = $this->embed() + ['footer' => ['text' => "{$this->party->name} · {$this->party->code}"]];

        return [
            'embeds' => [array_filter($embed, fn (mixed $value): bool => $value !== null)],
            'allowed_mentions' => ['parse' => []],
        ];
    }
}
