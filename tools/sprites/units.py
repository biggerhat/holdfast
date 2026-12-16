"""Gauntlet unit models, built like the Champions (characters.py): each builder hangs parts on a Rig, gives it an attack
and returns (rig, frame). Units face -Y with their left side on +X; m='accent' is what takes the side's colour.

Units come in three kinds: people (a skinned body, a face), machines (rigid parts on the same joints, no body) and
creatures or swarms (whatever the theme needs). Each keeps its theme's palette, so a unit reads as its Champion's.
"""
import math
import random

from kit import Rig, glide, hover, keyed, mirror, part, rod, spin, TAU
from characters import FEMALE, GAUNT, HEAVY, LITHE, _flash, boots, bracers, human_body, human_head, vesh_head


# ---------------------------------------------------------------- Scout Rifle (Bounty Hunter, tier 1): a young tracker
def scout_rifle():
    r = Rig(hip_height=0.9, shoulder_x=0.26, shoulder_z=0.54, hip_x=0.11, thigh=0.45, upper_arm=0.29, neck_z=0.65)
    j = r.j
    JACKET, PANTS, STRAP = '#5b5240/cloth', '#2e3138/cloth', '#3c3028/cloth'
    SKIN, HAIR = '#c08a64/cloth', '#3a2618/cloth'
    human_body(r, dict(LITHE, chest=(0.142, 0.11)), JACKET, '#2a2622/cloth', SKIN, fore_len=0.25, legs=PANTS)
    boots(r, 0.13, 0.25, 0.12, '#3a3530/cloth', cuff='#3a3530/cloth')

    hp = j['hips']
    part('ring', hp, (0, 0, 0.06), (0.27, 0.22, 0.2), m=STRAP, minor=0.13)                       # belt and pouches
    for x in (-0.1, 0.04, 0.12):
        part('box', hp, (x, -0.11, 0.0), (0.06, 0.05, 0.08), m=STRAP, outline=0.01)
    part('box', hp, (0, -0.118, 0.06), (0.05, 0.015, 0.035), m='accent')
    t = j['torso']
    part('box', t, (0.0, -0.1, 0.36), (0.05, 0.02, 0.46), rot=(0, -28, 0), m=STRAP)                # sling across the chest
    part('box', t, (0, 0.14, 0.34), (0.24, 0.12, 0.3), m=STRAP, outline=0.012)                      # small pack
    part('box', t, (0, 0.205, 0.4), (0.1, 0.01, 0.025), m='accent')
    part('ring', t, (0, 0.0, 0.57), (0.22, 0.2, 0.15), m='#7a6a50/cloth', minor=0.25)               # scarf
    sc = r.add_joint('scarf', 'torso', (-0.06, 0.1, 0.55))
    part('box', sc, (0, 0, -0.16), (0.06, 0.02, 0.32), rot=(-10, 0, 0), m='#7a6a50/cloth')
    bracers(r, 0.095, 0.16, STRAP)

    h = j['head']
    h.scale = (1.15, 1.15, 1.15)
    human_head(h, SKIN, HAIR)
    part('ball', h, (0, 0.03, 0.2), (0.205, 0.22, 0.14), m=HAIR, smooth=True, outline=0.01)          # short hair
    part('ball', h, (0, 0.0, 0.215), (0.215, 0.23, 0.11), m='#4a4436/cloth', smooth=True, outline=0.01)   # field cap
    part('box', h, (0, -0.13, 0.205), (0.17, 0.08, 0.02), rot=(-8, 0, 0), m='#4a4436/cloth')          # its peak
    part('box', h, (0, -0.06, 0.255), (0.2, 0.08, 0.04), m='dark', outline=0.008)                    # goggles up on the cap
    mirror(lambda s: part('ball', h, (s * 0.05, -0.1, 0.255), (0.035, 0.015, 0.03), m='accent'))

    # carbine in the right hand: shorter than the Bounty Hunter's rifle, same build (along -Z, -Y up)
    g = r.add_joint('gun', 'elbow_r', (0, 0, -0.3))
    part('box', g, (0, 0.03, 0), (0.045, 0.09, 0.07), m='dark', outline=0.01)
    part('box', g, (0, -0.06, -0.05), (0.07, 0.11, 0.34), m='#4b4f57/metal')
    part('box', g, (0, -0.12, -0.05), (0.072, 0.015, 0.22), m='accent')
    part('box', g, (0, -0.04, 0.22), (0.06, 0.12, 0.22), m=STRAP)
    part('cyl', g, (0, -0.08, -0.45), (0.035, 0.035, 0.42), m='metal', verts=8)
    part('box', g, (0, -0.15, -0.08), (0.04, 0.05, 0.12), m='dark')                                   # red-dot sight
    r.fx['flash'] = _flash(g, (0, -0.08, -0.68))
    r.add_joint('handguard', 'gun', (0, 0.0, -0.2))
    r.ik['l'] = ('handguard', 0.3, (0.6, 0.3, -1.0))

    r.set_rest(shoulder_r=(-0.25, 0.3, 0), elbow_r=(-2.45, 0, 0), shoulder_l=(0.05, -0.12, 0), elbow_l=(-0.35, 0, 0))
    r.lock = {'shoulder_r', 'elbow_r'}   # the carbine stays shouldered, muzzle up, while walking
    aim = {'shoulder_r': (-0.35, -0.3, 0.75), 'elbow_r': 1.45, 'torso': (0, 0, -0.55), 'head': (0.1, 0, 0.45),
           'hip_l': -0.25, 'knee_l': 0.15, 'hip_r': 0.2}
    kick = dict(aim, shoulder_r=(-0.25, -0.3, 0.75), torso=(-0.08, 0, -0.55))
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.25, {'rots': aim, 'ik': 1}), (0.375, {'rots': aim, 'ik': 1, 'fx': {'flash': 1.0}}),
        (0.5, {'rots': kick, 'ik': 1, 'hips': (0, 0.04, 0), 'fx': {'flash': 0.5}}), (0.75, {'rots': aim, 'ik': 1}), (1.0, {}),
    ])
    return r, {'scale': 3.0, 'target': 1.25}


# ---------------------------------------------------------------- Ram Frame (Juggernaut, tier 1): a squat siege walker
def ram_frame():
    r = Rig(hip_height=0.62, shoulder_x=0.5, shoulder_z=0.5, hip_x=0.24, thigh=0.3, upper_arm=0.26, neck_z=0.78)
    r.head.location = (0, -0.18, 0.7)
    j = r.j
    HULL, PLATE, DARK = '#3d5878/metal', '#6a98bf/metal', '#1b2430/metal'

    hp = j['hips']
    part('box', hp, (0, 0, 0), (0.56, 0.42, 0.2), m=DARK)
    t = j['torso']
    part('box', t, (0, 0.04, 0.38), (0.8, 0.64, 0.5), m=HULL)                                        # hull
    part('box', t, (0, 0.3, 0.52), (0.6, 0.18, 0.4), m=DARK)                                         # engine block
    mirror(lambda s: part('cyl', t, (s * 0.18, 0.42, 0.86), (0.08, 0.08, 0.3), m='metal', verts=8))   # exhausts
    mirror(lambda s: part('cyl', t, (s * 0.18, 0.42, 1.02), (0.06, 0.06, 0.02), m='accent', verts=8))
    # the ram: a wedge across the front, with a glowing strike face
    part('box', t, (0, -0.36, 0.34), (0.86, 0.14, 0.42), rot=(-12, 0, 0), m=PLATE)
    part('box', t, (0, -0.45, 0.34), (0.6, 0.04, 0.08), rot=(-12, 0, 0), m='accent')
    mirror(lambda s: part('box', t, (s * 0.44, -0.3, 0.34), (0.08, 0.26, 0.5), m=PLATE))
    part('box', t, (0, -0.1, 0.68), (0.5, 0.36, 0.12), m=PLATE)                                      # top armour
    h = j['head']                                                                                    # sensor head
    part('box', h, (0, 0, 0.06), (0.26, 0.2, 0.14), m=HULL)
    part('box', h, (0, -0.105, 0.06), (0.18, 0.02, 0.04), m='accent')
    rod(h, (0.09, 0.05, 0.12), (0.12, 0.08, 0.34), 0.012, m='metal')
    for tag, s in (('l', 1), ('r', -1)):
        sh, el = j['shoulder_' + tag], j['elbow_' + tag]
        part('ball', sh, (0, 0, 0), (0.22, 0.22, 0.22), m=DARK)
        part('box', sh, (0, 0, -0.13), (0.14, 0.16, 0.26), m=HULL)
        part('cyl', el, (0, 0, -0.12), (0.06, 0.06, 0.24), m='metal', verts=8)                       # piston
        part('box', el, (0, -0.02, -0.28), (0.2, 0.22, 0.16), m=PLATE)                               # hammer fist
        part('box', el, (0, -0.135, -0.28), (0.1, 0.01, 0.06), m='accent')
        hpj, kn = j['hip_' + tag], j['knee_' + tag]
        part('box', hpj, (0, 0, -0.14), (0.2, 0.22, 0.3), m=HULL)
        part('box', kn, (0, 0, -0.12), (0.22, 0.26, 0.26), m=DARK)
        part('box', kn, (0, -0.06, -0.28), (0.3, 0.42, 0.08), m=PLATE)                               # broad feet
        part('box', kn, (0, -0.15, -0.04), (0.16, 0.06, 0.12), m=PLATE)

    r.set_rest(shoulder_l=(-0.4, 0, 0), shoulder_r=(-0.4, 0, 0), elbow_l=(-0.9, 0, 0), elbow_r=(-0.9, 0, 0), torso=0.1)
    back = {'torso': -0.15, 'shoulder_l': 0.3, 'shoulder_r': 0.3, 'elbow_l': -0.6, 'elbow_r': -0.6, 'hip_r': 0.2, 'knee_r': 0.15}
    slam = {'torso': 0.35, 'shoulder_l': -0.9, 'shoulder_r': -0.9, 'elbow_l': 0.5, 'elbow_r': 0.5, 'hip_l': -0.5, 'knee_l': 0.4,
            'hip_r': 0.35, 'knee_r': 0.1}
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.3, {'rots': back, 'hips': (0, 0.08, 0)}), (0.5, {'rots': slam, 'hips': (0, -0.3, 0)}),
        (0.65, {'rots': slam, 'hips': (0, -0.3, 0)}), (1.0, {}),
    ])
    return r, {'scale': 3.0, 'target': 1.25}


# ---------------------------------------------------------------- Husk (Revenant, tier 1): a body that would not stay down
def husk():
    r = Rig(hip_height=0.88, shoulder_x=0.36, shoulder_z=0.56, hip_x=0.14, thigh=0.43, upper_arm=0.33, neck_z=0.66)
    j = r.j
    FLESH, WRAP, BONE = '#7f8a7c/cloth', '#3b3a36/cloth', '#c9c6b6/cloth'
    human_body(r, dict(HEAVY, chest=(0.2, 0.15), uarm=(0.078, 0.078), farm=(0.068, 0.062), hand=(0.07, 0.04)), FLESH, FLESH, FLESH,
               fore_len=0.3, legs=WRAP)
    boots(r, 0.15, 0.27, 0.1, '#2c2a26/cloth')
    t = j['torso']
    part('ball', t, (0, -0.11, 0.38), (0.24, 0.12, 0.22), m=FLESH, smooth=True, outline=0.01)         # bare, stitched chest
    for z in (0.26, 0.34, 0.42, 0.5):                                                                # the stitches glow
        part('box', t, (0.05, -0.17, z), (0.09, 0.012, 0.016), rot=(0, 20, 0), m='accent')
    rod(t, (0.08, -0.17, 0.22), (0.02, -0.17, 0.54), 0.008, m='accent')
    part('cyl', t, (-0.06, -0.17, 0.4), (0.07, 0.07, 0.03), rot=(90, 0, 0), m='dark', verts=8, outline=0.006)
    part('ball', t, (-0.06, -0.185, 0.4), (0.05, 0.03, 0.05), m='accent')                             # the heart that restarts
    mirror(lambda s: part('box', t, (s * 0.2, 0.0, 0.52), (0.2, 0.26, 0.08), rot=(0, -20 * s, 0), m=BONE))   # bone pauldrons
    part('box', t, (0, 0.13, 0.32), (0.36, 0.06, 0.46), rot=(-6, 0, 0), m=WRAP)                       # ragged back cloth
    part('box', t, (0.0, -0.1, 0.3), (0.06, 0.02, 0.5), rot=(0, 35, 0), m=WRAP)                        # a strip of shroud across
    part('ring', j['hips'], (0, 0, 0.04), (0.36, 0.3, 0.3), m=WRAP, minor=0.16)
    for x, ln in ((-0.11, 0.3), (0.0, 0.42), (0.12, 0.26)):
        part('box', t, (x, 0.15, 0.06 - ln / 2), (0.1, 0.03, ln), rot=(-8, 0, x * 30), m=WRAP)
    for tag in ('l', 'r'):
        part('box', j['elbow_' + tag], (0, 0, -0.14), (0.13, 0.13, 0.16), m=WRAP)                     # wrapped forearms
    h = j['head']
    h.scale = (1.2, 1.2, 1.2)
    human_head(h, FLESH, '#3e443c/cloth', eyes='accent')
    part('box', h, (0.06, -0.09, 0.2), (0.07, 0.03, 0.012), rot=(0, 0, 30), m='accent')               # a glowing scar
    part('ball', h, (0, 0.02, 0.2), (0.2, 0.22, 0.12), m='#5d665a/cloth', smooth=True, outline=0.01)  # patchy scalp

    # hunched: torso forward, head back up to look ahead, long arms hanging
    r.set_rest(torso=0.32, head=-0.3, shoulder_l=(-0.25, -0.1, 0), shoulder_r=(-0.25, 0.1, 0), elbow_l=(-0.3, 0, 0),
               elbow_r=(-0.3, 0, 0), hip_l=-0.12, hip_r=-0.12, knee_l=0.2, knee_r=0.2)
    up = {'shoulder_l': (-2.4, -0.3, 0), 'shoulder_r': (-2.4, 0.3, 0), 'elbow_l': -0.6, 'elbow_r': -0.6, 'torso': -0.25, 'head': 0.1}
    down = {'shoulder_l': (-1.0, -0.15, 0), 'shoulder_r': (-1.0, 0.15, 0), 'elbow_l': -0.1, 'elbow_r': -0.1, 'torso': 0.35,
            'head': -0.2, 'hip_l': -0.4, 'knee_l': 0.4, 'hip_r': 0.25}
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.35, {'rots': up, 'hips': (0, 0.05, 0.04)}), (0.5, {'rots': down, 'hips': (0, -0.15, -0.04)}),
        (0.7, {'rots': down, 'hips': (0, -0.15, -0.04)}), (1.0, {}),
    ])
    r.overrides['move'] = lambda rig, t: _shamble(rig, t)
    return r, {'scale': 3.0, 'target': 1.25}


def _shamble(rig, t):
    """A dragging walk: short steps, arms swinging loose, a lurch side to side."""
    p = TAU * t
    s = math.sin(p)
    rig.pose({'hip_l': -0.35 * s, 'hip_r': 0.35 * s, 'knee_l': 0.5 * max(0.0, math.sin(p + 1.2)),
              'knee_r': 0.5 * max(0.0, math.sin(p + math.pi + 1.2)), 'shoulder_l': (0.25 * s, 0, 0), 'shoulder_r': (-0.25 * s, 0, 0),
              'torso': (0.05, 0.08 * s, 0.06 * s), 'head': (0, -0.08 * s, 0)})


