<?php

use App\Events\GameUpdated;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * The project's house rules, checked on the source so they hold without anyone remembering them (see CLAUDE.md and
 * .claude/skills/pr-review). A new exception goes in the allowlist with a reason, in the same PR that needs it.
 */
function sourceFiles(string $dir, array $extensions): array
{
    $out = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($dir), FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if (in_array($file->getExtension(), $extensions, true)) {
            $out[] = $file->getPathname();
        }
    }
    sort($out);

    return $out;
}

it('has a page component for every Inertia render', function () {
    $missing = [];
    foreach (sourceFiles('app', ['php']) as $file) {
        preg_match_all("/Inertia::render\(\s*'([^']+)'/", file_get_contents($file), $m);
        foreach ($m[1] as $page) {
            if (! file_exists(resource_path("js/pages/{$page}.vue"))) {
                $missing[] = "{$page} (in ".basename($file).')';
            }
        }
    }

    expect($missing)->toBe([]);
});

it('reloads Inertia props partially: every router.reload names the props it wants', function () {
    $bare = [];
    foreach (sourceFiles('resources/js', ['vue', 'ts']) as $file) {
        foreach (explode("\n", file_get_contents($file)) as $i => $line) {
            if (str_contains($line, 'router.reload(') && ! str_contains($line, 'only:')) {
                $bare[] = basename($file).':'.($i + 1);
            }
        }
    }

    expect($bare)->toBe([]);
});

it('keeps text that carries information readable: no slate-500 or darker text colours beyond the known decorative ones', function () {
    // decorative or secondary-by-design uses that existed before this rule was checked: rank numbers, separators, zero cells
    $allowed = ['pages/Stats.vue' => 2, 'components/gauntlet/RunHud.vue' => 1, 'pages/Gauntlet/Rules.vue' => 1];
    $found = [];
    foreach (sourceFiles('resources/js', ['vue']) as $file) {
        $path = str_replace('\\', '/', substr($file, strlen(resource_path('js/'))));
        $count = preg_match_all('/(?<![\w-])text-slate-[5-9]00\b/', file_get_contents($file));
        if ($count > ($allowed[$path] ?? 0)) {
            $found[] = "{$path}: {$count}";
        }
    }

    expect($found)->toBe([]);
});

it('broadcasts only that a game changed: the version, on a channel named by the game\'s uuid', function () {
    $event = new GameUpdated('abc-123', 7);

    expect($event->broadcastWith())->toBe(['version' => 7])
        ->and($event->broadcastOn()->name)->toBe('game.abc-123');
});

it('only declares events that actually broadcast', function () {
    foreach (sourceFiles('app/Events', ['php']) as $file) {
        $class = 'App\\Events\\'.basename($file, '.php');
        $reflection = new ReflectionClass($class);
        expect($reflection->implementsInterface(ShouldBroadcast::class) || $reflection->implementsInterface(ShouldBroadcastNow::class))->toBeTrue("{$class} is in Events but does not broadcast");
    }
});
