/**
 * Every game on the site, in the order the site shows them. The header, the footer, the front door and the Games page
 * all read this list, so a new game is added here once. Class strings are written out whole so Tailwind keeps them.
 */
export interface GameInfo {
    key: 'holdfast' | 'gauntlet' | 'siege' | 'skirmish' | 'expedition';
    name: string;
    /** what kind of game, and who plays it */
    genre: string;
    players: string;
    /** one line for menus and cards */
    tagline: string;
    /** how it plays, in three short steps */
    steps: [string, string, string];
    /** what the eight Champions are in this game */
    cast: string;
    /** the game's landing page (route name), where it starts */
    landing: string;
    /** route names (wildcards allowed) that belong to the game: the header shows its links there */
    routes: string[];
    /** the game's own pages, shown in the strip under the header */
    links: { name: string; label: string }[];
    accent: { text: string; border: string; edge: string; button: string; soft: string; dot: string };
}

export const GAMES: GameInfo[] = [
    {
        key: 'holdfast',
        name: 'Holdfast',
        genre: 'Card duel',
        players: '2 to 6 players, or bots',
        tagline: 'Claim the board with cards and footwork.',
        steps: [
            'Bring a Champion, a Coach and a Sponsor: each adds twenty cards to your deck.',
            'Walk to claim tiles, play cards, and answer your rivals in the Power Struggle.',
            'Hold more than half the board, or be the last Champion standing.',
        ],
        cast: 'Each Champion is the piece you play, with its own deck, signature cards and passive.',
        landing: 'holdfast.index',
        routes: ['holdfast.index', 'puzzles.*', 'rules', 'cards', 'stats', 'games.*'],
        links: [
            { name: 'rules', label: 'Rules' },
            { name: 'puzzles.index', label: 'Puzzles' },
            { name: 'cards', label: 'Cards' },
            { name: 'stats', label: 'Stats' },
        ],
        accent: {
            text: 'text-cyan-300',
            border: 'border-cyan-400/60',
            edge: 'border-l-cyan-400',
            button: 'border-cyan-400 bg-cyan-400/15 text-cyan-100 hover:bg-cyan-400/25',
            soft: 'bg-cyan-400/10',
            dot: 'bg-cyan-400',
        },
    },
    {
        key: 'gauntlet',
        name: 'Gauntlet',
        genre: 'Auto-battler',
        players: 'Solo, against seven rivals',
        tagline: 'Build a team, then watch it fight.',
        steps: [
            'Pick a Commander and buy units from the shop; three of a kind merge into a stronger one.',
            'Place them on the board, and they fight the ghosts of other players’ teams on their own.',
            'Outlast the table, round after round of rising rivals, bosses, relics and items.',
        ],
        cast: 'Each Champion is a Commander: it sets your team’s theme and buffs it.',
        landing: 'gauntlet.index',
        routes: ['gauntlet.*'],
        links: [
            { name: 'gauntlet.tables.index', label: 'Tables' },
            { name: 'gauntlet.rules', label: 'Rules' },
            { name: 'gauntlet.units', label: 'Units' },
            { name: 'gauntlet.leaderboard', label: 'Best runs' },
        ],
        accent: {
            text: 'text-fuchsia-300',
            border: 'border-fuchsia-400/60',
            edge: 'border-l-fuchsia-400',
            button: 'border-fuchsia-400 bg-fuchsia-400/15 text-fuchsia-100 hover:bg-fuchsia-400/25',
            soft: 'bg-fuchsia-400/10',
            dot: 'bg-fuchsia-400',
        },
    },
    {
        key: 'skirmish',
        name: 'Skirmish',
        genre: 'Tactics, no cards',
        players: '2 players, or a bot',
        tagline: 'Three Champions a side, nothing left to luck.',
        steps: [
            'Pick three Champions; your opponent picks theirs.',
            'Each turn one of yours walks, then attacks or uses its ability.',
            'Defeat all three of theirs before the core overloads.',
        ],
        cast: 'Each Champion is a piece with its own Speed, reach and one ability.',
        landing: 'skirmish.index',
        routes: ['skirmish.*'],
        links: [],
        accent: {
            text: 'text-violet-300',
            border: 'border-violet-400/60',
            edge: 'border-l-violet-400',
            button: 'border-violet-400 bg-violet-400/15 text-violet-100 hover:bg-violet-400/25',
            soft: 'bg-violet-400/10',
            dot: 'bg-violet-400',
        },
    },
    {
        key: 'expedition',
        name: 'Expedition',
        genre: 'Tactics roguelike',
        players: 'Solo',
        tagline: 'One Champion, a few hired hands, one long road.',
        steps: [
            'Set out with a Champion and two hired units.',
            'Choose your road through fights, shops, rests and strangers.',
            'Recruit, collect relics, and reach the beast at the top.',
        ],
        cast: 'Your Champion leads a small party, with the same ability it has in a Skirmish.',
        landing: 'expedition.index',
        routes: ['expedition.*'],
        links: [],
        accent: {
            text: 'text-emerald-300',
            border: 'border-emerald-400/60',
            edge: 'border-l-emerald-400',
            button: 'border-emerald-400 bg-emerald-400/15 text-emerald-100 hover:bg-emerald-400/25',
            soft: 'bg-emerald-400/10',
            dot: 'bg-emerald-400',
        },
    },
    {
        key: 'siege',
        name: 'Siege',
        genre: 'Tower defence',
        players: 'Solo',
        tagline: 'Hold the Reactor Core, wave after wave.',
        steps: [
            'Choose the Champion who will stand at the core.',
            'Build Towers, Barricades and Mines between waves, and shape the way in.',
            'Hold the core until the last wave breaks.',
        ],
        cast: 'Your Champion is the defender at the core, with its own way of fighting.',
        landing: 'siege.index',
        routes: ['siege.*'],
        links: [],
        accent: {
            text: 'text-amber-300',
            border: 'border-amber-400/60',
            edge: 'border-l-amber-400',
            button: 'border-amber-400 bg-amber-400/15 text-amber-100 hover:bg-amber-400/25',
            soft: 'bg-amber-400/10',
            dot: 'bg-amber-400',
        },
    },
];

/** The universe's own pages, in the header of every page. */
export const WORLD_LINKS = [
    { name: 'lore', label: 'Story' },
    { name: 'characters', label: 'Characters' },
    { name: 'play', label: 'Games' },
    { name: 'archive', label: 'Archive' },
    { name: 'updates', label: 'Updates' },
];

export const gameByKey = (key: string) => GAMES.find((g) => g.key === key) ?? null;
