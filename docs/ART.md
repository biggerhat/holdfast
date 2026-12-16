# Adding artwork

The game draws everything procedurally (SVG) by default. Put an image in `resources/art/` with the right name and it replaces the drawn version, with no code change. Anything without art keeps the drawn look, so you can add pieces one at a time. Check progress with `npm run art`.

## Naming

| What | File | Shape |
| --- | --- | --- |
| Champion / Coach / Sponsor bust (pickers, draft, Characters, home) | `resources/art/champions/<id>/portrait.png` (or `coaches/`, `sponsors/`) | 120 x 140 px ratio (about 6:7); export at 2x or 3x (240 x 280 or 360 x 420) |
| Coach / Sponsor badge (round, beside the name) | `resources/art/coaches/<id>/emblem.png` (or `sponsors/`) | Square, about 256 x 256; cropped to a circle |
| Champion piece on the board | `resources/art/champions/<id>/token.png` | Square, subject centred, about 256 x 256. It is cropped to a circle with the player's colour as the ring, so keep the subject inside the middle 85%. An animated sprite (next row) replaces it |
| Gauntlet unit sprite | `resources/art/units/<unit id>/<idle\|move\|hit>.webp`, `attack-<u\|ur\|r\|dr\|d>.webp` and `aim.json` | As the Champion sprite, but the attack comes in five directions (straight up the screen to straight down, facing right; the board mirrors them for the left) and `aim.json` gives the frame it fires in and where the shot leaves each one. Every unit has one, and so do the summoned `drone`, `barricade` and `sprout`. Rendered by `tools/sprites/render.py --units --board --aim` from `tools/sprites/units.py` |
| Champion sprite on the board | `resources/art/champions/<id>/<idle\|move\|hit>.webp`, `attack-<u\|ur\|r\|dr\|d>.webp` and `aim.json` | One sheet per action, all needed: square frames side by side (idle, move and attack 8, hit 4), the lit figure in the top row and a white glow mask in the bottom row (filled with the player's colour). Facing right, feet 86.1% down the frame. The attack comes in five directions, as for the Gauntlet units. Rendered by `tools/sprites/render.py --board --aim` |
| Terrain tile | `resources/art/terrain/<plain\|mountain\|forest\|reactor_core\|energy_well\|comms_array>.png` | A flat-top hexagon fitted to a rectangle about 2 : 1.73 (for example 512 x 444). Draw to the edge; the game clips it to the hex and adds the owner's tint and outline on top |
| Drone | `resources/art/drone.png`, plus `drone-glow.png` | Square, about 128 x 128, transparent background. The optional glow file is white where the drone glows; the board fills it with the owner's colour |
| Tower / Depot / Frost / Mortar / Arc / Post | `resources/art/structures/<tower\|depot\|frost\|mortar\|arc\|post>.png`, plus `<kind>-glow.png` | Square, about 192 x 192, transparent, the piece standing in the lower middle. The glow file works as for the drone |
| Trap (as its owner sees it) | `resources/art/traps/<mine\|snare>.png` | Square, about 128 x 128, transparent; drawn inside the trap's ring |
| Wall (map walls and Barricades) | `resources/art/wall.png` | 4 : 1 (for example 256 x 64), seen from straight above with its length along the width; the wall itself about 78% of the width. The board turns it to lie along each walled edge |
| Card icon (the default picture on every card) | `resources/art/card-icons/<card id>.svg` | White shape on a black square, 512 x 512 (the game-icons.net format). It is drawn in the card's colour, so it must be white on black |
| Card illustration | `resources/art/cards/<card id>.svg` (or `.png`/`.webp`) | 8 : 5 (for example 640 x 400). The frame, cost, name and text stay in code |

Accepted formats: `png`, `webp`, `jpg`, `avif`, `svg`. Use WebP or PNG; keep each file under about 150 KB (the whole set is bundled and served from the site).

Ids come from `resources/game/components.json` (`warden`, `shade`, `aeronaut`, ...) and `resources/game/cards.json`.

## Style guide to settle first

Before commissioning or generating many pieces, fix these so everything matches:

- **Camera and light:** terrain is seen from above; tokens and portraits face the viewer. Light from the top left.
- **Palette:** the board is dark navy with neon accents. Player colours (cyan, pink, lime, amber, violet, orange) must stay readable on every terrain tile, so keep terrain art darker and less saturated than the ring colours.
- **Readability at small size:** a token is about 30 px on screen. Strong silhouette and one or two accent colours beat detail.
- **Per champion:** one signature colour or shape that survives at 30 px (the drawn emblems are a guide: shield, crosshair, mask, and so on).

## Adding a new character

1. Add it to `resources/game/components.json` (stats, cards, perk) and its cards to `cards.json`; run the tests, which check card counts and the design axes.
2. Drop `portrait` and `token` into `resources/art/champions/<id>/`.
3. If it has a new perk, the rule goes in the engine, not in the art.
4. Run `php artisan holdfast:simulate --games=2000` to see whether it is balanced against the rest before regenerating `draft_ratings.json`.

## Placeholders

`resources/art-templates/` holds a placeholder for every slot, generated from the drawn art (`npm run art:templates` rebuilds it). `npm run art:placeholders` copies them into `resources/art/` where nothing exists yet, and never overwrites real art. The champion portraits, terrain tiles, structures, traps, walls and drone are Blender renders (below); the remaining slots keep the drawn look. Tokens and coach/sponsor emblems stay in the templates folder only: the drawn token takes each player's colour, and a fixed picture cannot, so install one (copy `token.svg` into `resources/art/champions/<id>/`) only when it is real art with its own look. To go back to the drawn look for a slot, delete its file from `resources/art/`.

## Champion renders (Blender)

The Champion portraits (`resources/art/champions/<id>/portrait.webp`) are rendered from code-built Blender models in `tools/sprites/` (see its README): `blender -b --factory-startup -P tools/sprites/profile.py -- --out resources/art/champions` redraws them all, `--only <id>` one. The board art is rendered the same way: `tools/sprites/terrain.py -- --out resources/art/terrain` for the six terrain tiles (used by both games' boards) and `tools/sprites/props.py -- --out resources/art` for the Tower, Depot, wall, traps and drone. The same models render the animated board sprites: `tools/sprites/render.py -- --board --aim --out resources/art/champions` writes each Champion's idle, move and hit sheets and its attack in five directions, which the Holdfast board plays (it idles, walks while it moves, attacks when it deals damage on its turn, flinches when hurt) with the glow in the seat colour. To change how a Champion looks, edit its builder in `tools/sprites/characters.py` and render again.

## Finished card images

`npm run cards:images` photographs every card (frame, cost, art, text, pitch) as a 750 x 1050 PNG, for print-and-play, sharing or a tabletop mock-up. It needs a running copy of the app with built assets (`npm run build`, then `php artisan serve`) and writes to `storage/app/card-images/`. Use `--only=shockwave,garrison` for a few cards and `--base=` / `--out=` to change where it reads and writes. Each card is also viewable at `/cards/<card id>/print`.

## Card icons and credits

Every card gets a single-colour icon from [game-icons.net](https://game-icons.net) (CC BY 3.0: the authors must be credited, and the `/credits` page does that). The files are `resources/art/card-icons/<card id>.svg`, and `resources/game/card_icon_credits.json` records which icon and author each card uses. A full illustration at `resources/art/cards/<card id>.png` still wins over the icon. When adding a card, add its icon and its entry in the credits file: `tests/Feature/CreditsTest.php` fails if a card has no icon or its author is not credited.

## Gauntlet unit icons

Every Gauntlet unit has a game-icons.net icon (CC BY 3.0) at `resources/art/unit-icons/<unit id>.svg`, a white shape on a transparent 512 x 512 square (the game-icons.net download with its black background rectangle removed). They are drawn in the side colour on the board when a unit has no rendered sprite (`ReplayBoard.vue`, an SVG mask) and in the text colour on shop, bench and the units page (`UnitIcon.vue`). `resources/game/unit_icon_credits.json` records the icon and author of each, and `tests/Feature/CreditsTest.php` fails for a unit with no icon or an uncredited author. When adding a unit, add its icon and credit. The icons were chosen by name from the game-icons.net set, so swap any that do not read well: copy another file over it and change its credit.

Every Gauntlet trait has one too, at `resources/art/trait-icons/<trait id>.svg` (credited in `resources/game/trait_icon_credits.json`; no two traits share one), drawn beside the trait's name on unit cards, the run sidebar and the Units page (`TraitIcon.vue`).

Units also have a rendered profile picture, `resources/art/units/<unit id>/portrait.webp` (120 x 140 at `--scale 1`, the files are 240 x 280): `~/tools/blender -b --factory-startup -P tools/sprites/profile.py -- --units --out resources/art/units --scale 2 --samples 48`. People get a chest-up bust, machines, swarms and beasts the whole model (a quick test render measures where its pixels land, then the camera zooms to fit them; a wide craft is turned nose-on first), on navy with a fuchsia glow. A slim figure without a bust is framed from the top (`UNIT_CROP` in `profile.py`, the Wraith), and a very wide one may spill out at the sides, centred on its body (`SPILL`, the Ashwing). `UnitPortrait.vue` shows it on every unit card and falls back to the icon. The bosses' beasts (`tools/sprites/beasts.py`) render with `render.py --beasts --board --aim --out resources/art/units`. Gauntlet sprites are also rendered with `--turn` (`render.py --units --board --turn --actions idle,move --out resources/art/units`, and the same with `--beasts`): idle and walk turned to the same five screen directions as the attacks (`idle-u` ... `move-d`), so on the board a unit faces the way it last stepped or struck (`ReplayBoard` `heading`) instead of always showing its side. A unit without them falls back to the plain `idle` and `move`. Champions get the same (`render.py --board --turn --actions idle,move --out resources/art/champions`), used by `HexBoard`.

## Coaches and Sponsors

- Coach portraits are Blender busts like the Champions': `tools/sprites/coaches.py` builds them (lore in `docs/LORE.md`, section 7) and `~/tools/blender -b --factory-startup -P tools/sprites/profile.py -- --coaches --out resources/art/coaches` renders them.
- Sponsor logos are SVGs drawn by hand, `resources/art/sponsors/<id>/emblem.svg`: a square, full-bleed badge on the company's own colour, bold enough to read at 32px once `ChampionEmblem` crops it to a circle.

## Card illustrations (flat)

`python3 tools/card-art/make.py` draws them: `tools/card-art/kit.py` holds the shapes and small figures, `cards/<group>.py` one function per card (`@card('id')`, returning a few flat SVG shapes). The pool of light behind the subject is the card frame's colour; the details use the tone of the character, coach or sponsor that plays it (`TONES` in `make.py`). `node tools/card-art/preview.mjs OUT.png` makes a contact sheet to look at (it needs Playwright's Chromium: set `CHROME`). A card without a file keeps its icon. To add one, write its function in the group's file and register it with `@card('id')`.
