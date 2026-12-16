"""Render card illustrations: the `cards` art slot (docs/ART.md), shown in the picture window of every card face.

    blender -b --factory-startup -P tools/sprites/cards.py -- --out resources/art/cards [--only requisition,ram] [--samples 64]

Writes OUT/<card id>.webp, 640 x 400 (8:5). Each card is a small lit diorama on a dark floor, seen from a low angle with
the light from the top left, built from the same primitives as the props. The colour of the glowing parts follows the
card's frame: cyan for actions, magenta for reactions, green for items. The frame, cost, name and text stay in code.
Cards without a file here keep their game-icons.net icon.
"""
import argparse
import math
import os
import sys
import tempfile

from mathutils import Vector

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))

import kit  # noqa: E402
from kit import bpy, part, rod, mirror  # noqa: E402

W, H = 640, 400
ELEV = 24

argv = sys.argv[sys.argv.index('--') + 1:] if '--' in sys.argv else []
ap = argparse.ArgumentParser()
ap.add_argument('--out', required=True)
ap.add_argument('--only', default='')
ap.add_argument('--samples', type=int, default=64)
args = ap.parse_args(argv)

CYAN, MAGENTA, GREEN, AMBER = '#22d3ee/glow', '#e879f9/glow', '#34d399/glow', '#fbbf24/glow'
STEEL, STEEL2, DARK = '#47566a/metal', '#2e3a4a/metal', '#141b26/metal'
CRATE, CRATE2 = '#6b5a3e/cloth', '#4b3f2c/cloth'
SMOKE = '#8b98a8/cloth'


# ---------------------------------------------------------------- scene
def scene(glow='#22d3ee'):
    s = kit.reset()
    s.cycles.samples = args.samples
    s.render.film_transparent = False
    world = s.world.node_tree.nodes['Background']
    world.inputs[0].default_value = kit.hex_rgb('#0b1626')
    world.inputs[1].default_value = 0.5
    for name in ('key', 'fill', 'rim', 'ground'):
        o = bpy.data.objects.get(name)
        if o:
            bpy.data.objects.remove(o)
    stage = bpy.data.collections['stage']

    def sun(name, energy, colour, rot, angle=8):
        d = bpy.data.lights.new(name, 'SUN')
        d.energy, d.color, d.angle = energy, colour, math.radians(angle)
        o = bpy.data.objects.new(name, d)
        o.rotation_euler = [math.radians(a) for a in rot]
        stage.objects.link(o)

    sun('key', 4.0, (1.0, 0.95, 0.88), (50, 0, -35))
    sun('fill', 1.0, (0.55, 0.7, 1.0), (65, 0, 140), 20)
    sun('rim', 2.5, (0.5, 0.85, 1.0), (-55, 0, 175))
    # a dark floor with a soft glow ring so the subject sits in a pool of its card's colour
    bpy.ops.mesh.primitive_plane_add(size=14)
    f = bpy.context.object
    for c in f.users_collection:
        c.objects.unlink(f)
    stage.objects.link(f)
    m = bpy.data.materials.new('floor')
    m.use_nodes = True
    p = m.node_tree.nodes['Principled BSDF']
    p.inputs['Base Color'].default_value = kit.hex_rgb('#0f1a2a')
    p.inputs['Roughness'].default_value = 0.35
    p.inputs['Metallic'].default_value = 0.3
    f.data.materials.append(m)
    cam = bpy.data.objects.new('cam', bpy.data.cameras.new('cam'))
    cam.data.type, cam.data.ortho_scale = 'ORTHO', 4.2
    e = math.radians(ELEV)
    cam.location = (0, -20 * math.cos(e), 0.9 + 20 * math.sin(e))
    cam.rotation_euler = (math.pi / 2 - e, 0, 0)
    stage.objects.link(cam)
    s.camera = cam
    s.render.resolution_x, s.render.resolution_y, s.render.resolution_percentage = W, H, 100
    root = bpy.data.objects.new('root', None)
    bpy.data.collections['body'].objects.link(root)
    part('ring', root, (0, 0, 0.01), (3.2, 3.2, 3.2), m=glow, minor=0.006, bevel=0, outline=0, verts=48)
    part('ring', root, (0, 0, 0.01), (2.3, 2.3, 2.3), m=glow, minor=0.004, bevel=0, outline=0, verts=48)
    return s, root


