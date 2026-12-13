"""Render the board's terrain tiles: the `terrain` art slot (docs/ART.md), used by both games' boards.

    blender -b --factory-startup -P tools/sprites/terrain.py -- --out resources/art/terrain [--only forest] [--samples 64]

Writes OUT/<terrain>.webp, 512 x 444: a flat-top hexagon's bounding box, seen from above at a steep angle with the
light from the top left. The game clips each tile to its hexagon and lays the owner's tint and outline on top, so the
ground runs to the edges, features stay inside the middle, and everything stays darker than the seat colours.
"""
import argparse
import math
import os
import random
import sys
import tempfile

import bmesh
from mathutils import Vector

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))

import kit  # noqa: E402
from kit import bpy, part, rod  # noqa: E402

W, H = 512, 444
ELEV = 62           # camera elevation: steep enough that the ground reads as the tile, low enough to show height

argv = sys.argv[sys.argv.index('--') + 1:] if '--' in sys.argv else []
ap = argparse.ArgumentParser()
ap.add_argument('--out', required=True)
ap.add_argument('--only', default='')
ap.add_argument('--samples', type=int, default=64)
args = ap.parse_args(argv)


# ---------------------------------------------------------------- scene
def scene():
    s = kit.reset()
    s.cycles.samples = args.samples
    s.render.film_transparent = False
    s.world.node_tree.nodes['Background'].inputs[1].default_value = 0.25
    for name in ('key', 'fill', 'rim', 'ground'):
        o = bpy.data.objects.get(name)
        if o:
            bpy.data.objects.remove(o)
    stage = bpy.data.collections['stage']

    def sun(name, energy, colour, direction, angle=6):
        d = bpy.data.lights.new(name, 'SUN')
        d.energy, d.color, d.angle = energy, colour, math.radians(angle)
        o = bpy.data.objects.new(name, d)
        o.rotation_euler = Vector(direction).to_track_quat('Z', 'Y').to_euler()   # the light shines along -direction
        stage.objects.link(o)

    sun('key', 3.0, (1.0, 0.95, 0.88), (-1.0, 0.9, 1.4))      # from the top left of the picture
    sun('fill', 0.8, (0.55, 0.7, 1.0), (1.0, -0.6, 1.0), 20)
    cam = bpy.data.objects.new('cam', bpy.data.cameras.new('cam'))
    cam.data.type, cam.data.ortho_scale = 'ORTHO', 2.0          # the picture is the hexagon's width: 2 x its size
    e = math.radians(ELEV)
    cam.location = (0, -20 * math.cos(e), 20 * math.sin(e))
    cam.rotation_euler = (math.pi / 2 - e, 0, 0)
    stage.objects.link(cam)
    s.camera = cam
    s.render.resolution_x, s.render.resolution_y, s.render.resolution_percentage = W, H, 100
    root = bpy.data.objects.new('root', None)
    bpy.data.collections['body'].objects.link(root)
    return s, root


