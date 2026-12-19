"""Render the things on the board that are not Champions or terrain: structures, walls, traps and drones.

    blender -b --factory-startup -P tools/sprites/props.py -- --out resources/art [--only tower,wall] [--samples 64]

Writes, under OUT:
  structures/<tower|depot|frost|mortar|arc|post|post-<champion>|oil|moat|barricade>.webp and <kind>-glow.webp   built by a player; the glow mask takes the owner's colour
  drone.webp and drone-glow.webp                        the Swarmkeeper's drones; the glow takes the owner's colour
  wall.webp                                             a wall on a tile edge (map walls and Barricades), seen from
                                                        straight above so the board can turn it to any edge
  traps/<mine|snare>.webp                               a hidden trap, as its owner sees it
The structures, traps and drones are seen like the Champions (from 30 degrees up, light from the top left) on a
transparent background. A glow mask is white where the piece glows: the board fills it with the seat colour.
"""
import argparse
import math
import os
import sys
import tempfile

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))

import kit  # noqa: E402
import characters  # noqa: E402
from kit import bpy, part, rod, mirror  # noqa: E402

argv = sys.argv[sys.argv.index('--') + 1:] if '--' in sys.argv else []
ap = argparse.ArgumentParser()
ap.add_argument('--out', required=True)
ap.add_argument('--only', default='')
ap.add_argument('--samples', type=int, default=64)
args = ap.parse_args(argv)

CHAMPIONS = ['warden', 'marksman', 'shade', 'graviton', 'revenant', 'rootwarden', 'swarmkeeper', 'aeronaut']
MET, MET2, PLATE, DARK = '#3d4a5a/metal', '#2b3644/metal', '#4a5a6e/metal', '#151c26/metal'


def root():
    o = bpy.data.objects.new('root', None)
    bpy.data.collections['body'].objects.link(o)
    o.rotation_euler = (0, 0, math.radians(30))
    return o


def tower(r):
    """+1 Range nearby: a sensor pylon with a lens that sweeps the ground around it."""
    part('cyl', r, (0, 0, 0.06), (0.7, 0.7, 0.12), m=MET2, verts=6)
    part('cyl', r, (0, 0, 0.13), (0.55, 0.55, 0.05), m='accent', verts=6, bevel=0)
    part('frustum', r, (0, 0, 0.55), (0.4, 0.4, 0.8), m=PLATE, verts=6)
    mirror(lambda s: part('box', r, (s * 0.13, -0.1, 0.55), (0.03, 0.02, 0.6), rot=(4, 0, 0), m='accent', bevel=0))
    part('cyl', r, (0, 0, 0.98), (0.34, 0.34, 0.08), m=MET, verts=12)
    head = part('box', r, (0, 0, 1.13), (0.36, 0.3, 0.22), m=PLATE)
    part('cyl', r, (0, -0.16, 1.13), (0.15, 0.15, 0.06), rot=(90, 0, 0), m=DARK, verts=12)
    part('cyl', r, (0, -0.19, 1.13), (0.1, 0.1, 0.02), rot=(90, 0, 0), m='accent', verts=12)
    rod(r, (0.12, 0.06, 1.22), (0.16, 0.08, 1.5), 0.015, m=MET, verts=5)
    part('ball', r, (0.16, 0.08, 1.52), (0.05, 0.05, 0.05), m='accent', outline=0)
    return head


def depot(r):
    """+1 Energy a turn: a squat store of charged cells."""
    part('cyl', r, (0, 0, 0.05), (0.95, 0.95, 0.1), m=MET2, verts=6)
    part('box', r, (0, 0.12, 0.3), (0.62, 0.36, 0.4), m=PLATE)                     # the store
    part('box', r, (0, -0.07, 0.3), (0.3, 0.02, 0.26), m=DARK, bevel=0.01)         # its door
    part('box', r, (0, -0.08, 0.47), (0.36, 0.02, 0.03), m='accent', bevel=0)
    part('box', r, (0, 0.12, 0.53), (0.66, 0.4, 0.06), m=MET)
    for x in (-0.28, 0.28):                                                       # charged cells either side
        part('cyl', r, (x, -0.22, 0.27), (0.2, 0.2, 0.42), m=MET, verts=12)
        for z in (0.18, 0.3, 0.42):
            part('cyl', r, (x, -0.22, z), (0.21, 0.21, 0.025), m='accent', verts=12, bevel=0)
        part('cyl', r, (x, -0.22, 0.5), (0.12, 0.12, 0.04), m=DARK, verts=12)
    rod(r, (-0.18, -0.22, 0.4), (0.18, -0.22, 0.4), 0.02, m=DARK, verts=5)