# ---------------------------------------------------------------- Gnat Swarm (Swarmkeeper, tier 1): a cloud of stingers
def gnat_swarm():
    r = Rig(hip_height=0.9, shoulder_x=0.2, shoulder_z=0.5, hip_x=0.1, thigh=0.45, upper_arm=0.28, neck_z=0.6)
    r.ground = False
    CHITIN = '#2b3a2a/metal'
    rng = random.Random(7)
    layers = []
    for k, (radius, height, n) in enumerate(((0.42, 0.7, 5), (0.66, 0.95, 6), (0.34, 1.22, 4))):
        lay = r.add_joint(f'cloud{k}', 'root', (0, 0, height), rest_loc=True)
        layers.append(lay)
        for i in range(n):
            a = TAU * i / n + rng.uniform(-0.3, 0.3)
            rad = radius * rng.uniform(0.7, 1.15)
            loc = (rad * math.cos(a), rad * math.sin(a), rng.uniform(-0.14, 0.14))
            size = rng.uniform(1.6, 2.1)
            part('gem', lay, loc, (0.07 * size, 0.1 * size, 0.06 * size), rot=(0, 0, math.degrees(a) + 90), m=CHITIN, outline=0.008)
            part('ball', lay, (loc[0] * 1.03, loc[1] * 1.03, loc[2] - 0.04), (0.05 * size, 0.05 * size, 0.05 * size), m='accent')
            mirror(lambda s: part('box', lay, (loc[0] + s * 0.09 * size / 1.8, loc[1], loc[2] + 0.05), (0.13, 0.04, 0.01),
                                  rot=(0, s * 20, 0), m='#9fb4a8/cloth', bevel=0, outline=0))
    # a brighter queen-mote in the middle holds the cloud together
    core = r.add_joint('core', 'root', (0, 0, 0.95), rest_loc=True)
    part('gem', core, (0, 0, 0), (0.22, 0.3, 0.18), m=CHITIN, outline=0.012)
    part('ball', core, (0, 0.03, -0.07), (0.15, 0.15, 0.15), m='accent')
    mirror(lambda s: part('box', core, (s * 0.17, 0, 0.07), (0.24, 0.07, 0.012), rot=(0, s * 15, 0), m='#9fb4a8/cloth', bevel=0, outline=0))

    def cloud(rig, t, spread=1.0, push=(0, 0, 0), turn=1.0, bob=0.06):
        locs = {}
        for k in range(3):
            base = rig.rest_loc[f'cloud{k}']
            locs[f'cloud{k}'] = (base[0] + push[0] * (1 + 0.3 * k), base[1] + push[1] * (1 + 0.3 * k),
                                 base[2] + push[2] + bob * math.sin(TAU * t + k * 2.1))
        c = rig.rest_loc['core']
        locs['core'] = (c[0] + push[0], c[1] + push[1], c[2] + push[2] + bob * math.sin(TAU * t))
        rig.pose({}, locs=locs)
        for k, d in enumerate((1, -1, 1)):
            lay = rig.j[f'cloud{k}']
            lay.rotation_euler[2] = d * TAU * turn * (t + k * 0.13) / (1 + k * 0.5)
            lay.scale = (spread, spread, 0.8 + 0.2 * spread)

    r.overrides['idle'] = lambda rig, t: cloud(rig, t)
    r.overrides['move'] = lambda rig, t: cloud(rig, t, spread=0.85, push=(0, -0.12, 0), turn=1.5, bob=0.1)
    r.overrides['hit'] = lambda rig, t: cloud(rig, t, spread=1 + 0.45 * math.sin(math.pi * t), push=(0, 0.15 * math.sin(math.pi * t), 0))
    # attack: the cloud stretches out at its target and snaps back
    r.attack = lambda rig, t: cloud(rig, t, spread=1 - 0.35 * math.sin(math.pi * t), push=(0, -0.55 * math.sin(math.pi * t), -0.1 * math.sin(math.pi * t)), turn=2.0)
    return r, {'scale': 3.0, 'target': 1.25}


# ================================================================ shared pieces for the rest of the roster
def std_rig():
    return Rig(hip_height=0.9, shoulder_x=0.26, shoulder_z=0.54, hip_x=0.11, thigh=0.45, upper_arm=0.29, neck_z=0.65)


def big_rig():
    return Rig(hip_height=0.94, shoulder_x=0.36, shoulder_z=0.6, hip_x=0.14, thigh=0.45, upper_arm=0.33, neck_z=0.72)


def person(r, preset, suit, skin, hair='#1d1817/cloth', legs=None, glove='#24262c/cloth', boot='#2a2e35/cloth', head=1.15,
           eyes='dark', fore=0.25):
    """A skinned body with boots and a face; returns the head joint for hair, hoods and visors."""
    human_body(r, preset, suit, glove, skin, fore_len=fore, legs=legs)
    boots(r, 0.13, 0.25, 0.12, boot, cuff=boot)
    h = r.j['head']
    h.scale = (head, head, head)
    human_head(h, skin, hair, eyes=eyes)
    return h


VESH_SKIN = '#5f8f8a/cloth'


def vesh_rig():
    """A Tessel (docs/LORE.md) stands a head taller than a human, with longer limbs."""
    return Rig(hip_height=0.96, shoulder_x=0.25, shoulder_z=0.58, hip_x=0.11, thigh=0.48, upper_arm=0.31, neck_z=0.72)


def vesh(r, suit, legs=None, glove='#15141c/cloth', boot='#2a2e35/cloth', skin=VESH_SKIN, eyes='accent'):
    """A Tessel body: gaunt, sea-green, two wide eyes and plumb-lines hanging from the skull; returns the head joint."""
    human_body(r, GAUNT, suit, glove, skin, fore_len=0.29, legs=legs)
    boots(r, 0.12, 0.24, 0.1, boot, cuff=boot)
    h = r.j['head']
    h.scale = (1.15, 1.15, 1.15)
    vesh_head(h, skin, eyes=eyes)
    return h


def vesh_hood(h, c):
    """A deep hood over the crest, its point swept back."""
    part('ball', h, (0, 0.075, 0.2), (0.25, 0.32, 0.37), m=c, smooth=True, outline=0.012)
    part('cone', h, (0, 0.22, 0.34), (0.1, 0.1, 0.2), rot=(-65, 0, 0), m=c, verts=8, smooth=True)


def short_hair(h, c):
    part('ball', h, (0, 0.03, 0.2), (0.205, 0.22, 0.14), m=c, smooth=True, outline=0.01)


def long_hair(h, c):
    short_hair(h, c)
    mirror(lambda s: part('ball', h, (s * 0.1, 0.03, 0.06), (0.06, 0.08, 0.22), m=c, smooth=True, outline=0.008))
    part('ball', h, (0, 0.09, 0.06), (0.16, 0.08, 0.24), m=c, smooth=True, outline=0.008)


def hood(h, c, mask=None):
    part('ball', h, (0, 0.055, 0.15), (0.26, 0.29, 0.31), m=c, smooth=True, outline=0.012)
    if mask:
        part('ball', h, (0, -0.075, 0.075), (0.165, 0.1, 0.095), m=mask, smooth=True, outline=0.008)


def visor(h, c='dark', glow=True, z=0.145):
    part('box', h, (0, -0.105, z), (0.215, 0.03, 0.05), m=c, outline=0.008)
    if glow:
        part('box', h, (0, -0.122, z), (0.17, 0.01, 0.02), m='accent')


def belt(r, c, w=0.27):
    part('ring', r.j['hips'], (0, 0, 0.06), (w, w * 0.82, 0.2), m=c, minor=0.13)
    part('box', r.j['hips'], (0, -w * 0.45, 0.06), (0.05, 0.015, 0.035), m='accent')


def gun(r, length=0.42, body='#4b4f57/metal', stock='#3c3028/cloth', scope=False, bore=0.035):
    """A long gun in the right hand, built along -Z with -Y up, shouldered at rest and aimed by `shoot`."""
    g = r.add_joint('gun', 'elbow_r', (0, 0, -0.3))
    part('box', g, (0, 0.03, 0), (0.045, 0.09, 0.07), m='dark', outline=0.01)
    part('box', g, (0, -0.06, -0.05), (0.075, 0.12, 0.36), m=body)
    part('box', g, (0, -0.125, -0.05), (0.077, 0.015, 0.24), m='accent')
    part('box', g, (0, -0.04, 0.22), (0.06, 0.12, 0.22), m=stock)
    part('cyl', g, (0, -0.08, -0.23 - length / 2), (bore, bore, length), m='metal', verts=8)
    if scope:
        part('cyl', g, (0, -0.17, -0.06), (0.06, 0.06, 0.26), m='dark', verts=8)
        part('ball', g, (0, -0.17, -0.19), (0.045, 0.045, 0.02), m='accent')
    r.fx['flash'] = _flash(g, (0, -0.08, -0.25 - length))
    r.add_joint('handguard', 'gun', (0, 0.0, -0.2))
    r.ik['l'] = ('handguard', 0.3, (0.6, 0.3, -1.0))
    return g


def shoot(r, kick=0.04, bursts=1):
    r.set_rest(shoulder_r=(-0.25, 0.3, 0), elbow_r=(-2.45, 0, 0), shoulder_l=(0.05, -0.12, 0), elbow_l=(-0.35, 0, 0))
    r.lock = {'shoulder_r', 'elbow_r'}
    aim = {'shoulder_r': (-0.35, -0.3, 0.75), 'elbow_r': 1.45, 'torso': (0, 0, -0.55), 'head': (0.1, 0, 0.45),
           'hip_l': -0.25, 'knee_l': 0.15, 'hip_r': 0.2}
    rec = dict(aim, shoulder_r=(-0.25, -0.3, 0.75), torso=(-0.08, 0, -0.55))
    keys = [(0.0, {}), (0.25, {'rots': aim, 'ik': 1})]
    if bursts == 1:
        keys += [(0.375, {'rots': aim, 'ik': 1, 'fx': {'flash': 1.0}}), (0.5, {'rots': rec, 'ik': 1, 'hips': (0, kick, 0), 'fx': {'flash': 0.5}}),
                 (0.75, {'rots': aim, 'ik': 1})]
    else:
        keys += [(0.35, {'rots': aim, 'ik': 1, 'fx': {'flash': 1.0}}), (0.45, {'rots': rec, 'ik': 1, 'hips': (0, kick, 0)}),
                 (0.55, {'rots': aim, 'ik': 1, 'fx': {'flash': 1.0}}), (0.65, {'rots': rec, 'ik': 1, 'hips': (0, kick, 0)}),
                 (0.78, {'rots': aim, 'ik': 1})]
    keys.append((1.0, {}))
    r.attack = lambda rig, t: keyed(rig, t, keys)


def blade(r, side='r', length=0.42, m='accent', width=0.05, guard='dark'):
    """A blade in one hand, along the forearm's -Z (forward when the arm swings out)."""
    b = r.add_joint('blade_' + side, 'elbow_' + side, (0, 0, -0.3))
    part('box', b, (0, 0, 0.02), (0.04, 0.04, 0.1), m='dark', outline=0.008)
    part('box', b, (0, 0, -0.04), (0.1, 0.05, 0.02), m=guard)
    part('box', b, (0, 0, -0.05 - length / 2), (width, 0.012, length), m=m, bevel=0.004)
    return b


def stab(r, both=False, lunge=0.25):
    back = {'shoulder_r': (0.5, 0, 0), 'elbow_r': -1.4, 'torso': (0, 0, 0.3), 'hip_r': 0.2}
    thrust = {'shoulder_r': (-1.45, 0, 0.15), 'elbow_r': -0.1, 'torso': (0.25, 0, -0.3), 'head': -0.15, 'hip_l': -0.55, 'knee_l': 0.45,
              'hip_r': 0.35}
    if both:
        back.update({'shoulder_l': (0.5, 0, 0), 'elbow_l': -1.4})
        thrust.update({'shoulder_l': (-1.3, 0, -0.2), 'elbow_l': -0.2})
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.3, {'rots': back, 'hips': (0, 0.06, 0)}), (0.48, {'rots': thrust, 'hips': (0, -lunge, -0.05)}),
        (0.65, {'rots': thrust, 'hips': (0, -lunge, -0.05)}), (1.0, {}),
    ])


def swing(r, two_hand=False, lunge=0.15):
    up = {'shoulder_r': (-2.6, 0.2, 0), 'elbow_r': -0.5, 'torso': -0.15, 'hip_r': 0.15}
    down = {'shoulder_r': (-0.7, -0.2, 0), 'elbow_r': -0.1, 'torso': 0.35, 'head': -0.15, 'hip_l': -0.45, 'knee_l': 0.4, 'hip_r': 0.3}
    if two_hand:
        up.update({'shoulder_l': (-2.6, -0.4, 0), 'elbow_l': -0.6})
        down.update({'shoulder_l': (-0.8, 0.3, 0), 'elbow_l': -0.2})
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.35, {'rots': up, 'hips': (0, 0.05, 0.03)}), (0.5, {'rots': down, 'hips': (0, -lunge, -0.04)}),
        (0.7, {'rots': down, 'hips': (0, -lunge, -0.04)}), (1.0, {}),
    ])


def burst(r, at=(0, -0.95, 0.85), size=0.32, ring=True, parent='root'):
    """A glowing burst out in front (where the target stands): the 'cast' effect a cast attack grows."""
    j = r.j[parent]
    objs = [part('ball', j, at, (size, size, size), m='accent')]
    if ring:
        objs.append(part('ring', j, at, (size * 2, size * 2, size * 2), rot=(90, 0, 0), m='accent', minor=0.06))
    r.fx['cast'] = objs


def cast(r, both=True, at=(0, -0.95, 0.85), size=0.32, overhead=False):
    """Arms thrown out at the target and a burst there (casters and supports)."""
    burst(r, at, size)
    if overhead:
        pose = {'shoulder_r': (-2.7, 0.1, 0), 'shoulder_l': (-2.7, -0.1, 0), 'elbow_r': -0.2, 'elbow_l': -0.2, 'torso': -0.15, 'head': -0.2}
    else:
        pose = {'shoulder_r': (-1.45, 0, 0.1), 'elbow_r': -0.1, 'torso': (0.1, 0, -0.15), 'hip_l': -0.3, 'knee_l': 0.2}
        if both:
            pose.update({'shoulder_l': (-1.45, 0, -0.1), 'elbow_l': -0.1})
    gather = {k: (v[0] * 0.4, v[1], v[2]) if isinstance(v, tuple) else v * 0.4 for k, v in pose.items()}
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.25, {'rots': gather}), (0.45, {'rots': pose, 'fx': {'cast': 0.5}}), (0.6, {'rots': pose, 'fx': {'cast': 1.0}}),
        (0.75, {'rots': pose, 'fx': {'cast': 1.25}}), (1.0, {}),
    ])


def throw(r, item=None):
    """Right arm back and over, a glowing projectile leaving the hand."""
    burst(r, (0.1, -0.75, 1.05), 0.12, ring=False)
    back = {'shoulder_r': (1.0, 0, 0.3), 'elbow_r': -1.2, 'torso': (0, 0, 0.35), 'hip_r': 0.25}
    out = {'shoulder_r': (-1.8, 0, -0.1), 'elbow_r': -0.1, 'torso': (0.2, 0, -0.3), 'hip_l': -0.4, 'knee_l': 0.3}
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.35, {'rots': back}), (0.5, {'rots': out, 'fx': {'cast': 0.8}}), (0.62, {'rots': out, 'fx': {'cast': 1.0}}),
        (0.75, {'rots': out}), (1.0, {}),
    ])


def flier(height=0.9):
    """A rig for a machine or creature with no feet on the ground: everything hangs on the torso, at `height`."""
    r = Rig(hip_height=height, shoulder_x=0.2, shoulder_z=0.2, hip_x=0.1, thigh=height * 0.5, upper_arm=0.2, neck_z=0.3)
    r.ground = False
    return r


def float_moves(r, bob=0.05, lean=0.3, roll=0.0):
    """Idle bob, a forward tilt to travel, a jolt when hit (for fliers and floating machines)."""
    r.overrides['idle'] = lambda rig, t: rig.pose({'torso': (0.03 * math.sin(TAU * t), roll * math.sin(TAU * t), 0)},
                                                  hips=(0, 0, bob * math.sin(TAU * t)))
    r.overrides['move'] = lambda rig, t: rig.pose({'torso': (lean, roll * 1.5 * math.sin(TAU * t), 0)},
                                                  hips=(0, -0.05, bob * 1.4 * math.sin(TAU * t * 2)))
    r.overrides['hit'] = lambda rig, t: rig.pose({'torso': (-0.35 * math.sin(math.pi * t), 0.2 * math.sin(math.pi * t), 0)},
                                                 hips=(0, 0.18 * math.sin(math.pi * t), 0.04 * math.sin(math.pi * t)))


def flier_attack(r, lunge=0.3, dip=0.2, fx='flash'):
    """Nose down and forward at the target, firing (fx shown at the low point)."""
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.3, {'rots': {'torso': -0.2}, 'hips': (0, 0.08, 0.05)}),
        (0.45, {'rots': {'torso': dip + 0.2}, 'hips': (0, -lunge, -0.05), 'fx': {fx: 1.0}}),
        (0.6, {'rots': {'torso': dip}, 'hips': (0, -lunge, -0.05), 'fx': {fx: 0.6}}), (1.0, {}),
    ])