def ground(c1, c2, scale=6.0, bump=0.25, seams=None):
    """A large plane in a noisy mix of two colours, with optional panel seams (a colour for the lines)."""
    bpy.ops.mesh.primitive_plane_add(size=6)
    g = bpy.context.object
    m = bpy.data.materials.new('ground')
    m.use_nodes = True
    nt = m.node_tree
    p = nt.nodes['Principled BSDF']
    p.inputs['Roughness'].default_value = 0.9
    p.inputs['Metallic'].default_value = 0.0
    tc = nt.nodes.new('ShaderNodeTexCoord')
    noise = nt.nodes.new('ShaderNodeTexNoise')
    noise.inputs['Scale'].default_value = scale
    noise.inputs['Detail'].default_value = 8
    nt.links.new(tc.outputs['Object'], noise.inputs['Vector'])
    ramp = nt.nodes.new('ShaderNodeValToRGB')
    ramp.color_ramp.elements[0].color = kit.hex_rgb(c1)
    ramp.color_ramp.elements[1].color = kit.hex_rgb(c2)
    ramp.color_ramp.elements[0].position, ramp.color_ramp.elements[1].position = 0.35, 0.7
    nt.links.new(noise.outputs['Fac'], ramp.inputs['Fac'])
    colour = ramp.outputs['Color']
    if seams:
        vor = nt.nodes.new('ShaderNodeTexVoronoi')
        vor.feature = 'DISTANCE_TO_EDGE'
        vor.inputs['Scale'].default_value = 2.2
        nt.links.new(tc.outputs['Object'], vor.inputs['Vector'])
        edge = nt.nodes.new('ShaderNodeMath')
        edge.operation = 'LESS_THAN'
        edge.inputs[1].default_value = 0.025
        nt.links.new(vor.outputs['Distance'], edge.inputs[0])
        mix = nt.nodes.new('ShaderNodeMix')
        mix.data_type = 'RGBA'
        mix.inputs['B'].default_value = kit.hex_rgb(seams)
        nt.links.new(edge.outputs[0], mix.inputs['Factor'])
        nt.links.new(colour, mix.inputs['A'])
        colour = mix.outputs['Result']
    nt.links.new(colour, p.inputs['Base Color'])
    bp = nt.nodes.new('ShaderNodeBump')
    bp.inputs['Strength'].default_value = bump
    nt.links.new(noise.outputs['Fac'], bp.inputs['Height'])
    nt.links.new(bp.outputs['Normal'], p.inputs['Normal'])
    g.data.materials.append(m)
    return g


def rock(parent, loc, size, m, seed, jitter=0.18, subdiv=2):
    """A faceted boulder or crag: an icosphere with its vertices pushed about, flat shaded."""
    rng = random.Random(seed)
    o = part('ball', parent, loc, size, m=m, outline=0.006)
    bm = bmesh.new()
    bm.from_mesh(o.data)
    for v in bm.verts:
        v.co += Vector((rng.uniform(-1, 1), rng.uniform(-1, 1), rng.uniform(-1, 1))) * jitter * min(size)
    bm.to_mesh(o.data)
    bm.free()
    for poly in o.data.polygons:
        poly.use_smooth = False
    return o


def scatter(root, n, seed, radius, sizes, m, keep_out=0.0):
    rng = random.Random(seed)
    for i in range(n):
        a, d = rng.uniform(0, math.tau), radius * math.sqrt(rng.uniform(keep_out, 1))
        s = rng.uniform(*sizes)
        rock(root, (d * math.cos(a), d * math.sin(a), s * 0.15), (s, s * rng.uniform(0.7, 1.1), s * 0.5), m, seed * 100 + i)


# ---------------------------------------------------------------- tiles
def plain(root):
    ground('#08111c', '#0d1826', scale=5, seams='#050b13')
    scatter(root, 9, 3, 0.85, (0.03, 0.07), '#243344/cloth')


def mountain(root):
    ground('#060b13', '#0c1520', scale=4, bump=0.4)
    ROCK, ROCK2, FROST = '#253445/cloth', '#1a2635/cloth', '#8fa9b8/cloth'
    for i, (x, y, h, w) in enumerate(((-0.28, 0.12, 0.95, 0.72), (0.3, 0.2, 0.75, 0.6), (0.02, -0.28, 0.6, 0.62), (-0.55, -0.25, 0.35, 0.4), (0.6, -0.2, 0.32, 0.38))):
        crag = rock(root, (x, y, h * 0.35), (w, w * 0.9, h), ROCK if i % 2 == 0 else ROCK2, 11 + i, jitter=0.22)
        crag.scale = (1, 1, 1)
        if h > 0.5:
            rock(root, (x - 0.02, y + 0.02, h * 0.78), (w * 0.32, w * 0.3, h * 0.22), FROST, 40 + i, jitter=0.15)
    scatter(root, 10, 5, 0.95, (0.04, 0.09), ROCK2, keep_out=0.5)


