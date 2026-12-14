<?php

namespace App\Providers;

use App\Game\Cards\CardRegistry;
use App\Game\Gauntlet\Run\Picks;
use App\Game\Gauntlet\UnitRegistry;
use App\Game\Types\ExpeditionType;
use App\Game\Types\GameTypes;
use App\Game\Types\GauntletType;
use App\Game\Types\HoldfastType;
use App\Game\Types\SkirmishType;

use App\Game\Types\SiegeType;
use App\Services\Gauntlet\GhostBook;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // card data is read from JSON once per process
        $this->app->singleton(CardRegistry::class, fn () => CardRegistry::default());
        // every game the site can host; add a second game's GameType here
        $this->app->singleton(UnitRegistry::class, fn () => UnitRegistry::default());
        $this->app->singleton(Picks::class, fn ($app) => Picks::default($app->make(UnitRegistry::class)));
        $this->app->singleton(GhostBook::class, fn ($app) => new GhostBook($app->make(UnitRegistry::class), $app->make(Picks::class)));
        $this->app->singleton(GameTypes::class, fn ($app) => new GameTypes(new HoldfastType($app->make(CardRegistry::class)), new GauntletType($app->make(UnitRegistry::class), $app->make(GhostBook::class)), new SkirmishType, new ExpeditionType($app->make(UnitRegistry::class))));

        $this->app->singleton(GameTypes::class, fn ($app) => new GameTypes(new HoldfastType($app->make(CardRegistry::class)), new GauntletType($app->make(UnitRegistry::class), $app->make(GhostBook::class)), new SiegeType($app->make(UnitRegistry::class))));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