def frost(r):
    """Slows what it hits: a cluster of ice crystals on a chilled base."""
    ICE = '#8fd3f4/glow'
    part('cyl', r, (0, 0, 0.06), (0.8, 0.8, 0.12), m=MET2, verts=6)
    part('cyl', r, (0, 0, 0.13), (0.62, 0.62, 0.05), m='accent', verts=6, bevel=0)
    part('frustum', r, (0, 0, 0.3), (0.34, 0.34, 0.3), m=PLATE, verts=6)
    for dx, dy, h, tilt in ((0, 0, 1.1, (0, 0)), (0.2, 0.08, 0.7, (0, 14)), (-0.2, 0.05, 0.62, (0, -16)), (0.04, -0.2, 0.55, (14, 0))):
        part('cone', r, (dx, dy, 0.38), (0.14, 0.14, h), rot=(tilt[0], tilt[1], 0), m=ICE, verts=5, base=True, outline=0.006)
    part('ball', r, (0, 0, 0.36), (0.2, 0.2, 0.14), m='accent', outline=0)


def mortar(r):
    """Hits the target and its neighbours: a squat barrel angled up on a heavy plate."""
    part('cyl', r, (0, 0, 0.06), (0.95, 0.95, 0.12), m=MET2, verts=8)
    part('cyl', r, (0, 0, 0.16), (0.7, 0.7, 0.08), m=PLATE, verts=8)
    part('box', r, (0, 0.14, 0.3), (0.5, 0.3, 0.2), m=MET)
    tube = part('cyl', r, (0, -0.02, 0.62), (0.34, 0.34, 0.8), rot=(-28, 0, 0), m=PLATE, verts=12)
    part('cyl', tube, (0, 0, 0.42), (0.42, 0.42, 0.05), m='accent', verts=12, bevel=0)
    part('cyl', tube, (0, 0, 0.5), (0.24, 0.24, 0.04), m=DARK, verts=12)
    for z in (-0.2, 0.05):
        part('cyl', tube, (0, 0, z), (0.37, 0.37, 0.05), m=MET, verts=12)
    for x in (-0.3, 0.3):
        part('box', r, (x, 0.0, 0.3), (0.06, 0.4, 0.28), m=MET2)
    part('ball', r, (0.3, 0.28, 0.2), (0.14, 0.14, 0.14), m=DARK, outline=0)


def arc(r):
    """Its bolt jumps to a second enemy: a coil on a post, a charged ball between two prongs."""
    part('cyl', r, (0, 0, 0.06), (0.75, 0.75, 0.12), m=MET2, verts=6)
    part('cyl', r, (0, 0, 0.13), (0.58, 0.58, 0.05), m='accent', verts=6, bevel=0)
    part('frustum', r, (0, 0, 0.5), (0.3, 0.3, 0.7), m=PLATE, verts=8)
    for z in (0.3, 0.46, 0.62):
        part('cyl', r, (0, 0, z), (0.4, 0.4, 0.05), m='#b87333/metal', verts=12)
    mirror(lambda s: rod(r, (s * 0.12, 0, 0.9), (s * 0.22, 0, 1.35), 0.03, m=MET, verts=6))
    part('ball', r, (0, 0, 1.18), (0.2, 0.2, 0.2), m='#c4b5fd/glow', outline=0)
    mirror(lambda s: part('ball', r, (s * 0.22, 0, 1.38), (0.07, 0.07, 0.07), m='#c4b5fd/glow', outline=0))


def post(r):
    """The Champion's Post: a watchtower of timber and plate with a banner in the owner's colour."""
    part('cyl', r, (0, 0, 0.06), (0.9, 0.9, 0.12), m=MET2, verts=6)
    mirror(lambda s: part('box', r, (s * 0.26, 0.2, 0.46), (0.07, 0.07, 0.7), rot=(-4, 0, s * 4), m=PLATE))
    mirror(lambda s: part('box', r, (s * 0.26, -0.2, 0.46), (0.07, 0.07, 0.7), rot=(4, 0, s * 4), m=PLATE))
    part('box', r, (0, 0, 0.84), (0.7, 0.64, 0.1), m=MET)
    part('box', r, (0, -0.31, 0.95), (0.7, 0.04, 0.14), m=PLATE)
    part('box', r, (0, 0.31, 0.95), (0.7, 0.04, 0.14), m=PLATE)
    part('box', r, (0, 0, 0.5), (0.5, 0.04, 0.04), m=DARK)
    rod(r, (0.3, 0.28, 0.9), (0.3, 0.28, 1.6), 0.025, m=MET, verts=5)
    part('box', r, (0.3, 0.17, 1.45), (0.04, 0.22, 0.24), m='accent', bevel=0)
    part('ball', r, (0.3, 0.28, 1.62), (0.06, 0.06, 0.06), m='accent', outline=0)


