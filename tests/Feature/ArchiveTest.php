<?php

use App\Game\Cards\CardRegistry;
use App\Models\Game;
use App\Models\GauntletResult;
use App\Models\Seat;
use App\Models\User;
use App\Services\Lore\Archive;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function archiveMatch(User $user, string $champion, bool $won, string $status = Game::FINISHED): void
{
    $game = Game::create(['uuid' => (string) Str::uuid(), 'status' => $status, 'max_players' => 2, 'winner_seat' => $won ? 1 : 2, 'practice' => true]);
    Seat::create(['game_id' => $game->id, 'number' => 1, 'name' => $user->name, 'token' => Str::random(40), 'user_id' => $user->id, 'champion' => $champion, 'coach' => 'gravimetrist', 'sponsor' => 'black-ledger']);
}

function archiveRun(User $user, int $rounds, bool $won = false): void
{
    $game = Game::create(['uuid' => (string) Str::uuid(), 'status' => Game::FINISHED, 'max_players' => 1, 'game_type' => Game::TYPE_GAUNTLET]);
    GauntletResult::create(['game_id' => $game->id, 'user_id' => $user->id, 'name' => $user->name, 'rounds' => $rounds, 'won' => $won, 'hp' => 0,
        'picks' => ['commander' => 'aeronaut', 'coach' => 'machine-oracle', 'sponsor' => 'galaxy-entertainment']]);
}

/** @return array<string, array{unlocked: bool, text: ?string}> */
function archiveEntries($page): array
{
    $out = [];
    foreach ($page->toArray()['props']['archive']['sections'] as $s) {
        foreach ($s['entries'] as $e) {
            $out[$e['id']] = $e;
        }
    }

    return $out;
}

it('shows a guest every entry locked, with how to unlock it and none of the text', function () {
    $this->get('/archive')->assertOk()->assertInertia(function ($page) {
        $page->component('Archive')->where('archive.signedIn', false)->where('archive.unlocked', 0);
        foreach (archiveEntries($page) as $id => $e) {
            expect($e['unlocked'])->toBeFalse()->and($e['text'])->toBeNull()->and($e['hint'])->not->toBe('', $id);
        }
    });
});

it('unlocks entries from finished Holdfast matches and Gauntlet runs', function () {
    $user = User::factory()->create();
    archiveMatch($user, 'shade', won: true);
    archiveMatch($user, 'graviton', won: false, status: Game::ACTIVE);   // unfinished: counts for nothing
    archiveRun($user, 12);

    $this->actingAs($user)->get('/archive')->assertInertia(function ($page) {
        $e = archiveEntries($page);
        foreach (['charter-article-one', 'concord-fragment', 'file-shade', 'dossier-gravimetrist', 'ledger-black-ledger', 'file-aeronaut', 'dossier-machine-oracle', 'ledger-galaxy-entertainment', 'grounds-entry', 'grounds-headliners'] as $id) {
            expect($e[$id]['unlocked'])->toBeTrue($id)->and($e[$id]['text'])->toBeString();
        }
        foreach (['silence-notice', 'seam-memo', 'file-graviton', 'file-warden', 'grounds-tapes', 'grounds-season'] as $id) {
            expect($e[$id]['unlocked'])->toBeFalse($id)->and($e[$id]['text'])->toBeNull();
        }
        $page->where('archive.unlocked', 10);
    });
});

it('has an entry for every Champion, Coach and Sponsor, and every unlock reads as words', function () {
    $archive = Archive::default();
    $ids = array_column($archive->entries(), 'id');
    expect($ids)->toBe(array_values(array_unique($ids)));
    $picked = [];
    foreach ($archive->entries() as $e) {
        expect($archive->hint($e['unlock']))->not->toContain('-')->and(trim($e['text']))->not->toBe('');
        if (isset($e['unlock']['pick'])) {
            $picked[$e['unlock']['pick']['role']][] = $e['unlock']['pick']['id'];
        }
    }
    foreach (['champion' => 'champions', 'coach' => 'coaches', 'sponsor' => 'sponsors'] as $role => $kind) {
        expect(collect($picked[$role] ?? [])->sort()->values()->all())->toBe(collect(CardRegistry::default()->componentSummaries($kind))->pluck('id')->sort()->values()->all());
    }
});
