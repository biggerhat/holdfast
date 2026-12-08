<?php

return [
    /*
    | How long a bot waits between each thing it does (a step, a card, ending its turn), in milliseconds, so people can
    | watch it play. 0 makes bots finish their whole turn the instant it is theirs (used by the tests and the simulator).
    */
    // Draw the turn order before turn 1 (off in tests and e2e, which rely on the creator going first).
    'shuffle_turn_order' => (bool) env('HOLDFAST_SHUFFLE_TURN_ORDER', true),
    'bot_delay_ms' => (int) env('HOLDFAST_BOT_DELAY_MS', 1500),
];