def static_moves(r):
    """For things that never walk (turrets, barricades, sprouts): a faint idle pulse, the same for move, a shudder."""
    r.overrides['idle'] = lambda rig, t: rig.pose({'torso': (0.015 * math.sin(TAU * t), 0, 0)})
    r.overrides['move'] = r.overrides['idle']
    r.overrides['hit'] = lambda rig, t: rig.pose({'torso': (-0.15 * math.sin(math.pi * t), 0.08 * math.sin(TAU * t * 2), 0)},
                                                 hips=(0, 0.06 * math.sin(math.pi * t), 0))


def walker_legs(r, hull, plate, dark, foot=(0.3, 0.42, 0.08)):
    """Stubby machine legs (Ram Frame style) on a biped rig."""
    for tag in ('l', 'r'):
        hpj, kn = r.j['hip_' + tag], r.j['knee_' + tag]
        part('box', hpj, (0, 0, -r.thigh / 2), (0.2, 0.22, r.thigh), m=hull)
        part('box', kn, (0, 0, -0.12), (0.22, 0.26, 0.26), m=dark)
        part('box', kn, (0, -0.06, -(r.hip_height - r.thigh) + foot[2] / 2), foot, m=plate)
        part('box', kn, (0, -0.15, -0.04), (0.16, 0.06, 0.12), m=plate)


WHULL, WPLATE, WDARK = '#3d5878/metal', '#6a98bf/metal', '#1b2430/metal'


# ================================================================ Juggernaut units: siege machines and the people in them
def bulwark_turret():
    r = Rig(hip_height=0.5, shoulder_x=0.3, shoulder_z=0.4, hip_x=0.24, thigh=0.24, upper_arm=0.2, neck_z=0.6)
    j = r.j
    walker_legs(r, WHULL, WPLATE, WDARK)
    t = j['torso']
    part('cyl', t, (0, 0, 0.22), (0.62, 0.62, 0.3), m=WHULL, verts=12)                                # turret ring
    part('ball', t, (0, 0.04, 0.42), (0.5, 0.5, 0.34), m=WPLATE, smooth=True)                         # dome
    part('box', t, (0, -0.36, 0.32), (0.84, 0.08, 0.5), rot=(-10, 0, 0), m=WPLATE)                    # big front shield
    part('box', t, (0, -0.41, 0.42), (0.6, 0.02, 0.05), m='accent')
    mirror(lambda s: part('box', t, (s * 0.25, -0.41, 0.26), (0.14, 0.02, 0.04), m='accent'))
    g = r.add_joint('guns', 'torso', (0, -0.12, 0.6))
    mirror(lambda s: part('cyl', g, (s * 0.11, -0.35, 0), (0.05, 0.05, 0.62), rot=(90, 0, 0), m='metal', verts=8))
    part('box', g, (0, -0.05, 0), (0.34, 0.24, 0.16), m=WDARK)
    part('box', g, (0, -0.18, 0.07), (0.16, 0.02, 0.03), m='accent')
    r.fx['flash'] = [part('ball', g, (s * 0.11, -0.72, 0), (0.18, 0.28, 0.18), m='accent') for s in (1, -1)]
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.25, {'rots': {'guns': -0.08}}), (0.35, {'rots': {'guns': -0.08}, 'fx': {'flash': 1.0}}),
        (0.45, {'rots': {'guns': 0.02, 'torso': -0.04}, 'hips': (0, 0.04, 0)}), (0.55, {'rots': {'guns': -0.08}, 'fx': {'flash': 1.0}}),
        (0.65, {'rots': {'guns': 0.02, 'torso': -0.04}, 'hips': (0, 0.04, 0)}), (1.0, {}),
    ])
    return r, {'scale': 3.0, 'target': 1.25}


def sapper():
    r = big_rig()
    j = r.j
    ARMOR, SUIT = '#5a6f88/metal', '#24324a/cloth'
    h = person(r, HEAVY, SUIT, '#9c6b4c/cloth', boot=WDARK, fore=0.27)
    short_hair(h, '#2a1d16/cloth')
    part('ball', h, (0, 0.03, 0.21), (0.235, 0.25, 0.17), m=ARMOR, smooth=True, outline=0.01)            # hard hat
    part('box', h, (0, -0.13, 0.25), (0.2, 0.06, 0.02), m=ARMOR)
    part('box', h, (0, -0.11, 0.27), (0.1, 0.02, 0.03), m='accent')
    t = j['torso']
    part('box', t, (0, -0.12, 0.4), (0.42, 0.08, 0.3), m=ARMOR)
    part('box', t, (0, -0.165, 0.4), (0.2, 0.01, 0.03), m='accent')
    part('box', t, (0, 0.2, 0.36), (0.36, 0.16, 0.42), m=WDARK)                                          # tool pack
    mirror(lambda s: part('ball', j['shoulder_' + ('l' if s > 0 else 'r')], (s * 0.03, 0, 0.04), (0.22, 0.24, 0.16), m=ARMOR, smooth=True))
    belt(r, '#3a3530/cloth', 0.3)
    sh = r.add_joint('shield', 'torso', (0.17, -0.3, 0.22))                                              # riot shield, carried in front
    part('box', sh, (0, 0, 0), (0.46, 0.06, 0.74), rot=(0, 0, -20), m=WPLATE)
    part('box', sh, (0.0, -0.035, 0.12), (0.3, 0.01, 0.04), rot=(0, 0, -20), m='accent')
    part('box', sh, (0.0, -0.035, 0.2), (0.22, 0.01, 0.06), rot=(0, 0, -20), m='#26405a/metal')         # vision slit
    hm = r.add_joint('hammer', 'elbow_r', (0, 0, -0.3))                                                  # breaching hammer
    part('cyl', hm, (0, 0, -0.18), (0.03, 0.03, 0.5), m='dark', verts=6)
    part('box', hm, (0, 0, -0.45), (0.24, 0.12, 0.12), m=WHULL)
    part('box', hm, (0, -0.065, -0.45), (0.12, 0.01, 0.05), m='accent')
    r.set_rest(shoulder_l=(-0.5, -0.1, 0), elbow_l=(-1.1, 0, 0), shoulder_r=(-0.1, 0.1, 0), elbow_r=(-0.4, 0, 0))
    r.lock = {'shoulder_l', 'elbow_l'}
    bash = {'shoulder_l': (-0.5, 0, 0), 'torso': (0.25, 0, 0.25), 'hip_l': -0.5, 'knee_l': 0.4, 'hip_r': 0.3, 'shoulder_r': (-1.6, 0, 0),
            'elbow_r': -0.2}
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.3, {'rots': {'torso': (-0.1, 0, -0.2), 'shoulder_r': (-2.4, 0, 0)}, 'hips': (0, 0.06, 0)}),
        (0.48, {'rots': bash, 'hips': (0, -0.25, -0.03)}), (0.65, {'rots': bash, 'hips': (0, -0.25, -0.03)}), (1.0, {}),
    ])
    return r, {'scale': 3.0, 'target': 1.25}


def siege_crawler():
    r = flier(0.36)
    j = r.j
    t = j['torso']
    mirror(lambda s: part('box', t, (s * 0.42, 0, -0.12), (0.24, 1.2, 0.36), m=WDARK))                    # treads
    for y in (-0.45, -0.15, 0.15, 0.45):
        mirror(lambda s: part('cyl', t, (s * 0.55, y, -0.14), (0.16, 0.16, 0.03), rot=(0, 90, 0), m='metal', verts=10))
    mirror(lambda s: part('box', t, (s * 0.555, 0, -0.02), (0.012, 1.0, 0.03), m='accent'))
    part('box', t, (0, 0.05, 0.14), (0.7, 1.0, 0.34), m=WHULL)                                            # hull
    part('box', t, (0, -0.45, 0.08), (0.74, 0.24, 0.3), rot=(-25, 0, 0), m=WPLATE)                       # glacis
    part('box', t, (0, 0.1, 0.38), (0.5, 0.6, 0.2), m=WPLATE)
    part('box', t, (0, -0.21, 0.4), (0.3, 0.02, 0.06), m='accent')
    arm = r.add_joint('arm', 'torso', (0, -0.15, 0.48))                                                   # quake hammer on a boom
    part('box', arm, (0, -0.3, 0.12), (0.14, 0.7, 0.14), rot=(-20, 0, 0), m=WDARK)
    part('box', arm, (0, -0.68, 0.18), (0.4, 0.3, 0.3), m=WPLATE)
    part('box', arm, (0, -0.84, 0.18), (0.22, 0.02, 0.08), m='accent')
    r.fx['shock'] = [part('ring', j['root'], (0, -1.0, 0.03), (1.0, 1.0, 1.0), m='accent', minor=0.05, verts=24)]
    static_moves(r)
    r.overrides['move'] = lambda rig, t: rig.pose({'torso': (0.02 * math.sin(TAU * t * 2), 0, 0)}, hips=(0, 0, 0.015 * math.sin(TAU * t * 4)))
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.35, {'rots': {'arm': -0.8, 'torso': -0.05}}), (0.5, {'rots': {'arm': 0.35, 'torso': 0.06}, 'fx': {'shock': 0.6}}),
        (0.7, {'rots': {'arm': 0.35, 'torso': 0.06}, 'fx': {'shock': 1.2}}), (1.0, {}),
    ])
    return r, {'scale': 3.0, 'target': 1.25}


def citadel_cannon():
    r = Rig(hip_height=0.6, shoulder_x=0.4, shoulder_z=0.45, hip_x=0.3, thigh=0.28, upper_arm=0.2, neck_z=0.7)
    j = r.j
    walker_legs(r, WHULL, WPLATE, WDARK, foot=(0.36, 0.5, 0.1))
    t = j['torso']
    part('box', t, (0, 0.05, 0.28), (0.9, 0.8, 0.44), m=WHULL)
    part('box', t, (0, 0.38, 0.36), (0.7, 0.2, 0.5), m=WDARK)
    mirror(lambda s: part('cyl', t, (s * 0.5, 0.0, 0.34), (0.22, 0.22, 0.6), rot=(90, 0, 0), m=WPLATE, verts=8))   # ammo drums
    mirror(lambda s: part('cyl', t, (s * 0.61, -0.1, 0.34), (0.1, 0.1, 0.02), rot=(0, 90, 0), m='accent', verts=8))
    c = r.add_joint('cannon', 'torso', (0, -0.05, 0.62))
    part('box', c, (0, 0.05, 0), (0.44, 0.5, 0.3), m=WPLATE)
    part('cyl', c, (0, -0.6, 0.06), (0.13, 0.13, 1.1), rot=(90, 0, 0), m='metal', verts=10)                 # the long barrel
    part('cyl', c, (0, -1.15, 0.06), (0.18, 0.18, 0.16), rot=(90, 0, 0), m=WDARK, verts=10)
    part('box', c, (0, -0.4, 0.21), (0.06, 0.6, 0.02), m='accent')
    r.fx['flash'] = [part('ball', c, (0, -1.38, 0.06), (0.36, 0.5, 0.36), m='accent'),
                     part('ring', c, (0, -1.3, 0.06), (0.6, 0.6, 0.6), rot=(90, 0, 0), m='accent', minor=0.05)]
    r.set_rest(cannon=(0.18, 0, 0))
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.3, {'rots': {'cannon': 0.12}}), (0.4, {'rots': {'cannon': 0.12}, 'fx': {'flash': 1.0}}),
        (0.52, {'rots': {'cannon': 0.3, 'torso': -0.1}, 'hips': (0, 0.14, 0), 'fx': {'flash': 0.6}}), (1.0, {}),
    ])
    return r, {'scale': 3.0, 'target': 1.25}


def barricade():
    r = flier(0.0)
    t = r.j['torso']
    part('box', t, (0, 0, 0.32), (1.0, 0.3, 0.64), m=WHULL)
    part('box', t, (0, -0.17, 0.34), (0.86, 0.06, 0.5), m=WPLATE)
    part('box', t, (0, -0.205, 0.5), (0.6, 0.02, 0.04), m='accent')
    mirror(lambda s: part('box', t, (s * 0.52, 0, 0.36), (0.14, 0.4, 0.72), m=WDARK))
    mirror(lambda s: part('box', t, (s * 0.52, -0.205, 0.6), (0.06, 0.02, 0.1), m='accent'))
    static_moves(r)
    r.attack = r.overrides['idle']
    return r, {'scale': 3.0, 'target': 1.25}


# ================================================================ Bounty Hunter units: trackers and long guns
COAT, LEATHER, BH_SUIT = '#29241f/cloth', '#4a3a30/cloth', '#1b283b/cloth'


def spotter():
    # a forward observer: boonie hat, radio pack and a little spotting drone hovering at the shoulder
    r = std_rig()
    j = r.j
    KHAKI = '#8a7a52/cloth'
    h = person(r, LITHE, KHAKI, '#7a4e34/cloth', legs=BH_SUIT)
    short_hair(h, '#151212/cloth')
    part('cyl', h, (0, 0.0, 0.24), (0.36, 0.36, 0.025), m='#6a5e40/cloth', verts=14)                          # boonie hat
    part('cyl', h, (0, 0.0, 0.29), (0.22, 0.22, 0.1), m='#6a5e40/cloth', verts=14)
    part('box', h, (0, -0.115, 0.145), (0.2, 0.04, 0.06), m='dark', outline=0.008)                          # rangefinder visor
    part('cyl', h, (0.07, -0.15, 0.145), (0.035, 0.035, 0.06), rot=(90, 0, 0), m='accent', verts=8)
    belt(r, LEATHER)
    t = j['torso']
    part('box', t, (0, 0.15, 0.34), (0.28, 0.14, 0.36), m=LEATHER, outline=0.012)                         # radio pack
    rod(t, (0.09, 0.2, 0.5), (0.12, 0.24, 1.0), 0.012, m='metal')
    part('ball', t, (0.12, 0.24, 1.01), (0.035, 0.035, 0.035), m='accent')
    bracers(r, 0.095, 0.16, LEATHER)
    dr = r.add_joint('spotdrone', 'root', (-0.42, -0.05, 1.75))                                              # the drone
    part('box', dr, (0, 0, 0), (0.16, 0.16, 0.06), m='#4b4f57/metal', outline=0.01)
    mirror(lambda s: [part('ring', dr, (s * 0.15, sy * 0.15, 0.02), (0.14, 0.14, 0.14), m='dark', minor=0.08, outline=0)
                      for sy in (1, -1)])
    part('ball', dr, (0, -0.09, -0.02), (0.05, 0.03, 0.05), m='accent')
    r.tick.append(lambda rig: setattr(rig.j['spotdrone'], 'location', (-0.42, -0.05, 1.75 + 0.05 * math.sin(TAU * rig.phase))))
    d = r.add_joint('designator', 'elbow_r', (0, 0, -0.28))                                                # laser designator
    part('box', d, (0, 0, -0.08), (0.06, 0.08, 0.22), m='#4b4f57/metal')
    part('ball', d, (0, 0, -0.2), (0.04, 0.04, 0.03), m='accent')
    r.fx['beam'] = [part('ball', d, (0, 0, -0.3), (0.14, 0.14, 0.2), m='accent'),                       # the laser lights up at the tip
                    part('cyl', d, (0, 0, -0.6), (0.02, 0.02, 0.6), m='accent', verts=6)]
    point = {'shoulder_r': (-1.5, 0, 0.1), 'elbow_r': -0.05, 'torso': (0, 0, -0.25), 'head': (0, 0, 0.15), 'shoulder_l': (-0.6, 0, 0.3),
             'elbow_l': -1.6}
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.3, {'rots': point}), (0.42, {'rots': point, 'fx': {'beam': 1.0}}), (0.75, {'rots': point, 'fx': {'beam': 1.0}}), (1.0, {}),
    ])
    return r, {'scale': 3.0, 'target': 1.25}


def contract_killer():
    r = std_rig()
    j = r.j
    h = person(r, dict(FEMALE, chest=(0.15, 0.115)), COAT, '#b07c5c/cloth', legs=BH_SUIT)
    long_hair(h, '#d8d0c4/cloth')
    part('ball', h, (0, -0.075, 0.075), (0.165, 0.1, 0.095), m='#55657a/metal', smooth=True, outline=0.008)   # rebreather mask
    part('box', h, (0, -0.122, 0.07), (0.07, 0.01, 0.012), m='accent')
    part('cyl', h, (0, 0.0, 0.25), (0.3, 0.3, 0.02), m=LEATHER, verts=16)                                  # wide-brimmed hat
    part('cyl', h, (0, 0.0, 0.3), (0.19, 0.19, 0.1), m=LEATHER, verts=16)
    part('box', h, (0, -0.0, 0.272), (0.2, 0.2, 0.012), m='accent', bevel=0)
    t = j['torso']
    part('box', t, (0, 0.13, 0.0), (0.34, 0.05, 0.9), rot=(-10, 0, 0), m=COAT)                             # long duster
    for tag, s in (('l', 1), ('r', -1)):
        part('box', j['hip_' + tag], (s * 0.04, 0.03, -0.3), (0.14, 0.2, 0.62), rot=(7, s * -4, 0), m=COAT)
    belt(r, LEATHER)
    gun(r, length=0.62, body='#3a3f48/metal', stock=LEATHER, scope=True, bore=0.045)
    shoot(r, kick=0.07)
    return r, {'scale': 3.0, 'target': 1.25}


