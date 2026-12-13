"""Render Holdfast character sprites.

    ~/tools/blender -b --factory-startup -P render.py -- --out DIR [--only warden,marksman] [--actions idle,attack] [--size 128] [--board]

Writes DIR/<id>/<action>.png (frames side by side; top row lit, bottom row accent mask) and token.png.
--beasts renders the bosses' beasts (beasts.py) on a canvas board_scale times larger, and --aim writes that scale into
aim.json so the board draws them larger (--out resources/art/units: they are units to the board).
--turn (with --board) also renders idle and move turned five ways (idle-u ... move-d), for the Gauntlet board.
--board writes what the Holdfast board uses: idle, move, attack and hit as WebP, no token
(tools/sprites -> resources/art/champions with --out resources/art/champions).
The site's portrait (profile picture) is profile.py.
"""
import argparse
import math
import os
import sys
import tempfile

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))

import kit  # noqa: E402
import characters  # noqa: E402
import json  # noqa: E402

argv = sys.argv[sys.argv.index('--') + 1:] if '--' in sys.argv else []
ap = argparse.ArgumentParser()
ap.add_argument('--out', required=True)
ap.add_argument('--only', default='')
ap.add_argument('--actions', default='')
ap.add_argument('--size', type=int, default=128)
ap.add_argument('--samples', type=int, default=32)
ap.add_argument('--board', action='store_true')
ap.add_argument('--units', action='store_true', help='render the Gauntlet units (units.py) instead of the Champions')
ap.add_argument('--beasts', action='store_true', help="render the bosses' beasts (beasts.py), drawn larger on the board")
ap.add_argument('--aim', action='store_true',
                help='with --board: the attack turned towards five screen directions (attack-u ... attack-d) plus aim.json, '
                     'in place of the single attack sheet')
ap.add_argument('--turn', action='store_true',
                help='with --board: idle and move also turned towards the five screen directions (idle-u ... move-d), so a '
                     'unit can face the way it walks and keep facing it while it stands')
args = ap.parse_args(argv)

import units  # noqa: E402
import beasts  # noqa: E402
ROSTER = beasts.BEASTS if args.beasts else units.UNITS if args.units else characters.CHAMPIONS
ids = [i for i in args.only.split(',') if i] or list(ROSTER)
for cid in ids:
    s = kit.reset()
    s.cycles.samples = args.samples
    rig, frame = ROSTER[cid]()
    rig.rest['root'] = (0, 0, math.radians(kit.FACING))
    out = os.path.join(args.out, cid)
    os.makedirs(out, exist_ok=True)
    tmp = tempfile.mkdtemp(prefix=f'sprite-{cid}-')

    # a beast is drawn larger on the board: a bigger canvas keeps the same detail per pixel, and aim.json says how much
    big = frame.get('board_scale', 1)
    size = round(args.size * big)
    kit.camera(frame['scale'], frame['target'], w=size, h=size)
    frames = {**kit.ACTIONS, **{k: v[0] for k, v in rig.specials.items()}}
    wanted = [a for a in args.actions.split(',') if a] or (list(kit.ACTIONS) if args.board else list(frames))
    if args.aim:
        aims = kit.aim_sheets(rig, frames['attack'], out, tmp)
        if big != 1:
            aims['scale'] = big
        with open(os.path.join(out, 'aim.json'), 'w') as fh:
            json.dump(aims, fh, separators=(',', ':'))
        for name in aims['sheets']:
            kit.png_to_webp(os.path.join(out, f'{name}.png'))
        print(f'[sprites] {cid} aimed', flush=True)
        rig.rest['root'] = (0, 0, math.radians(kit.FACING))
        wanted = [a for a in wanted if a != 'attack']
        stale = os.path.join(out, 'attack.webp')
        if os.path.exists(stale):
            os.remove(stale)
    if args.turn:
        for action in [a for a in ('idle', 'move') if a in wanted]:
            for name in kit.turned_sheets(rig, action, frames[action], out, tmp):
                kit.png_to_webp(os.path.join(out, f'{name}.png'))
            print(f'[sprites] {cid} {action} turned', flush=True)
    for action in [a for a in wanted if a in frames]:
        kit.render_sheet(rig, action, frames[action], os.path.join(out, f'{action}.png'), tmp)
        if args.board:
            kit.png_to_webp(os.path.join(out, f'{action}.png'))
        print(f'[sprites] {cid} {action}', flush=True)

    if args.board:
        print(f'[sprites] {cid} done', flush=True)
        continue
    if 'token' not in frame:
        continue
    kit.idle(rig, 0)
    kit.camera(frame['token'], frame.get('token_target', frame['target']), w=256, h=256)
    kit.render_still(os.path.join(out, 'token.png'), tmp)

    print(f'[sprites] {cid} done', flush=True)
