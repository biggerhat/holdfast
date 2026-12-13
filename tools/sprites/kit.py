"""Scene, materials, primitive helpers, a joint rig and the render/sheet pipeline for Holdfast sprites.

Everything is built in code so a character is a short function of parts (see characters.py). Each animation is
rendered twice per frame: the lit body ("full" view layer) and the accent parts only ("accent" view layer, body as
holdout), then stitched into one sheet: the full frames on the top row, the accent mask (white, alpha = glow) below,
so the game can tint the mask in the seat colour.
"""
import math
import os

import bmesh
import bpy
import numpy as np
from mathutils import Matrix, Vector

# ---------------------------------------------------------------- palette (matches lib/portraits.ts)
BODY = '#203655'
PLATE = '#2e5578'
EDGE = '#3a6688'
DARK = '#05080f'
METAL = '#4d5868'
CLOTH = '#1b283b'

ACCENT_PREVIEW = '#a8c4dc'  # what the accent parts look like in the "full" layer before the game tints them


def hex_rgb(h):
    h = h.lstrip('#')
    srgb = [int(h[i:i + 2], 16) / 255 for i in (0, 2, 4)]
    return tuple(c / 12.92 if c <= 0.04045 else ((c + 0.055) / 1.055) ** 2.4 for c in srgb) + (1.0,)


# ---------------------------------------------------------------- scene
def reset():
    _mats.clear()
    bpy.ops.wm.read_factory_settings(use_empty=True)
    s = bpy.context.scene
    s.render.engine = 'CYCLES'
    s.cycles.device = 'CPU'
    s.cycles.samples = 32
    s.cycles.use_denoising = True
    s.cycles.max_bounces = 4
    s.render.film_transparent = True
    s.view_settings.view_transform = 'Standard'
    s.view_settings.look = 'None'
    s.render.image_settings.file_format = 'PNG'
    s.render.image_settings.color_mode = 'RGBA'
    world = bpy.data.worlds.new('world')
    world.use_nodes = True
    bg = world.node_tree.nodes['Background']
    bg.inputs[0].default_value = hex_rgb('#1a2c44')
    bg.inputs[1].default_value = 0.35
    s.world = world

    for name in ('body', 'accent', 'stage'):
        s.collection.children.link(bpy.data.collections.new(name))

    s.view_layers[0].name = 'full'
    acc = s.view_layers.new('accent')
    acc.layer_collection.children['body'].holdout = True
    acc.layer_collection.children['stage'].exclude = True
    _lights()
    _ground()
    return s


def _lights():
    stage = bpy.data.collections['stage']

    def light(name, kind, energy, color, rot, size=None):
        d = bpy.data.lights.new(name, kind)
        d.energy = energy
        d.color = color
        if size is not None and kind == 'SUN':
            d.angle = size
        o = bpy.data.objects.new(name, d)
        o.rotation_euler = [math.radians(a) for a in rot]
        stage.objects.link(o)
        return o

    light('key', 'SUN', 6.0, (1.0, 0.96, 0.9), (40, 0, -25), math.radians(8))      # from the top left of the view
    light('fill', 'SUN', 1.4, (0.55, 0.7, 1.0), (60, 0, 140))
    light('rim', 'SUN', 3.0, (0.6, 0.85, 1.0), (-60, 0, 170))                      # behind, cool edge light


def _ground():
    bpy.ops.mesh.primitive_plane_add(size=6)
    g = bpy.context.object
    g.name = 'ground'
    g.is_shadow_catcher = True
    for c in g.users_collection:
        c.objects.unlink(g)
    bpy.data.collections['stage'].objects.link(g)


# ---------------------------------------------------------------- materials
_mats = {}


