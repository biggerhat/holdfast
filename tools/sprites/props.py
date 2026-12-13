"""Render the things on the board that are not Champions or terrain: structures, walls, traps and drones.

    blender -b --factory-startup -P tools/sprites/props.py -- --out resources/art [--only tower,wall] [--samples 64]

Writes, under OUT:
  structures/<tower|depot>.webp and <kind>-glow.webp   built by a player; the glow mask takes the owner's colour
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
          'drone': (drone, 1.2, 0.55, 128, True), 'mine': (mine, 0.8, 0.1, 128, False), 'snare': (snare, 0.85, 0.1, 128, False)}
PATHS = {'tower': 'structures/tower', 'depot': 'structures/depot', 'drone': 'drone', 'mine': 'traps/mine', 'snare': 'traps/snare'}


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
for kind in [i for i in args.only.split(',') if i] or list(PIECES) + ['wall']:
    s = kit.reset()
    s.cycles.samples = args.samples
    tmp = tempfile.mkdtemp(prefix=f'prop-{kind}-')
    if kind == 'wall':
        wall(s)
        f = os.path.join(tmp, 'f.png')
        kit.render_layer(f, 'full')
        path = os.path.join(args.out, 'wall.webp')
        save_webp(kit.load_px(f), path, s)
        print(f'[props] wall {os.path.getsize(path) // 1024} KB', flush=True)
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
