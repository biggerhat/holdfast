# Champion renders (Blender)

The Champions are modelled in code and rendered with Blender: each one's body, face, gear, poses and effects are
Python in `characters.py`, built from the helpers in `kit.py`. Nothing here runs in the app; the output is images.

Needs Blender 4.5 LTS (any `blender` binary; it runs headless). All commands run from the repo root.

## Profile pictures (on the site now)

    blender -b --factory-startup -P tools/sprites/profile.py -- --out resources/art/champions [--only shade,warden]

Writes `resources/art/champions/<id>/portrait.webp` (360 x 420, a head-and-shoulders bust on the site navy). That is
the `portrait` art slot, so `ChampionPortrait` shows it everywhere a Champion's picture appears (docs/ART.md). Framing,
facing and weapons left out of the picture are set per Champion at the top of `profile.py`.

## Board art (on the site now)

    blender -b --factory-startup -P tools/sprites/terrain.py -- --out resources/art/terrain [--only forest]
    blender -b --factory-startup -P tools/sprites/props.py -- --out resources/art [--only tower,wall]

`terrain.py` writes the six terrain tiles (512 x 444, a flat-top hexagon's bounding box seen from a steep angle; the
boards clip them to the hex and tint owned tiles). `props.py` writes the Tower and Depot (`structures/`), the drone, the
traps (`traps/`) and the wall. Pieces that belong to a player also get a `-glow` mask, filled with the owner's colour on
the board. Materials ending in `/glow` are fixed-colour lights (terrain signatures, the wall's rail, trap lights);
`'accent'` is the part that takes the owner's colour.

## Card illustrations (on the cards)

    blender -b --factory-startup -P tools/sprites/cards.py -- --out resources/art/cards [--only ram,shockwave]

Writes `resources/art/cards/<card id>.webp`, 640 x 400 (the card's 8:5 picture window). Each card is a small diorama
(`CARDS` maps a card id to its builder and glow colour) on a dark floor with a ring of the card's frame colour: cyan for
actions, magenta for reactions, green for items. A card with no file keeps its game-icons.net icon, so cards can be
illustrated a few at a time. Twelve are done (a pilot); add a function and a `CARDS` entry for the next.

## Champion sprites (on the Holdfast board)

    blender -b --factory-startup -P tools/sprites/render.py -- --board --aim --out resources/art/champions [--only aeronaut]

`--board --aim` writes exactly what the board plays: `<id>/idle.webp`, `move`, `hit`, the attack in five directions and `aim.json` (see `--aim` below), and no token. `HexBoard`
shows them in place of the round token (an SVG mask fills the glow row with the seat colour, as for the structures).
Without `--board` the script writes PNGs of every action, the specials included, plus `token.png`:

    blender -b --factory-startup -P tools/sprites/render.py -- --out OUT [--only aeronaut] [--actions idle,attack]

Writes `OUT/<id>/<action>.png` for idle, move, attack, hit and each special, plus `token.png`. Each sheet has the frames
side by side, with the lit body in the top row and a white glow mask in the bottom row: the game tints the mask in the
seat colour (CSS `mask-image`), so the glowing parts take the player's colour. Sprites face right (flip them for the
other side) and the feet sit 86.1% down the frame. To check them:

    blender -b --factory-startup -P tools/sprites/preview.py -- OUT.png OUT      # every sheet, tinted, on navy
    blender -b --factory-startup -P tools/sprites/stills.py -- OUTDIR aeronaut   # large idle / attack / special stills

## Gauntlet unit sprites (on the Gauntlet board)

    blender -b --factory-startup -P tools/sprites/render.py -- --units --board --aim --out resources/art/units [--only husk,glider]

`units.py` builds every Gauntlet unit (and the summoned drone, barricade and sprout) the same way as the Champions, in
its theme's palette: people get a skinned body (`person`), machines and fliers hang rigid parts on a `flier` rig with
`float_moves`, things that never walk use `static_moves`. Shared attacks: `shoot` (with `gun`), `stab`, `swing`,
`cast`, `throw`, `flier_attack`. `ReplayBoard` plays the sheets.

`--aim` renders the attack five times instead of once, the figure turned so that its shot (the way its first effect
points away from the joint it hangs on: a barrel, a spell in front) lands on screen straight up, up-right, right,
down-right and straight down (`kit.AIMS`, `attack-<key>.webp`). The camera looks down at 30 degrees, so a ground
direction (sin a, -cos a) shows on screen as (sin a, cos a / 2). `aim.json` records the frame the effect first shows in
and where it is in each sheet, so the board can start the strike line at the muzzle. A unit with no effect (the gnat
swarm) has `fire: null` and its line leaves from its middle.

Units of one theme should not look alike at board size, where only the silhouette, size and main colour read: give
each its own shape (a hat, a cape, a sack, antlers, an orbit, a robe) rather than a detail on the chest.

## How a Champion is built

- **Rig:** a tree of empties (`Rig` in `kit.py`): hips, torso, head, shoulders, elbows, hips, knees, soles. Poses are
  joint rotations; `keyed` blends poses over an action, two-bone IK puts a support hand on a weapon, and the lower foot
  is planted on the ground (fliers hover instead).
- **Body:** `human_body` grows one continuous mesh from a stick figure (Skin and Subdivision modifiers) and an armature
  that follows the rig bends it, so joints flex like a body rather than hinge like blocks. Proportions are presets
  (`FEMALE`, `LITHE`, `GAUNT`, `HEAVY`).
- **Head:** `human_head` gives a face (skull, jaw, nose, eyes, brows, mouth); hair, hoods, caps and visors go on top.
- **Gear and effects:** rigid parts (`part`, `rod`) hung on joints. The material `'accent'` is what glows and goes into
  the mask; `'#rrggbb/cloth'` is matte, `'#rrggbb/metal'` shinier.
- **Style:** people, not robots: visible faces and hair, matte cloth, metal only for armour and weapons. The Juggernaut's
  mech frame and the Revenant's skull stay mechanical on purpose.
- **Aliens:** the Shade is a Tessel (`vesh_head`: a broad low dome, two big wide-set eyes with slit pupils, a row of brow pits and two
  plumb-lines hanging from the skull, no nose; a taller, longer-limbed rig and sea-green skin), hooded and masked. See `docs/LORE.md` for what each people looks like.