def long_rifle():
    # a sniper lost in a shaggy ghillie suit: a lumpy, leafy shape with a very long rail rifle
    r = std_rig()
    j = r.j
    CLOAK = '#3c4232/cloth'
    TUFTS = ('#4a5238/cloth', '#5a5a34/cloth', '#3a4a2a/cloth')
    h = person(r, LITHE, '#2e3428/cloth', '#8d5a3c/cloth', legs='#2e3428/cloth')
    hood(h, CLOAK)
    part('box', h, (0.05, -0.12, 0.145), (0.06, 0.05, 0.05), m='dark', outline=0.006)                     # monocle scope
    part('ball', h, (0.05, -0.15, 0.145), (0.025, 0.012, 0.025), m='accent')
    rnd = random.Random(7)
    for k in range(7):                                                                                     # tufts on the hood
        a = TAU * k / 7
        part('ball', h, (0.2 * math.cos(a), 0.06 + 0.16 * math.sin(a), 0.22 + 0.05 * rnd.random()), (0.12, 0.12, 0.1),
             m=TUFTS[k % 3], outline=0.008)
    t = j['torso']
    part('box', t, (0, 0.14, 0.15), (0.42, 0.06, 0.95), rot=(-8, 0, 0), m=CLOAK)                          # ghillie cloak
    for k in range(22):                                                                                    # shaggy tufts all over it
        x, z = rnd.uniform(-0.26, 0.26), rnd.uniform(-0.4, 0.62)
        part('ball', t, (x, 0.16 + 0.05 * rnd.random(), z), (0.16, 0.12, 0.16) if k % 3 else (0.2, 0.14, 0.12), m=TUFTS[k % 3], outline=0.008)
    mirror(lambda s: part('ball', j['shoulder_' + ('l' if s > 0 else 'r')], (s * 0.04, 0.02, 0.06), (0.22, 0.24, 0.18), m=TUFTS[1], outline=0.008))
    for tag in ('l', 'r'):
        part('ball', j['hip_' + tag], (0, 0.05, -0.25), (0.17, 0.17, 0.3), m=TUFTS[2], outline=0.008)
    belt(r, LEATHER)
    gun(r, length=1.0, body='#2f343c/metal', stock=CLOAK, scope=True, bore=0.03)                         # a rail rifle, very long
    part('box', j['gun'], (0, -0.08, -0.9), (0.06, 0.06, 0.6), m='accent')
    shoot(r, kick=0.09)
    return r, {'scale': 3.0, 'target': 1.25}


# ================================================================ Shade units: knives in the dark
SH_SUIT, SH_WRAP, SH_ARMOR = '#22202f/cloth', '#302d40/cloth', '#48445f/metal'


def cutpurse():
    # a short, scrappy street thief: hunched under a rust hood, a fat sack of loot on the back, a little knife
    r = Rig(hip_height=0.76, shoulder_x=0.23, shoulder_z=0.46, hip_x=0.1, thigh=0.38, upper_arm=0.25, neck_z=0.56)
    j = r.j
    RUST = '#7a3428/cloth'
    h = person(r, LITHE, '#5a4a3a/cloth', '#c49a7a/cloth', legs='#3a3430/cloth', head=1.25)
    hood(h, RUST)
    part('box', h, (0, -0.1, 0.07), (0.17, 0.05, 0.08), m=RUST)                                             # scarf over the mouth
    belt(r, LEATHER, 0.25)
    t = j['torso']
    part('ball', t, (0.02, 0.22, 0.3), (0.36, 0.3, 0.4), m='#9a7a4c/cloth', smooth=True, outline=0.014)       # the loot sack
    part('cone', t, (0.02, 0.22, 0.54), (0.12, 0.12, 0.12), m='#9a7a4c/cloth', verts=6)
    part('ring', t, (0.02, 0.22, 0.5), (0.12, 0.12, 0.12), m=LEATHER, minor=0.2)
    rod(t, (-0.12, -0.08, 0.45), (0.08, 0.12, 0.52), 0.02, m=LEATHER)                                       # its strap
    for x, z in ((-0.08, 0.2), (0.1, 0.32), (0.0, 0.42)):                                                   # coins showing through
        part('cyl', t, (x, 0.07, z), (0.06, 0.06, 0.015), rot=(80, 0, 0), m='accent', verts=8)
    blade(r, 'r', length=0.2, width=0.04)
    r.set_rest(shoulder_r=(-0.3, 0.1, 0), elbow_r=(-0.9, 0, 0), torso=0.35, head=-0.25, hip_l=-0.15, hip_r=-0.15, knee_l=0.3, knee_r=0.3)
    stab(r, lunge=0.3)
    return r, {'scale': 3.0, 'target': 1.25}


def backstabber():
    # a Tessel working off a tide-house debt: low and coiled, the house's bone-white mask (two eye slits and a row of brow pits),
    # two long reverse-grip knives and a red scarf streaming behind
    r = vesh_rig()
    j = r.j
    RED = '#8a1e2a/cloth'
    h = vesh(r, SH_SUIT, legs=SH_SUIT)
    vesh_hood(h, SH_WRAP)
    part('ball', h, (0, -0.075, 0.13), (0.17, 0.1, 0.17), m='#e4ded0/cloth', smooth=True, outline=0.008)        # the white mask
    for s in (1, -1):                                                                                           # two wide eye slits
        part('box', h, (s * 0.075, -0.17, 0.165), (0.07, 0.01, 0.016), rot=(0, 0, -14 * s), m='accent', outline=0)
    for k in range(5):                                                                                          # and the brow's pits
        part('ball', h, ((k - 2) * 0.04, -0.17, 0.235), (0.011, 0.01, 0.011), m='accent', outline=0)
    t = j['torso']
    part('ring', t, (0, 0, 0.56), (0.24, 0.22, 0.16), m=RED, minor=0.24)
    for k, ln in ((0, 0.75), (1, 0.6)):                                                                     # the scarf's tails
        sc = r.add_joint(f'tail{k}', 'torso', (0.04 - 0.08 * k, 0.12, 0.56))
        part('box', sc, (0, 0.18, -0.06), (0.07, ln, 0.02), rot=(-25 + 12 * k, 0, 8 - 16 * k), m=RED)
    part('box', t, (0, -0.1, 0.38), (0.22, 0.05, 0.18), m=SH_ARMOR)
    belt(r, SH_ARMOR, 0.25)
    blade(r, 'r', length=0.42), blade(r, 'l', length=0.42)
    r.set_rest(shoulder_r=(-0.4, 0.15, 0), elbow_r=(-1.0, 0, 0), shoulder_l=(-0.4, -0.15, 0), elbow_l=(-1.0, 0, 0), torso=0.4,
               head=-0.3, hip_l=-0.45, hip_r=-0.3, knee_l=0.7, knee_r=0.6)
    stab(r, both=True, lunge=0.35)
    return r, {'scale': 3.0, 'target': 1.25}


def nightwatch():
    # a warden of the dark streets: a high-collared slate cape to the knees, night goggles and a lantern at the hip
    r = std_rig()
    j = r.j
    CAPE = '#3a4a66/cloth'
    h = person(r, FEMALE, SH_WRAP, '#b98a6e/cloth', legs=SH_SUIT)
    long_hair(h, '#121118/cloth')
    part('box', h, (0, -0.11, 0.145), (0.2, 0.04, 0.05), m='dark', outline=0.008)                         # night-vision goggles
    mirror(lambda s: part('cyl', h, (s * 0.05, -0.14, 0.145), (0.035, 0.035, 0.04), rot=(90, 0, 0), m='accent', verts=8))
    t = j['torso']
    part('frustum', t, (0, 0.02, 0.6), (0.4, 0.34, 0.18), m=CAPE, verts=10)                                  # the high collar
    part('box', t, (0, 0.13, 0.08), (0.5, 0.06, 1.0), rot=(-9, 0, 0), m=CAPE)                                # the cape
    mirror(lambda s: part('box', t, (s * 0.24, 0.06, 0.1), (0.06, 0.16, 0.95), rot=(-6, 0, s * -6), m=CAPE))
    part('box', t, (0, -0.1, 0.36), (0.24, 0.05, 0.2), m=SH_ARMOR)
    part('box', t, (0.0, -0.11, 0.3), (0.04, 0.02, 0.45), rot=(0, 30, 0), m=LEATHER)                       # knife bandolier
    belt(r, SH_ARMOR, 0.25)
    lamp = r.add_joint('lamp', 'hips', (-0.2, -0.06, -0.05))                                               # the lantern
    part('box', lamp, (0, 0, 0), (0.09, 0.09, 0.13), m=SH_ARMOR, outline=0.008)
    part('ball', lamp, (0, 0, 0), (0.1, 0.1, 0.11), m='accent')
    part('cone', lamp, (0, 0, 0.1), (0.1, 0.1, 0.06), m=SH_ARMOR, verts=6)
    throw(r)
    return r, {'scale': 3.0, 'target': 1.25}


def smoke_dancer():
    r = std_rig()
    j = r.j
    VIOLET = '#7a6a9e/cloth'
    h = person(r, FEMALE, VIOLET, '#a8785a/cloth', legs='#4a4266/cloth')
    long_hair(h, '#d8d2ee/cloth')                                                                          # silver-lilac hair
    part('box', h, (0, -0.1, 0.07), (0.17, 0.05, 0.08), m='#4a4560/cloth')
    t = j['torso']
    part('ring', t, (0, 0, 0.55), (0.24, 0.22, 0.18), m='#4a4560/cloth', minor=0.22)
    for k in range(3):                                                                                    # long trailing scarves
        sc = r.add_joint(f'scarf{k}', 'torso', ((k - 1) * 0.07, 0.1, 0.55))
        part('box', sc, (0, 0, -0.3), (0.06, 0.02, 0.6), rot=(-15, 0, (k - 1) * 10), m='#4a4560/cloth')
    part('frustum', j['hips'], (0, 0, -0.12), (0.4, 0.36, 0.3), m=VIOLET, verts=10)                           # a short flared skirt
    belt(r, SH_ARMOR, 0.25)
    for tag in ('l', 'r'):                                                                                # smoke canisters
        part('cyl', j['elbow_' + tag], (0, 0, -0.32), (0.05, 0.05, 0.1), m=SH_ARMOR, verts=8)
        part('ring', j['elbow_' + tag], (0, 0, -0.32), (0.11, 0.11, 0.11), m='accent', minor=0.15)
    # smoke always curling round her legs (it spins slowly), and a cloud thrown out when she strikes
    curl = r.add_joint('curl', 'root', (0, 0, 0.12))
    for k in range(9):
        a = TAU * k / 9
        part('ball', curl, (0.34 * math.cos(a), 0.34 * math.sin(a), 0.07 * math.sin(2 * a)), (0.2, 0.2, 0.14) if k % 2 else (0.15, 0.15, 0.11),
             m='#9a96b8/cloth', smooth=True, outline=0)
    r.tick.append(spin('curl', 0.5))
    ring = r.add_joint('smoke', 'root', (0, 0, 0.5))
    puffs = [part('ball', ring, (0.55 * math.cos(a), 0.55 * math.sin(a), 0.1 * math.sin(3 * a)), (0.22, 0.22, 0.18), m='#8a86a8/cloth',
                  smooth=True, outline=0) for a in [TAU * i / 7 for i in range(7)]]
    r.fx['puff'] = puffs + [part('ring', ring, (0, 0, 0), (1.1, 1.1, 1.1), m='accent', minor=0.03)]
    spin_pose = {'torso': (0.1, 0, 2.2), 'shoulder_l': (-0.2, 0, -1.3), 'shoulder_r': (-0.2, 0, 1.3), 'hip_l': -0.3, 'knee_l': 0.5}
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.3, {'rots': {'torso': (0.15, 0, 1.0), 'shoulder_l': (-0.2, 0, -1.3), 'shoulder_r': (-0.2, 0, 1.3)}, 'fx': {'puff': 0.5}}),
        (0.55, {'rots': spin_pose, 'fx': {'puff': 1.0}}), (0.8, {'rots': {'torso': (0.05, 0, 3.0)}, 'fx': {'puff': 1.25}}), (1.0, {}),
    ])
    return r, {'scale': 3.0, 'target': 1.25}


def nightblade():
    # a Tessel blade-master (docs/LORE.md), the tallest of the Shades: unmasked, two big eyes burning under a hood,
    # bone spurs on the hood, a long tattered cloak and a two-handed energy greatsword
    r = Rig(hip_height=1.04, shoulder_x=0.28, shoulder_z=0.62, hip_x=0.12, thigh=0.52, upper_arm=0.33, neck_z=0.76)
    j = r.j
    h = vesh(r, SH_SUIT, legs=SH_SUIT)
    vesh_hood(h, SH_WRAP)
    for s in (1, -1):                                                                                       # swept-back spurs
        part('cone', h, (s * 0.13, 0.1, 0.32), (0.05, 0.05, 0.26), rot=(-60, s * 20, 0), m='#c8c2b4/cloth', verts=6)
    t = j['torso']
    part('box', t, (0, -0.1, 0.38), (0.26, 0.05, 0.22), m=SH_ARMOR)
    part('box', t, (0, -0.128, 0.38), (0.12, 0.01, 0.025), m='accent')
    for x, ln in ((-0.16, 0.95), (-0.06, 1.15), (0.05, 1.05), (0.15, 0.85)):                              # a long tattered cloak
        part('box', t, (x, 0.13, 0.55 - ln / 2), (0.11, 0.02, ln), rot=(-8, 0, x * 40), m=SH_WRAP)
    mirror(lambda s: part('box', j['shoulder_' + ('l' if s > 0 else 'r')], (s * 0.03, 0, 0.04), (0.17, 0.18, 0.08), rot=(0, -25 * s, 0), m=SH_ARMOR))
    blade(r, 'r', length=1.0, width=0.07)
    r.set_rest(shoulder_r=(-0.2, 0.2, 0), elbow_r=(-0.5, 0, 0), torso=0.1)
    swing(r, lunge=0.4)
    return r, {'scale': 3.0, 'target': 1.25}


# ================================================================ Graviton units: pull, crush, collapse
GR_SUIT, GR_ARMOR, GR_ARMOR2 = '#1e2536/cloth', '#2f3550/metal', '#474e74/metal'


def pull_drone():
    r = flier(1.0)
    t = r.j['torso']
    part('ball', t, (0, 0, 0), (0.42, 0.42, 0.42), m=GR_ARMOR2, smooth=True)
    part('ring', t, (0, 0, 0), (0.62, 0.62, 0.62), m=GR_ARMOR, minor=0.12)
    part('ball', t, (0, -0.19, 0.02), (0.16, 0.08, 0.16), m='accent')                                     # eye
    for a in (30, 150, 270):                                                                               # tether claws
        x, z = math.cos(math.radians(a)), math.sin(math.radians(a))
        part('cone', t, (0.2 * x, -0.22, 0.2 * z), (0.06, 0.06, 0.16), rot=(90, 0, 0), m=GR_ARMOR, verts=4)
    o = r.add_joint('orbit', 'torso', (0, 0, 0))
    part('ring', o, (0, 0, 0), (0.8, 0.8, 0.8), rot=(70, 0, 0), m='accent', minor=0.03)
    r.tick.append(spin('orbit', 1))
    float_moves(r, bob=0.06, lean=0.25)
    r.fx['beam'] = [part('cyl', t, (0, -0.65, 0), (0.05, 0.05, 0.9), rot=(90, 0, 0), m='accent', verts=6)]
    burst(r, (0, -1.15, 1.0), 0.18)
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.25, {'hips': (0, 0.06, 0.04)}), (0.4, {'fx': {'beam': 1.0, 'cast': 0.8}}),
        (0.6, {'hips': (0, 0.1, 0), 'fx': {'beam': 1.0, 'cast': 1.2}}), (1.0, {}),
    ])
    return r, {'scale': 3.0, 'target': 1.25}


