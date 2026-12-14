<?php

namespace App\Services\Game;

use App\Game\Board\Maps;
use App\Game\Cards\CardRegistry;
use App\Game\Cards\ContestClass;
use App\Game\Draft\Draft;
use App\Game\Engine\Deployment;
use App\Game\Engine\GameMatch;
use App\Game\Engine\Phase;
use App\Game\Engine\PlayerState;
use App\Game\Hex\Hex;
use App\Game\Puzzles\Puzzle;
use App\Game\Puzzles\PuzzleBook;
use App\Models\Game;
use App\Models\Seat;

/**
 * What one viewer is allowed to see of a game. This is the only place game state is turned into page data,
 * and the only place a hand is revealed: to the seat that holds it.
 */
class GameView
{
    public function __construct(private readonly CardRegistry $registry, private readonly GameService $games) {}

    /** @return array<string, mixed> */
    public function for(Game $game, ?Seat $viewer): array
    {
        $seats = $game->seats()->get();
        $view = [
            'uuid' => $game->uuid,
            'status' => $game->status,
            'version' => $game->version,
            'max_players' => $game->max_players,
            'mode' => $game->mode,
            'practice' => (bool) $game->practice,
            'puzzle' => $this->puzzle($game),
            'draft' => $game->draft === null ? null : $this->draft($game->draft),
            'deploy_choice' => (bool) $game->deploy_choice,
            'team_mode' => (bool) $game->team_mode,
            'turn_hours' => $game->turn_hours,
            'turn_seconds_left' => $game->turn_deadline === null ? null : max(0, (int) now()->diffInSeconds($game->turn_deadline, false)),
            'waiting_on' => $game->deadline_actor === null ? null : intdiv($game->deadline_actor, 2),
            'deploy' => $game->status === Game::DEPLOYING && $game->deploy !== null ? $this->deploy($game, $viewer?->number) : null,
            'map' => $game->map,
            'map_label' => Maps::NAMES[$game->map] ?? Maps::NAMES['classic'],
            'winner_seat' => $game->winner_seat,
            // a bot is to act: the clients take turns nudging it along at this pace
            'bot_turn' => $game->status === Game::ACTIVE && $game->bot_ready_at !== null,
            'bot_delay_ms' => $this->games->botDelayMs(),
            'you' => $viewer?->number,
            // a finished game a guest played: signing in lets them keep it in their history
            'claimable' => $game->status === Game::FINISHED && $game->puzzle === null && $viewer !== null && $viewer->user_id === null && ! $viewer->is_bot,
            'seats' => $seats->map(fn (Seat $s) => [
                'number' => $s->number, 'name' => $s->name, 'champion' => $s->champion, 'coach' => $s->coach, 'sponsor' => $s->sponsor,
                'champion_name' => $this->componentName('champions', $s->champion), 'coach_name' => $this->componentName('coaches', $s->coach), 'sponsor_name' => $this->componentName('sponsors', $s->sponsor),
                'team' => $game->team_mode ? Game::teamOf($s->number) : null, 'is_host' => $s->isHost(), 'is_bot' => $s->is_bot, 'bot_style' => $s->bot_style, 'bot_level' => $s->bot_level,
            ])->all(),
            'match' => null,
        ];

        if ($game->state !== null) {
            $view['match'] = $this->match($game, $this->games->match($game), $viewer?->number);
            $view['log'] = $game->events()->latest('id')->limit(60)->get()->reverse()->values()
                ->map(fn ($e) => ['id' => $e->id, 'type' => $e->type, 'data' => $e->data])->all();
        }

        return $view;
    }

    /** The board and who has chosen where, while players pick their starting tiles. Picks are public, one at a time. @return array<string, mixed> */
    private function deploy(Game $game, ?int $viewer): array
    {
        [$board] = $this->games->deployBoard($game);
        $picker = GameService::deployPicker($game->deploy);

        return [
            'order' => $game->deploy['order'],
            'picker' => $picker,
            'picks' => (object) $game->deploy['picks'],
            'cells' => array_map(fn (Hex $h) => [
                'key' => $h->key(), 'q' => $h->q, 'r' => $h->r, 'owner' => null, 'claimable' => $board->isClaimable($h), 'terrain' => $board->terrainAt($h)->value,
            ], $board->grid->cells()),
            'walls' => $board->walls(),
            'legal' => $picker !== null && $picker === $viewer ? Deployment::legal($board, $game->deploy['picks'], $picker) : [],
            'min_distance' => Deployment::MIN_DISTANCE,
        ];
    }