def crest(r, who):
    """What marks a Post as one Champion's: a small emblem on top of the flagpole, built from the Champion's own idea."""
    z = 1.72
    G = '#e9d8a6/glow'
    if who == 'warden':          # a shield
        part('box', r, (0.3, 0.28, z), (0.2, 0.05, 0.26), m=PLATE)
        part('box', r, (0.3, 0.255, z), (0.08, 0.03, 0.2), m='accent', bevel=0)
    elif who == 'marksman':      # crosshair
        part('arc', r, (0.3, 0.28, z), (0.26, 0.26, 0.26), rot=(90, 0, 0), m=MET, minor=0.025, verts=16)
        part('box', r, (0.3, 0.28, z), (0.3, 0.02, 0.02), m='accent', bevel=0)
        part('box', r, (0.3, 0.28, z), (0.02, 0.02, 0.3), m='accent', bevel=0)
    elif who == 'shade':         # a crescent hood
        part('arc', r, (0.3, 0.28, z), (0.28, 0.28, 0.28), rot=(90, 0, 0), m='#2a2540/metal', minor=0.05, verts=16)
        part('ball', r, (0.3, 0.28, z), (0.07, 0.07, 0.07), m='#a78bfa/glow', outline=0)
    elif who == 'graviton':      # a ringed orb
        part('ball', r, (0.3, 0.28, z), (0.12, 0.12, 0.12), m=G, outline=0)
        part('arc', r, (0.3, 0.28, z), (0.34, 0.34, 0.34), rot=(70, 0, 20), m='accent', minor=0.02, verts=20)
    elif who == 'revenant':      # a skull
        part('ball', r, (0.3, 0.28, z), (0.2, 0.2, 0.18), m='#d6d3c4/metal')
        mirror(lambda sx: part('ball', r, (0.3 + sx * 0.05, 0.19, z + 0.02), (0.05, 0.03, 0.06), m=DARK, outline=0))
    elif who == 'rootwarden':    # a leaf pair
        mirror(lambda sx: part('ball', r, (0.3 + sx * 0.09, 0.28, z + 0.03), (0.09, 0.03, 0.22), rot=(0, sx * 28, 0), m='#4d8c4a/metal'))
        part('box', r, (0.3, 0.28, z - 0.1), (0.025, 0.025, 0.14), m='#6b4f2f/metal', bevel=0)
    elif who == 'swarmkeeper':   # a hive
        for k in range(3):
            part('cyl', r, (0.3, 0.28, z - 0.09 + k * 0.09), (0.26 - 0.06 * abs(k - 1), 0.26 - 0.06 * abs(k - 1), 0.07), m='#d9a441/metal', verts=8)
        part('ball', r, (0.3, 0.28, z), (0.06, 0.06, 0.06), m='accent', outline=0)
    elif who == 'aeronaut':      # a pair of wings
        mirror(lambda sx: part('box', r, (0.3 + sx * 0.14, 0.28, z + 0.04), (0.24, 0.03, 0.07), rot=(0, sx * -22, 0), m=PLATE))
        part('ball', r, (0.3, 0.28, z), (0.07, 0.07, 0.07), m='accent', outline=0)


def post_for(who):
    def build(r):
        post(r)
        crest(r, who)
    return build


def barricade(s):
    """Seen from straight above, along x: a timber barrier of sharpened stakes lashed to a beam, a plank in the owner's colour."""
    r = bpy.data.objects.new('root', None)
    bpy.data.collections['body'].objects.link(r)
    part('box', r, (0, 0, 0.1), (1.0, 0.14, 0.12), m='#6b4f2f/metal')
    part('box', r, (0, 0, 0.19), (0.92, 0.05, 0.03), m='accent', bevel=0)
    for k in range(7):
        x = -0.45 + k * 0.15
        part('cone', r, (x, 0, 0.2), (0.07, 0.07, 0.26), rot=(0, (k - 3) * 4, 0), m='#8a6a3f/metal', verts=5, base=True, outline=0.004)
    for x in (-0.5, 0.5):
        part('cyl', r, (x, 0, 0.14), (0.16, 0.16, 0.2), m=MET2, verts=6)
    bpy.data.objects['ground'].hide_render = True
    cam = kit.camera(1.28, 0.0, elev=90, w=256, h=64)
    cam.location = (0, 0, 10)
    cam.rotation_euler = (0, 0, 0)