def gravity_tech():
    # three dark masses orbit her as she works, held by the coil pack on her back
    r = std_rig()
    j = r.j
    h = person(r, FEMALE, GR_SUIT, '#c8956f/cloth', legs=GR_SUIT)
    long_hair(h, '#2a2238/cloth')
    visor(h)
    t = j['torso']
    part('box', t, (0, -0.11, 0.38), (0.26, 0.06, 0.2), m=GR_ARMOR2)
    part('box', t, (0, 0.19, 0.38), (0.3, 0.14, 0.38), m=GR_ARMOR)                                         # coil pack
    part('ring', t, (0, 0.28, 0.4), (0.3, 0.3, 0.3), rot=(90, 0, 0), m='accent', minor=0.08)
    belt(r, GR_ARMOR)
    g = j['elbow_r']                                                                                       # gravity gauntlet
    part('box', g, (0, 0, -0.16), (0.12, 0.12, 0.2), m=GR_ARMOR2)
    part('ring', g, (0, 0, -0.29), (0.15, 0.15, 0.15), m='accent', minor=0.12)
    orb = r.add_joint('orbit', 'root', (0, 0, 1.05))
    orb.rotation_euler = (0.35, 0, 0)
    part('ring', orb, (0, 0, 0), (1.15, 1.15, 1.15), m='accent', minor=0.012, outline=0)
    for k in range(3):
        a = TAU * k / 3
        part('ball', orb, (0.575 * math.cos(a), 0.575 * math.sin(a), 0), (0.16, 0.16, 0.16), m='#141422/metal', smooth=True, outline=0.01)
        part('ring', orb, (0.575 * math.cos(a), 0.575 * math.sin(a), 0), (0.24, 0.24, 0.24), m='accent', minor=0.06)
    r.set_rest(orbit=(0.35, 0, 0))
    r.tick.append(spin('orbit', 1))
    cast(r, both=False)
    return r, {'scale': 3.0, 'target': 1.25}


def singularity_engine():
    r = flier(1.05)
    t = r.j['torso']
    part('ball', t, (0, 0, 0), (0.34, 0.34, 0.34), m='accent')                                            # the core
    part('ball', t, (0, 0, 0), (0.42, 0.42, 0.42), m='#0b0d14/metal', smooth=True)
    for k, rot in enumerate(((90, 0, 0), (90, 60, 0), (90, -60, 0))):
        o = r.add_joint(f'ring{k}', 'torso', (0, 0, 0))
        part('ring', o, (0, 0, 0), (0.75 + 0.1 * k, 0.75 + 0.1 * k, 0.75 + 0.1 * k), rot=rot, m=GR_ARMOR2, minor=0.08)
        part('box', o, (0.38 + 0.05 * k, 0, 0), (0.06, 0.06, 0.06), m='accent')
        r.tick.append(spin(f'ring{k}', 1 if k % 2 == 0 else -1, axis=2))
    part('cone', t, (0, 0, -0.55), (0.18, 0.18, 0.4), rot=(180, 0, 0), m=GR_ARMOR, verts=6)                 # emitter spike
    float_moves(r, bob=0.05, lean=0.15)
    burst(r, (0, -1.05, 0.9), 0.3)
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.3, {'hips': (0, 0.05, 0.08)}), (0.45, {'fx': {'cast': 0.6}}), (0.6, {'fx': {'cast': 1.3}}), (0.8, {'fx': {'cast': 0.5}}), (1.0, {}),
    ])
    return r, {'scale': 3.0, 'target': 1.25}


def event_horizon():
    r = flier(1.25)
    t = r.j['torso']
    part('ball', t, (0, 0, 0), (0.62, 0.62, 0.62), m='#05060a/metal', smooth=True)                         # the black sphere
    d = r.add_joint('disc', 'torso', (0, 0, 0))
    part('ring', d, (0, 0, 0), (1.3, 1.3, 1.3), rot=(12, 0, 0), m='accent', minor=0.05)                   # accretion disc
    part('ring', d, (0, 0, 0), (1.0, 1.0, 1.0), rot=(12, 0, 0), m='accent', minor=0.03)
    for k in range(6):                                                                                     # orbiting shards
        a = TAU * k / 6
        part('gem', d, (0.8 * math.cos(a), 0.8 * math.sin(a), 0.1 * math.sin(2 * a)), (0.1, 0.1, 0.14), m=GR_ARMOR2, outline=0.008)
    r.tick.append(spin('disc', 1))
    float_moves(r, bob=0.04, lean=0.1)
    burst(r, (0, -1.1, 0.9), 0.45)
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.3, {'rots': {'torso': -0.15}}), (0.45, {'rots': {'torso': 0.15}, 'fx': {'cast': 0.7}}), (0.65, {'fx': {'cast': 1.3}}), (1.0, {}),
    ])
    return r, {'scale': 3.0, 'target': 1.25}


# ================================================================ Revenant units: the restless dead
RV_SHROUD, RV_FRAME, RV_BONE = '#262833/cloth', '#4c5363/metal', '#b8bdb2/cloth'


def grave_walker():
    r = std_rig()
    j = r.j
    h = person(r, GAUNT, RV_SHROUD, '#8e9690/cloth', legs=RV_SHROUD, eyes='accent', head=1.12)
    part('ball', h, (0, 0.02, 0.2), (0.2, 0.22, 0.12), m='#4a504c/cloth', smooth=True, outline=0.01)
    part('box', h, (0, -0.1, 0.07), (0.1, 0.02, 0.02), m='accent')                                         # a glowing stitched mouth
    t = j['torso']
    for i, z in enumerate((0.3, 0.4, 0.5)):
        part('arc', t, (0, 0.0, z), (0.3, 0.25, 0.25), rot=(0, 0, 180), m=RV_BONE, minor=0.07, verts=16)   # ribs worn outside
    part('ball', t, (0, -0.1, 0.4), (0.09, 0.09, 0.09), m='accent')
    part('box', t, (0, 0.03, 0.6), (0.4, 0.24, 0.1), m=RV_SHROUD)
    cl = r.add_joint('cleaver', 'elbow_r', (0, 0, -0.3))
    part('cyl', cl, (0, 0, -0.06), (0.025, 0.025, 0.18), m='dark', verts=6)
    part('box', cl, (0, -0.06, -0.3), (0.03, 0.18, 0.36), m='#6a6258/metal')
    part('box', cl, (0, -0.15, -0.3), (0.032, 0.01, 0.3), m='accent')
    r.set_rest(torso=0.15, head=-0.1, shoulder_r=(-0.2, 0.1, 0), elbow_r=(-0.5, 0, 0))
    r.overrides['move'] = lambda rig, t: _shamble(rig, t)
    swing(r)
    return r, {'scale': 3.0, 'target': 1.25}


def wraith():
    r = flier(1.0)
    j = r.j
    t = j['torso']
    part('cone', t, (0, 0.02, -0.35), (0.42, 0.36, 0.9), m=RV_SHROUD, verts=10, smooth=True, outline=0.012)   # flowing robe, no legs
    for k in range(5):
        a = TAU * k / 5
        part('box', t, (0.3 * math.cos(a), 0.25 * math.sin(a), -0.82), (0.1, 0.03, 0.3), rot=(0, 0, math.degrees(a)), m=RV_SHROUD)
    part('ball', t, (0, 0, 0.12), (0.4, 0.32, 0.36), m=RV_SHROUD, smooth=True, outline=0.012)
    hd = r.add_joint('wh', 'torso', (0, -0.04, 0.42))
    part('ball', hd, (0, 0.04, 0.08), (0.3, 0.32, 0.36), m='#1a1b22/cloth', smooth=True, outline=0.012)       # hood
    part('ball', hd, (0, -0.06, 0.05), (0.2, 0.15, 0.24), m='#05060a/cloth', smooth=True, outline=0)          # the dark inside
    mirror(lambda s: part('ball', hd, (s * 0.05, -0.15, 0.08), (0.04, 0.02, 0.025), m='accent'))
    arms = []
    for s in (1, -1):
        a = r.add_joint('claw_' + ('l' if s > 0 else 'r'), 'torso', (s * 0.24, -0.05, 0.2))
        part('box', a, (0, -0.02, -0.18), (0.1, 0.1, 0.34), m=RV_SHROUD)
        for f in (-0.03, 0, 0.03):
            part('cone', a, (f, -0.04, -0.42), (0.02, 0.02, 0.14), rot=(180, 0, 0), m=RV_BONE, verts=4)
        arms.append(a)
    r.set_rest(claw_l=(-0.4, 0, 0), claw_r=(-0.4, 0, 0))
    float_moves(r, bob=0.07, lean=0.35)
    rake = {'claw_l': (-1.5, 0, -0.3), 'claw_r': (-1.5, 0, 0.3), 'torso': 0.35}
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.3, {'rots': {'claw_l': (-2.4, 0, 0), 'claw_r': (-2.4, 0, 0), 'torso': -0.15}, 'hips': (0, 0.05, 0.08)}),
        (0.48, {'rots': rake, 'hips': (0, -0.35, -0.05)}), (0.65, {'rots': rake, 'hips': (0, -0.35, -0.05)}), (1.0, {}),
    ])
    return r, {'scale': 3.0, 'target': 1.25}


def the_returned():
    r = big_rig()
    j = r.j
    PLATE = '#5a6070/metal'
    h = person(r, HEAVY, RV_SHROUD, RV_BONE, legs=RV_SHROUD, boot=PLATE, eyes='accent', head=1.1, fore=0.28)
    part('ball', h, (0, 0, 0.14), (0.23, 0.25, 0.27), m=RV_BONE, smooth=True)                              # skull helm
    mirror(lambda s: part('ball', h, (s * 0.05, -0.1, 0.15), (0.06, 0.04, 0.07), m='dark', outline=0))
    mirror(lambda s: part('ball', h, (s * 0.05, -0.118, 0.145), (0.028, 0.02, 0.028), m='accent'))
    mirror(lambda s: part('cone', h, (s * 0.13, 0.0, 0.3), (0.05, 0.05, 0.22), rot=(0, -25 * s, 0), m=RV_BONE, verts=6))   # horns
    t = j['torso']
    part('box', t, (0, -0.12, 0.4), (0.46, 0.08, 0.34), m=PLATE)
    for z in (0.32, 0.42, 0.52):
        part('box', t, (0, -0.165, z), (0.3, 0.01, 0.025), m='accent')                                       # glowing ribs through the plate
    mirror(lambda s: part('ball', j['shoulder_' + ('l' if s > 0 else 'r')], (s * 0.04, 0, 0.05), (0.27, 0.29, 0.2), m=PLATE, smooth=True))
    part('box', t, (0, 0.16, 0.2), (0.5, 0.05, 1.0), rot=(-6, 0, 0), m=RV_SHROUD)                           # tattered cape
    sw = r.add_joint('greatsword', 'elbow_r', (0, 0, -0.32))
    part('box', sw, (0, 0, 0.0), (0.05, 0.05, 0.2), m='dark')
    part('box', sw, (0, 0, -0.1), (0.24, 0.07, 0.05), m=PLATE)
    part('box', sw, (0, 0, -0.62), (0.1, 0.025, 0.95), m='#7a8090/metal')
    part('box', sw, (0, -0.016, -0.62), (0.02, 0.01, 0.85), m='accent')
    r.set_rest(shoulder_r=(-0.25, 0.15, 0), elbow_r=(-0.6, 0, 0))
    r.ik['l'] = ('greatsword', 0.3, (0.6, 0.3, -1.0))
    swing(r, two_hand=True, lunge=0.2)
    return r, {'scale': 3.0, 'target': 1.25}


# ================================================================ Rootwarden units: bark, moss and thorns
RW_BARK, RW_BARK2, RW_MOSS, RW_SUIT = '#3e3226/cloth', '#4f3f2c/cloth', '#2a4a30/cloth', '#18261e/cloth'


def staff(r, length=1.4, top='leaf'):
    st = r.add_joint('staff', 'elbow_r', (0, 0, -0.3))
    part('cyl', st, (0, 0, -0.1), (0.03, 0.03, length), rot=(0, 0, 0), m=RW_BARK2, verts=6)
    if top == 'leaf':
        part('gem', st, (0, 0, length / 2 - 0.05), (0.1, 0.06, 0.16), m='accent')
        rod(st, (0, 0, length / 2 - 0.15), (0.08, 0, length / 2 + 0.05), 0.014, m=RW_BARK2)
        part('gem', st, (0.08, 0, length / 2 + 0.06), (0.06, 0.04, 0.1), m='accent')
    return st


def thornkeeper():
    # a healer in a long moss robe, a crown of glowing blossoms and a flowering staff
    r = std_rig()
    j = r.j
    h = person(r, FEMALE, RW_MOSS, '#8d5a3c/cloth', legs=RW_BARK)
    long_hair(h, '#4a6a2e/cloth')
    part('ring', h, (0, 0.0, 0.25), (0.25, 0.27, 0.2), m=RW_BARK2, minor=0.08)
    for k in range(7):                                                                                       # the blossoms
        a = math.radians(-150 + 50 * k)
        part('ball', h, (0.14 * math.sin(a), -0.15 * math.cos(a), 0.28), (0.07, 0.07, 0.06), m='accent' if k % 2 == 0 else '#e8d8f0/cloth')
    part('frustum', j['hips'], (0, 0.02, -0.38), (0.42, 0.38, 0.78), m=RW_MOSS, verts=12)                     # the robe, to the ankles
    part('ring', j['hips'], (0, 0.02, -0.77), (0.42, 0.38, 0.2), m=RW_BARK2, minor=0.06, outline=0)
    t = j['torso']
    part('box', t, (0, 0.12, 0.2), (0.36, 0.05, 0.6), rot=(-8, 0, 0), m=RW_MOSS)
    belt(r, RW_BARK)
    staff(r, 1.5)
    part('ball', j['staff'], (0, 0, 0.78), (0.2, 0.2, 0.2), m='accent')                                       # a bloom at its head
    r.set_rest(shoulder_r=(-0.35, 0.15, 0), elbow_r=(-0.9, 0, 0))
    burst(r, (0, -0.3, 1.3), 0.25, ring=True)
    raise_ = {'shoulder_r': (-2.4, 0.1, 0), 'elbow_r': -0.3, 'shoulder_l': (-1.2, -0.2, 0), 'elbow_l': -0.5, 'head': -0.15}
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.35, {'rots': raise_}), (0.5, {'rots': raise_, 'fx': {'cast': 0.7}}), (0.7, {'rots': raise_, 'fx': {'cast': 1.2}}), (1.0, {}),
    ])
    return r, {'scale': 3.0, 'target': 1.25}


def grove_guard():
    r = big_rig()
    j = r.j
    h = person(r, HEAVY, RW_BARK, '#6e5a40/cloth', hair=RW_MOSS, legs=RW_BARK2, boot=RW_BARK2, fore=0.28)
    part('ball', h, (0, 0.03, 0.2), (0.215, 0.235, 0.16), m=RW_MOSS, smooth=True, outline=0.01)
    mirror(lambda s: part('box', h, (s * 0.085, -0.08, 0.1), (0.04, 0.04, 0.06), rot=(0, 0, 25 * s), m=RW_BARK2, bevel=0.01))
    t = j['torso']
    part('box', t, (0, -0.12, 0.42), (0.42, 0.08, 0.3), rot=(4, 0, 3), m=RW_BARK2)
    part('box', t, (0, -0.165, 0.42), (0.02, 0.01, 0.2), m='accent')
    mirror(lambda s: part('ball', j['shoulder_' + ('l' if s > 0 else 'r')], (s * 0.03, 0, 0.05), (0.24, 0.26, 0.18), m=RW_MOSS, smooth=True))
    sh = r.add_joint('shield', 'torso', (0.18, -0.32, 0.25))                                                 # a round slab of bark, in front
    part('cyl', sh, (0, 0, 0), (0.52, 0.52, 0.08), rot=(90, 0, -20), m=RW_BARK2, verts=12)
    part('ring', sh, (0, -0.045, 0), (0.56, 0.56, 0.56), rot=(90, 0, -20), m='accent', minor=0.04)
    part('ball', sh, (0, -0.05, 0), (0.12, 0.06, 0.12), m=RW_MOSS)
    r.set_rest(shoulder_l=(-0.5, -0.1, 0), elbow_l=(-1.1, 0, 0))
    r.lock = {'shoulder_l', 'elbow_l'}
    bash = {'shoulder_l': (-0.5, 0, 0), 'torso': (0.25, 0, 0.25), 'hip_l': -0.5, 'knee_l': 0.4, 'hip_r': 0.3}
    burst(r, (0, -0.2, 0.9), 0.5, ring=True)
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.3, {'rots': {'torso': (-0.1, 0, -0.2)}, 'hips': (0, 0.06, 0)}), (0.48, {'rots': bash, 'hips': (0, -0.25, -0.03), 'fx': {'cast': 0.6}}),
        (0.65, {'rots': bash, 'hips': (0, -0.25, -0.03), 'fx': {'cast': 1.0}}), (1.0, {}),
    ])
    return r, {'scale': 3.0, 'target': 1.25}