def mat(key):
    """'accent' glows; anything else is a hex colour or a palette name for a lit surface."""
    if key in _mats:
        return _mats[key]
    m = bpy.data.materials.new(key)
    m.use_nodes = True
    nt = m.node_tree
    p = nt.nodes['Principled BSDF']
    if key == 'accent':
        p.inputs['Base Color'].default_value = hex_rgb(ACCENT_PREVIEW)
        p.inputs['Emission Color'].default_value = hex_rgb(ACCENT_PREVIEW)
        p.inputs['Emission Strength'].default_value = 1.0
    else:
        # A hex colour may carry a finish: '#2b2622/cloth' (matte, not metal), '#556070/metal' (shinier), '#fbbf24/glow'.
        name, _, finish = key.partition('/')
        colour = {'body': BODY, 'plate': PLATE, 'edge': EDGE, 'dark': DARK, 'metal': METAL, 'cloth': CLOTH}.get(name, name)
        finish = finish or ('cloth' if name == 'cloth' else 'dark' if name == 'dark' else 'metal' if name == 'metal' else '')
        p.inputs['Base Color'].default_value = hex_rgb(colour)
        if finish == 'glow':        # a fixed-colour light (terrain signatures), unlike 'accent', which takes the seat colour
            p.inputs['Emission Color'].default_value = hex_rgb(colour)
            p.inputs['Emission Strength'].default_value = 1.0
        p.inputs['Roughness'].default_value = {'cloth': 0.85, 'dark': 0.25, 'metal': 0.38}.get(finish, 0.5)
        p.inputs['Metallic'].default_value = {'cloth': 0.0, 'metal': 0.6}.get(finish, 0.35)
    _mats[key] = m
    return m


def outline_mat():
    if 'outline' in _mats:
        return _mats['outline']
    m = bpy.data.materials.new('outline')
    m.use_nodes = True
    nt = m.node_tree
    nt.nodes.clear()
    out = nt.nodes.new('ShaderNodeOutputMaterial')
    geo = nt.nodes.new('ShaderNodeNewGeometry')
    lp = nt.nodes.new('ShaderNodeLightPath')
    mx = nt.nodes.new('ShaderNodeMath')
    mx.operation = 'MAXIMUM'
    em = nt.nodes.new('ShaderNodeEmission')
    em.inputs[0].default_value = hex_rgb('#03060c')
    tr = nt.nodes.new('ShaderNodeBsdfTransparent')
    mix = nt.nodes.new('ShaderNodeMixShader')
    nt.links.new(geo.outputs['Backfacing'], mx.inputs[0])
    nt.links.new(lp.outputs['Is Shadow Ray'], mx.inputs[1])
    nt.links.new(mx.outputs[0], mix.inputs[0])
    nt.links.new(em.outputs[0], mix.inputs[1])
    nt.links.new(tr.outputs[0], mix.inputs[2])
    nt.links.new(mix.outputs[0], out.inputs[0])
    _mats['outline'] = m
    return m


# ---------------------------------------------------------------- parts
def joint(name, parent=None, loc=(0, 0, 0)):
    e = bpy.data.objects.new(name, None)
    e.empty_display_size = 0.1
    bpy.data.collections['body'].objects.link(e)
    e.parent = parent
    e.location = loc
    e.rotation_mode = 'XYZ'
    return e