def forest(root):
    ground('#06110c', '#0b1b13', scale=7, bump=0.35)
    rng = random.Random(7)
    spots = [(-0.42, 0.22, 1.0), (0.05, 0.36, 0.9), (0.44, 0.15, 1.05), (-0.2, -0.12, 1.15), (0.25, -0.22, 0.95),
             (-0.58, -0.3, 0.8), (0.62, -0.38, 0.75), (-0.02, -0.5, 0.8), (0.72, 0.42, 0.7), (-0.72, 0.5, 0.7)]
    for x, y, s in spots:
        part('cyl', root, (x, y, 0.06 * s), (0.05 * s, 0.05 * s, 0.12 * s), m='#3b2a1c/cloth', verts=6, outline=0.004)
        for k, (z, r, hgt) in enumerate(((0.1, 0.34, 0.32), (0.26, 0.26, 0.28), (0.4, 0.17, 0.24))):
            green = ('#1d4a2c/cloth', '#18402a/cloth', '#235634/cloth')[(k + int(x * 10)) % 3]
            part('cone', root, (x, y, z * s), (r * s, r * s, hgt * s), m=green, verts=7, base=True, outline=0.005)
    for i in range(7):                                                          # bioluminescent pods on the floor
        a, d = rng.uniform(0, math.tau), rng.uniform(0.1, 0.8)
        part('ball', root, (d * math.cos(a), d * math.sin(a), 0.02), (0.05, 0.05, 0.035), m='#2fae5f/glow', outline=0)


def reactor_core(root):
    ground('#08111c', '#0d1826', scale=5, seams='#050b13')
    CON, MET, GLOW = '#26313f/cloth', '#3d4a5a/metal', '#d99a16/glow'
    part('cyl', root, (0, 0, 0.03), (1.3, 1.3, 0.06), m=CON, verts=48, outline=0.006)
    part('cyl', root, (0, 0, 0.08), (0.9, 0.9, 0.08), m=MET, verts=48, outline=0.006)
    part('ring', root, (0, 0, 0.12), (0.95, 0.95, 0.4), m='#b45309/cloth', minor=0.03, verts=48)
    for k in range(12):                                                         # hazard ticks round the pad
        a = k * math.tau / 12
        part('box', root, (0.58 * math.cos(a), 0.58 * math.sin(a), 0.07), (0.1, 0.04, 0.012), rot=(0, 0, math.degrees(a) + 90), m='#d97706/cloth', bevel=0, outline=0)
    part('cyl', root, (0, 0, 0.2), (0.48, 0.48, 0.18), m=MET, verts=24, outline=0.006)
    part('ball', root, (0, 0, 0.32), (0.32, 0.32, 0.3), m=GLOW, outline=0.006)
    part('ring', root, (0, 0, 0.3), (0.5, 0.5, 0.3), m='#b8860b/glow', minor=0.04, verts=32)
    for k in range(4):                                                          # conduits out to the edges
        a = k * math.tau / 4 + math.pi / 4
        rod(root, (0.24 * math.cos(a), 0.24 * math.sin(a), 0.2), (0.95 * math.cos(a), 0.95 * math.sin(a), 0.05), 0.045, m=MET, verts=8)
        part('ball', root, (0.66 * math.cos(a), 0.66 * math.sin(a), 0.11), (0.06, 0.06, 0.06), m=GLOW, outline=0)