def briar_sower():
    # a planter with a wide hat and a tall wicker basket on her back, sprouts already growing out of it
    r = std_rig()
    j = r.j
    h = person(r, FEMALE, '#4a5a3a/cloth', '#b07c5c/cloth', legs=RW_SUIT)
    long_hair(h, '#8a4a20/cloth')
    part('cyl', h, (0, 0.0, 0.25), (0.42, 0.42, 0.02), m='#a08a50/cloth', verts=16)                        # a wide straw hat
    part('cone', h, (0, 0.0, 0.32), (0.2, 0.2, 0.16), m='#a08a50/cloth', verts=12)
    t = j['torso']
    mirror(lambda s: part('box', t, (s * 0.12, -0.11, 0.25), (0.09, 0.06, 0.1), m=RW_BARK))                  # seed pouches
    part('frustum', t, (0, 0.22, 0.42), (0.34, 0.26, 0.62), rot=(-8, 0, 0), m='#8a6a3a/cloth', verts=10)        # the basket
    for z in (0.22, 0.42, 0.62):
        part('ring', t, (0, 0.22 - z * 0.14 + 0.06, z), (0.33 - (z - 0.2) * 0.1, 0.25, 0.2), rot=(-8, 0, 0), m=RW_BARK2, minor=0.06, outline=0)
    for k, (x, y, hgt) in enumerate(((-0.08, 0.18, 0.3), (0.07, 0.25, 0.38), (0.0, 0.3, 0.24), (0.1, 0.16, 0.22))):   # sprouts
        part('cyl', t, (x, y, 0.72 + hgt / 2), (0.025, 0.025, hgt), m='#3a6a2a/cloth', verts=5)
        part('ball', t, (x, y, 0.72 + hgt), (0.11, 0.08, 0.07), m='#5a9a3a/cloth')
        if k % 2 == 0:
            part('ball', t, (x, y - 0.02, 0.74 + hgt), (0.05, 0.05, 0.05), m='accent')
    belt(r, RW_BARK)
    throw(r)
    return r, {'scale': 3.0, 'target': 1.25}


def rootbinder():
    # gaunt and stooped under great twig antlers, a bark mask, roots for fingers
    r = std_rig()
    j = r.j
    h = person(r, GAUNT, RW_SUIT, '#9a7050/cloth', legs=RW_BARK, eyes='accent')
    long_hair(h, '#1c2a18/cloth')
    part('ball', h, (0, -0.08, 0.12), (0.2, 0.12, 0.2), m=RW_BARK2, outline=0.008)                           # bark mask
    mirror(lambda s: part('ball', h, (s * 0.05, -0.14, 0.14), (0.035, 0.015, 0.025), m='accent'))
    for s in (1, -1):                                                                                        # great twig antlers
        rod(h, (s * 0.08, 0.0, 0.25), (s * 0.3, 0.05, 0.62), 0.024, m=RW_BARK2)
        rod(h, (s * 0.18, 0.02, 0.42), (s * 0.4, 0.0, 0.48), 0.018, m=RW_BARK2)
        rod(h, (s * 0.25, 0.04, 0.53), (s * 0.2, 0.12, 0.75), 0.016, m=RW_BARK2)
        for tip in ((s * 0.3, 0.05, 0.63), (s * 0.41, 0.0, 0.49), (s * 0.2, 0.12, 0.76)):
            part('gem', h, tip, (0.05, 0.03, 0.07), m='accent')
    for tag in ('l', 'r'):                                                                                   # roots up the arms, root claws
        for k in range(3):
            part('ring', j['elbow_' + tag], (0, 0, -0.04 - 0.08 * k), (0.11, 0.11, 0.11), rot=(10 * k, 0, 0), m=RW_BARK2, minor=0.25)
        for k in (-1, 0, 1):
            part('cone', j['elbow_' + tag], (0.035 * k, 0, -0.36), (0.035, 0.035, 0.2), rot=(180, 12 * k, 0), m=RW_BARK2, verts=4)
    t = j['torso']
    part('box', t, (0, 0.12, 0.05), (0.36, 0.05, 0.85), rot=(-8, 0, 0), m=RW_MOSS)
    for k in range(4):                                                                                       # roots trailing on the ground
        a = math.radians(150 + 20 * k)
        rod(j['root'], (0.12 * math.cos(a), 0.12 * math.sin(a) + 0.15, 0.02), (0.45 * math.cos(a), 0.45 * math.sin(a) + 0.15, 0.0), 0.022, m=RW_BARK2)
    r.set_rest(torso=0.25, head=-0.15, shoulder_l=(-0.25, -0.1, 0), shoulder_r=(-0.25, 0.1, 0))
    spikes = [part('cone', j['root'], (0.25 * math.cos(a), -0.9 + 0.25 * math.sin(a), 0.0), (0.07, 0.07, 0.45), m=RW_BARK2, verts=5, base=True)
              for a in [TAU * i / 5 for i in range(5)]]
    r.fx['cast'] = spikes + [part('ring', j['root'], (0, -0.9, 0.03), (0.7, 0.7, 0.7), m='accent', minor=0.05)]
    pose = {'shoulder_r': (-1.0, 0, 0.3), 'shoulder_l': (-1.0, 0, -0.3), 'elbow_r': -0.2, 'elbow_l': -0.2, 'torso': 0.25, 'head': -0.2,
            'hip_l': -0.3, 'knee_l': 0.3}
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.3, {'rots': {'shoulder_r': (-2.2, 0, 0.3), 'shoulder_l': (-2.2, 0, -0.3), 'torso': -0.1}}),
        (0.48, {'rots': pose, 'fx': {'cast': 0.7}}), (0.65, {'rots': pose, 'fx': {'cast': 1.15}}), (1.0, {}),
    ])
    return r, {'scale': 3.0, 'target': 1.25}


def elder_warden():
    r = Rig(hip_height=1.0, shoulder_x=0.44, shoulder_z=0.66, hip_x=0.18, thigh=0.46, upper_arm=0.42, neck_z=0.78)
    j = r.j
    h = person(r, dict(HEAVY, chest=(0.24, 0.18), waist=(0.2, 0.16), uarm=(0.1, 0.1), farm=(0.09, 0.085), hand=(0.09, 0.05),
                       thigh=(0.12, 0.12), calf=(0.1, 0.1)),
               RW_BARK, RW_BARK2, hair=RW_MOSS, legs=RW_BARK2, boot=RW_BARK, eyes='accent', head=1.2, fore=0.36)
    part('ball', h, (0, 0.05, 0.26), (0.3, 0.3, 0.22), m=RW_MOSS, smooth=True, outline=0.01)                   # mossy crown
    for s in (1, -1):                                                                                       # branching antlers
        rod(h, (s * 0.1, 0.0, 0.3), (s * 0.32, 0.05, 0.7), 0.03, m=RW_BARK2)
        rod(h, (s * 0.22, 0.03, 0.5), (s * 0.42, 0.0, 0.58), 0.02, m=RW_BARK2)
        for tip in ((s * 0.32, 0.05, 0.71), (s * 0.43, 0.0, 0.59)):
            part('gem', h, tip, (0.08, 0.04, 0.11), m='accent')
    t = j['torso']
    for z in (0.25, 0.45):
        part('box', t, (0, -0.15, z), (0.44, 0.08, 0.16), rot=(0, 0, 4 if z > 0.3 else -5), m=RW_BARK)
    part('gem', t, (0, -0.2, 0.36), (0.12, 0.06, 0.14), m='accent')                                         # a glowing heartwood knot
    mirror(lambda s: part('ball', j['shoulder_' + ('l' if s > 0 else 'r')], (s * 0.04, 0, 0.05), (0.3, 0.3, 0.22), m=RW_MOSS, smooth=True))
    part('box', t, (0, 0.17, 0.3), (0.5, 0.1, 0.6), m=RW_BARK)
    r.set_rest(torso=0.12, head=-0.12, shoulder_l=(-0.15, -0.12, 0), shoulder_r=(-0.15, 0.12, 0), elbow_l=(-0.25, 0, 0), elbow_r=(-0.25, 0, 0))
    swing(r, two_hand=True, lunge=0.12)
    return r, {'scale': 3.0, 'target': 1.25}


def sprout():
    r = flier(0.0)
    t = r.j['torso']
    part('cone', t, (0, 0, 0.12), (0.5, 0.5, 0.24), m=RW_BARK, verts=8, base=True)                            # root mound
    part('ball', t, (0, 0, 0.45), (0.36, 0.36, 0.42), m=RW_MOSS, smooth=True)                                # the bulb
    for k in range(8):
        a = TAU * k / 8
        part('cone', t, (0.16 * math.cos(a), 0.16 * math.sin(a), 0.45 + 0.1 * math.sin(3 * a)), (0.04, 0.04, 0.2),
             rot=(90, 0, math.degrees(a) - 90), m=RW_BARK2, verts=4)
    hd = r.add_joint('pod', 'torso', (0, -0.05, 0.7))
    part('ball', hd, (0, 0, 0), (0.24, 0.24, 0.2), m=RW_MOSS, smooth=True)
    part('cyl', hd, (0, -0.12, 0), (0.08, 0.08, 0.06), rot=(90, 0, 0), m='accent', verts=8)                  # the spitting mouth
    static_moves(r)
    burst(r, (0, -0.7, 0.75), 0.1, ring=False)
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.3, {'rots': {'pod': -0.3}}), (0.45, {'rots': {'pod': 0.25}, 'fx': {'cast': 1.0}}), (0.6, {'rots': {'pod': 0.25}, 'fx': {'cast': 1.3}}), (1.0, {}),
    ])
    return r, {'scale': 3.0, 'target': 1.25}


# ================================================================ Swarmkeeper units: drones and the hive
SW_CARA, SW_CARA2, SW_SUIT, SW_CHITIN = '#2e4052/metal', '#41586f/metal', '#19222d/cloth', '#55667a/metal'


def drone_handler():
    from characters import drone
    r = std_rig()
    j = r.j
    h = person(r, LITHE, SW_SUIT, '#7a4e34/cloth', legs=SW_SUIT)
    short_hair(h, '#151212/cloth')
    part('cyl', h, (0, -0.105, 0.15), (0.21, 0.05, 0.065), rot=(0, 90, 0), m='dark', verts=6, outline=0.008)    # hex visor
    part('box', h, (0, -0.132, 0.155), (0.15, 0.01, 0.02), m='accent')
    t = j['torso']
    part('cyl', t, (0, -0.12, 0.38), (0.22, 0.22, 0.05), rot=(90, 30, 0), m=SW_CARA2, verts=6)
    part('cyl', t, (0, -0.148, 0.38), (0.09, 0.09, 0.02), rot=(90, 30, 0), m='accent', verts=6)
    part('box', t, (0, 0.17, 0.36), (0.3, 0.12, 0.36), m=SW_CARA)
    belt(r, SW_CARA)
    part('box', j['elbow_r'], (0, 0, -0.15), (0.11, 0.11, 0.18), m=SW_CARA2)                                  # control gauntlet
    part('box', j['elbow_r'], (0.057, 0, -0.15), (0.01, 0.04, 0.12), m='accent')
    sw = r.add_joint('swarm', 'hips', (0, 0, 0.6))
    rest = {}
    for k, deg in enumerate((60, 240)):
        a = math.radians(deg)
        loc = (0.5 * math.cos(a), 0.5 * math.sin(a), 0.15 * k)
        d = r.add_joint(f'drone{k}', 'swarm', loc, rest_loc=True)
        d.scale = (0.8, 0.8, 0.8)
        drone(d, loc, SW_CHITIN)
        rest[k] = loc
    r.tick.append(spin('swarm', 1, only=('idle', 'move', 'hit')))
    r.fx['zap'] = [part('ball', sw, (0, -1.1, 0.1), (0.2, 0.2, 0.2), m='accent'),
                   part('ring', sw, (0, -1.1, 0.1), (0.4, 0.4, 0.4), rot=(90, 0, 0), m='accent', minor=0.05)]
    point = {'shoulder_r': (-1.3, 0, 0.2), 'elbow_r': 0.4, 'torso': (0, 0, -0.2)}
    out = {'drone0': (0.12, -1.0, 0.1), 'drone1': (-0.12, -0.95, 0.25)}
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.2, {'rots': point}), (0.42, {'rots': point, 'locs': out}), (0.5, {'rots': point, 'locs': out, 'fx': {'zap': 1.0}}),
        (0.65, {'rots': point, 'locs': out, 'fx': {'zap': 0.7}}), (1.0, {}),
    ])
    return r, {'scale': 3.0, 'target': 1.25}


def plague_drone():
    r = flier(1.0)
    t = r.j['torso']
    part('ball', t, (0, 0.05, 0), (0.46, 0.52, 0.4), m='#3d4a2e/cloth', smooth=True, outline=0.012)           # bloated sac
    for a in (20, 110, 200, 290):
        x, y = math.cos(math.radians(a)), math.sin(math.radians(a))
        part('ball', t, (0.2 * x, 0.05 + 0.22 * y, 0.12), (0.12, 0.12, 0.1), m='accent')                       # glowing spore pods
    part('cyl', t, (0, 0.05, 0.22), (0.22, 0.22, 0.06), m=SW_CARA2, verts=6)                                   # mechanical collar
    for s in (1, -1):                                                                                          # rotor arms
        for y in (-0.15, 0.25):
            rod(t, (0, y, 0.2), (s * 0.45, y, 0.3), 0.02, m=SW_CARA)
            part('cyl', t, (s * 0.45, y, 0.33), (0.2, 0.2, 0.01), m='#9fb4a8/cloth', verts=10, outline=0)
    part('cone', t, (0, -0.15, -0.28), (0.08, 0.08, 0.2), rot=(160, 0, 0), m=SW_CARA, verts=6)                  # sprayer
    float_moves(r, bob=0.06, lean=0.2, roll=0.05)
    burst(r, (0, -0.95, 0.65), 0.35)
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.3, {'rots': {'torso': -0.15}, 'hips': (0, 0.05, 0.05)}), (0.45, {'rots': {'torso': 0.3}, 'fx': {'cast': 0.6}}),
        (0.65, {'rots': {'torso': 0.3}, 'fx': {'cast': 1.2}}), (1.0, {}),
    ])
    return r, {'scale': 3.0, 'target': 1.25}


def hive_node():
    r = flier(0.0)
    t = r.j['torso']
    part('cyl', t, (0, 0, 0.1), (0.6, 0.6, 0.2), m=SW_CARA, verts=6)                                           # hex base
    part('cyl', t, (0, 0, 0.6), (0.34, 0.34, 0.9), m=SW_CARA2, verts=6)                                         # the pylon
    for z in (0.35, 0.6, 0.85):                                                                                # honeycomb lights
        for a in (0, 120, 240):
            x, y = math.cos(math.radians(a + 30)), math.sin(math.radians(a + 30))
            part('cyl', t, (0.15 * x, 0.15 * y, z), (0.08, 0.08, 0.02), rot=(90, 0, a + 120), m='accent', verts=6)
    part('cone', t, (0, 0, 1.15), (0.24, 0.24, 0.22), m=SW_CARA, verts=6)
    o = r.add_joint('orbit', 'torso', (0, 0, 1.3))
    for k in range(3):
        a = TAU * k / 3
        part('cyl', o, (0.32 * math.cos(a), 0.32 * math.sin(a), 0), (0.1, 0.1, 0.03), m='accent', verts=6)
    r.tick.append(spin('orbit', 1))
    static_moves(r)
    r.fx['pulse'] = [part('ring', r.j['root'], (0, 0, 0.05), (1.4, 1.4, 1.4), m='accent', minor=0.03, verts=6, poly=True)]
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.3, {'fx': {'pulse': 0.5}}), (0.55, {'fx': {'pulse': 1.0}}), (0.8, {'fx': {'pulse': 1.4}}), (1.0, {}),
    ])
    return r, {'scale': 3.0, 'target': 1.25}