def part(kind, parent, loc=(0, 0, 0), size=(1, 1, 1), rot=(0, 0, 0), m='body', bevel=0.03, outline=0.018, verts=8, name=None,
         minor=0.08, base=False, poly=False, smooth=False):
    """A primitive of the given size (full extents), placed in the parent's space.

    kind: box, cyl, cone, frustum, ball, gem (faceted), ring (torus; `minor` is its tube radius at size 1), arc (half a
    ring, the y > 0 half). base=True puts the origin at the bottom (z = 0) instead of the centre, so a part scaled by
    an effect grows up out of the ground rather than from its middle.
    """
    if kind == 'box':
        bpy.ops.mesh.primitive_cube_add(size=1)
    elif kind == 'cyl':
        bpy.ops.mesh.primitive_cylinder_add(vertices=verts, radius=0.5, depth=1)
    elif kind == 'cone':
        bpy.ops.mesh.primitive_cone_add(vertices=verts, radius1=0.5, radius2=0.0, depth=1)
    elif kind == 'frustum':
        bpy.ops.mesh.primitive_cone_add(vertices=verts, radius1=0.5, radius2=0.32, depth=1)
    elif kind == 'ball':
        bpy.ops.mesh.primitive_ico_sphere_add(subdivisions=3 if smooth else 2, radius=0.5)
    elif kind == 'gem':
        bpy.ops.mesh.primitive_ico_sphere_add(subdivisions=1, radius=0.5)
    elif kind in ('ring', 'arc'):
        segs = verts if poly else max(verts, 16)   # poly=True keeps a low count: a hexagonal ring with verts=6
        bpy.ops.mesh.primitive_torus_add(major_segments=segs, minor_segments=6, major_radius=0.5, minor_radius=minor)
    else:
        raise ValueError(kind)
    o = bpy.context.object
    if name:
        o.name = name
    if kind == 'arc':
        bm = bmesh.new()
        bm.from_mesh(o.data)
        bmesh.ops.delete(bm, geom=[v for v in bm.verts if v.co.y < -1e-4], context='VERTS')
        bm.to_mesh(o.data)
        bm.free()
    o.data.transform(Matrix.Diagonal((size[0], size[1], size[2], 1)))
    if base:
        o.data.transform(Matrix.Translation((0, 0, size[2] / 2)))
    for c in o.users_collection:
        c.objects.unlink(o)
    bpy.data.collections['accent' if m == 'accent' else 'body'].objects.link(o)
    o.parent = parent
    o.location = loc
    o.rotation_euler = [math.radians(a) for a in rot]
    o.data.materials.append(mat(m))
    if smooth:
        for poly in o.data.polygons:
            poly.use_smooth = True
    if bevel and kind in ('box', 'cyl', 'frustum'):
        b = o.modifiers.new('bevel', 'BEVEL')
        b.width = bevel
        b.segments = 2
        b.limit_method = 'ANGLE'
        b.harden_normals = True   # rounded edges without the bright corner triangles a 1-segment bevel leaves
        for poly in o.data.polygons:
            poly.use_smooth = True
    if outline and m != 'accent':
        o.data.materials.append(outline_mat())
        s = o.modifiers.new('outline', 'SOLIDIFY')
        s.thickness = outline
        s.offset = 1
        s.use_flip_normals = True
        s.material_offset = 1
        s.use_rim = False
    return o


def rod(parent, p0, p1, radius, m='metal', verts=6, outline=0.012):
    """A cylinder from p0 to p1 (parent space): branches, ribs, cables, hafts."""
    a, b = Vector(p0), Vector(p1)
    d = b - a
    o = part('cyl', parent, tuple((a + b) / 2), (radius * 2, radius * 2, d.length), m=m, verts=verts, bevel=0, outline=outline)
    o.rotation_euler = Vector((0, 0, 1)).rotation_difference(d.normalized()).to_euler()
    return o


def mirror(fn):
    """Call fn(side) for side in (+1, -1): +1 is the character's left (+X when it faces -Y)."""
    return [fn(1), fn(-1)]