def stack(r, x, y, n, m=CRATE):
    for i in range(n):
        part('box', r, (x, y, 0.17 + 0.34 * i), (0.55, 0.55, 0.34), rot=(0, 0, 8 * i), m=m)
        part('box', r, (x, y - 0.28, 0.17 + 0.34 * i), (0.4, 0.02, 0.08), rot=(0, 0, 8 * i), m=AMBER, outline=0, bevel=0)


# ---------------------------------------------------------------- the cards
def requisition(r):
    """Gain 2 Energy: crates of charged cells."""
    stack(r, -0.7, 0.1, 3)
    stack(r, 0.1, -0.1, 2, CRATE2)
    stack(r, 0.85, 0.15, 3)
    for i, x in enumerate((-0.35, 0.45)):
        part('cyl', r, (x, -0.7, 0.2), (0.22, 0.22, 0.4), m=STEEL2, verts=10)
        part('cyl', r, (x, -0.7, 0.2), (0.24, 0.24, 0.12), m=AMBER, outline=0, verts=10)


def shockwave(r):
    """Seismic Pulse: a ring of broken ground bursting out from a point."""
    part('ball', r, (0, 0, 0.12), (0.5, 0.5, 0.24), m=GREEN if False else CYAN, outline=0)
    for k, rad in enumerate((0.55, 0.95, 1.35)):
        part('ring', r, (0, 0, 0.05 + 0.02 * k), (rad * 2, rad * 2, rad * 2), m=CYAN, minor=0.03 / (k + 1) ** 0.5, bevel=0, outline=0, verts=40)
    for i in range(14):
        a = math.radians(i * 360 / 14 + 7)
        d = 0.9 + 0.35 * ((i * 5) % 3)
        part('box', r, (math.cos(a) * d, math.sin(a) * d, 0.13 + 0.05 * (i % 3)), (0.26, 0.2, 0.3 + 0.12 * (i % 4)),
             rot=(15 * (i % 3), 10, math.degrees(a)), m=STEEL2)
        rod(r, (math.cos(a) * 0.3, math.sin(a) * 0.3, 0.03), (math.cos(a) * d * 0.85, math.sin(a) * d * 0.85, 0.03), 0.012, m=CYAN, outline=0)


def stasis_shard(r):
    """Stasis Shard: a crystal held in a ward bubble."""
    part('gem', r, (0, 0, 0.8), (0.55, 0.55, 1.5), rot=(0, 0, 20), m='#7dd3fc/glow', outline=0.01)
    part('gem', r, (0.35, 0.2, 0.35), (0.25, 0.25, 0.6), rot=(10, 20, 40), m='#38bdf8/glow', outline=0.01)
    part('gem', r, (-0.38, 0.12, 0.3), (0.22, 0.22, 0.5), rot=(-12, 0, 70), m='#38bdf8/glow', outline=0.01)
    for tilt, tz in ((0, 0), (90, 0), (60, 30)):
        part('ring', r, (0, 0, 0.85), (2.0, 2.0, 2.0), rot=(tilt, 0, tz), m=GREEN, minor=0.006, bevel=0, outline=0, verts=48)
    part('cyl', r, (0, 0, 0.06), (0.95, 0.95, 0.12), m=STEEL2, verts=8)


def radio_silence(r):
    """Radio Silence: a dish with its signal cut."""
    part('cyl', r, (0, 0, 0.08), (0.9, 0.9, 0.16), m=STEEL2, verts=8)
    rod(r, (0, 0, 0.1), (0, 0, 0.75), 0.07, m=STEEL)
    d = part('frustum', r, (0, -0.1, 1.0), (1.2, 1.2, 0.34), rot=(-65, 0, 0), m='#8fa3bb/metal', verts=16)
    rod(r, (0, -0.1, 1.0), (0, -0.62, 1.5), 0.02, m=STEEL)
    part('ball', r, (0, -0.62, 1.52), (0.1, 0.1, 0.1), m=CYAN, outline=0)
    for i, rad in enumerate((0.6, 0.95, 1.3)):
        part('arc', r, (0, -0.65, 1.45), (rad * 2, rad * 2, rad * 2), rot=(90, 0, 0), m=CYAN, minor=0.012, bevel=0, outline=0, verts=32)
    # the cut: a bar across the waves
    part('box', r, (0, -1.0, 1.55), (0.9, 0.05, 0.08), rot=(0, 45, 0), m=MAGENTA, outline=0, bevel=0)
    part('box', r, (0, -1.0, 1.55), (0.9, 0.05, 0.08), rot=(0, -45, 0), m=MAGENTA, outline=0, bevel=0)


