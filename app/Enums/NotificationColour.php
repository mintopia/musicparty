<?php

namespace App\Enums;

/**
 * Discord embed side-bar colours for the Notification messages that do not follow the Party theme.
 */
enum NotificationColour: int
{
    case Alert = 0xED4245;
    case Recovered = 0x57F287;
    case Warning = 0xF59F00;
    case Approved = 0x2FB344;
    case Rejected = 0xD63939;
}