# ---------------------------------------------------------------- rig
class Rig:
    """Joints posed by name. Rotation conventions (radians, about local X unless a tuple is given): for a limb that
    hangs down, negative swings it forward; for the torso and head, positive leans forward."""

    def __init__(self, hip_height, shoulder_x, shoulder_z, hip_x, thigh, upper_arm, neck_z):
        self.hip_height = hip_height
        self.thigh = thigh
        self.upper_arm = upper_arm
        self.root = joint('root')
        self.hips = joint('hips', self.root, (0, 0, hip_height))
        self.torso = joint('torso', self.hips)
        self.head = joint('head', self.torso, (0, 0, neck_z))
        self.j = {'root': self.root, 'hips': self.hips, 'torso': self.torso, 'head': self.head}
        for side, tag in ((1, 'l'), (-1, 'r')):
            sh = joint(f'shoulder_{tag}', self.torso, (side * shoulder_x, 0, shoulder_z))
            el = joint(f'elbow_{tag}', sh, (0, 0, -upper_arm))
            hp = joint(f'hip_{tag}', self.hips, (side * hip_x, 0, 0))
            kn = joint(f'knee_{tag}', hp, (0, 0, -thigh))
            sole = joint(f'sole_{tag}', kn, (0, 0, -(hip_height - thigh)))
            self.j.update({f'shoulder_{tag}': sh, f'elbow_{tag}': el, f'hip_{tag}': hp, f'knee_{tag}': kn, f'sole_{tag}': sole})
        self.fx = {}           # name -> objects shown only while that effect is active (scaled by its value)
        self.hide = {}         # name -> objects hidden while that effect is active (a cloak)
        self.attack = None     # fn(rig, t) for the attack pose
        self.specials = {}     # extra actions: name -> (frames, fn(rig, t))
        self.overrides = {}    # replace a stock action: 'idle' / 'move' / 'hit' -> fn(rig, t)
        self.lock = set()      # joints the walk cycle leaves alone (an arm holding a shouldered weapon)
        self.ik = {}           # arm side ('l'/'r') -> (target joint, forearm length, pole in torso space)
        self.ik_default = 0.0  # IK weight when an action does not say (1 = the hand always holds its target)
        self.tick = []         # fn(rig) run after every pose: spinning orbits, flickering flames
        self.after = []        # fn(rig) run last, after IK (skinned bodies follow the joints here)
        self.ground = True     # plant the lower foot on the ground after posing (off for fliers)
        self.lift = 0.0        # height above the ground (hover)
        self.rest = {}         # joint -> (x, y, z) radians, the neutral pose the actions add to
        self.rest_loc = {}     # joint -> location, for joints an action also moves (props, drones)
        self.action, self.phase = 'idle', 0.0

    def add_joint(self, name, parent, loc, rest_loc=False):
        self.j[name] = joint(name, self.j[parent], loc)
        if rest_loc:
            self.rest_loc[name] = tuple(loc)
        return self.j[name]

    def set_rest(self, **rots):
        """A number is a turn about X, as in a pose."""
        self.rest.update({k: (v, 0, 0) if isinstance(v, (int, float)) else v for k, v in rots.items()})

    def pose(self, rots=None, hips=(0, 0, 0), root=(0, 0, 0), fx=(), locs=None, ik=None):
        """hips[2] is a lift above where the feet would rest (a jump), not an absolute height."""
        rots = rots or {}
        locs = locs or {}
        for name, base in self.rest_loc.items():
            self.j[name].location = locs.get(name, base)
        for name, o in self.j.items():
            base = self.rest.get(name, (0, 0, 0))
            add = rots.get(name, 0)
            add = (add, 0, 0) if isinstance(add, (int, float)) else add
            o.rotation_euler = (base[0] + add[0], base[1] + add[1], base[2] + add[2])
        self.hips.location = (hips[0], hips[1], self.hip_height)
        self.root.location = root
        if self.ground:
            bpy.context.view_layer.update()
            low = min(self.j['sole_l'].matrix_world.translation.z, self.j['sole_r'].matrix_world.translation.z)
            self.hips.location.z -= low
        self.hips.location.z += self.lift + hips[2]
        active = fx if isinstance(fx, dict) else {n: 1.0 for n in fx}
        for name, objs in self.fx.items():
            for ob in objs:
                ob.hide_render = name not in active
                if name in active:
                    ob.scale = (active[name],) * 3
        for name, objs in self.hide.items():
            for ob in objs:
                ob.hide_render = name in active
        for fn in self.tick:
            fn(self)
        weight = self.ik_default if ik is None else ik
        if weight > 0:
            for side in self.ik:
                self.solve_ik(side, weight)
        for fn in self.after:
            fn(self)

    def solve_ik(self, side, weight):
        """Two-bone IK: put the hand of arm `side` on its target joint, blended over the posed arm by `weight`."""
        target, fore, pole = self.ik[side]
        sh, el = self.j[f'shoulder_{side}'], self.j[f'elbow_{side}']
        bpy.context.view_layer.update()
        S = sh.matrix_world.translation.copy()
        T = self.j[target].matrix_world.translation.copy()
        a, b = self.upper_arm, fore
        to = T - S
        d = min(max(to.length, abs(a - b) + 1e-4), a + b - 1e-4)
        dirn = to.normalized()
        tw = self.torso.matrix_world.to_3x3()
        p = (tw @ Vector(pole)).normalized()
        n = dirn.cross(p).normalized()              # the arm bends in the plane of target and pole
        alpha = math.acos(max(-1, min(1, (a * a + d * d - b * b) / (2 * a * d))))
        u = Matrix.Rotation(-alpha, 3, n) @ dirn     # upper arm, tilted towards the pole
        elbow_pos = S + u * a
        f = (S + dirn * d - elbow_pos).normalized()  # forearm
        z = -u
        y = -(f - u * f.dot(u))
        y = y.normalized() if y.length > 1e-6 else p
        x = y.cross(z)
        want = Matrix((x, y, z)).transposed()        # columns: the shoulder's local axes in world space
        parent = sh.parent.matrix_world.to_3x3().normalized()
        local = (parent.inverted() @ want).to_euler('XYZ')
        bend = -math.acos(max(-1, min(1, u.dot(f))))
        cur_s, cur_e = Vector(sh.rotation_euler), Vector(el.rotation_euler)
        sh.rotation_euler = cur_s.lerp(Vector(local), weight)
        el.rotation_euler = cur_e.lerp(Vector((bend, 0, 0)), weight)