def oil(r):
    """Boils what hammers at a wall beside it: an iron cauldron on a fire pit, the oil lit in the owner's colour."""
    part('cyl', r, (0, 0, 0.06), (0.9, 0.9, 0.12), m=MET2, verts=8)
    for k in range(6):
        a = math.radians(k * 60)
        part('box', r, (0.32 * math.cos(a), 0.32 * math.sin(a), 0.2), (0.16, 0.16, 0.18), rot=(0, 0, k * 60), m='#5a5448/metal')   # a ring of stones
    part('ball', r, (0, 0, 0.22), (0.3, 0.3, 0.16), m='#f59e0b/glow', outline=0)                                                   # embers
    part('ball', r, (0, 0, 0.62), (0.62, 0.62, 0.52), m='#262b33/metal', smooth=True)                                              # the cauldron
    part('cyl', r, (0, 0, 0.86), (0.56, 0.56, 0.05), m=MET, verts=16)
    part('cyl', r, (0, 0, 0.885), (0.44, 0.44, 0.03), m='accent', verts=16, bevel=0)                                                # the oil
    mirror(lambda s: rod(r, (s * 0.3, 0, 0.84), (s * 0.34, 0, 1.12), 0.02, m=MET, verts=5))                                          # the lifting bar
    rod(r, (-0.34, 0, 1.12), (0.34, 0, 1.12), 0.025, m=MET, verts=5)
    part('cone', r, (0.12, 0.1, 0.9), (0.12, 0.12, 0.3), m='#f59e0b/glow', verts=5, base=True, outline=0)                          # a lick of fire


def moat(r):
    """A ditch on the tile: a stone-lipped trench full of dark water."""
    part('cyl', r, (0, 0, 0.03), (1.5, 1.5, 0.06), m='#3b3f46/metal', verts=6)
    part('cyl', r, (0, 0, 0.065), (1.18, 1.18, 0.02), m='#0e2a3a/metal', verts=6, bevel=0)
    part('cyl', r, (0, 0, 0.08), (1.1, 1.1, 0.02), m='accent', verts=6, bevel=0)
    for k in range(3):
        part('cyl', r, (0.18 * (k - 1), 0.1 * (1 - k % 2), 0.1), (0.5 - 0.1 * k, 0.5 - 0.1 * k, 0.012), m='#8fd3f4/glow', verts=12, bevel=0)


def mine(r):
    part('cyl', r, (0, 0, 0.04), (0.5, 0.5, 0.08), m=MET2, verts=16)
    part('cyl', r, (0, 0, 0.1), (0.34, 0.34, 0.06), m=PLATE, verts=16)
    for k in range(8):
        a = k * math.tau / 8
        part('cone', r, (0.22 * math.cos(a), 0.22 * math.sin(a), 0.13), (0.05, 0.05, 0.1), m=MET, verts=5, base=True, outline=0.005)
    part('ball', r, (0, 0, 0.15), (0.12, 0.12, 0.08), m='#f43f5e/glow', outline=0.005)


def snare(r):
    part('cyl', r, (0, 0, 0.03), (0.6, 0.6, 0.05), m=MET2, verts=16)
    part('box', r, (0, 0, 0.07), (0.56, 0.08, 0.04), m=MET, bevel=0.01)          # the hinge bar
    for s in (1, -1):                                                             # two jaws sprung open in a V
        jaw = part('arc', r, (0, 0, 0.08), (0.52, 0.52, 0.52), rot=(90 - 50 * s, 0, 0), m=MET, minor=0.07, verts=16)
        for k in range(7):
            a = math.radians(12 + k * 26)
            part('cone', jaw, (0.26 * math.cos(a), 0.26 * math.sin(a), 0), (0.035, 0.035, 0.08), rot=(90 * s, 0, 0),
                 m='#9aa5b4/metal', verts=4, base=True, outline=0.004)
    part('cyl', r, (0, 0, 0.1), (0.1, 0.1, 0.03), m='#f43f5e/glow', verts=12)


def drone(r):
    d = bpy.data.objects.new('drone', None)
    bpy.data.collections['body'].objects.link(d)
    d.parent, d.location, d.scale = r, (0, 0, 0.55), (2.2, 2.2, 2.2)
    characters.drone(d, (0, 0, 0), '#55667a/metal')