def swarm_queen():
    r = flier(1.0)
    t = r.j['torso']
    Q, Q2 = '#2b3a2a/metal', '#4a6648/metal'
    part('ball', t, (0, 0.38, -0.05), (0.42, 0.66, 0.38), rot=(-15, 0, 0), m=Q, smooth=True, outline=0.012)       # abdomen
    for k in range(3):
        part('ring', t, (0, 0.25 + 0.15 * k, -0.02 - 0.03 * k), (0.42 - 0.04 * k, 0.4 - 0.04 * k, 0.3), rot=(75, 0, 0), m='accent', minor=0.06)
    part('ball', t, (0, -0.05, 0.08), (0.34, 0.36, 0.32), m=Q2, smooth=True, outline=0.012)                        # thorax
    hd = r.add_joint('qh', 'torso', (0, -0.3, 0.16))
    part('ball', hd, (0, 0, 0), (0.24, 0.24, 0.22), m=Q, smooth=True, outline=0.01)
    mirror(lambda s: part('ball', hd, (s * 0.08, -0.08, 0.04), (0.09, 0.06, 0.08), m='accent'))                   # compound eyes
    mirror(lambda s: rod(hd, (s * 0.05, -0.06, 0.1), (s * 0.16, -0.22, 0.35), 0.01, m=Q2))                       # antennae
    mirror(lambda s: part('cone', hd, (s * 0.06, -0.15, -0.08), (0.03, 0.03, 0.1), rot=(120, 0, s * 20), m=Q2, verts=4))  # mandibles
    wings = []
    for s in (1, -1):
        w = r.add_joint('wing_' + ('l' if s > 0 else 'r'), 'torso', (s * 0.12, 0.05, 0.25))
        part('box', w, (s * 0.38, 0.12, 0.05), (0.7, 0.28, 0.01), rot=(0, s * -10, s * -15), m='#9fb4a8/cloth', bevel=0, outline=0.004)
        part('box', w, (s * 0.38, 0.12, 0.06), (0.6, 0.02, 0.012), rot=(0, s * -10, s * -15), m='accent', bevel=0)
        wings.append(w)
    for s in (1, -1):                                                                                             # dangling legs
        for y in (-0.1, 0.05):
            rod(t, (s * 0.12, y, -0.05), (s * 0.24, y - 0.05, -0.35), 0.015, m=Q2)

    def flap(rig):
        k = 0.5 * math.sin(TAU * 4 * rig.phase)
        rig.j['wing_l'].rotation_euler[1] = -k
        rig.j['wing_r'].rotation_euler[1] = k
    r.tick.append(flap)
    float_moves(r, bob=0.06, lean=0.25)
    burst(r, (0, -1.1, 0.7), 0.4)
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.3, {'rots': {'torso': -0.25}, 'hips': (0, 0.08, 0.1)}), (0.45, {'rots': {'torso': 0.25}, 'fx': {'cast': 0.7}}),
        (0.65, {'rots': {'torso': 0.25}, 'fx': {'cast': 1.25}}), (1.0, {}),
    ])
    return r, {'scale': 3.0, 'target': 1.25}


# ================================================================ Aeronaut units: things that fly
AE_SUIT, AE_HULL, AE_DARK, AE_SCARF = '#3a4a63/cloth', '#8996a8/metal', '#1c222c/metal', '#5a2c2a/cloth'


def wing_craft(t, span=1.2, length=0.9, hull=AE_HULL, cockpit=True):
    """A small craft along -Y: fuselage, swept wings, tail fins, an engine glow at the back."""
    part('cone', t, (0, -length * 0.5, 0), (0.16, 0.16, length * 0.5), rot=(90, 0, 0), m=hull, verts=8)             # nose
    part('cyl', t, (0, 0.05, 0), (0.17, 0.17, length * 0.6), rot=(90, 0, 0), m=hull, verts=8)
    mirror(lambda s: part('box', t, (s * span * 0.28, 0.1, -0.02), (span * 0.5, 0.36, 0.035), rot=(0, s * -6, s * -18), m=hull))
    mirror(lambda s: part('box', t, (s * span * 0.42, 0.18, -0.01), (span * 0.16, 0.05, 0.04), rot=(0, s * -6, s * -18), m='accent'))
    mirror(lambda s: part('box', t, (s * 0.12, length * 0.38, 0.12), (0.03, 0.2, 0.2), rot=(-20, s * 20, 0), m=hull))
    part('cyl', t, (0, length * 0.36, 0), (0.12, 0.12, 0.06), rot=(90, 0, 0), m='accent', verts=8)                # engine
    if cockpit:
        part('ball', t, (0, -0.12, 0.1), (0.16, 0.26, 0.12), m='#26405a/metal', smooth=True, outline=0.008)


def glider():
    r = flier(1.1)
    t = r.j['torso']
    wing_craft(t, span=1.3, length=0.8, cockpit=False)
    part('box', t, (0, -0.1, 0.1), (0.1, 0.2, 0.06), m=AE_DARK)
    part('ball', t, (0, -0.2, 0.12), (0.05, 0.03, 0.03), m='accent')
    r.fx['flash'] = [part('ball', t, (s * 0.2, -0.6, -0.04), (0.1, 0.2, 0.1), m='accent') for s in (1, -1)]
    float_moves(r, bob=0.06, lean=0.25, roll=0.12)
    flier_attack(r, lunge=0.35, dip=0.3)
    return r, {'scale': 3.0, 'target': 1.25}


def ace():
    # a dark, long-nosed delta jet with twin tails: bigger and meaner than the Glider
    r = flier(1.15)
    t = r.j['torso']
    HULL = '#3a4250/metal'
    part('cone', t, (0, -0.72, 0), (0.18, 0.18, 0.6), rot=(90, 0, 0), m=HULL, verts=8)                        # long nose
    part('cyl', t, (0, 0.0, 0), (0.22, 0.22, 0.9), rot=(90, 0, 0), m=HULL, verts=8)
    mirror(lambda s: part('box', t, (s * 0.32, 0.12, -0.02), (0.6, 0.55, 0.035), rot=(0, s * -4, s * -32), m=HULL))      # delta wings
    mirror(lambda s: part('box', t, (s * 0.5, 0.26, 0.0), (0.26, 0.06, 0.045), rot=(0, s * -4, s * -32), m='accent'))
    mirror(lambda s: part('box', t, (s * 0.16, -0.42, 0.0), (0.24, 0.12, 0.03), rot=(0, 0, s * -20), m=HULL))           # canards
    mirror(lambda s: part('box', t, (s * 0.14, 0.38, 0.2), (0.03, 0.28, 0.34), rot=(-25, s * 14, 0), m=HULL))           # twin tails
    mirror(lambda s: part('box', t, (s * 0.15, 0.45, 0.33), (0.035, 0.1, 0.06), rot=(-25, s * 14, 0), m='accent'))
    mirror(lambda s: part('cyl', t, (s * 0.08, 0.47, 0), (0.12, 0.12, 0.06), rot=(90, 0, 0), m='accent', verts=8))     # twin engines
    part('ball', t, (0, -0.22, 0.12), (0.16, 0.34, 0.12), m='#7a2e2e/metal', smooth=True, outline=0.008)               # a red canopy
    r.fx['flash'] = [part('ball', t, (s * 0.25, -0.72, -0.02), (0.08, 0.22, 0.08), m='accent') for s in (1, -1)]
    float_moves(r, bob=0.05, lean=0.3, roll=0.15)
    r.attack = lambda rig, t: keyed(rig, t, [                                           # a strafing pass ending in a roll
        (0.0, {}), (0.25, {'rots': {'torso': 0.25}, 'hips': (0, -0.3, -0.05), 'fx': {'flash': 1.0}}),
        (0.45, {'rots': {'torso': (0.2, 1.6, 0)}, 'hips': (0, -0.4, 0.05), 'fx': {'flash': 0.7}}),
        (0.7, {'rots': {'torso': (0.1, 3.2, 0)}, 'hips': (0, -0.2, 0.08)}), (1.0, {'rots': {'torso': (0, 6.28, 0)}}),
    ])
    return r, {'scale': 3.0, 'target': 1.25}


def skiff_pilot():
    r = std_rig()
    j = r.j
    r.ground = False
    r.lift = 0.2
    h = person(r, FEMALE, AE_SUIT, '#c8956f/cloth', legs=AE_SUIT)
    long_hair(h, '#8a3a1e/cloth')
    part('box', h, (0, -0.06, 0.255), (0.2, 0.08, 0.04), m=AE_DARK, outline=0.008)                            # goggles up
    mirror(lambda s: part('ball', h, (s * 0.05, -0.1, 0.255), (0.035, 0.015, 0.03), m='accent'))
    part('ring', j['torso'], (0, 0, 0.55), (0.22, 0.2, 0.18), m=AE_SCARF, minor=0.22)
    belt(r, '#4a3426/cloth')
    sk = r.add_joint('skiff', 'root', (0, 0, 0.1))                                                            # the hover skiff under her
    part('box', sk, (0, -0.05, 0), (0.42, 0.9, 0.06), m=AE_HULL)
    part('cone', sk, (0, -0.55, 0), (0.21, 0.2, 0.2), rot=(90, 0, 0), m=AE_HULL, verts=4)
    part('box', sk, (0, -0.05, -0.04), (0.3, 0.6, 0.01), m='accent')
    mirror(lambda s: part('cyl', sk, (s * 0.16, 0.38, 0.03), (0.07, 0.07, 0.12), rot=(90, 0, 0), m=AE_DARK, verts=8))
    pistol = r.add_joint('pistol', 'elbow_r', (0, 0, -0.3))
    part('box', pistol, (0, 0.02, 0), (0.04, 0.06, 0.08), m='dark')
    part('box', pistol, (0, -0.04, -0.1), (0.05, 0.07, 0.2), m=AE_HULL)
    r.fx['flash'] = _flash(pistol, (0, -0.04, -0.22))
    r.set_rest(hip_l=-0.2, knee_l=0.3, hip_r=0.2, knee_r=0.3, torso=(0.05, 0, -0.4), shoulder_l=(-0.3, -0.5, 0))

    def ride(rig, t, lean=0.0):
        rig.pose({'torso': (lean, 0, 0)}, hips=(0, 0, 0.04 * math.sin(TAU * t)))
        rig.j['skiff'].location = (0, 0, 0.1 + 0.04 * math.sin(TAU * t))
    r.overrides['idle'] = lambda rig, t: ride(rig, t)
    r.overrides['move'] = lambda rig, t: ride(rig, t, 0.15)
    aim = {'shoulder_r': (-1.5, 0, 0.3), 'elbow_r': 0.0, 'head': (0, 0, 0.3)}
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.25, {'rots': aim}), (0.35, {'rots': aim, 'fx': {'flash': 1.0}}), (0.5, {'rots': dict(aim, shoulder_r=(-1.3, 0, 0.3))}),
        (0.6, {'rots': aim, 'fx': {'flash': 1.0}}), (0.8, {'rots': aim}), (1.0, {}),
    ])
    return r, {'scale': 3.0, 'target': 1.25}


def storm_lancer():
    r = std_rig()
    j = r.j
    r.ground, r.lift = False, 0.22
    h = person(r, LITHE, AE_SUIT, '#9a6e52/cloth', legs=AE_SUIT)
    part('ball', h, (0, 0.02, 0.16), (0.24, 0.26, 0.26), m=AE_HULL, smooth=True, outline=0.01)                 # flight helmet
    visor(h, z=0.14)
    t = j['torso']
    part('box', t, (0, 0.2, 0.38), (0.34, 0.14, 0.4), m=AE_DARK)                                               # jetpack
    mirror(lambda s: part('cyl', t, (s * 0.12, 0.24, 0.12), (0.08, 0.08, 0.2), m=AE_HULL, verts=8))
    flames = [part('cone', t, (s * 0.12, 0.24, -0.07), (0.07, 0.07, 0.22), rot=(180, 0, 0), m='accent', verts=8) for s in (1, -1)]
    belt(r, '#4a3426/cloth')
    ln = r.add_joint('lance', 'elbow_r', (0, 0, -0.3))
    part('cyl', ln, (0, 0, -0.2), (0.025, 0.025, 1.0), m=AE_HULL, verts=6)
    part('cone', ln, (0, 0, -0.78), (0.05, 0.05, 0.22), rot=(180, 0, 0), m='accent', verts=6)
    r.fx['arc'] = [part('cyl', ln, (0, 0, -1.1), (0.03, 0.03, 0.5), m='accent', verts=5), part('ball', ln, (0, 0, -1.35), (0.18, 0.18, 0.18), m='accent')]
    from kit import hover as _hover, glide as _glide
    r.overrides['idle'] = lambda rig, t: _hover(rig, t)
    r.overrides['move'] = lambda rig, t: _glide(rig, t)
    r.set_rest(shoulder_r=(-0.4, 0.1, 0), elbow_r=(-0.6, 0, 0))
    _ = flames
    thrust = {'shoulder_r': (-1.5, 0, 0.1), 'elbow_r': 0.0, 'torso': (0.3, 0, -0.2), 'hip_l': 0.3, 'hip_r': 0.5, 'knee_l': 0.3, 'knee_r': 0.5}
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.3, {'rots': {'shoulder_r': (0.2, 0, 0), 'elbow_r': -1.2, 'torso': -0.1}, 'hips': (0, 0.06, 0.06)}),
        (0.48, {'rots': thrust, 'hips': (0, -0.35, 0), 'fx': {'arc': 1.0}}), (0.65, {'rots': thrust, 'hips': (0, -0.35, 0), 'fx': {'arc': 0.8}}), (1.0, {}),
    ])
    return r, {'scale': 3.0, 'target': 1.25}


def gunship():
    r = flier(1.2)
    t = r.j['torso']
    part('box', t, (0, 0, 0), (0.5, 1.0, 0.36), m=AE_HULL)                                                     # hull
    part('cone', t, (0, -0.62, -0.02), (0.25, 0.18, 0.26), rot=(90, 0, 0), m=AE_HULL, verts=4)
    part('box', t, (0, -0.4, 0.12), (0.34, 0.22, 0.12), m='#26405a/metal')                                      # canopy
    part('box', t, (0, 0.5, 0.15), (0.12, 0.4, 0.3), m=AE_HULL)                                                 # tail
    for s in (1, -1):
        rod(t, (s * 0.25, 0.05, 0.05), (s * 0.6, 0.05, 0.1), 0.03, m=AE_DARK)
        part('box', t, (s * 0.62, 0.05, -0.05), (0.16, 0.42, 0.16), m=AE_DARK)                                  # missile pods
        for y in (-0.08, 0.08):
            part('cyl', t, (s * 0.62, -0.17, -0.05 + y * 0.6), (0.04, 0.04, 0.02), rot=(90, 0, 0), m='accent', verts=6)
        rot = r.add_joint('rotor_' + ('l' if s > 0 else 'r'), 'torso', (s * 0.62, 0.05, 0.12))
        part('cyl', rot, (0, 0, 0), (0.08, 0.08, 0.06), m=AE_DARK, verts=8)
        for a in (0, 90):
            part('box', rot, (0, 0, 0.04), (0.9, 0.06, 0.01), rot=(0, 0, a), m='#2a3240/metal', bevel=0, outline=0.004)
        r.tick.append(spin('rotor_' + ('l' if s > 0 else 'r'), 3 * s))
    part('box', t, (0, -0.505, -0.02), (0.3, 0.02, 0.04), m='accent')
    r.fx['flash'] = [part('cone', t, (s * 0.62, -0.5, -0.05), (0.07, 0.07, 0.3), rot=(90, 0, 0), m='accent', verts=6) for s in (1, -1)]
    float_moves(r, bob=0.05, lean=0.2)
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.25, {'rots': {'torso': 0.15}}), (0.35, {'rots': {'torso': 0.15}, 'fx': {'flash': 1.0}}),
        (0.45, {'rots': {'torso': 0.05}, 'hips': (0, 0.06, 0)}), (0.55, {'rots': {'torso': 0.15}, 'fx': {'flash': 1.2}}),
        (0.7, {'rots': {'torso': 0.05}, 'hips': (0, 0.06, 0)}), (1.0, {}),
    ])
    return r, {'scale': 3.0, 'target': 1.25}