TAU = math.tau


def spin(joint_name, turns=1.0, axis=2, only=None):
    """A tick: turn a joint `turns` times per action loop about one axis (orbits, rotors). `only`: the actions it runs in."""
    def fn(rig):
        if only is None or rig.action in only:
            e = rig.j[joint_name].rotation_euler
            e[axis] += TAU * turns * rig.phase
    return fn


def flicker(objs, amount=0.25, speed=3, base=1.0):
    """A tick: scale objects up and down through the loop (flames, wisps). Each gets its own offset."""
    def fn(rig):
        for i, o in enumerate(objs):
            s = base * (1 + amount * math.sin(TAU * speed * rig.phase + i * 1.7))
            o.scale = (o.scale[0] if o.get('keep_xy') else s, o.scale[1] if o.get('keep_xy') else s, s)
    return fn


def idle(rig, t):
    p = TAU * t
    b = math.sin(p)
    rig.pose({'torso': 0.03 * b, 'head': -0.03 * b, 'shoulder_l': -0.05 * b, 'shoulder_r': 0.05 * b,
              'elbow_l': -0.05 * (1 + b), 'elbow_r': -0.05 * (1 + b),
              'knee_l': 0.04 * (1 - math.cos(p)), 'knee_r': 0.04 * (1 - math.cos(p)), 'hip_l': -0.02 * (1 - math.cos(p)), 'hip_r': -0.02 * (1 - math.cos(p))})


def walk(rig, t, stride=0.5, arm=0.45):
    p = TAU * t
    s = math.sin(p)
    knee = lambda ph: 0.7 * max(0.0, math.sin(ph + 1.2))
    rots = {'hip_l': -stride * s, 'hip_r': stride * s, 'knee_l': knee(p), 'knee_r': knee(p + math.pi),
            'shoulder_l': arm * s, 'shoulder_r': -arm * s, 'elbow_l': -0.3, 'elbow_r': -0.3,
            'torso': (0.08, 0, 0.06 * s), 'head': -0.04}
    rig.pose({k: v for k, v in rots.items() if k not in rig.lock})


def hover(rig, t, bob=0.05):
    """Idle for fliers: a slow bob, legs hanging loose."""
    p = TAU * t
    b = math.sin(p)
    rig.pose({'torso': 0.04 * b, 'head': -0.04 * b, 'shoulder_l': -0.08 * b, 'shoulder_r': 0.08 * b,
              'hip_l': 0.06 * b, 'hip_r': -0.06 * b, 'knee_l': 0.05 * (1 + b), 'knee_r': 0.05 * (1 - b)}, hips=(0, 0, bob * b))


def glide(rig, t, lean=0.35, bob=0.04):
    """Move for fliers: pitched forward, legs trailing, a quick bob."""
    p = TAU * t
    b = math.sin(p)
    rig.pose({'torso': lean, 'head': -lean * 0.8, 'hip_l': 0.35 + 0.08 * b, 'hip_r': 0.45 - 0.08 * b, 'knee_l': 0.35, 'knee_r': 0.5,
              'shoulder_l': (0.35, 0, 0), 'shoulder_r': (0.35, 0, 0)}, hips=(0, 0, bob * b))


def hit(rig, t):
    k = math.sin(math.pi * t)
    rig.pose({'torso': -0.3 * k, 'head': -0.35 * k, 'shoulder_l': (-0.5 * k, 0, 0), 'shoulder_r': (-0.5 * k, 0, 0),
              'elbow_l': -0.6 * k, 'elbow_r': -0.6 * k, 'hip_l': -0.25 * k, 'knee_l': 0.35 * k, 'knee_r': 0.15 * k},
             hips=(0, 0.2 * k, 0), fx={'hurt': 1.0} if 0.2 < t < 0.7 else ())