# kind -> (builder, camera ortho scale, target height, size in px, glow mask?)
PIECES = {'tower': (tower, 1.9, 0.75, 192, True), 'depot': (depot, 1.6, 0.35, 192, True),
          'frost': (frost, 1.9, 0.75, 192, True), 'mortar': (mortar, 1.7, 0.5, 192, True), 'arc': (arc, 1.9, 0.75, 192, True),
          'post': (post, 2.3, 0.95, 192, True), 'oil': (oil, 1.7, 0.5, 192, True), 'moat': (moat, 2.1, 0.05, 192, True),
          **{f'post-{c}': (post_for(c), 2.3, 0.95, 192, True) for c in CHAMPIONS},
          'drone': (drone, 1.2, 0.55, 128, True), 'mine': (mine, 0.8, 0.1, 128, False), 'snare': (snare, 0.85, 0.1, 128, False)}
PATHS = {**{f'post-{c}': f'structures/post-{c}' for c in CHAMPIONS}, 'tower': 'structures/tower', 'depot': 'structures/depot', 'frost': 'structures/frost', 'mortar': 'structures/mortar', 'arc': 'structures/arc',
         'post': 'structures/post', 'oil': 'structures/oil', 'moat': 'structures/moat', 'drone': 'drone', 'mine': 'traps/mine', 'snare': 'traps/snare'}


def save_webp(px, path, s):
    h, w, _ = px.shape
    img = bpy.data.images.new('out', w, h, alpha=True)
    img.pixels.foreach_set(px.astype('float32').ravel())
    s.render.image_settings.file_format = 'WEBP'
    s.render.image_settings.color_mode = 'RGBA'
    s.render.image_settings.quality = 88
    img.save_render(path, scene=s)
    bpy.data.images.remove(img)
    s.render.image_settings.file_format = 'PNG'     # the layer renders read PNG back


def wall(s):
    """Seen from straight above, along x: a low armoured barrier with posts at either end and a lit top rail."""
    r = bpy.data.objects.new('root', None)
    bpy.data.collections['body'].objects.link(r)
    part('box', r, (0, 0, 0.08), (1.0, 0.16, 0.16), m=PLATE)
    part('box', r, (0, 0, 0.17), (0.92, 0.06, 0.03), m='#c9a45c/glow', bevel=0)
    for x in (-0.5, 0.5):
        part('cyl', r, (x, 0, 0.11), (0.22, 0.22, 0.22), m=MET, verts=6)
        part('cyl', r, (x, 0, 0.23), (0.1, 0.1, 0.02), m='#c9a45c/glow', verts=6, bevel=0)
    bpy.data.objects['ground'].hide_render = True
    cam = kit.camera(1.28, 0.0, elev=90, w=256, h=64)
    cam.location = (0, 0, 10)
    cam.rotation_euler = (0, 0, 0)


os.makedirs(args.out, exist_ok=True)
for kind in [i for i in args.only.split(',') if i] or list(PIECES) + ['wall', 'barricade']:
    s = kit.reset()
    s.cycles.samples = args.samples
    tmp = tempfile.mkdtemp(prefix=f'prop-{kind}-')
    if kind in ('wall', 'barricade'):
        (wall if kind == 'wall' else barricade)(s)
        f, a = os.path.join(tmp, 'f.png'), os.path.join(tmp, 'a.png')
        kit.render_layer(f, 'full')
        path = os.path.join(args.out, 'wall.webp' if kind == 'wall' else 'structures/barricade.webp')
        os.makedirs(os.path.dirname(path), exist_ok=True)
        save_webp(kit.load_px(f), path, s)
        if kind == 'barricade':
            kit.render_layer(a, 'accent')
            save_webp(kit.to_mask(kit.load_px(a)), os.path.join(args.out, 'structures/barricade-glow.webp'), s)
        print(f'[props] {kind} {os.path.getsize(path) // 1024} KB', flush=True)
        continue
    build, scale, target, size, glow = PIECES[kind]
    build(root())
    kit.camera(scale, target, w=size, h=size)
    f, a = os.path.join(tmp, 'f.png'), os.path.join(tmp, 'a.png')
    kit.render_layer(f, 'full')
    path = os.path.join(args.out, PATHS[kind] + '.webp')
    os.makedirs(os.path.dirname(path), exist_ok=True)
    save_webp(kit.load_px(f), path, s)
    if glow:
        kit.render_layer(a, 'accent')
        save_webp(kit.to_mask(kit.load_px(a)), os.path.join(args.out, PATHS[kind] + '-glow.webp'), s)
    print(f'[props] {kind} {os.path.getsize(path) // 1024} KB', flush=True)