def energy_well(root):
    ground('#07101a', '#0c1824', scale=6, bump=0.4)
    scatter(root, 8, 9, 0.95, (0.04, 0.08), '#22303f/cloth', keep_out=0.45)
    part('ring', root, (0, 0, 0.02), (1.05, 1.05, 0.5), m='#1a2633/cloth', minor=0.12, verts=32)
    part('cyl', root, (0, 0, 0.0), (0.95, 0.95, 0.02), m='#0a1a24/cloth', verts=32, outline=0)
    part('cyl', root, (0, 0, 0.012), (0.7, 0.7, 0.01), m='#0b3a4a/glow', verts=32, outline=0)    # the glow in the pit
    rng = random.Random(4)
    for i, (x, y, h, tilt) in enumerate(((0, 0.02, 0.62, 0), (0.17, 0.1, 0.42, 22), (-0.16, 0.08, 0.38, -24), (0.08, -0.16, 0.34, 16),
                                         (-0.12, -0.14, 0.3, -14), (0.27, -0.06, 0.22, 34), (-0.26, -0.02, 0.24, -32))):
        part('gem', root, (x, y, h * 0.42), (h * 0.3, h * 0.3, h), rot=(rng.uniform(-8, 8), tilt, rng.uniform(0, 60)),
             m='#0ea5c4/glow' if i % 2 == 0 else '#22c3dd/glow', outline=0.006)


def comms_array(root):
    ground('#08111c', '#0d1826', scale=5, seams='#050b13')
    MET, MET2, GLOW = '#3d4a5a/metal', '#2b3644/metal', '#8b6fe0/glow'
    part('cyl', root, (0, 0, 0.03), (1.15, 1.15, 0.06), m='#26313f/cloth', verts=6, outline=0.006)        # hex pad
    for k in range(6):
        a = k * math.tau / 6
        part('ball', root, (0.47 * math.cos(a), 0.47 * math.sin(a), 0.07), (0.05, 0.05, 0.04), m=GLOW, outline=0)
    part('cyl', root, (0, 0, 0.12), (0.36, 0.36, 0.12), m=MET2, verts=12, outline=0.006)
    for k in range(3):                                                          # tripod mast
        a = k * math.tau / 3
        rod(root, (0.28 * math.cos(a), 0.28 * math.sin(a), 0.06), (0, 0, 0.62), 0.03, m=MET, verts=6)
    part('cyl', root, (0, 0, 0.5), (0.07, 0.07, 0.5), m=MET, verts=8, outline=0.005)
    dish = part('ball', root, (-0.08, 0.06, 0.78), (0.62, 0.62, 0.2), rot=(-30, 18, 0), m='#8391a3/metal', smooth=True, outline=0.008)
    rod(root, (-0.08, 0.06, 0.78), (-0.2, -0.08, 1.02), 0.018, m=MET, verts=5)
    part('ball', root, (-0.2, -0.08, 1.03), (0.07, 0.07, 0.07), m=GLOW, outline=0)
    for r in (0.95, 1.25):                                                      # signal rings
        part('ring', root, (-0.2, -0.08, 1.03), (r * 0.5, r * 0.5, r * 0.5), rot=(-30, 18, 0), m='#7c62d0/glow', minor=0.012, verts=40)
    return dish


TILES = {'plain': plain, 'mountain': mountain, 'forest': forest, 'reactor_core': reactor_core,
         'energy_well': energy_well, 'comms_array': comms_array}


def save_webp(src, path, s):
    img = bpy.data.images.load(src)
    s.render.image_settings.file_format = 'WEBP'
    s.render.image_settings.color_mode = 'RGB'
    s.render.image_settings.quality = 82
    img.save_render(path, scene=s)
    bpy.data.images.remove(img)


os.makedirs(args.out, exist_ok=True)
for tid in [i for i in args.only.split(',') if i] or list(TILES):
    s, root = scene()
    TILES[tid](root)
    tmp = os.path.join(tempfile.mkdtemp(prefix=f'tile-{tid}-'), 'tile.png')
    kit.render_layer(tmp, 'full')
    path = os.path.join(args.out, f'{tid}.webp')
    save_webp(tmp, path, s)
    print(f'[terrain] {tid} {os.path.getsize(path) // 1024} KB', flush=True)