def smoke_screen(r):
    """Smoke Screen: a bank of smoke with a runner's shape inside it."""
    import random
    rng = random.Random(4)
    for i in range(18):
        x, y = rng.uniform(-1.1, 1.1), rng.uniform(0.0, 0.8)
        z = rng.uniform(0.25, 0.9)
        sz = rng.uniform(0.45, 0.8)
        part('ball', r, (x, y, z), (sz, sz, sz * 0.9), m=SMOKE, smooth=True, outline=0, bevel=0)
    part('ball', r, (0.1, 0.45, 0.35), (0.35, 0.35, 0.3), m='#aab6c4/cloth', smooth=True, outline=0)
    part('cyl', r, (0.0, -0.45, 0.5), (0.3, 0.3, 0.9), rot=(-12, 0, 0), m=DARK, verts=8)
    part('ball', r, (0.0, -0.5, 1.05), (0.26, 0.26, 0.26), m=DARK)
    part('box', r, (0.0, -0.7, 1.05), (0.18, 0.02, 0.05), m=CYAN, outline=0, bevel=0)


def singularity_seed(r):
    """Singularity Seed: a dark sphere pulling light and energy into it."""
    part('ball', r, (0, 0, 0.95), (0.7, 0.7, 0.7), m='#02040a', smooth=True, outline=0)
    part('ring', r, (0, 0, 0.95), (1.4, 1.4, 1.4), rot=(78, 0, 20), m=GREEN, minor=0.03, bevel=0, outline=0, verts=48)
    part('ring', r, (0, 0, 0.95), (1.9, 1.9, 1.9), rot=(74, 0, 20), m=AMBER, minor=0.012, bevel=0, outline=0, verts=48)
    part('ring', r, (0, 0, 0.95), (2.5, 2.5, 2.5), rot=(70, 0, 20), m=CYAN, minor=0.008, bevel=0, outline=0, verts=48)
    for i in range(9):
        a = math.radians(i * 40 + 10)
        x0, y0 = math.cos(a) * 1.7, math.sin(a) * 1.0
        rod(r, (x0, y0, 0.95 + 0.4 * math.sin(a * 2)), (x0 * 0.5, y0 * 0.5, 0.95 + 0.2 * math.sin(a * 2)), 0.012,
            m=AMBER if i % 2 else GREEN, outline=0)


def piston_fist(r):
    """Piston Fist: a hydraulic fist driving a plate out of the way."""
    part('box', r, (-1.25, 0, 0.55), (0.35, 0.8, 1.1), m=STEEL2)
    rod(r, (-1.1, 0, 0.55), (-0.1, 0, 0.55), 0.16, m=STEEL, verts=12)
    rod(r, (-0.9, 0, 0.55), (-0.2, 0, 0.55), 0.22, m=STEEL2, verts=12)
    part('box', r, (0.1, 0, 0.55), (0.55, 0.55, 0.5), m=STEEL)
    for i in range(4):
        part('box', r, (0.42, -0.2 + 0.13 * i, 0.55), (0.18, 0.1, 0.32), m=STEEL)
    part('box', r, (1.2, 0, 0.55), (0.12, 1.0, 1.1), rot=(0, 0, 12), m='#7a8aa0/metal')
    for i in range(6):
        a = math.radians(-50 + i * 22)
        rod(r, (0.7, 0, 0.55), (0.7 + math.cos(a) * 0.5, math.sin(a) * 0.5, 0.55 + math.sin(a) * 0.5), 0.015, m=CYAN, outline=0)