def _ease(x):
    return x * x * (3 - 2 * x)


def keyed(rig, t, keys):
    """keys: [(time, {rots, hips, root, locs, fx, ik}), ...] sorted, covering 0..1; blends the two around t."""
    for (t0, a), (t1, b) in zip(keys, keys[1:]):
        if t0 <= t <= t1:
            break
    k = _ease((t - t0) / (t1 - t0)) if t1 > t0 else 0

    def vec(v):
        return (v, 0, 0) if isinstance(v, (int, float)) else tuple(v)

    def lerp(x, y):
        return tuple(p + (q - p) * k for p, q in zip(x, y))

    names = set(a.get('rots', {})) | set(b.get('rots', {}))
    rots = {n: lerp(vec(a.get('rots', {}).get(n, 0)), vec(b.get('rots', {}).get(n, 0))) for n in names}
    lnames = set(a.get('locs', {})) | set(b.get('locs', {}))
    locs = {n: lerp(a.get('locs', {}).get(n, rig.rest_loc[n]), b.get('locs', {}).get(n, rig.rest_loc[n])) for n in lnames}
    ika, ikb = a.get('ik', rig.ik_default), b.get('ik', rig.ik_default)
    rig.pose(rots, hips=lerp(a.get('hips', (0, 0, 0)), b.get('hips', (0, 0, 0))),
             root=lerp(a.get('root', (0, 0, 0)), b.get('root', (0, 0, 0))), fx=a.get('fx', ()), locs=locs,
             ik=ika + (ikb - ika) * k)


ACTIONS = {'idle': 8, 'move': 8, 'attack': 8, 'hit': 4}
STOCK = {'idle': idle, 'move': walk, 'hit': hit}


def apply_action(rig, action, t):
    rig.action, rig.phase = action, t
    if action in rig.overrides:
        rig.overrides[action](rig, t)
    elif action in STOCK:
        STOCK[action](rig, t)
    elif action == 'attack':
        rig.attack(rig, t)
    else:
        rig.specials[action][1](rig, t)


# ---------------------------------------------------------------- camera and render
FACING = 40  # degrees: the character turns from facing the camera towards screen right


def camera(scale, target_z, elev=30, w=128, h=128):
    s = bpy.context.scene
    cam = bpy.data.objects.get('cam')
    if cam is None:
        cam = bpy.data.objects.new('cam', bpy.data.cameras.new('cam'))
        cam.data.type = 'ORTHO'
        bpy.data.collections['stage'].objects.link(cam)
    cam.data.ortho_scale = scale
    d = 20
    e = math.radians(elev)
    cam.location = (0, -d * math.cos(e), target_z + d * math.sin(e))
    cam.rotation_euler = (math.pi / 2 - e, 0, 0)
    s.camera = cam
    s.render.resolution_x = w
    s.render.resolution_y = h
    s.render.resolution_percentage = 100
    return cam


def render_layer(path, layer):
    s = bpy.context.scene
    s.render.filepath = path
    for vl in s.view_layers:
        vl.use = vl.name == layer
    bpy.ops.render.render(write_still=True, layer=layer)


def load_px(path):
    img = bpy.data.images.load(path, check_existing=False)
    w, h = img.size
    a = np.empty(w * h * 4, dtype=np.float32)
    img.pixels.foreach_get(a)
    bpy.data.images.remove(img)
    return a.reshape(h, w, 4)


def save_px(path, px):
    h, w, _ = px.shape
    img = bpy.data.images.new(os.path.basename(path), w, h, alpha=True)
    img.pixels.foreach_set(px.astype(np.float32).ravel())
    img.filepath_raw = path
    img.file_format = 'PNG'
    img.save()
    bpy.data.images.remove(img)


def to_mask(px):
    lum = px[..., :3].max(axis=2) * px[..., 3]
    out = np.ones_like(px)
    out[..., 3] = np.clip(lum, 0, 1)
    return out


