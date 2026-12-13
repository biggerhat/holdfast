"""Render each Champion's profile picture: a head-and-shoulders bust for the site (the `portrait` art slot).

    ~/tools/blender -b --factory-startup -P profile.py -- --out DIR [--only warden,shade] [--scale 3] [--samples 96]

Writes DIR/<id>/portrait.webp: 120 x 140 times --scale (360 x 420 by default), on the site's navy with a soft glow
behind the head. The glowing parts are baked in the site accent colour, since a picture cannot take the seat colour.
"""
import argparse
import math
import os
import sys
import tempfile

import numpy as np

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))

import kit  # noqa: E402
import characters  # noqa: E402

ACCENT = '#22d3ee'
BG = '#070d18'
# per Champion: (ortho scale, extra height above the head joint, facing in degrees)
FRAMING = {'warden': (1.3, 0.04, 16), 'graviton': (0.95, 0.06, 20), 'revenant': (0.85, 0.06, 20), 'rootwarden': (0.95, 0.12, 20), 'shade': (1.0, 0.1, 20)}
DEFAULT = (0.8, 0.06, 20)
# weapons held across the face are left out of the picture (the joint they hang from)
HIDE = {'marksman': 'gun', 'revenant': 'weapon', 'rootwarden': 'staff'}

argv = sys.argv[sys.argv.index('--') + 1:] if '--' in sys.argv else []
ap = argparse.ArgumentParser()
ap.add_argument('--out', required=True)
ap.add_argument('--only', default='')
ap.add_argument('--scale', type=int, default=3)
ap.add_argument('--samples', type=int, default=96)
args = ap.parse_args(argv)
W, H = 120 * args.scale, 140 * args.scale


def srgb(h):
    h = h.lstrip('#')
    return np.array([int(h[i:i + 2], 16) / 255 for i in (0, 2, 4)], dtype=np.float32)


def backdrop(w, h):
    """Navy with an accent glow behind the head, like the drawn portraits (radial, centre 50% / 38%, radius 70%)."""
    y, x = np.mgrid[0:h, 0:w].astype(np.float32)
    cy = h * (1 - 0.38)                     # pixel rows run bottom-up in Blender images
    d = np.sqrt(((x - w / 2) / w) ** 2 + ((y - cy) / h) ** 2) / 0.7
    glow = np.clip(1 - d, 0, 1) ** 1.6 * 0.3
    rgb = srgb(BG)[None, None, :] * (1 - glow[..., None]) + srgb(ACCENT)[None, None, :] * glow[..., None]
    return np.concatenate([rgb, np.ones((h, w, 1), np.float32)], axis=2)


kit.ACCENT_PREVIEW = ACCENT
ids = [i for i in args.only.split(',') if i] or list(characters.CHAMPIONS)
for cid in ids:
    s = kit.reset()
    s.cycles.samples = args.samples
    bpy = kit.bpy
    bpy.data.objects['ground'].hide_render = True
    rim = bpy.data.lights.new('accent_rim', 'SUN')                 # a touch of the accent on the far edge
    rim.energy, rim.color = 2.0, tuple(kit.hex_rgb(ACCENT)[:3])
    ro = bpy.data.objects.new('accent_rim', rim)
    ro.rotation_euler = [math.radians(a) for a in (-70, 0, -150)]
    bpy.data.collections['stage'].objects.link(ro)

    rig, frame = characters.CHAMPIONS[cid]()
    scale, above, facing = FRAMING.get(cid, DEFAULT)
    rig.rest['root'] = (0, 0, math.radians(facing))
    if cid in HIDE:
        rig.ik_default = 0          # no weapon for the support hand to hold
    kit.idle(rig, 0.25)
    if cid in HIDE:
        for o in rig.j[HIDE[cid]].children_recursive:
            o.hide_render = True
    bpy.context.view_layer.update()
    head = rig.j['head'].matrix_world.translation
    kit.camera(scale, head.z + above, elev=6, w=W, h=H)

    tmp = tempfile.mkdtemp(prefix=f'profile-{cid}-')
    f = os.path.join(tmp, 'full.png')
    kit.render_layer(f, 'full')
    px = kit.load_px(f)
    bg = backdrop(W, H)
    a = px[..., 3:4]
    out = bg.copy()
    out[..., :3] = px[..., :3] * a + bg[..., :3] * (1 - a)

    os.makedirs(os.path.join(args.out, cid), exist_ok=True)
    path = os.path.join(args.out, cid, 'portrait.webp')
    img = bpy.data.images.new('portrait', W, H, alpha=False)
    img.pixels.foreach_set(out.astype(np.float32).ravel())
    img.filepath_raw = path
    img.file_format = 'WEBP'
    s.render.image_settings.file_format = 'WEBP'
    s.render.image_settings.quality = 88
    img.save_render(path, scene=s)
    print(f'[profile] {cid} {os.path.getsize(path) // 1024} KB', flush=True)
