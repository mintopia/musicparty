<?php

namespace App\Services\Notifications\Messages;

/**
 * Implemented by a message whose JSON `event` differs from its Notification's event, such as problem.started and problem.cleared.
 */
interface NamesItsEvent
{
    public function eventName(): string;
}