def render_sheet(rig, action, frames, path, tmp):
    full, acc = [], []
    for i in range(frames):
        apply_action(rig, action, i / frames)
        f = os.path.join(tmp, f'{action}_{i}_full.png')
        a = os.path.join(tmp, f'{action}_{i}_acc.png')
        render_layer(f, 'full')
        render_layer(a, 'accent')
        full.append(load_px(f))
        acc.append(to_mask(load_px(a)))
    # Blender rows run bottom-up: the mask row goes first so it ends up at the bottom of the file.
    sheet = np.concatenate([np.concatenate(acc, axis=1), np.concatenate(full, axis=1)], axis=0)
    save_px(path, sheet)


# The attack turned towards the target: five screen directions for a figure facing right (the board mirrors them for the
# left), from straight up the screen to straight down. Screen angles in degrees, y pointing down.
AIMS = {'u': -90, 'ur': -45, 'r': 0, 'dr': 45, 'd': 90}


def _fire_point(rig):
    """Where the attack comes out (the middle of whatever effect is showing) and the way it points, or None."""
    bpy.context.view_layer.update()
    shown = [ob for objs in rig.fx.values() for ob in objs if not ob.hide_render]
    if not shown:
        return None
    mids = [ob.matrix_world @ (sum((Vector(c) for c in ob.bound_box), Vector()) / 8) for ob in shown]
    mid = sum(mids, Vector()) / len(mids)
    return mid, mid - shown[0].parent.matrix_world.translation


def aim_sheets(rig, frames, out, tmp):
    """Render the attack once per AIMS direction (out/attack-<key>.png) and say where each one fires from.

    The figure is turned so that the way its effect points (the barrel, for a gun) lands on that screen direction: with
    the camera 30 degrees up, a ground direction (sin a, -cos a) shows on screen as (sin a, cos a / 2). Returns
    {fire: the frame the effect first shows (None without one), sheets: [...], muzzle: {key: [x, y]} as fractions of a
    frame from its top left}."""
    from bpy_extras.object_utils import world_to_camera_view
    s = bpy.context.scene
    rig.rest['root'] = (0, 0, 0)
    fire, offset = None, 0.0
    for i in range(frames):
        apply_action(rig, 'attack', i / frames)
        hit = _fire_point(rig)
        if hit:
            fire = i
            d = hit[1]
            if d.x * d.x + d.y * d.y > 1e-4:
                offset = math.atan2(d.x, -d.y)
            break
    muzzle, sheets = {}, []
    for key, ang in AIMS.items():
        a = math.radians(ang)
        rig.rest['root'] = (0, 0, math.atan2(math.cos(a), 2 * math.sin(a)) - offset)
        if fire is not None:
            apply_action(rig, 'attack', fire / frames)
            p = world_to_camera_view(s, s.camera, _fire_point(rig)[0])
            muzzle[key] = [round(p.x, 3), round(1 - p.y, 3)]
        render_sheet(rig, 'attack', frames, os.path.join(out, f'attack-{key}.png'), tmp)
        sheets.append(f'attack-{key}')
    return {'fire': fire, 'sheets': sheets, 'muzzle': muzzle or None}


def turned_sheets(rig, action, frames, out, tmp):
    """Render a loop (idle, move) once per AIMS direction (out/<action>-<key>.png): the figure turned so that its front
    (-Y) lands on that screen direction, as `aim_sheets` turns an attack. Returns the sheet names."""
    names = []
    for key, ang in AIMS.items():
        a = math.radians(ang)
        rig.rest['root'] = (0, 0, math.atan2(math.cos(a), 2 * math.sin(a)))
        render_sheet(rig, action, frames, os.path.join(out, f'{action}-{key}.png'), tmp)
        names.append(f'{action}-{key}')
    rig.rest['root'] = (0, 0, math.radians(FACING))
    return names


def png_to_webp(path, quality=88):
    """Re-save a PNG as WebP beside it (same name, .webp) and delete the PNG; returns the new path."""
    s = bpy.context.scene
    img = bpy.data.images.load(path, check_existing=False)
    fmt = s.render.image_settings.file_format
    s.render.image_settings.file_format = 'WEBP'
    s.render.image_settings.color_mode = 'RGBA'
    s.render.image_settings.quality = quality
    out = os.path.splitext(path)[0] + '.webp'
    img.save_render(out, scene=s)
    bpy.data.images.remove(img)
    s.render.image_settings.file_format = fmt     # the layer renders read PNG back
    os.remove(path)
    return out


