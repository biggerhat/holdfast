<?php

namespace App\Notifications;

use App\Models\Game;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells a signed-in player of a slow-paced game that it is their move. */
class YourTurn extends Notification
{
    public function __construct(public readonly Game $game, public readonly bool $answering) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $hours = $this->game->turn_hours;
        if ($this->game->game_type === Game::TYPE_GAUNTLET) {
            return (new MailMessage)
                ->subject('Gauntlet: a new round is waiting')
                ->line('Your shop is open for the next round of your run.')
                ->line("You have {$hours} hours; after that a computer player plays the round for you.")
                ->action('Open your run', route('gauntlet.runs.show', $this->game));
        }

        return (new MailMessage)
            ->subject($this->answering ? 'Holdfast: a card is waiting for your answer' : 'Holdfast: it is your turn')
            ->line($this->answering ? 'Someone played a card that affects you.' : 'It is your move in your Holdfast match.')
            ->line("You have {$hours} hours; after that the game plays on without you.")
            ->action('Open the match', route('games.show', $this->game));
    }
}
