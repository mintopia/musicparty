<?php

namespace App\Exceptions;

use Exception;

/**
 * Thrown when the provider refuses a player command because the Player's current state forbids it ("Restriction violated").
 */
class PlayerRestrictedException extends Exception {}