def drone_carrier():
    r = flier(1.15)
    t = r.j['torso']
    part('box', t, (0, 0, 0), (0.8, 1.2, 0.34), m=AE_HULL)                                                     # flat hull
    part('box', t, (0, -0.1, 0.19), (0.7, 0.9, 0.04), m=AE_DARK)                                                # flight deck
    for y in (-0.4, -0.1, 0.2):
        part('box', t, (0, y, 0.215), (0.5, 0.03, 0.01), m='accent', bevel=0)
    part('box', t, (0.28, 0.35, 0.36), (0.18, 0.3, 0.3), m=AE_HULL)                                             # bridge
    part('box', t, (0.28, 0.2, 0.42), (0.14, 0.02, 0.06), m='accent')
    part('box', t, (0, -0.605, 0), (0.5, 0.02, 0.16), m='#26405a/metal')                                        # hangar mouth
    mirror(lambda s: part('cyl', t, (s * 0.3, 0.62, -0.02), (0.12, 0.12, 0.1), rot=(90, 0, 0), m='accent', verts=8))   # engines
    launched = r.add_joint('launched', 'torso', (0, -0.3, 0.3), rest_loc=True)
    part('gem', launched, (0, 0, 0), (0.14, 0.18, 0.08), m=AE_HULL, outline=0.008)
    part('ring', launched, (0, 0, 0.03), (0.26, 0.26, 0.26), m='accent', minor=0.05)
    r.fx['new'] = list(launched.children)
    float_moves(r, bob=0.04, lean=0.15)
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.3, {'fx': {'new': 1.0}}), (0.55, {'locs': {'launched': (0.1, -0.8, 0.45)}, 'fx': {'new': 1.0}}),
        (0.8, {'locs': {'launched': (0.15, -1.2, 0.35)}, 'fx': {'new': 1.0}}), (1.0, {}),
    ])
    return r, {'scale': 3.0, 'target': 1.25}


def drone_unit():
    r = flier(1.0)
    t = r.j['torso']
    part('box', t, (0, 0, 0), (0.24, 0.3, 0.1), m=AE_HULL)
    part('ball', t, (0, -0.15, -0.02), (0.08, 0.06, 0.06), m='accent')
    for s in (1, -1):
        for y in (-0.18, 0.18):
            rod(t, (0, 0, 0), (s * 0.28, y, 0.03), 0.015, m=AE_DARK)
            ro = r.add_joint(f'rot{s}{y}', 'torso', (s * 0.28, y, 0.06))
            part('box', ro, (0, 0, 0), (0.3, 0.03, 0.006), m='#2a3240/metal', bevel=0, outline=0.003)
            part('ring', ro, (0, 0, 0), (0.32, 0.32, 0.32), m='accent', minor=0.03)
            r.tick.append(spin(f'rot{s}{y}', 4))
    r.fx['flash'] = [part('ball', t, (0, -0.3, -0.04), (0.08, 0.16, 0.08), m='accent')]
    float_moves(r, bob=0.05, lean=0.25, roll=0.08)
    flier_attack(r, lunge=0.2, dip=0.2)
    return r, {'scale': 3.0, 'target': 1.25}


# ---------------------------------------------------------------- Siege-only enemies (resources/game/siege.json): they are not in the shop


def field_medic():
    # a combat medic in a teal smock: a cap with a lamp, a heavy medical pack and a glowing injector wand held out to the wounded
    r = std_rig()
    j = r.j
    SMOCK, PACK = '#2f6f78/cloth', '#d8dde2/cloth'
    h = person(r, LITHE, SMOCK, '#8d5a3c/cloth', legs='#27474d/cloth')
    short_hair(h, '#2a1d16/cloth')
    part('cyl', h, (0, 0.0, 0.23), (0.34, 0.34, 0.05), m=PACK, verts=14)                                       # the cap
    part('ball', h, (0, -0.11, 0.2), (0.06, 0.05, 0.05), m='accent')                                          # its lamp
    belt(r, '#3a3530/cloth')
    t = j['torso']
    part('box', t, (0, 0.17, 0.34), (0.4, 0.22, 0.46), m=PACK, outline=0.012)                                 # the pack
    part('box', t, (0, 0.285, 0.36), (0.22, 0.02, 0.06), m='accent')                                           # a cross on it
    part('box', t, (0, 0.285, 0.36), (0.06, 0.02, 0.22), m='accent')
    bracers(r, 0.09, 0.16, '#27474d/cloth')
    w = r.add_joint('wand', 'elbow_r', (0, 0, -0.28))
    part('cyl', w, (0, 0, -0.16), (0.03, 0.03, 0.36), m='#4b4f57/metal', verts=6)
    part('ball', w, (0, 0, -0.36), (0.07, 0.07, 0.07), m='accent')
    cast(r, both=False, at=(0, -0.95, 0.85), size=0.3)
    return r, {'scale': 3.0, 'target': 1.25}


def standard_bearer():
    # a veteran in dented plate carrying a tall war banner: the colour of the side, a rallying horn at the belt
    r = big_rig()
    j = r.j
    PLATE, CLOTH = '#5c6068/metal', '#5a1f27/cloth'
    h = person(r, HEAVY, '#2c2f36/cloth', '#8d5a3c/cloth', boot='#2a2e35/cloth', fore=0.27)
    short_hair(h, '#cfcfcf/cloth')
    part('ball', h, (0, 0.03, 0.2), (0.225, 0.24, 0.17), m=PLATE, smooth=True, outline=0.01)                    # an open helm
    part('box', h, (0, -0.13, 0.22), (0.05, 0.05, 0.16), m=PLATE)
    t = j['torso']
    part('box', t, (0, -0.12, 0.4), (0.44, 0.09, 0.32), m=PLATE)
    part('box', t, (0, -0.17, 0.4), (0.22, 0.01, 0.04), m='accent')
    part('box', t, (0, 0.04, 0.5), (0.5, 0.5, 0.05), rot=(0, 0, 0), m=CLOTH)                                    # a cloak
    mirror(lambda s: part('ball', j['shoulder_' + ('l' if s > 0 else 'r')], (s * 0.03, 0, 0.04), (0.23, 0.25, 0.17), m=PLATE, smooth=True))
    belt(r, '#3a3530/cloth', 0.3)
    st = r.add_joint('banner', 'torso', (0, 0.3, 0.1))                                                       # a pole worn on the back, so it stays upright
    part('cyl', st, (0, 0, 0.95), (0.03, 0.03, 1.9), m='#3c3028/cloth', verts=6)
    part('box', st, (0.0, -0.2, 1.55), (0.02, 0.38, 0.55), m=CLOTH)                                          # the banner, hanging towards the front
    part('box', st, (0.0, -0.2, 1.55), (0.025, 0.18, 0.22), m='accent')
    part('ball', st, (0, 0, 1.92), (0.06, 0.06, 0.08), m=PLATE)
    cast(r, both=False, overhead=True, at=(0, -0.95, 0.85), size=0.28)
    return r, {'scale': 3.0, 'target': 1.25}


TIMBER, TIMBER_D, IRON = '#6b4f38/cloth', '#3f2e22/cloth', '#4b4f57/metal'


def siege_tower():
    # a wheeled timber tower plated in iron, with a hinged ramp at the front that drops across a wall
    r = flier(0.3)
    j = r.j
    t = j['torso']
    mirror(lambda s: part('cyl', t, (s * 0.5, -0.3, -0.04), (0.34, 0.34, 0.1), rot=(0, 90, 0), m=TIMBER_D, verts=12))   # wheels
    mirror(lambda s: part('cyl', t, (s * 0.5, 0.3, -0.04), (0.34, 0.34, 0.1), rot=(0, 90, 0), m=TIMBER_D, verts=12))
    mirror(lambda s: part('cyl', t, (s * 0.56, -0.3, -0.04), (0.1, 0.1, 0.04), rot=(0, 90, 0), m=IRON, verts=8))
    part('box', t, (0, 0, 0.18), (0.9, 0.9, 0.2), m=TIMBER_D)                                                    # the base
    part('frustum', t, (0, 0.04, 0.95), (0.7, 0.7, 1.4), m=TIMBER, verts=4)                                      # the tower
    for z in (0.5, 0.9, 1.3):
        part('box', t, (0, 0.04, z), (0.86, 0.86, 0.05), m=IRON)                                                 # iron bands
    mirror(lambda s: part('box', t, (s * 0.31, 0.04, 0.95), (0.04, 0.7, 1.3), rot=(0, 0, 0), m=TIMBER_D))
    part('box', t, (0, 0.04, 1.68), (0.84, 0.84, 0.1), m=TIMBER_D)                                              # the fighting platform
    for x in (-0.38, 0.0, 0.38):
        part('box', t, (x, -0.38, 1.82), (0.18, 0.06, 0.2), m=IRON)                                              # crenels
    part('box', t, (0, -0.37, 1.2), (0.34, 0.03, 0.4), m=TIMBER_D)                                                # the ramp's door
    part('box', t, (0, -0.375, 1.2), (0.3, 0.02, 0.03), m='accent')
    rod(t, (0.3, 0.3, 1.74), (0.3, 0.3, 2.3), 0.02, m=TIMBER_D, verts=5)                                          # a pennant
    part('box', t, (0.3, 0.2, 2.18), (0.02, 0.2, 0.2), m='accent', bevel=0)
    ramp = r.add_joint('ramp', 'torso', (0, -0.4, 1.0))
    part('box', ramp, (0, -0.02, 0.2), (0.4, 0.04, 0.4), m=TIMBER)
    part('box', ramp, (0, -0.045, 0.2), (0.4, 0.02, 0.04), m='accent', bevel=0)
    r.fx['dock'] = [part('ring', j['root'], (0, -0.9, 0.03), (0.9, 0.9, 0.9), m='accent', minor=0.05, verts=24)]
    static_moves(r)
    r.overrides['move'] = lambda rig, t: rig.pose({'torso': (0.015 * math.sin(TAU * t * 2), 0.01 * math.sin(TAU * t), 0)},
                                                  hips=(0, 0, 0.012 * math.sin(TAU * t * 4)))
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.3, {'rots': {'ramp': 0.1}}), (0.55, {'rots': {'ramp': -1.5}, 'fx': {'dock': 0.5}}),
        (0.75, {'rots': {'ramp': -1.5}, 'fx': {'dock': 1.1}}), (1.0, {}),
    ])
    return r, {'scale': 3.6, 'target': 1.5}


def tunneler():
    # a boring machine: a banded body of dull plate with a big conical drill at the front that spins up to attack
    r = flier(0.34)
    j = r.j
    t = j['torso']
    mirror(lambda s: part('box', t, (s * 0.36, 0.05, -0.12), (0.2, 1.0, 0.3), m=WDARK))                        # treads
    part('cyl', t, (0, 0.1, 0.22), (0.62, 0.62, 0.9), rot=(90, 0, 0), m=IRON, verts=14)                       # the body
    for y in (-0.15, 0.1, 0.35):
        part('cyl', t, (0, y, 0.22), (0.66, 0.66, 0.05), rot=(90, 0, 0), m='accent', verts=14, bevel=0)
    part('box', t, (0, 0.52, 0.34), (0.36, 0.22, 0.34), m=WPLATE)                                              # the cab
    part('box', t, (0, 0.405, 0.38), (0.22, 0.02, 0.08), m='accent')
    part('cyl', t, (0, 0.62, 0.62), (0.08, 0.08, 0.3), m=WDARK, verts=6)                                       # exhaust
    d = r.add_joint('drill', 'torso', (0, -0.42, 0.22))
    part('cone', d, (0, -0.32, 0), (0.58, 0.58, 0.72), rot=(90, 0, 0), m='#8a8f98/metal', verts=12, base=True)
    for k in range(3):
        part('box', d, (0, -0.2 - k * 0.14, 0), (0.62 - k * 0.14, 0.03, 0.03), m=WDARK, bevel=0)
    r.tick.append(spin('drill', 3, axis=1))
    r.fx['dust'] = [part('ring', j['root'], (0, -0.85, 0.03), (0.8, 0.8, 0.8), m='accent', minor=0.05, verts=24)]
    static_moves(r)
    r.overrides['move'] = lambda rig, t: rig.pose({'torso': (0.02 * math.sin(TAU * t * 3), 0, 0)}, hips=(0, 0, 0.02 * math.sin(TAU * t * 6)))
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.3, {'hips': (0, 0.1, 0)}), (0.5, {'hips': (0, -0.3, 0), 'fx': {'dust': 0.6}}),
        (0.7, {'hips': (0, -0.3, 0), 'fx': {'dust': 1.1}}), (1.0, {}),
    ])
    return r, {'scale': 3.0, 'target': 1.25}


def catapult():
    # a timber throwing machine on four wheels: a long arm with a sling cup, wound back and released
    r = flier(0.28)
    j = r.j
    t = j['torso']
    for x in (-0.46, 0.46):
        for y in (-0.38, 0.38):
            part('cyl', t, (x, y, -0.02), (0.3, 0.3, 0.08), rot=(0, 90, 0), m=TIMBER_D, verts=12)
    part('box', t, (0, 0, 0.14), (0.8, 1.1, 0.14), m=TIMBER)                                                    # the frame
    mirror(lambda s: part('box', t, (s * 0.3, 0.05, 0.5), (0.1, 0.1, 0.66), rot=(0, 0, 0), m=TIMBER_D))          # uprights
    part('cyl', t, (0, 0.05, 0.78), (0.1, 0.1, 0.8), rot=(0, 90, 0), m=IRON, verts=8)                           # the axle
    part('box', t, (0, 0.38, 0.28), (0.3, 0.1, 0.16), m=TIMBER_D)                                               # the winch
    part('cyl', t, (0, 0.46, 0.34), (0.12, 0.12, 0.34), rot=(0, 90, 0), m=IRON, verts=8)
    part('box', t, (0, -0.4, 0.26), (0.6, 0.06, 0.2), m=TIMBER_D)                                               # the stop beam
    part('box', t, (0, 0.0, 0.2), (0.5, 0.02, 0.04), m='accent', bevel=0)
    a = r.add_joint('arm', 'torso', (0, 0.05, 0.78))
    part('box', a, (0, 0.34, 0.0), (0.1, 0.9, 0.1), rot=(0, 0, 0), m=TIMBER)                                    # the arm, pointing back at rest
    part('box', a, (0, 0.8, 0.0), (0.2, 0.14, 0.2), m=IRON)                                                       # its weight
    part('cyl', a, (0, -0.2, 0.0), (0.3, 0.3, 0.12), rot=(0, 0, 0), m=IRON, verts=10)                           # the cup
    part('ball', a, (0, -0.2, 0.1), (0.2, 0.2, 0.2), m='accent', outline=0.005)                                  # a glowing shot in it
    r.fx['flash'] = [part('ball', j['root'], (0, -1.1, 1.1), (0.34, 0.34, 0.34), m='accent', outline=0)]
    static_moves(r)
    r.overrides['move'] = lambda rig, t: rig.pose({'torso': (0.015 * math.sin(TAU * t * 2), 0, 0)}, hips=(0, 0, 0.012 * math.sin(TAU * t * 4)))
    r.set_rest(arm=(0.9, 0, 0))
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.3, {'rots': {'arm': 0.15}}), (0.45, {'rots': {'arm': -1.4}, 'fx': {'flash': 1.0}}),
        (0.6, {'rots': {'arm': -1.6}, 'fx': {'flash': 0.5}}), (1.0, {}),
    ])
    return r, {'scale': 3.2, 'target': 1.2}


UNITS = {
    'scout-rifle': scout_rifle, 'ram-frame': ram_frame, 'husk': husk, 'gnat-swarm': gnat_swarm,
    'bulwark-turret': bulwark_turret, 'sapper': sapper, 'siege-crawler': siege_crawler, 'citadel-cannon': citadel_cannon, 'barricade': barricade,
    'spotter': spotter, 'contract-killer': contract_killer, 'long-rifle': long_rifle,
    'cutpurse': cutpurse, 'backstabber': backstabber, 'nightwatch': nightwatch, 'smoke-dancer': smoke_dancer, 'nightblade': nightblade,
    'pull-drone': pull_drone, 'gravity-tech': gravity_tech, 'singularity-engine': singularity_engine, 'event-horizon': event_horizon,
    'grave-walker': grave_walker, 'wraith': wraith, 'the-returned': the_returned,
    'thornkeeper': thornkeeper, 'grove-guard': grove_guard, 'briar-sower': briar_sower, 'rootbinder': rootbinder, 'elder-warden': elder_warden,
    'sprout': sprout,
    'drone-handler': drone_handler, 'plague-drone': plague_drone, 'hive-node': hive_node, 'swarm-queen': swarm_queen,
    'glider': glider, 'ace': ace, 'skiff-pilot': skiff_pilot, 'storm-lancer': storm_lancer, 'gunship': gunship, 'drone-carrier': drone_carrier,
    'drone': drone_unit,
    'field-medic': field_medic, 'standard-bearer': standard_bearer,
    'siege-tower': siege_tower, 'tunneler': tunneler, 'catapult': catapult,
}