def ram(r):
    """Ram: a battering ram charging, claiming ground behind it."""
    for i, x in enumerate((-1.2, -0.75, -0.3)):
        part('box', r, (x, 0, 0.02), (0.4, 0.9, 0.04), m=CYAN, outline=0, bevel=0)
    rod(r, (-0.6, 0, 0.55), (1.0, 0, 0.55), 0.22, m='#6b5a3e/cloth', verts=10)
    part('frustum', r, (1.15, 0, 0.55), (0.55, 0.55, 0.4), rot=(0, 90, 0), m=STEEL, verts=10)
    part('cone', r, (1.45, 0, 0.55), (0.35, 0.35, 0.3), rot=(0, 90, 0), m=STEEL2, verts=10)
    for x in (-0.2, 0.55):
        part('box', r, (x, 0, 0.9), (0.08, 0.6, 0.08), m=STEEL2)
        rod(r, (x, -0.3, 0.9), (x, -0.3, 0.2), 0.03, m=STEEL2)
        rod(r, (x, 0.3, 0.9), (x, 0.3, 0.2), 0.03, m=STEEL2)
    for i in range(5):
        rod(r, (-1.6 - 0.2 * i, -0.4 + 0.2 * i, 0.4 + 0.1 * i), (-0.9, -0.4 + 0.2 * i, 0.4 + 0.1 * i), 0.012, m=CYAN, outline=0)


def field_repair(r):
    """Field Repair: a medical cross on a patched tile, nanites rising."""
    part('cyl', r, (0, 0, 0.06), (1.5, 1.5, 0.12), m=STEEL2, verts=6)
    part('box', r, (0, 0, 0.38), (0.34, 0.34, 0.8), m=GREEN, outline=0.01)
    part('box', r, (0, 0, 0.5), (0.9, 0.34, 0.34), m=GREEN, outline=0.01)
    for i in range(14):
        a = math.radians(i * 26)
        d = 0.5 + 0.35 * ((i * 3) % 4) / 3
        part('ball', r, (math.cos(a) * d, math.sin(a) * d, 0.6 + 0.12 * i % 0.9), (0.06, 0.06, 0.06), m=GREEN, outline=0)
    part('box', r, (0.9, -0.2, 0.18), (0.5, 0.3, 0.3), rot=(0, 0, 20), m='#c9d3df/cloth')
    part('box', r, (0.9, -0.2, 0.34), (0.5, 0.06, 0.1), rot=(0, 0, 20), m=MAGENTA, outline=0, bevel=0)


def muster(r):
    """Muster: a rally banner over a fan of cards."""
    rod(r, (0, 0, 0.0), (0, 0, 1.8), 0.05, m=STEEL, verts=8)
    part('box', r, (0.45, 0, 1.45), (0.9, 0.04, 0.6), rot=(0, 0, 0), m='#1d4e89/cloth')
    part('box', r, (0.45, -0.03, 1.45), (0.5, 0.02, 0.12), m=CYAN, outline=0, bevel=0)
    for i in range(5):
        a = -40 + i * 20
        part('box', r, (math.sin(math.radians(a)) * 0.9, -0.5, 0.4 + 0.02 * i), (0.5, 0.03, 0.72), rot=(-12, 0, -a * 0.6),
             m=CYAN if i % 2 == 0 else '#274b73/metal', bevel=0.01)
    for x in (-1.1, 1.1):
        part('cyl', r, (x, 0.2, 0.3), (0.3, 0.3, 0.6), m=DARK, verts=8)
        part('ball', r, (x, 0.2, 0.7), (0.26, 0.26, 0.26), m=DARK)
        part('box', r, (x, 0.0, 0.72), (0.14, 0.02, 0.05), m=CYAN, outline=0, bevel=0)