def render_still(path, tmp, layer_pair=True):
    f = os.path.join(tmp, 'still_full.png')
    a = os.path.join(tmp, 'still_acc.png')
    render_layer(f, 'full')
    if not layer_pair:
        os.replace(f, path)
        return
    render_layer(a, 'accent')
    save_px(path, np.concatenate([to_mask(load_px(a)), load_px(f)], axis=0))


# ---------------------------------------------------------------- skinned bodies
def skin_body(rig, points, edges, bones, zones, mats, name='body'):
    """One continuous body mesh, grown from a stick figure and bent by bones that follow the rig's joints.

    points: name -> ((x, y, z) in bind-pose world space, (radius_x, radius_y)); edges: [(a, b), ...] (the first point is
    the root); bones: [(joint, head, tail), ...] points in space; zones: fn(face_centre) -> material index into mats.
    Call while the rig is still in its bind pose (all joint rotations zero), before any pose().
    """
    names = list(points)
    me = bpy.data.meshes.new(name + '_skel')
    me.from_pydata([points[n][0] for n in names], [(names.index(a), names.index(b)) for a, b in edges], [])
    ob = bpy.data.objects.new(name + '_skel', me)
    bpy.data.collections['body'].objects.link(ob)
    sk = ob.modifiers.new('skin', 'SKIN')
    sk.use_smooth_shade = True
    sk.branch_smoothing = 0.6
    for i, n in enumerate(names):
        v = me.skin_vertices[0].data[i]
        v.radius = points[n][1]
        v.use_root = i == 0
    sub = ob.modifiers.new('sub', 'SUBSURF')
    sub.levels = sub.render_levels = 2
    deps = bpy.context.evaluated_depsgraph_get()
    mesh = bpy.data.meshes.new_from_object(ob.evaluated_get(deps))
    bpy.data.objects.remove(ob)
    body = bpy.data.objects.new(name, mesh)
    bpy.data.collections['body'].objects.link(body)
    for m in mats:
        mesh.materials.append(mat(m))
    for poly in mesh.polygons:
        poly.material_index = zones(poly.center)
        poly.use_smooth = True

    # armature: unparented bones, each copying its joint's motion
    arm_data = bpy.data.armatures.new(name + '_arm')
    arm = bpy.data.objects.new(name + '_arm', arm_data)
    bpy.data.collections['body'].objects.link(arm)
    bpy.context.view_layer.objects.active = arm
    bpy.ops.object.mode_set(mode='EDIT')
    for jn, h, t in bones:
        eb = arm_data.edit_bones.new(jn)
        eb.head, eb.tail = Vector(h), Vector(t)
    bpy.ops.object.mode_set(mode='OBJECT')
    bpy.context.view_layer.update()
    offsets = {jn: rig.j[jn].matrix_world.inverted() @ arm_data.bones[jn].matrix_local for jn, _, _ in bones}

    # weights: inverse distance to the two nearest bone segments
    segs = [(jn, Vector(h), Vector(t)) for jn, h, t in bones]
    groups = {jn: body.vertex_groups.new(name=jn) for jn, _, _ in bones}

    def seg_dist(p, a, b):
        ab = b - a
        k = max(0.0, min(1.0, (p - a).dot(ab) / ab.length_squared))
        return (a + ab * k - p).length

    for v in mesh.vertices:
        d = sorted((seg_dist(v.co, a, b), jn) for jn, a, b in segs)[:2]
        w = [1 / max(x, 1e-3) ** 6 for x, _ in d]
        s = sum(w)
        for (x, jn), wi in zip(d, w):
            groups[jn].add([v.index], wi / s, 'REPLACE')
    mod = body.modifiers.new('arm', 'ARMATURE')
    mod.object = arm
    body.data.materials.append(outline_mat())
    sol = body.modifiers.new('outline', 'SOLIDIFY')
    sol.thickness, sol.offset, sol.use_flip_normals, sol.material_offset, sol.use_rim = 0.016, 1, True, len(mats), False

    def follow(r):
        bpy.context.view_layer.update()
        inv = arm.matrix_world.inverted()
        for jn, off in offsets.items():
            arm.pose.bones[jn].matrix = inv @ r.j[jn].matrix_world @ off
    rig.after.append(follow)
    return body
