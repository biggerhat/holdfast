<?php

namespace App\Game\Sim;

/** Thrown inside the bot once it has made one move, to unwind back to Bot::step(). Not an error. */
final class StepDone extends \Exception {}