def shadowstep(r):
    """Shadowstep: a figure's shadow-self leaping to an open hex."""
    def figure(x, y, alpha_m, lean):
        part('cyl', r, (x, y, 0.55), (0.3, 0.3, 0.8), rot=(lean, 0, 0), m=alpha_m, verts=8)
        part('ball', r, (x, y - lean * 0.01, 1.08), (0.28, 0.28, 0.28), m=alpha_m)
        part('cone', r, (x, y + 0.05, 0.5), (0.5, 0.5, 0.9), rot=(lean, 0, 0), m=alpha_m, verts=8)
    figure(-1.0, 0.1, DARK, 0)
    figure(1.0, 0.1, '#0b2a33/glow', 20)
    part('cyl', r, (-1.0, 0.1, 0.03), (0.85, 0.85, 0.06), m=STEEL2, verts=6)
    part('cyl', r, (1.0, 0.1, 0.03), (0.85, 0.85, 0.06), m=CYAN, outline=0, verts=6)
    for i in range(9):
        t = i / 8
        x = -1.0 + 2.0 * t
        part('ball', r, (x, 0.1, 0.5 + 1.1 * math.sin(math.pi * t)), (0.07, 0.07, 0.07), m=CYAN, outline=0)
    part('box', r, (-0.1, 0.1, 1.08), (0.04, 0.02, 0.04), m=CYAN, outline=0, bevel=0)


def hit_and_run(r):
    """Hit and Run: a blade's slash, and the streak of a runner leaving."""
    part('arc', r, (0, 0, 0.85), (2.2, 2.2, 2.2), rot=(90, 0, 0), m=CYAN, minor=0.05, bevel=0, outline=0, verts=48)
    part('arc', r, (0, -0.05, 0.85), (1.7, 1.7, 1.7), rot=(90, 0, 10), m='#bff3fb/glow', minor=0.02, bevel=0, outline=0, verts=48)
    rod(r, (-0.9, 0, 0.3), (0.5, 0, 1.4), 0.05, m=STEEL, verts=6)
    rod(r, (-1.0, 0, 0.2), (-0.8, 0, 0.45), 0.07, m=DARK, verts=6)
    part('cyl', r, (0.95, 0.2, 0.45), (0.3, 0.3, 0.9), m=DARK, verts=8)
    part('ball', r, (0.95, 0.2, 1.0), (0.26, 0.26, 0.26), m=DARK)
    for i in range(5):
        rod(r, (1.2 + 0.25 * i, 0.2, 0.4 + 0.12 * i), (1.9 + 0.25 * i, 0.2, 0.4 + 0.12 * i), 0.012, m=CYAN, outline=0)
    for i in range(6):
        part('box', r, (0.2 + 0.18 * i, 0.4 - 0.1 * i, 0.04), (0.1, 0.1, 0.03), m=STEEL2, bevel=0, outline=0)


# id: (builder, glow colour) -- the glow matches the card's frame
CARDS = {
    'requisition': (requisition, '#22d3ee'), 'shockwave': (shockwave, '#22d3ee'), 'stasis-shard': (stasis_shard, '#34d399'),
    'radio-silence': (radio_silence, '#22d3ee'), 'smoke-screen': (smoke_screen, '#22d3ee'), 'singularity-seed': (singularity_seed, '#34d399'),
    'shield-bash': (piston_fist, '#22d3ee'), 'ram': (ram, '#22d3ee'), 'garrison': (field_repair, '#22d3ee'), 'muster': (muster, '#22d3ee'),
    'shadowstep': (shadowstep, '#22d3ee'), 'hit-and-run': (hit_and_run, '#22d3ee'),
}


def save_webp(src, path, s):
    img = bpy.data.images.load(src)
    s.render.image_settings.file_format = 'WEBP'
    s.render.image_settings.color_mode = 'RGB'
    s.render.image_settings.quality = 84
    img.save_render(path, scene=s)
    bpy.data.images.remove(img)


os.makedirs(args.out, exist_ok=True)
for cid in [i for i in args.only.split(',') if i] or list(CARDS):
    build, glow = CARDS[cid]
    s, root = scene(glow + '/glow')
    build(root)
    tmp = os.path.join(tempfile.mkdtemp(prefix=f'card-{cid}-'), 'card.png')
    kit.render_layer(tmp, 'full')
    path = os.path.join(args.out, f'{cid}.webp')
    save_webp(tmp, path, s)
    print(f'[cards] {cid} {os.path.getsize(path) // 1024} KB', flush=True)