    /** @param  array<string, mixed>  $d @return array<string, mixed> */
    private function draft(array $d): array
    {
        $stage = Draft::stage($d);

        return [
            'order' => $d['order'], 'step' => $d['step'], 'total' => Draft::total($d), 'stage' => $stage, 'picker' => Draft::picker($d),
            'picks' => array_map(fn ($p) => (object) $p, $d['picks']),   // public: everyone sees every pick
            'available' => $stage === null ? [] : Draft::available($d, $this->registry->componentIds(Draft::KINDS[$stage])),
        ];
    }

    /** @return array<string, mixed> */
    private function match(Game $game, GameMatch $m, ?int $viewer): array
    {
        $cells = array_map(fn (Hex $h) => [
            'key' => $h->key(), 'q' => $h->q, 'r' => $h->r,
            'owner' => $m->board->ownerOf($h), 'claimable' => $m->board->isClaimable($h),
            'terrain' => $m->board->terrainAt($h)->value,
        ], $m->board->grid->cells());

        $players = array_values(array_map(fn (PlayerState $p) => [
            'seat' => $p->id,
            'energy' => $p->energy,
            'energy_cap' => $m->energyCapOf($p->id),
            'health' => $p->health,
            'max_health' => $p->stats->health,
            'speed' => $m->speedOf($p->id),
            'range' => $m->rangeOf($p->id, false),
            'flies' => $m->hasPerk($p->id, 'flight'),
            'equipment' => $p->equipment,
            'signature' => [
                'action' => $p->stats->signatureAction,
                'reaction' => $p->stats->signatureReaction,
                'passive' => $p->stats->passiveName === null ? null : ['name' => $p->stats->passiveName, 'text' => $p->stats->passiveText],
            ],
            'hex' => $p->hex?->key(),
            'drones' => $p->drones,
            'eliminated' => $p->eliminated,
            'defeated' => $p->isDefeated(),
            'tiles' => $m->board->countOwnedBy($p->id),
            'hand_count' => $p->veiled && $p->id !== $viewer ? null : count($p->deck->hand),
            'rooted' => $p->rooted || $p->skipMoveThisTurn,
            'silenced' => $p->silenced,
            'ward' => $p->ward,
            'cloaked' => $p->cloaked,
            'veiled' => $p->veiled,
            'renown' => $p->renown,
            'bounty' => $p->bounty,
            'incoming' => array_sum(array_column($p->deferred, 'amount')),
            'forecast' => $p->forecast === null ? null : $p->forecast['kind'],
            'max_hand' => $m->maxHandSize($p->id),
            'draw_count' => count($p->deck->draw),
            // a discard pile is face up
            'discard' => $p->veiled && $p->id !== $viewer ? [] : array_map(fn (int $i) => $p->deck->definitionId($i), $p->deck->discard),
        ], $m->players));

        $match = [
            'cells' => $cells,
            'walls' => $m->board->walls(),
            'structures' => (object) $m->board->allStructures(),
            'built' => $m->builtThisTurn,
            'structure_costs' => ['tower' => $m->rules->towerCost, 'depot' => $m->rules->depotCost, 'barricade' => $m->rules->barricadeCost],
            'max_structures' => $m->rules->maxStructures,
            'players' => $players,
            'turn' => [
                'active' => $m->activePlayerId(),
                'round' => $m->round,
                'phase' => $m->phase->value,
                'remaining_move' => $m->remainingMovement($m->activePlayerId()),
                'tiles_to_win' => $m->rules->tilesToWin($m->board->claimableCount()),
                'energy_cap' => $m->rules->energyCap,
                'round_limit' => $m->rules->roundLimit,
                'overload_from' => $m->rules->overloadFromRound,
            ],
            'cards' => array_map(fn ($c) => $c->toArray(), $this->registry->cards()),
            'pending' => $m->pending === null ? null : [
                'stage' => $m->stage(),
                'source' => $m->pending['source'],
                'responder' => $m->reactionResponder(),
                'card' => $m->pending['card'],
                'target_player' => $m->pending['target_player'],
                'target_hex' => $m->pending['target_hex'],
                'struggle' => $m->stage() === 'struggle' ? [
                    'attacker' => $m->pending['struggle']['attacker'],
                    'defender' => $m->pending['struggle']['defender'],
                    'attacker_bid' => $m->pending['struggle']['a_bid'],
                    'defender_bid' => $m->pending['struggle']['d_bid'],
                    'turn' => $m->pending['struggle']['turn'],
                    'standing' => $m->standingBid(),
                    'attacker_credit' => $m->pending['struggle']['a_credit'] ?? 0,
                    'defender_credit' => $m->pending['struggle']['d_credit'] ?? 0,
                    'attacker_cards' => $m->pending['struggle']['a_n'] ?? 0,
                    'defender_cards' => $m->pending['struggle']['d_n'] ?? 0,
                ] : null,
                // the target of a Contestable card may answer it with a struggle instead of a Reaction
                'can_contest' => $viewer !== null && $m->stage() === 'respond' && $m->reactionResponder() === $viewer
                    && $this->registry->card($m->pending['card'])->contest === ContestClass::Contestable
                    && $m->pending['target_player'] === $viewer && $m->players[$viewer]->energy >= 1,
                'seconds_left' => $game->pending_until === null ? 0 : max(0, (int) now()->diffInSeconds($game->pending_until, false)),
            ],
            'mine' => null,
        ];

        if ($viewer !== null && isset($m->players[$viewer])) {
            $mine = $m->players[$viewer];
            $match['mine'] = [
                'hand' => array_map(fn (int $i) => [
                    'instance' => $i,
                    'card' => $mine->deck->definitionId($i),
                    'options' => $m->cardOptions($viewer, $i),
                ], $mine->deck->hand),
                // only the traps this player set: nobody else is ever told where a trap is
                'traps' => (object) $m->board->trapsOf($viewer),
                // enemy traps revealed by a Communications Array this player owns
                'spotted' => (object) $m->spottedTraps($viewer),
                'signature' => array_values(array_filter(array_map(
                    fn (int $i) => $m->cardIdOf($viewer, $i) === null ? null : [
                        'instance' => $i,
                        'card' => $m->cardIdOf($viewer, $i),
                        'options' => $m->cardOptions($viewer, $i),
                        'used' => $i === GameMatch::SIGNATURE_ACTION ? $mine->sigActionUsed : $mine->sigReactionUsed,
                    ],
                    [GameMatch::SIGNATURE_ACTION, GameMatch::SIGNATURE_REACTION],
                ))),
                // the top of the draw pile, as far as Foresight has let this player look (never anyone else's)
                'peek' => array_map(fn (int $i) => $mine->deck->definitionId($i), array_slice($mine->deck->draw, 0, min($mine->peek, count($mine->deck->draw)))),
                // enemy hands this player has been shown by Reveal, until their next turn
                'seen_hands' => (object) collect($mine->spy)->mapWithKeys(fn (int $s) => [$s => array_map(fn (int $i) => $m->players[$s]->deck->definitionId($i), $m->players[$s]->deck->hand)])->all(),
                'pitches_left' => $m->pitchesLeft($viewer),
                'bid_ceiling' => $m->bidCeiling($viewer),
                'struggle_cards' => $m->rules->struggleCards,
                'reachable' => array_map(fn (Hex $h) => $h->key(), $m->reachableHexes($viewer)),
                'respawn' => $m->phase === Phase::Respawn && $viewer === $m->activePlayerId()
                    ? array_map(fn (Hex $h) => $h->key(), $m->respawnOptions($viewer))
                    : [],
                'respawn_cost' => $m->phase === Phase::Respawn && $viewer === $m->activePlayerId() ? $m->respawnTileCost($viewer) : 0,
                // always: respawn picks tiles to give up, and building (Barricade, capture, dismantle) picks one of your own tiles
                'owned' => array_map(fn (Hex $h) => $h->key(), $m->board->ownedBy($viewer)),
            ];
        }

        return $match;
    }

    /** @return ?array<string, mixed> what the match panel shows for a puzzle: the goal and hint, and where to go next */
    private function puzzle(Game $game): ?array
    {
        $book = PuzzleBook::default();
        $p = $game->puzzle === null ? null : $book->find($game->puzzle);
        if ($p === null) {
            return null;
        }

        return [
            'id' => $p->id(), 'title' => $p->def['title'], 'text' => $p->def['text'], 'hint' => $p->def['hint'], 'goal' => $p->goalText(),
            'difficulty' => (int) $p->def['difficulty'],
            'solved' => $game->status === Game::FINISHED ? $game->winner_seat === Puzzle::YOU : null,
            'next' => $book->next($p->id())?->id(),
        ];
    }

    private function componentName(string $kind, string $id): string
    {
        foreach (CardRegistry::default()->componentSummaries($kind) as $c) {
            if ($c['id'] === $id) {
                return $c['name'];
            }
        }

        return $id;
    }
}
