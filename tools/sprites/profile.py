"""Render each Champion's profile picture: a head-and-shoulders bust for the site (the `portrait` art slot).

    ~/tools/blender -b --factory-startup -P profile.py -- --out DIR [--only warden,shade] [--scale 3] [--samples 96]
    ~/tools/blender -b --factory-startup -P profile.py -- --units --out resources/art/units [--only husk] [--scale 2]
    ~/tools/blender -b --factory-startup -P profile.py -- --coaches --out resources/art/coaches

Writes DIR/<id>/portrait.webp: 120 x 140 times --scale (360 x 420 by default), on the site's navy with a soft glow
behind the head. The glowing parts are baked in the site accent colour, since a picture cannot take the seat colour.
With --units the Gauntlet units (units.py) are drawn instead, in the Gauntlet's fuchsia: a bust for anyone with a head,
and the whole of a machine, a swarm or a beast without one.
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
FRAMING = {'celebrity-general': (1.0, 0.02, 20), 'machine-oracle': (1.05, 0.04, 20), 'gravimetrist': (0.9, 0.08, 20), 'warden': (1.3, 0.04, 16), 'graviton': (0.95, 0.06, 20), 'revenant': (0.85, 0.06, 20), 'rootwarden': (0.95, 0.12, 20), 'shade': (1.0, 0.1, 20)}
DEFAULT = (0.8, 0.06, 20)
# slim figures framed from the top, as a bust: the share of their height kept in the picture
UNIT_CROP = {'wraith': 0.6}
# wide models that may spill out of the sides of the picture (wingtips cropped) so the body is not a sliver
SPILL = {'ashwing': 1.35}
# weapons held across the face are left out of the picture (the joint they hang from)
HIDE = {'marksman': 'gun', 'revenant': 'weapon', 'rootwarden': 'staff'}

argv = sys.argv[sys.argv.index('--') + 1:] if '--' in sys.argv else []
ap = argparse.ArgumentParser()
ap.add_argument('--out', required=True)
ap.add_argument('--only', default='')
ap.add_argument('--scale', type=int, default=3)
ap.add_argument('--samples', type=int, default=96)
ap.add_argument('--units', action='store_true', help='the Gauntlet units (units.py) instead of the Champions')
ap.add_argument('--coaches', action='store_true', help='the Coaches (coaches.py) instead of the Champions')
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


if args.units:
    import units  # noqa: E402
    import beasts  # noqa: E402
    ACCENT = '#e879f9'
    ROSTER = {**units.UNITS, **beasts.BEASTS}
elif args.coaches:
    import coaches  # noqa: E402
    ROSTER = coaches.COACHES
else:
    ROSTER = characters.CHAMPIONS


def bounds(rig):
    """The world box of everything the model shows: (min, max) as two 3-vectors."""
    lo, hi = np.full(3, 1e9), np.full(3, -1e9)
    for o in kit.bpy.data.objects:
        if o.type != 'MESH' or o.hide_render or o.name == 'ground':
            continue
        for c in o.bound_box:
            p = np.array(o.matrix_world @ kit.Vector(c))
            lo, hi = np.minimum(lo, p), np.maximum(hi, p)
    return lo, hi


def fit(cam, s, cid, margin=0.9):
    """Aim the camera at what the model really covers: a quick render, the box of its pixels, then zoom and shift so that
    box fills `margin` of the frame (a world box overstates a long or slanted model by a lot)."""
    cam.data.shift_x = cam.data.shift_y = 0
    samples = s.cycles.samples
    s.cycles.samples = 4
    probe = os.path.join(tempfile.mkdtemp(prefix=f'fit-{cid}-'), 'probe.png')
    kit.render_layer(probe, 'full')
    s.cycles.samples = samples
    alpha = kit.load_px(probe)[..., 3]
    rows, cols = np.where(alpha > 0.05)          # rows count up from the bottom in Blender images
    if not len(rows):
        return 1.0
    w_px, h_px = cols.max() - cols.min() + 1, rows.max() - rows.min() + 1
    cx, cy = (cols.min() + cols.max() + 1) / 2, (rows.min() + rows.max() + 1) / 2
    old = cam.data.ortho_scale
    new = old * max(h_px / (H * margin), w_px / (W * margin * SPILL.get(cid, 1.0)))
    if cid in SPILL:
        cx = cols.mean() + 0.5          # centred on its mass (the body), not on the span of its wings and tail
    per_px = old / max(W, H)                     # world units a pixel covers before the zoom
    crop = UNIT_CROP.get(cid)
    if crop:
        # a slim figure without a bust: frame only the top `crop` of it (head and shoulders), the rest below the frame
        top = rows.max() + 1
        keep = h_px * crop
        new = old * max(keep / (H * margin), w_px / (W * margin))
        cy = top - (H * new / old) / 2 * 0.88
    # a shift of 1 moves the view by the ortho scale (the larger side of the frame)
    cam.data.shift_x = (cx - W / 2) * per_px / new
    cam.data.shift_y = (cy - H / 2) * per_px / new
    cam.data.ortho_scale = new
    return w_px / h_px


kit.ACCENT_PREVIEW = ACCENT
ids = [i for i in args.only.split(',') if i] or list(ROSTER)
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

    rig, frame = ROSTER[cid]()
    scale, above, facing = FRAMING.get(cid, DEFAULT) if not args.units else (None, 0.06, 20)
    rig.rest['root'] = (0, 0, math.radians(facing))
    if cid in HIDE:
        rig.ik_default = 0          # no weapon for the support hand to hold
    kit.idle(rig, 0.25)
    if cid in HIDE:
        for o in rig.j[HIDE[cid]].children_recursive:
            o.hide_render = True
    bpy.context.view_layer.update()
    if args.units and (scale is None or bpy.data.objects.get('body') is None):
        lo, hi = bounds(rig)
        if bpy.data.objects.get('body') is not None:
            # a person (a skinned body): from the chest up, about two fifths of their height around the head
            head = rig.j['head'].matrix_world.translation
            cam = kit.camera(max(0.7, (hi[2] - lo[2]) * 0.42), head.z + above, elev=6, w=W, h=H)
            cam.data.shift_x = cam.data.shift_y = 0
        else:
            # a machine, a swarm or a beast: all of it, seen from a little higher, a touch larger than its biggest side
            size = max(hi[2] - lo[2], (hi[0] - lo[0]) * H / W, (hi[1] - lo[1]) * H / W * 0.8)
            cam = kit.camera(size * 1.08, (lo[2] + hi[2]) / 2 + size * 0.06, elev=18, w=W, h=H)
            if fit(cam, s, cid) > 1.5:
                # much wider than tall (a craft with wings or rotors): turned nose-on it shows more of itself in a tall frame
                rig.rest['root'] = (0, 0, math.radians(55))
                kit.idle(rig, 0.25)
                bpy.context.view_layer.update()
                cam = kit.camera(size * 1.08, (lo[2] + hi[2]) / 2 + size * 0.06, elev=24, w=W, h=H)
                fit(cam, s, cid)
    else:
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
