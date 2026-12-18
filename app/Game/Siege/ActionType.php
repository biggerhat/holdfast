<?php

namespace App\Game\Siege;

/** Everything a defender can send to `SiegeEngine::act` (`SiegeActionRequest` validates against this, so a new action is added here once). */
enum ActionType: string
{
    case Build = 'build';
    case BuildWall = 'build_wall';
    case SellWall = 'sell_wall';
    case Upgrade = 'upgrade';
    case UpgradeWall = 'upgrade_wall';
    case Repair = 'repair';
    case RepairAll = 'repair_all';
    case Sell = 'sell';
    case Place = 'place';
    case StartWave = 'start_wave';
    case PickBoon = 'pick_boon';
    case SkipBoon = 'skip_boon';
    case ArmAbility = 'arm_ability';
    case SetTarget = 'set_target';
    case Begin = 'begin';
    case Vote = 'vote';
    case Jam = 'jam';
    case Skim = 'skim';
    case Remove = 'remove';
    case Abstain = 'abstain';
    case Unready = 'unready';
}
