<?php

namespace App\Game\Engine;

use RuntimeException;

/** A command the rules do not allow. The message is safe to show the player. */
final class RuleViolation extends RuntimeException {}
