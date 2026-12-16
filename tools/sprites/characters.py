"""Champion models: each builder makes the parts, hangs them on a Rig and gives it an attack. Units are metres-ish;
the character faces -Y and its left side is +X. Accent parts (m='accent') are the ones the game tints.

Hand-held props hang from the hand (the elbow joint, at the forearm's end): in the hand's own space the forearm runs
down -Z, so a prop built along -Z points wherever the forearm points, and local -Y is "up" when the arm aims forward.
"""
import math

import bpy
from mathutils import Vector

from kit import Rig, flicker, glide, hover, keyed, mirror, part, rod, skin_body, spin, TAU


def _flash(parent, at):
    """A muzzle flash at the end of a barrel that points down local -Z."""
    x, y, z = at
    return [part('ball', parent, (x, y, z - 0.12), (0.24, 0.24, 0.42), m='accent'),
            part('cone', parent, (x, y, z - 0.34), (0.16, 0.16, 0.34), rot=(180, 0, 0), m='accent', verts=6)]


# ---------------------------------------------------------------- Juggernaut: a marshal bolted into a siege frame
def warden():
    r = Rig(hip_height=0.86, shoulder_x=0.66, shoulder_z=0.86, hip_x=0.26, thigh=0.42, upper_arm=0.34, neck_z=1.05)
    r.head.location = (0, -0.12, 1.05)   # the pilot's head, in the open cockpit
    j = r.j
    SUIT = '#1d2a3c/cloth'

    hp = j['hips']
    part('box', hp, (0, 0, 0), (0.76, 0.5, 0.26), m='metal')
    part('box', hp, (0, -0.26, -0.02), (0.36, 0.08, 0.22), m='plate')
    mirror(lambda s: part('box', hp, (s * 0.41, 0, -0.06), (0.12, 0.44, 0.3), m='plate'))

    t = j['torso']
    part('box', t, (0, 0.02, 0.18), (0.62, 0.5, 0.3), m='edge')
    part('box', t, (0, 0.04, 0.52), (1.06, 0.78, 0.42))                       # hull
    part('box', t, (0, -0.37, 0.5), (0.8, 0.1, 0.34), m='plate')              # front armour
    part('box', t, (0, -0.43, 0.46), (0.46, 0.02, 0.045), m='accent')
    mirror(lambda s: part('box', t, (s * 0.3, -0.43, 0.58), (0.1, 0.02, 0.06), m='accent'))
    part('box', t, (0, 0.36, 0.82), (0.86, 0.42, 0.7), m='plate')             # reactor pack
    mirror(lambda s: part('cyl', t, (s * 0.25, 0.5, 1.28), (0.14, 0.14, 0.34), m='metal'))
    mirror(lambda s: part('cyl', t, (s * 0.25, 0.5, 1.46), (0.1, 0.1, 0.03), m='accent', verts=10))
    mirror(lambda s: part('box', t, (s * 0.42, -0.06, 0.92), (0.16, 0.56, 0.42), m='plate'))   # cockpit walls
    part('box', t, (0, -0.36, 0.8), (0.68, 0.08, 0.16), m='plate')            # cockpit lip
    part('box', t, (0, -0.31, 0.885), (0.3, 0.03, 0.02), m='accent')            # dash light
    # roll cage over the pilot, with the crest
    mirror(lambda s: part('box', t, (s * 0.31, -0.3, 1.07), (0.07, 0.07, 0.68), m='metal'))
    part('box', t, (0, -0.3, 1.41), (0.69, 0.07, 0.07), m='metal')
    part('box', t, (0, 0.0, 1.41), (0.07, 0.6, 0.07), m='metal')
    part('cone', t, (0, -0.3, 1.51), (0.1, 0.16, 0.14), m='accent', verts=4)
    # the pilot: flight suit, hands on the sticks
    part('box', t, (0, -0.08, 0.9), (0.38, 0.24, 0.32), m=SUIT)
    mirror(lambda s: part('box', t, (s * 0.21, -0.2, 0.82), (0.09, 0.3, 0.09), m=SUIT))
    mirror(lambda s: part('cyl', t, (s * 0.21, -0.34, 0.8), (0.05, 0.05, 0.14), m='dark'))

    h = j['head']
    h.scale = (1.35, 1.35, 1.35)
    human_head(h, '#b9805c/cloth', '#2a1d16/cloth')
    part('ball', h, (0, 0.025, 0.205), (0.235, 0.255, 0.19), m='#6a98bf/metal', smooth=True, outline=0.012)   # open helmet
    mirror(lambda s: part('box', h, (s * 0.108, 0.0, 0.12), (0.04, 0.12, 0.12), m='#6a98bf/metal'))
    mirror(lambda s: part('ball', h, (s * 0.088, -0.04, 0.07), (0.05, 0.07, 0.15), m='#7a3420/cloth', smooth=True, outline=0.008))  # her hair
    part('ball', h, (0, 0.09, 0.06), (0.15, 0.08, 0.16), m='#7a3420/cloth', smooth=True, outline=0.008)
    part('box', h, (0, -0.107, 0.225), (0.12, 0.03, 0.03), rot=(-20, 0, 0), m='accent')          # the cross badge
    part('box', h, (0, -0.1, 0.25), (0.03, 0.03, 0.1), rot=(-20, 0, 0), m='accent')
    part('cyl', h, (-0.11, -0.04, 0.09), (0.02, 0.02, 0.09), rot=(70, 0, 0), m='dark', outline=0.006)  # mic boom

    def shoulder(s, tag):
        sh = j[f'shoulder_{tag}']
        part('box', sh, (s * 0.08, 0, 0.04), (0.46, 0.62, 0.38), m='plate')
        part('box', sh, (s * 0.315, 0, 0.04), (0.03, 0.44, 0.07), m='accent')
        part('box', sh, (s * 0.08, -0.32, -0.06), (0.4, 0.04, 0.16), m='metal')
        part('box', sh, (0, 0, -0.17), (0.24, 0.24, 0.32), m='metal')

    shoulder(1, 'l'), shoulder(-1, 'r')
    # missile pod on the left shoulder
    pod = j['shoulder_l']
    part('box', pod, (0.06, 0.04, 0.36), (0.34, 0.46, 0.26), m='metal')
    for dx in (-0.08, 0.08):
        for dz in (-0.06, 0.06):
            part('cyl', pod, (0.06 + dx, -0.2, 0.36 + dz), (0.08, 0.08, 0.03), rot=(90, 0, 0), m='accent', verts=8)

    # left: armoured fist with a forearm shield
    el = j['elbow_l']
    part('box', el, (0, 0, -0.22), (0.38, 0.4, 0.44))
    part('box', el, (0.21, 0, -0.22), (0.06, 0.46, 0.42), m='plate')
    part('box', el, (0, 0, -0.52), (0.32, 0.32, 0.24), m='plate')
    part('box', el, (0, -0.165, -0.5), (0.26, 0.02, 0.05), m='accent')

    # right: six-barrel rotary cannon in place of the forearm
    er = j['elbow_r']
    part('cyl', er, (0, 0, -0.2), (0.36, 0.36, 0.4), m='body', verts=10)
    part('box', er, (0, 0.2, -0.16), (0.16, 0.14, 0.3), m='metal')            # ammo feed
    part('cyl', er, (0, 0, -0.44), (0.28, 0.28, 0.06), m='metal', verts=10)
    for k in range(6):
        a = k * math.tau / 6
        part('cyl', er, (0.085 * math.cos(a), 0.085 * math.sin(a), -0.64), (0.06, 0.06, 0.4), m='metal', verts=6, bevel=0, outline=0.01)
    part('cyl', er, (0, 0, -0.8), (0.27, 0.27, 0.05), m='metal', verts=10)
    part('ring', er, (0, 0, -0.84), (0.24, 0.24, 0.24), m='accent')
    r.fx['flash'] = _flash(er, (0, 0, -0.86))

    def leg(s, tag):
        hp, kn = j[f'hip_{tag}'], j[f'knee_{tag}']
        part('box', hp, (0, 0, -0.2), (0.32, 0.32, 0.42), m='metal')
        part('box', hp, (0, -0.18, -0.18), (0.36, 0.1, 0.34), m='plate')
        part('box', kn, (0, 0, -0.18), (0.38, 0.44, 0.42))
        part('box', kn, (0, -0.23, 0.0), (0.3, 0.12, 0.2), m='plate')
        part('box', kn, (0, -0.295, 0.0), (0.12, 0.02, 0.04), m='accent')
        part('cyl', kn, (0, 0.26, -0.15), (0.07, 0.07, 0.4), m='metal', verts=6)
        part('box', kn, (0, -0.08, -0.36), (0.44, 0.66, 0.14), m='plate')

    leg(1, 'l'), leg(-1, 'r')
    r.set_rest(shoulder_l=(0, -0.12, 0), shoulder_r=(0, 0.12, 0), elbow_l=(-0.25, 0, 0), elbow_r=(-0.6, 0, 0))

    # Attack: a burst from the rotary cannon.
    aim = {'shoulder_r': (-0.95, -0.1, 0), 'elbow_r': 0.0, 'torso': (0, 0, 0.18), 'shoulder_l': (-0.3, 0, 0), 'elbow_l': -0.4,
           'hip_l': -0.2, 'knee_l': 0.2, 'hip_r': 0.15}
    kick = dict(aim, shoulder_r=(-0.85, -0.1, 0), torso=(-0.06, 0, 0.18))
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}),
        (0.25, {'rots': aim}),
        (0.375, {'rots': aim, 'fx': {'flash': 1.0}}),
        (0.5, {'rots': kick, 'hips': (0, 0.04, 0), 'fx': {'flash': 0.7}}),
        (0.625, {'rots': aim, 'fx': {'flash': 1.1}}),
        (0.75, {'rots': kick, 'hips': (0, 0.04, 0)}),
        (1.0, {}),
    ])

    # Special: Ground Slam, both arms overhead and down, with a shockwave.
    ring = part('ring', j['root'], (0, -0.75, 0.04), (1.2, 1.2, 1.6), m='accent', verts=32)
    r.fx['shock'] = [ring]
    up = {'shoulder_l': (-2.7, 0.2, 0), 'shoulder_r': (-2.7, -0.2, 0), 'elbow_l': -0.5, 'elbow_r': 0.1, 'torso': -0.2}
    down = {'shoulder_l': (-0.9, 0.1, 0), 'shoulder_r': (-0.9, -0.1, 0), 'elbow_l': -0.2, 'elbow_r': 0.4, 'torso': 0.4,
            'hip_l': -0.5, 'knee_l': 0.6, 'hip_r': 0.25, 'knee_r': 0.3}
    r.specials['special'] = (8, lambda rig, t: keyed(rig, t, [
        (0.0, {}),
        (0.3, {'rots': up, 'hips': (0, 0.05, 0.06)}),
        (0.45, {'rots': down, 'hips': (0, -0.25, 0), 'fx': {'shock': 0.55}}),
        (0.62, {'rots': down, 'hips': (0, -0.25, 0), 'fx': {'shock': 1.0}}),
        (0.8, {'rots': down, 'hips': (0, -0.2, 0), 'fx': {'shock': 1.35}}),
        (1.0, {}),
    ]))
    return r, {'scale': 3.0, 'target': 1.25, 'token': 2.6, 'portrait': (1.9, 1.75)}


# ---------------------------------------------------------------- Bounty Hunter: a licensed tracker, a kilometre out
def marksman():
    r = Rig(hip_height=0.92, shoulder_x=0.3, shoulder_z=0.56, hip_x=0.12, thigh=0.46, upper_arm=0.3, neck_z=0.68)
    j = r.j
    COAT = '#29241f/cloth'
    LEATHER = '#4a3a30/cloth'
    SUIT = '#1b283b/cloth'
    ARMOR = '#55657a/metal'
    HELM = '#7a8899/metal'
    BOOT = '#2a2e35/metal'

    SKIN, HAIR, GLOVE = '#a8714c/cloth', '#1d1817/cloth', '#2a2420/cloth'
    human_body(r, dict(FEMALE, chest=(0.158, 0.118), clav=(0.095, 0.085)), COAT, GLOVE, SKIN, fore_len=0.26, legs=SUIT)
    boots(r, 0.14, 0.27, 0.13, BOOT, cuff=BOOT)
    hp = j['hips']
    part('ring', hp, (0, 0, 0.07), (0.3, 0.24, 0.24), m=LEATHER, minor=0.13)                     # belt
    part('box', hp, (0, -0.125, 0.07), (0.07, 0.02, 0.05), m='accent')
    for x in (-0.11, 0.11):
        part('box', hp, (x, -0.12, 0.03), (0.07, 0.05, 0.08), m=LEATHER, outline=0.01)
    part('box', hp, (0, 0.13, -0.28), (0.3, 0.04, 0.6), rot=(-12, 0, 0), m=COAT)    # back of the coat
    for s, tag in ((1, 'l'), (-1, 'r')):
        part('box', j['hip_' + tag], (s * 0.05, 0.03, -0.27), (0.13, 0.19, 0.58), rot=(7, s * -4, 0), m=COAT)   # coat tails
        part('box', j['knee_' + tag], (0, -0.065, -0.02), (0.12, 0.04, 0.18), m=ARMOR)
        part('box', j['knee_' + tag], (0, -0.088, 0.05), (0.07, 0.01, 0.025), m='accent')
    part('box', j['hip_r'], (-0.09, -0.01, -0.16), (0.05, 0.13, 0.2), m=LEATHER, outline=0.01)    # sidearm
    part('box', j['hip_r'], (-0.09, 0.02, -0.03), (0.045, 0.07, 0.1), m='dark', outline=0.01)

    t = j['torso']
    part('box', t, (0, -0.105, 0.38), (0.26, 0.06, 0.22), m=ARMOR)                     # chest plate
    part('box', t, (0, -0.138, 0.42), (0.12, 0.01, 0.025), m='accent')
    part('box', t, (0.02, -0.12, 0.3), (0.045, 0.02, 0.5), rot=(0, 30, 0), m=LEATHER)   # bandolier
    part('ring', t, (0, 0.02, 0.6), (0.25, 0.23, 0.26), m=COAT, minor=0.22)            # high collar
    sl = j['shoulder_l']
    part('box', sl, (0.03, 0, 0.04), (0.2, 0.22, 0.1), rot=(0, -22, 0), m=ARMOR)
    part('box', sl, (0.07, 0, -0.04), (0.17, 0.2, 0.07), rot=(0, -34, 0), m=ARMOR)
    part('box', sl, (0.05, -0.112, 0.04), (0.13, 0.02, 0.025), rot=(0, -22, 0), m='accent')
    bracers(r, 0.1, 0.2, ARMOR)
    part('box', j['elbow_l'], (0.05, 0, -0.12), (0.03, 0.06, 0.05), m='accent')     # wrist tracker

    h = j['head']
    h.scale = (1.15, 1.15, 1.15)
    human_head(h, SKIN, HAIR)
    part('ball', h, (0, 0.035, 0.2), (0.205, 0.215, 0.15), m=HAIR, smooth=True, outline=0.01)   # undercut, swept back
    part('ball', h, (-0.02, -0.03, 0.235), (0.17, 0.17, 0.08), rot=(0, -10, 0), m=HAIR, smooth=True, outline=0.008)
    part('box', h, (0.104, 0.0, 0.13), (0.03, 0.08, 0.08), m=ARMOR)                     # earpiece
    part('cyl', h, (0.07, -0.08, 0.14), (0.012, 0.012, 0.1), rot=(0, 90, 30), m='metal', outline=0)
    part('cyl', h, (0.045, -0.122, 0.142), (0.06, 0.06, 0.05), rot=(90, 0, 0), m='dark', verts=10, outline=0.008)   # scope eye
    part('ring', h, (0.045, -0.15, 0.142), (0.07, 0.07, 0.07), rot=(90, 0, 0), m='accent')
    part('ball', h, (0.045, -0.15, 0.142), (0.025, 0.012, 0.025), m='accent')
    part('cyl', h, (-0.1, 0.06, 0.27), (0.015, 0.015, 0.2), m='metal', verts=5, bevel=0, outline=0.006)  # antenna
    part('ball', h, (-0.1, 0.06, 0.37), (0.03, 0.03, 0.03), m='accent')

    # long rifle, in the right hand: built along -Z (forward when aimed), -Y is the top
    g = r.add_joint('gun', 'elbow_r', (0, 0, -0.32))
    part('box', g, (0, 0.03, 0), (0.05, 0.1, 0.08), m='dark', outline=0.01)          # grip
    part('box', g, (0, -0.07, -0.06), (0.08, 0.13, 0.42), m='body')                 # receiver
    part('box', g, (0, -0.135, -0.06), (0.085, 0.02, 0.3), m='accent')
    part('box', g, (0, -0.05, 0.3), (0.07, 0.15, 0.32), m=ARMOR)                     # stock
    part('cyl', g, (0, -0.09, -0.66), (0.045, 0.045, 0.82), m='metal', verts=8)      # barrel
    part('cyl', g, (0, -0.09, -1.06), (0.075, 0.075, 0.12), m='metal', verts=8)      # muzzle brake
    part('cyl', g, (0, -0.19, -0.05), (0.07, 0.07, 0.28), m='dark', verts=8)          # scope
    part('ball', g, (0, -0.19, -0.19), (0.05, 0.05, 0.02), m='accent')
    r.fx['flash'] = _flash(g, (0, -0.09, -1.12))
    r.add_joint('handguard', 'gun', (0, 0.0, -0.24))
    r.ik['l'] = ('handguard', 0.31, (0.6, 0.3, -1.0))   # the support hand finds the handguard; elbow down and out

    # Rest: the rifle shouldered, muzzle up; the left hand loose by the belt. Walking keeps the rifle still.
    r.set_rest(shoulder_r=(-0.25, 0.3, 0), elbow_r=(-2.45, 0, 0), shoulder_l=(0.05, -0.15, 0), elbow_l=(-0.3, 0, 0))
    r.lock = {'shoulder_r', 'elbow_r'}

    # Aim: rifle at the shoulder, left side leading (a negative torso turn), the right arm turned back onto the line.
    aim = {'shoulder_r': (-0.35, -0.3, 0.75), 'elbow_r': 1.45, 'torso': (0, 0, -0.6), 'head': (0.1, 0, 0.5),
           'hip_l': -0.25, 'knee_l': 0.15, 'hip_r': 0.2}
    kick = dict(aim, shoulder_r=(-0.25, -0.3, 0.75), elbow_r=1.35, torso=(-0.08, 0, -0.6), head=(0.0, 0, 0.5))
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}),
        (0.3, {'rots': aim, 'ik': 1}),
        (0.375, {'rots': aim, 'ik': 1, 'fx': {'flash': 1.0}}),
        (0.5, {'rots': kick, 'ik': 1, 'hips': (0, 0.05, 0), 'fx': {'flash': 0.6}}),
        (0.625, {'rots': aim, 'ik': 1}),
        (0.75, {'rots': aim, 'ik': 1}),
        (1.0, {}),
    ])
    return r, {'scale': 3.0, 'target': 1.25, 'token': 1.85, 'token_target': 1.15, 'portrait': (1.45, 1.55), 'portrait_facing': -28}



# ================================================================ shared helpers for the rest of the roster
def group(r, name, joint, parts):
    """An effect that grows: `parts` show while active, `joint` (their parent) is scaled by the effect's value."""
    r.fx[name + '_on'] = parts
    r.fx[name] = [joint]


def grow(name, value):
    return {name + '_on': 1.0, name: value}


def meshes():
    return [o for c in ('body', 'accent') for o in bpy.data.collections[c].objects if o.type == 'MESH']


# ================================================================ skinned humans
def _mid(a, b, k=0.5):
    return tuple(p + (q - p) * k for p, q in zip(a, b))


FEMALE = {'pelvis': (0.14, 0.11), 'waist': (0.115, 0.09), 'chest': (0.15, 0.115), 'neck': (0.05, 0.05), 'clav': (0.085, 0.08),
          'shoulder': (0.07, 0.07), 'uarm': (0.058, 0.058), 'elbow': (0.048, 0.048), 'farm': (0.047, 0.044), 'wrist': (0.038, 0.035),
          'hand': (0.052, 0.03), 'hip': (0.09, 0.09), 'thigh': (0.08, 0.08), 'knee': (0.06, 0.062), 'calf': (0.062, 0.062), 'ankle': (0.045, 0.045)}


def human_body(r, rad, suit, glove, skin, fore_len=0.24, legs=None):
    """A continuous skinned body for rig r, in its bind pose: suit everywhere, gloves on the hands, skin at the neck."""
    bpy.context.view_layer.update()
    W = lambda n, off=(0, 0, 0): tuple(r.j[n].matrix_world @ Vector(off))
    P, N = W('hips'), W('head')
    S0 = W('shoulder_l')
    pts = {'pelvis': (P, rad['pelvis']), 'waist': ((0, 0, P[2] + 0.17), rad['waist']), 'chest': ((0, 0, S0[2] - 0.08), rad['chest']),
           'neck': ((N[0], N[1], N[2] - 0.03), rad['neck']), 'neck_top': ((N[0], N[1], N[2] + 0.05), rad['neck'])}
    edges = [('pelvis', 'waist'), ('waist', 'chest'), ('chest', 'neck'), ('neck', 'neck_top')]
    bones = [('hips', P, (P[0], P[1], P[2] - 0.12)), ('torso', P, N), ('head', N, (N[0], N[1], N[2] + 0.25))]
    hands = []
    for t in ('l', 'r'):
        S, E, Hp, K, A = W('shoulder_' + t), W('elbow_' + t), W('hip_' + t), W('knee_' + t), W('sole_' + t, (0, 0, 0.09))
        Wr, Hd = (E[0], E[1], E[2] - fore_len), (E[0], E[1], E[2] - fore_len - 0.07)
        hands.append((Vector(Wr), Vector(Hd)))
        chain = [('clav', (S[0] * 0.55, S[1], S[2] - 0.01)), ('shoulder', S), ('uarm', _mid(S, E)), ('elbow', E), ('farm', _mid(E, Wr)),
                 ('wrist', Wr), ('hand', Hd)]
        prev = 'chest'
        for k, p in chain:
            pts[f'{k}_{t}'] = (p, rad[k])
            edges.append((prev, f'{k}_{t}'))
            prev = f'{k}_{t}'
        prev = 'pelvis'
        for k, p in (('hip', Hp), ('thigh', _mid(Hp, K)), ('knee', K), ('calf', _mid(K, A)), ('ankle', A)):
            pts[f'{k}_{t}'] = (p, rad[k])
            edges.append((prev, f'{k}_{t}'))
            prev = f'{k}_{t}'
        bones += [('shoulder_' + t, S, E), ('elbow_' + t, E, Hd), ('hip_' + t, Hp, K), ('knee_' + t, K, A)]
    neck_z = N[2] - 0.035

    def near_hand(c):
        for a, b in hands:
            ab = b - a
            k = max(0.0, min(1.0, (c - a).dot(ab) / ab.length_squared))
            if (a + ab * k - c).length < rad['hand'][0] + 0.03 and c.z < a.z + 0.015:
                return True
        return False

    hip_z = P[2] - 0.04

    def zones(c):
        if near_hand(c):
            return 1
        if c.z > neck_z:
            return 2
        return 3 if legs and c.z < hip_z else 0
    return skin_body(r, pts, edges, bones, zones, [suit, glove, skin] + ([legs] if legs else []))


def boots(r, w, d, h, m, cuff=None):
    """Rigid boots on the shins (feet are not part of the skinned body)."""
    shin = r.hip_height - r.thigh
    for tag in ('l', 'r'):
        part('box', r.j['knee_' + tag], (0, -0.035, -shin + h / 2), (w, d, h), m=m)
        if cuff:
            part('box', r.j['knee_' + tag], (0, 0.0, -shin + h + 0.05), (w * 0.85, w * 0.85, 0.12), m=cuff)


def bracers(r, w, length, m, z=-0.13):
    for tag in ('l', 'r'):
        part('box', r.j['elbow_' + tag], (0, 0, z), (w, w, length), m=m)


LITHE = dict(FEMALE, pelvis=(0.125, 0.1), chest=(0.135, 0.105), uarm=(0.052, 0.052), thigh=(0.072, 0.072))
GAUNT = dict(FEMALE, pelvis=(0.115, 0.09), waist=(0.09, 0.075), chest=(0.125, 0.1), uarm=(0.042, 0.042), elbow=(0.04, 0.04),
             farm=(0.038, 0.036), thigh=(0.06, 0.06), knee=(0.05, 0.052), calf=(0.048, 0.048))
HEAVY = {'pelvis': (0.16, 0.125), 'waist': (0.155, 0.125), 'chest': (0.19, 0.14), 'neck': (0.065, 0.065), 'clav': (0.1, 0.09),
         'shoulder': (0.085, 0.085), 'uarm': (0.072, 0.072), 'elbow': (0.058, 0.058), 'farm': (0.06, 0.056), 'wrist': (0.045, 0.042),
         'hand': (0.062, 0.036), 'hip': (0.1, 0.1), 'thigh': (0.09, 0.09), 'knee': (0.07, 0.072), 'calf': (0.072, 0.072), 'ankle': (0.052, 0.052)}


def human_head(h, skin, hair, eyes='dark'):
    """A stylised face on head joint h: skull, jaw, nose, eyes and brows. Returns nothing; add caps and hair on top."""
    part('ball', h, (0, -0.005, 0.13), (0.2, 0.22, 0.24), m=skin, smooth=True, outline=0.012)
    part('ball', h, (0, -0.045, 0.07), (0.14, 0.13, 0.1), m=skin, smooth=True, outline=0.0)
    part('ball', h, (0, -0.113, 0.112), (0.03, 0.035, 0.036), m=skin, smooth=True, outline=0.0)
    for s in (1, -1):
        part('ball', h, (s * 0.042, -0.103, 0.14), (0.03, 0.016, 0.032), m=eyes, outline=0)
        part('box', h, (s * 0.044, -0.106, 0.168), (0.045, 0.012, 0.01), rot=(0, -8 * s, 0), m=hair, bevel=0, outline=0)
    part('box', h, (0, -0.104, 0.082), (0.042, 0.012, 0.009), m='#4a2a24/cloth', bevel=0, outline=0)   # mouth


def vesh_head(h, skin, eyes='accent'):
    """A Tessel head (docs/LORE.md): a broad, low dome with no nose and no ears, two big wide-set eyes with a slit pupil, a row
    of small sensing pits along the brow and two weighted plumb-lines hanging from the back of the skull, the organ that feels
    which way is down. The mouth is a vertical seam between two jaw plates."""
    part('ball', h, (0, 0.02, 0.15), (0.23, 0.22, 0.2), m=skin, smooth=True, outline=0.012)               # broad low dome
    part('ball', h, (0, -0.045, 0.06), (0.12, 0.1, 0.11), m=skin, smooth=True, outline=0.0)               # narrow chin
    for s in (1, -1):
        part('ball', h, (s * 0.108, -0.05, 0.15), (0.048, 0.06, 0.082), rot=(0, 0, s * 12), m='#10151c/metal', smooth=True, outline=0.006)   # wide-set eyes
        part('box', h, (s * 0.112, -0.093, 0.15), (0.012, 0.01, 0.06), rot=(0, 0, s * 12), m=eyes, bevel=0, outline=0)                      # slit pupils
        part('box', h, (s * 0.02, -0.1, 0.055), (0.012, 0.02, 0.075), m='#10151c/cloth', bevel=0, outline=0)                               # the mouth seam
        rod(h, (s * 0.2, 0.03, 0.12), (s * 0.215, 0.0, -0.17), 0.016, m='#3f6b68/cloth', verts=6)                                          # plumb-lines
        part('ball', h, (s * 0.215, 0.0, -0.2), (0.055, 0.055, 0.07), m='accent', outline=0)                                                  # their weights
    for k in range(5):                                                                                   # the brow's sensing pits
        part('ball', h, ((k - 2) * 0.045, -0.088 - 0.006 * (2 - abs(k - 2)) * 0, 0.235 - 0.008 * abs(k - 2)), (0.011, 0.01, 0.011), m='accent', outline=0)


# ---------------------------------------------------------------- Shade: a Tessel infiltrator, hooded and masked, with arm blades
def shade():
    # a Tessel (docs/LORE.md): taller and longer-limbed than a human, sea-green skin, two wide eyes under the hood
    r = Rig(hip_height=0.94, shoulder_x=0.24, shoulder_z=0.56, hip_x=0.11, thigh=0.47, upper_arm=0.31, neck_z=0.7)
    j = r.j
    SUIT, WRAP, ARMOR, MASK = '#22202f/cloth', '#302d40/cloth', '#48445f/metal', '#64607e/metal'
    SKIN = '#5f8f8a/cloth'
    human_body(r, GAUNT, SUIT, '#15141c/cloth', SKIN, fore_len=0.29, legs=WRAP)
    boots(r, 0.12, 0.23, 0.1, ARMOR)
    hp = j['hips']
    part('ring', hp, (0, 0, 0.06), (0.27, 0.22, 0.2), m=WRAP, minor=0.15)
    part('box', hp, (0.1, -0.1, -0.13), (0.06, 0.03, 0.3), rot=(0, 10, 0), m=WRAP)

    t = j['torso']
    part('box', t, (0, -0.1, 0.36), (0.22, 0.05, 0.18), m=ARMOR)
    mirror(lambda s: part('box', t, (s * 0.05, -0.128, 0.3), (0.1, 0.02, 0.02), rot=(0, -35 * s, 0), m='accent'))
    part('ring', t, (0, 0, 0.55), (0.22, 0.2, 0.18), m=WRAP, minor=0.2)
    for x, ln in ((-0.1, 0.62), (0, 0.72), (0.1, 0.56)):                       # tattered cloak strips
        part('box', t, (x, 0.13, 0.5 - ln / 2), (0.1, 0.02, ln), rot=(-8, 0, x * 40), m=WRAP)
    mirror(lambda s: part('box', j['shoulder_' + ('l' if s > 0 else 'r')], (s * 0.02, 0, 0.03), (0.13, 0.15, 0.07), rot=(0, -20 * s, 0), m=ARMOR))
    sc = r.add_joint('scarf', 'torso', (0.07, 0.1, 0.56))
    part('box', sc, (0, 0.0, -0.22), (0.07, 0.025, 0.46), m=WRAP)

    h = j['head']
    h.scale = (1.05, 1.05, 1.05)
    vesh_head(h, SKIN)
    part('ball', h, (0, 0.075, 0.2), (0.25, 0.32, 0.37), m=SUIT, smooth=True, outline=0.012)          # a deep hood over the crest
    part('cone', h, (0, 0.22, 0.34), (0.1, 0.1, 0.2), rot=(-65, 0, 0), m=SUIT, verts=8, smooth=True)   # its point, swept back
    part('ball', h, (0, -0.07, 0.07), (0.15, 0.1, 0.09), m=MASK, smooth=True, outline=0.008)          # breathing mask
    for s in (1, -1):
        part('box', h, (s * 0.03, -0.118, 0.065), (0.02, 0.01, 0.04), m='accent')

    for s, tag in ((1, 'l'), (-1, 'r')):                                         # energy blades along the forearms
        part('box', j['elbow_' + tag], (s * 0.05, 0, -0.2), (0.04, 0.07, 0.1), m='dark')
        part('box', j['elbow_' + tag], (s * 0.056, 0, -0.04), (0.02, 0.05, 0.46), m='accent')

    r.set_rest(hip_l=(-0.45, 0, 0), knee_l=(0.75, 0, 0), hip_r=(-0.1, 0, 0), knee_r=(0.45, 0, 0), torso=(0.22, 0, 0), head=(-0.18, 0, 0),
               shoulder_l=(-0.7, -0.15, 0), elbow_l=(-1.1, 0, 0), shoulder_r=(-0.1, 0.3, 0), elbow_r=(-0.9, 0, 0), scarf=(0.7, 0, 0))
    r.tick.append(lambda rig: rig.j['scarf'].rotation_euler.__setitem__(0, 0.7 + 0.18 * math.sin(TAU * 2 * rig.phase)
                                                                         + (0.4 if rig.action == 'move' else 0)))

    slash = [part('arc', j['root'], (0, -0.7, 0.85), (1.1, 1.1, 1.1), rot=(14, 0, 180), m='accent', minor=0.03, verts=24),
             part('arc', j['root'], (0, -0.75, 0.75), (1.0, 1.0, 1.0), rot=(-16, 0, 180), m='accent', minor=0.025, verts=24)]
    r.fx['slash'] = slash
    cross = {'shoulder_l': (-0.6, 0, -0.5), 'shoulder_r': (-1.2, 0, 0.5), 'elbow_l': -0.3, 'elbow_r': -0.3, 'torso': 0.15}
    cut = {'shoulder_l': (-0.9, -0.9, 0.4), 'shoulder_r': (-0.5, 0.9, -0.4), 'elbow_l': 0.8, 'elbow_r': 0.8, 'torso': 0.3,
           'hip_l': -0.4, 'knee_l': 0.2, 'hip_r': 0.5, 'knee_r': 0.1}
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.25, {'rots': cross, 'hips': (0, 0.05, 0)}),
        (0.45, {'rots': cut, 'hips': (0, -0.35, 0.05), 'fx': {'slash': 1.0}}),
        (0.6, {'rots': cut, 'hips': (0, -0.35, 0), 'fx': {'slash': 1.2}}),
        (0.8, {'rots': cross, 'hips': (0, -0.1, 0)}), (1.0, {}),
    ])

    burst = r.add_joint('burst', 'root', (0, 0, 0.8))
    shards = []
    for k in range(12):
        a = k * 2.39996
        rad = 0.25 + 0.06 * (k % 3)
        shards.append(part('gem', burst, (rad * math.cos(a), rad * math.sin(a), -0.55 + 1.1 * k / 11), (0.06, 0.06, 0.12),
                           rot=(k * 30, k * 17, 0), m='accent'))
    group(r, 'burst', burst, shards)
    r.hide['cloak'] = [o for o in meshes() if o not in shards and o not in slash]
    low = {'hip_l': -0.3, 'knee_l': 0.5, 'hip_r': -0.3, 'knee_r': 0.5, 'torso': 0.2}
    r.specials['special'] = (8, lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.2, {'rots': low}),
        (0.35, {'rots': low, 'fx': {**grow('burst', 0.7), 'cloak': 1}}),
        (0.5, {'rots': low, 'fx': {**grow('burst', 1.2), 'cloak': 1}}),
        (0.65, {'rots': low, 'fx': {**grow('burst', 1.7), 'cloak': 1}}),
        (0.8, {'rots': low, 'fx': grow('burst', 0.5)}), (1.0, {}),
    ]))
    return r, {'scale': 3.0, 'target': 1.25, 'token': 1.9, 'token_target': 0.85, 'portrait': (1.25, 1.3)}


# ---------------------------------------------------------------- Graviton: engineer around a cracked drive core
def graviton():
    r = Rig(hip_height=0.95, shoulder_x=0.4, shoulder_z=0.62, hip_x=0.15, thigh=0.44, upper_arm=0.3, neck_z=0.76)
    r.ground, r.lift = False, 0.18
    j = r.j
    SUIT, ARMOR, ARMOR2, DEBRIS = '#1e2536/cloth', '#2f3550/metal', '#474e74/metal', '#5a6070/metal'
    SKIN = '#b07c5c/cloth'
    human_body(r, HEAVY, SUIT, ARMOR, SKIN, fore_len=0.27)
    boots(r, 0.18, 0.3, 0.15, ARMOR2, cuff=ARMOR)
    bracers(r, 0.15, 0.22, ARMOR, z=-0.12)
    for tag in ('l', 'r'):
        part('ring', j['elbow_' + tag], (0, 0, -0.33), (0.14, 0.14, 0.14), m='accent', minor=0.12)       # palm emitters
        part('cyl', j['sole_' + tag], (0, -0.04, -0.012), (0.17, 0.26, 0.02), m='accent', verts=12)        # boot thrusters
        part('box', j['knee_' + tag], (0, -0.08, -0.02), (0.15, 0.05, 0.18), m=ARMOR2)

    hp = j['hips']
    part('ring', hp, (0, 0, 0.06), (0.34, 0.27, 0.26), m=ARMOR, minor=0.14)
    part('box', hp, (0, -0.14, 0.06), (0.09, 0.02, 0.05), m='accent')

    t = j['torso']
    part('box', t, (0, -0.12, 0.42), (0.4, 0.08, 0.3), m=ARMOR2)
    part('cyl', t, (0, -0.165, 0.42), (0.24, 0.24, 0.06), rot=(90, 0, 0), m='metal', verts=12)
    part('ball', t, (0, -0.19, 0.42), (0.15, 0.15, 0.15), m='accent')                                      # the cracked core
    for deg in (25, 145, 265):
        a = math.radians(deg)
        part('box', t, (0.11 * math.cos(a), -0.2, 0.42 - 0.11 * math.sin(a)), (0.14, 0.012, 0.014), rot=(0, deg, 0), m='accent')
    part('box', t, (0, 0.24, 0.42), (0.4, 0.2, 0.46), m='metal')                                         # drive pack
    mirror(lambda s: part('cyl', t, (s * 0.13, 0.37, 0.42), (0.11, 0.11, 0.46), m=ARMOR2, verts=10))
    mirror(lambda s: part('box', t, (s * 0.13, 0.43, 0.42), (0.02, 0.02, 0.36), m='accent'))
    part('ring', t, (0, 0, 0.7), (0.3, 0.27, 0.24), m=ARMOR, minor=0.15)
    for s, tag in ((1, 'l'), (-1, 'r')):
        part('ball', j['shoulder_' + tag], (s * 0.04, 0, 0.04), (0.25, 0.27, 0.2), m=ARMOR2, smooth=True)
        part('box', j['shoulder_' + tag], (s * 0.16, 0, 0.05), (0.03, 0.2, 0.03), m='accent')

    h = j['head']
    h.scale = (1.15, 1.15, 1.15)
    human_head(h, SKIN, '#8e949c/cloth')
    part('ball', h, (0, 0.02, 0.19), (0.205, 0.22, 0.14), m='#8e949c/cloth', smooth=True, outline=0.01)  # cropped grey hair
    part('ball', h, (0, -0.07, 0.06), (0.15, 0.1, 0.1), m='#8e949c/cloth', smooth=True, outline=0.008)    # beard
    part('box', h, (0, -0.105, 0.145), (0.215, 0.03, 0.05), m='dark', outline=0.008)                     # HUD band
    part('box', h, (0, -0.122, 0.145), (0.17, 0.01, 0.022), m='accent')
    part('box', h, (0.1, -0.02, 0.145), (0.03, 0.08, 0.06), m=ARMOR)

    # orbits: tilted rings, with bodies riding on spinning joints inside them
    for name, tilt, size, turns, bodies in (
            ('orbit_a', (0.35, 0, 0.2), 1.5, 1, [('ball', 'accent', 0.08, 0), ('ball', 'accent', 0.06, 180)]),
            ('orbit_b', (-0.25, 0.35, 0), 1.2, -1, [('gem', DEBRIS, 0.12, 40), ('gem', DEBRIS, 0.09, 160), ('gem', DEBRIS, 0.11, 280), ('ball', 'accent', 0.05, 220)])):
        tj = r.add_joint(name + '_tilt', 'hips', (0, 0, 0.42))
        r.rest[name + '_tilt'] = tilt
        part('ring', tj, (0, 0, 0), (size, size, size), m='accent', minor=0.012, verts=48)
        sj = r.add_joint(name, name + '_tilt', (0, 0, 0))
        for kind, m, sz, deg in bodies:
            a = math.radians(deg)
            part(kind, sj, (size / 2 * math.cos(a), size / 2 * math.sin(a), 0), (sz, sz, sz), m=m, outline=0.01)
        r.tick.append(spin(name, turns))

    r.set_rest(shoulder_l=(-0.1, -0.25, 0), shoulder_r=(-0.1, 0.25, 0), elbow_l=(-0.4, 0, 0), elbow_r=(-0.4, 0, 0),
               hip_l=(-0.1, 0, 0), knee_l=(0.25, 0, 0), hip_r=(0.1, 0, 0), knee_r=(0.35, 0, 0))
    r.overrides['idle'] = lambda rig, t: hover(rig, t, bob=0.04)
    r.overrides['move'] = lambda rig, t: glide(rig, t, lean=0.25)

    er = j['elbow_r']
    pulse = [part('ball', er, (0, 0, -0.5), (0.22, 0.22, 0.22), m='accent'), part('ring', er, (0, 0, -0.5), (0.4, 0.4, 0.4), m='accent', minor=0.05)]
    wave = [part('ring', j['root'], (0, -1.05, 1.25), (0.6, 0.6, 0.6), rot=(90, 0, 0), m='accent', minor=0.05, verts=32)]
    r.fx['pulse'], r.fx['wave'] = pulse, wave
    thrust = {'shoulder_r': (-1.3, -0.25, 0.2), 'elbow_r': 0.4, 'torso': (0.1, 0, -0.3), 'shoulder_l': (0.2, 0, 0)}
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.25, {'rots': thrust, 'fx': {'pulse': 0.5}}),
        (0.45, {'rots': thrust, 'fx': {'pulse': 1.0, 'wave': 0.8}}),
        (0.6, {'rots': thrust, 'fx': {'pulse': 0.6, 'wave': 1.3}}),
        (0.8, {'rots': thrust}), (1.0, {}),
    ])

    hole = r.add_joint('hole', 'root', (0, -1.0, 1.55))
    hole_parts = [part('ball', hole, (0, 0, 0), (0.5, 0.5, 0.5), m='dark', outline=0),
                  part('ring', hole, (0, 0, 0), (0.95, 0.95, 0.95), rot=(20, 0, 0), m='accent', minor=0.06, verts=40),
                  part('ring', hole, (0, 0, 0), (0.58, 0.58, 0.58), rot=(90, 0, 0), m='accent', minor=0.04, verts=40)]
    group(r, 'hole', hole, hole_parts)
    lift = {'shoulder_l': (-2.0, 0.3, 0), 'shoulder_r': (-2.0, -0.3, 0), 'elbow_l': 0.2, 'elbow_r': 0.2, 'head': -0.2, 'torso': -0.1}
    r.specials['special'] = (8, lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.2, {'rots': lift}),
        (0.3, {'rots': lift, 'fx': grow('hole', 0.3)}), (0.5, {'rots': lift, 'fx': grow('hole', 0.7)}),
        (0.7, {'rots': lift, 'fx': grow('hole', 1.0)}), (0.85, {'rots': lift, 'fx': grow('hole', 1.1)}), (1.0, {}),
    ]))
    return r, {'scale': 3.0, 'target': 1.25, 'token': 2.5, 'token_target': 1.3, 'portrait': (1.6, 1.85)}


# ---------------------------------------------------------------- Revenant: reanimated, with an energy scythe
def revenant():
    r = Rig(hip_height=0.9, shoulder_x=0.26, shoulder_z=0.55, hip_x=0.11, thigh=0.45, upper_arm=0.3, neck_z=0.66)
    j = r.j
    SHROUD, FRAME, BONE, SUIT = '#262833/cloth', '#4c5363/metal', '#a7b0ba/metal', '#1e2330/cloth'
    BONE = '#b8bdb2/cloth'
    human_body(r, GAUNT, SUIT, BONE, '#8e9690/cloth', fore_len=0.27, legs=FRAME.replace('metal', 'cloth'))
    boots(r, 0.12, 0.25, 0.1, FRAME)
    hp = j['hips']
    part('ring', hp, (0, 0, 0.04), (0.25, 0.2, 0.18), m=FRAME, minor=0.14)
    for s, tag in ((1, 'l'), (-1, 'r')):
        part('box', j['hip_' + tag], (s * 0.02, -0.07, -0.25), (0.12, 0.03, 0.5), rot=(4, 0, 0), m=SHROUD)
    t = j['torso']
    rod(t, (0, 0.105, 0.0), (0, 0.105, 0.6), 0.03, m=FRAME)
    for i, z in enumerate((0.24, 0.33, 0.42, 0.51)):                                   # ribcage, worn over the body
        w = 0.33 - 0.025 * abs(i - 2)
        part('arc', t, (0, 0.0, z), (w, 0.27, 0.27), rot=(0, 0, 180), m=FRAME, minor=0.07, verts=16)
    part('ball', t, (0, -0.1, 0.38), (0.12, 0.12, 0.12), m='accent')                      # the heart that brings her back
    part('box', t, (0, 0.03, 0.6), (0.42, 0.26, 0.11), m=SHROUD)                            # mantle
    part('box', t, (0, 0.15, 0.2), (0.4, 0.05, 0.84), rot=(-6, 0, 0), m=SHROUD)
    for x, ln in ((-0.13, 0.4), (0.0, 0.55), (0.13, 0.35)):
        part('box', t, (x, 0.18, -0.22 - ln / 2 + 0.1), (0.12, 0.03, ln), rot=(-8, 0, x * 30), m=SHROUD)
    for s, tag in ((1, 'l'), (-1, 'r')):
        part('box', j['shoulder_' + tag], (s * 0.03, 0, 0.04), (0.15, 0.17, 0.06), rot=(0, -25 * s, 0), m=BONE)

    h = j['head']
    h.scale = (1.1, 1.1, 1.1)
    part('ball', h, (0, 0, 0.14), (0.22, 0.24, 0.26), m=BONE, smooth=True)                      # skull
    part('box', h, (0, -0.06, 0.03), (0.15, 0.11, 0.07), m=BONE)
    for s in (1, -1):
        part('ball', h, (s * 0.05, -0.098, 0.15), (0.068, 0.04, 0.08), m='dark', outline=0)
        part('ball', h, (s * 0.05, -0.115, 0.145), (0.03, 0.02, 0.03), m='accent')
    part('box', h, (0, -0.113, 0.06), (0.09, 0.01, 0.014), m='accent')
    HAIRW = '#4d5366/cloth'
    part('ball', h, (0, 0.045, 0.2), (0.25, 0.25, 0.2), m=HAIRW, smooth=True, outline=0.01)        # long pale hair
    mirror(lambda s: part('ball', h, (s * 0.1, 0.02, 0.06), (0.06, 0.09, 0.24), m=HAIRW, smooth=True, outline=0.008))
    hair = r.add_joint('hair', 'head', (0, 0.08, 0.2))
    part('cone', hair, (0, 0, 0), (0.22, 0.12, 0.6), rot=(180, 0, 0), m=HAIRW, base=True, verts=10, smooth=True, outline=0.01)
    r.tick.append(lambda rig: rig.j['hair'].rotation_euler.__setitem__(0, 0.35 + 0.12 * math.sin(TAU * rig.phase)
                                                                        + (0.3 if rig.action in ('move', 'special') else 0)))

    wisps = [part('cone', h, (s * 0.08, 0.02, 0.26), (0.06, 0.06, 0.28), rot=(0, -18 * s, 0), m='accent', base=True) for s in (1, -1)]
    wisps.append(part('cone', h, (0, 0.03, 0.29), (0.07, 0.07, 0.36), m='accent', base=True))
    for s, tag in ((1, 'l'), (-1, 'r')):
        wisps.append(part('cone', j['shoulder_' + tag], (s * 0.06, 0.03, 0.06), (0.07, 0.07, 0.32), rot=(0, -20 * s, 0), m='accent', base=True))
    r.tick.append(flicker(wisps, amount=0.3, speed=2))

    w = r.add_joint('weapon', 'elbow_r', (0, 0, -0.3))
    rod(w, (0, 0, 0.55), (0, 0, -1.15), 0.026, m=FRAME, verts=8)
    part('cyl', w, (0, 0, -1.15), (0.08, 0.08, 0.12), m='metal', verts=8)
    part('ring', w, (0, 0, -1.1), (0.1, 0.1, 0.1), m='accent', minor=0.15)
    part('cone', w, (0, 0.36, -1.2), (0.03, 0.14, 0.78), rot=(-78, 0, 0), m='accent', verts=4)     # the blade
    r.add_joint('haft', 'weapon', (0, 0, -0.42))
    r.ik['l'] = ('haft', 0.29, (0.6, 0.2, -1.0))
    r.ik_default = 1.0
    r.set_rest(shoulder_r=(-0.2, 0.2, 0), elbow_r=(-1.2, 0, 0), weapon=(-1.45, 0, 0), shoulder_l=(-0.3, -0.1, 0))

    slash = [part('arc', j['root'], (0, -0.45, 0.95), (1.25, 1.25, 1.25), rot=(90, 0, 90), m='accent', minor=0.03, verts=28)]
    r.fx['slash'] = slash
    raise_ = {'shoulder_r': (-1.6, -0.2, 0), 'elbow_r': -0.3, 'weapon': (0.9, 0, 0), 'torso': -0.15, 'head': -0.1}
    chop = {'shoulder_r': (-0.6, -0.2, 0), 'elbow_r': 0.5, 'weapon': (-0.6, 0, 0), 'torso': 0.35, 'hip_l': -0.4, 'knee_l': 0.3}
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.3, {'rots': raise_}),
        (0.5, {'rots': chop, 'hips': (0, -0.2, 0), 'fx': {'slash': 1.0}}),
        (0.65, {'rots': chop, 'hips': (0, -0.2, 0), 'fx': {'slash': 1.15}}), (1.0, {}),
    ])

    ring = [part('ring', j['root'], (0, 0, 0.03), (1.4, 1.4, 1.4), m='accent', minor=0.03, verts=40)]
    flare = [part('cone', h, (s * 0.1, 0.02, 0.24), (0.1, 0.1, 0.55), rot=(0, -22 * s, 0), m='accent', base=True) for s in (1, -1, 0)]
    r.fx['ring'], r.fx['flare'] = ring, flare
    spread = {'shoulder_l': (-0.5, -1.1, 0), 'shoulder_r': (-0.5, 0.6, 0), 'head': -0.4, 'torso': -0.25}
    r.specials['special'] = (8, lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.15, {'rots': spread, 'ik': 0, 'fx': {'flare': 0.6, 'ring': 0.6}}),
        (0.3, {'rots': spread, 'ik': 0, 'fx': {'flare': 1.0, 'ring': 1.0}}),
        (0.42, {'rots': raise_, 'fx': {'flare': 1.0, 'ring': 1.3}}),
        (0.55, {'rots': chop, 'hips': (0, -0.25, 0), 'fx': {'slash': 1.2, 'flare': 0.8}}),
        (0.7, {'rots': chop, 'hips': (0, -0.25, 0), 'fx': {'slash': 1.35}}), (1.0, {}),
    ]))
    return r, {'scale': 3.0, 'target': 1.25, 'token': 2.1, 'token_target': 1.15, 'portrait': (1.6, 1.62)}


# ---------------------------------------------------------------- Rootwarden: biopunk grafter, roots into the ground
def rootwarden():
    r = Rig(hip_height=0.88, shoulder_x=0.27, shoulder_z=0.55, hip_x=0.12, thigh=0.44, upper_arm=0.29, neck_z=0.66)
    j = r.j
    BARK, BARK2, MOSS, SUIT, TECH = '#3e3226/cloth', '#4f3f2c/cloth', '#2a4a30/cloth', '#18261e/cloth', '#4a5a52/metal'
    SKIN = '#a8785a/cloth'
    human_body(r, FEMALE, SUIT, TECH.replace('metal', 'cloth'), SKIN, fore_len=0.27, legs=BARK)
    boots(r, 0.14, 0.26, 0.12, BARK2, cuff=BARK)
    hp = j['hips']
    part('ring', hp, (0, 0, 0.05), (0.3, 0.24, 0.22), m=BARK, minor=0.14)
    for s, tag in ((1, 'l'), (-1, 'r')):
        part('box', j['hip_' + tag], (s * 0.04, 0, -0.17), (0.14, 0.2, 0.38), m=MOSS)
    part('box', hp, (0, 0.12, -0.15), (0.28, 0.04, 0.36), m=MOSS)
    # root cables from her back down into the ground
    for x, back in ((-0.12, 0.5), (0.0, 0.6), (0.12, 0.5)):
        p0, p1, p2, p3 = (x, 0.13, 0.1), (x * 1.4, 0.24, -0.55), (x * 2.2, back, -0.85), (x * 3.4, back + 0.4, -0.87)
        rod(hp, p0, p1, 0.035, m=BARK2)
        rod(hp, p1, p2, 0.03, m=BARK2)
        rod(hp, p2, p3, 0.024, m=BARK2)
        part('ball', hp, p2, (0.065, 0.065, 0.065), m='accent')
        part('cyl', hp, p3, (0.1, 0.1, 0.015), m='accent', verts=10)

    t = j['torso']
    part('box', t, (0, -0.11, 0.42), (0.24, 0.06, 0.16), rot=(5, 0, 4), m=BARK)
    part('box', t, (0.02, -0.1, 0.26), (0.22, 0.06, 0.14), rot=(-4, 0, -6), m=BARK2)
    part('box', t, (0, 0.12, 0.32), (0.3, 0.07, 0.38), m=BARK)
    mirror(lambda s: part('box', t, (s * 0.05, -0.143, 0.42), (0.014, 0.01, 0.12), rot=(0, 10 * s, 0), m='accent'))
    part('box', t, (0, -0.135, 0.26), (0.14, 0.01, 0.014), m='accent')
    for s, tag in ((1, 'l'), (-1, 'r')):
        part('ball', j['shoulder_' + tag], (s * 0.02, 0, 0.04), (0.18, 0.2, 0.12), m=MOSS, smooth=True)
    bracers(r, 0.11, 0.2, BARK)
    part('box', j['elbow_l'], (0.057, 0, -0.14), (0.01, 0.02, 0.18), m='accent')

    h = j['head']
    h.scale = (1.15, 1.15, 1.15)
    human_head(h, SKIN, MOSS, eyes='accent')
    part('ball', h, (0, 0.03, 0.2), (0.215, 0.235, 0.16), m=MOSS, smooth=True, outline=0.01)       # mossy hair
    mirror(lambda s: part('ball', h, (s * 0.1, 0.03, 0.05), (0.06, 0.08, 0.24), m=MOSS, smooth=True, outline=0.008))
    part('ball', h, (0, 0.09, 0.05), (0.16, 0.08, 0.26), m=MOSS, smooth=True, outline=0.008)
    mirror(lambda s: part('box', h, (s * 0.085, -0.08, 0.1), (0.04, 0.04, 0.06), rot=(0, 0, 25 * s), m=BARK2, bevel=0.01))  # bark on her cheeks
    part('box', h, (0, -0.1, 0.205), (0.12, 0.03, 0.03), m=BARK2, bevel=0.01)
    for s in (1, -1):                                                                  # branch antlers with glowing leaves
        rod(h, (s * 0.08, 0.0, 0.25), (s * 0.24, 0.04, 0.53), 0.022, m=BARK2)
        rod(h, (s * 0.16, 0.02, 0.39), (s * 0.32, 0.0, 0.44), 0.016, m=BARK2)
        rod(h, (s * 0.2, 0.03, 0.46), (s * 0.22, -0.06, 0.62), 0.014, m=BARK2)
        for tip in ((s * 0.24, 0.04, 0.54), (s * 0.33, 0.0, 0.45), (s * 0.22, -0.06, 0.63)):
            part('gem', h, tip, (0.06, 0.03, 0.09), rot=(0, 25 * s, 0), m='accent')

    st = r.add_joint('staff', 'elbow_r', (0, 0, -0.3))
    rod(st, (0, 0, 0.6), (0, 0, -1.0), 0.035, m=BARK2, verts=7)
    for z in (0.25, -0.45):
        part('ball', st, (0, 0.01, z), (0.09, 0.09, 0.12), m=BARK)
    part('ball', st, (0, 0, -1.12), (0.12, 0.12, 0.12), m='accent')
    for k in range(3):
        a = k * TAU / 3
        mid = (0.09 * math.cos(a), 0.09 * math.sin(a), -1.12)
        rod(st, (0, 0, -0.98), mid, 0.014, m=BARK2)
        rod(st, mid, (0, 0, -1.27), 0.012, m=BARK2)
    r.set_rest(shoulder_r=(-0.2, 0.2, 0), elbow_r=(-1.2, 0, 0), staff=(-1.4, 0, 0), shoulder_l=(0.1, -0.25, 0), elbow_l=(-0.4, 0, 0))

    spark = [part('ring', j['root'], (0, -0.95, 0.03), (0.6, 0.6, 0.6), m='accent', minor=0.04, verts=32)]
    r.fx['spark'] = spark
    up = {'shoulder_r': (-1.5, -0.2, 0), 'staff': (0.6, 0, 0), 'torso': -0.12}
    strike = {'shoulder_r': (-0.5, -0.2, 0), 'staff': (-0.7, 0, 0), 'torso': 0.3, 'hip_l': -0.35, 'knee_l': 0.3}
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.3, {'rots': up}),
        (0.5, {'rots': strike, 'hips': (0, -0.15, 0), 'fx': {'spark': 0.7}}),
        (0.7, {'rots': strike, 'hips': (0, -0.15, 0), 'fx': {'spark': 1.2}}), (1.0, {}),
    ])

    sp = r.add_joint('spikes', 'root', (0, -0.75, 0))
    spikes = []
    for k in range(7):
        a = k * TAU / 7
        rad = 0.0 if k == 0 else 0.2
        tilt = (math.degrees(-0.35 * math.sin(a)) if k else 0, math.degrees(0.35 * math.cos(a)) if k else 0, 0)
        spikes.append(part('cone', sp, (rad * math.cos(a), rad * math.sin(a), 0), (0.14, 0.14, 0.6 if k == 0 else 0.42), rot=tilt, m=BARK2, base=True, verts=6))
        spikes.append(part('cone', sp, (rad * math.cos(a), rad * math.sin(a), 0.0), (0.06, 0.06, 0.7 if k == 0 else 0.5), rot=tilt, m='accent', base=True, verts=5))
    spikes.append(part('ring', sp, (0, 0, 0.02), (0.75, 0.75, 0.75), m='accent', minor=0.04, verts=32))
    group(r, 'spikes', sp, spikes)
    crack = [part('box', j['root'], (0.03 * (-1) ** k, -0.2 - 0.15 * k, 0.012), (0.03, 0.17, 0.01), rot=(0, 0, 18 * (-1) ** k), m='accent') for k in range(4)]
    r.fx['crack'] = crack
    plant_up = {'shoulder_r': (-1.0, -0.2, 0), 'elbow_r': 0.6, 'staff': (-0.5, 0, 0), 'torso': -0.1}
    plant = {'shoulder_r': (0.25, -0.2, 0), 'elbow_r': 0.3, 'staff': (-0.2, 0, 0), 'torso': 0.25, 'hip_l': -0.3, 'knee_l': 0.5, 'knee_r': 0.3}
    r.specials['special'] = (8, lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.25, {'rots': plant_up}),
        (0.4, {'rots': plant, 'fx': {'crack': 1.0}}),
        (0.52, {'rots': plant, 'fx': {'crack': 1.0, **grow('spikes', 0.45)}}),
        (0.65, {'rots': plant, 'fx': {'crack': 1.0, **grow('spikes', 1.0)}}),
        (0.8, {'rots': plant, 'fx': grow('spikes', 1.08)}), (1.0, {}),
    ]))
    return r, {'scale': 3.0, 'target': 1.25, 'token': 2.2, 'token_target': 1.2, 'portrait': (1.5, 1.75)}


# ---------------------------------------------------------------- Swarmkeeper: hex carapace, a hive pack and drones
def drone(parent, loc, chitin):
    part('gem', parent, (0, 0, 0), (0.2, 0.2, 0.15), m=chitin, outline=0.012)
    part('cone', parent, (0, 0, -0.1), (0.1, 0.1, 0.1), rot=(180, 0, 0), m=chitin, verts=4)
    part('ball', parent, (0, -0.085, 0.0), (0.075, 0.05, 0.075), m='accent')
    mirror(lambda s: part('box', parent, (s * 0.14, 0, 0.03), (0.12, 0.04, 0.015), rot=(0, 0, 0), m=chitin, outline=0.008))
    part('ring', parent, (0, 0, 0.05), (0.3, 0.3, 0.3), m='accent', minor=0.04)


def swarmkeeper():
    r = Rig(hip_height=0.9, shoulder_x=0.28, shoulder_z=0.56, hip_x=0.12, thigh=0.45, upper_arm=0.29, neck_z=0.68)
    j = r.j
    CARA, CARA2, SUIT, CHITIN = '#2e4052/metal', '#41586f/metal', '#19222d/cloth', '#55667a/metal'
    SKIN = '#c49a7a/cloth'
    human_body(r, FEMALE, SUIT, CARA.replace('metal', 'cloth'), SKIN, fore_len=0.27)
    boots(r, 0.15, 0.27, 0.12, CARA2, cuff=CARA)
    bracers(r, 0.12, 0.2, CARA)
    for tag in ('l', 'r'):
        part('cyl', j['knee_' + tag], (0, -0.07, -0.02), (0.13, 0.13, 0.04), rot=(90, 30, 0), m=CARA2, verts=6)
    hp = j['hips']
    part('ring', hp, (0, 0, 0.06), (0.3, 0.24, 0.24), m=CARA2, minor=0.14)
    t = j['torso']
    part('cyl', t, (0, -0.12, 0.38), (0.26, 0.26, 0.06), rot=(90, 30, 0), m=CARA2, verts=6)
    part('cyl', t, (0, -0.152, 0.38), (0.1, 0.1, 0.02), rot=(90, 30, 0), m='accent', verts=6)
    mirror(lambda s: part('cyl', t, (s * 0.1, -0.1, 0.22), (0.13, 0.13, 0.05), rot=(90, 30, 0), m=CARA, verts=6))
    for s, tag in ((1, 'l'), (-1, 'r')):
        part('cyl', j['shoulder_' + tag], (s * 0.02, 0, 0.06), (0.18, 0.18, 0.07), rot=(0, -15 * s, 0), m=CARA2, verts=6)
    part('cyl', j['elbow_r'], (0, -0.06, -0.15), (0.06, 0.06, 0.015), rot=(90, 30, 0), m='accent', verts=6)
    part('box', t, (0, 0.2, 0.36), (0.34, 0.13, 0.4), m=CARA)                         # hive pack
    for x, z in ((-0.08, 0.24), (0.08, 0.24), (-0.15, 0.36), (0.0, 0.36), (0.15, 0.36), (-0.08, 0.48), (0.08, 0.48)):
        part('cyl', t, (x, 0.29, z), (0.12, 0.12, 0.1), rot=(90, 30, 0), m=CARA2, verts=6, outline=0.01)
        part('cyl', t, (x, 0.342, z), (0.075, 0.075, 0.015), rot=(90, 30, 0), m='accent', verts=6)

    h = j['head']
    h.scale = (1.15, 1.15, 1.15)
    human_head(h, SKIN, '#2a2220/cloth')
    part('ball', h, (0, 0.03, 0.195), (0.21, 0.225, 0.15), m='#2a2220/cloth', smooth=True, outline=0.01)   # hair
    part('ball', h, (0, 0.1, 0.24), (0.09, 0.09, 0.09), m='#2a2220/cloth', smooth=True, outline=0.008)     # bun
    mirror(lambda s: part('ball', h, (s * 0.098, -0.02, 0.08), (0.05, 0.08, 0.17), m='#2a2220/cloth', smooth=True, outline=0.008))
    part('cone', h, (0, 0.12, 0.2), (0.08, 0.07, 0.3), rot=(170, 0, 0), m='#2a2220/cloth', base=True, verts=10, smooth=True, outline=0.008)
    part('cyl', h, (0, -0.105, 0.15), (0.065, 0.05, 0.21), rot=(0, 90, 0), m='dark', verts=6, outline=0.008)   # hex visor
    part('box', h, (0, -0.132, 0.165), (0.15, 0.01, 0.018), m='accent')
    part('box', h, (0, -0.132, 0.135), (0.1, 0.01, 0.016), m='accent')
    part('ring', h, (0, 0.01, 0.22), (0.215, 0.235, 0.2), m=CARA2, minor=0.05)          # headband
    for s in (1, -1):
        rod(h, (s * 0.07, -0.02, 0.26), (s * 0.15, -0.07, 0.46), 0.011, m='metal')
        part('gem', h, (s * 0.15, -0.07, 0.47), (0.04, 0.04, 0.04), m='accent')

    sw = r.add_joint('swarm', 'hips', (0, 0, 0.55))
    rest = {}
    for k, (deg, z) in enumerate(((30, 0.22), (120, -0.05), (210, 0.27), (300, 0.0))):
        a = math.radians(deg)
        loc = (0.62 * math.cos(a), 0.62 * math.sin(a), z)
        d = r.add_joint(f'drone{k}', 'swarm', loc, rest_loc=True)
        drone(d, loc, CHITIN)
        rest[k] = loc
    r.tick.append(spin('swarm', 1, only=('idle', 'move', 'hit')))
    r.set_rest(shoulder_r=(-0.25, 0.15, 0), elbow_r=(-0.6, 0, 0), shoulder_l=(0, -0.15, 0), elbow_l=(-0.3, 0, 0))

    zap = [part('ball', sw, (0, -1.25, 0.0), (0.22, 0.22, 0.22), m='accent'), part('ring', sw, (0, -1.25, 0.0), (0.42, 0.42, 0.42), rot=(90, 0, 0), m='accent', minor=0.05)]
    r.fx['zap'] = zap
    point = {'shoulder_r': (-1.2, 0, 0.2), 'elbow_r': 0.5, 'torso': (0, 0, -0.2)}
    out = {'drone0': (0.1, -1.15, 0.05), 'drone2': (-0.12, -1.1, 0.2), 'drone1': (0.4, -0.3, 0.0), 'drone3': (-0.35, -0.25, 0.1)}
    half = {k: tuple((a + b) / 2 for a, b in zip(v, rest[int(k[-1])])) for k, v in out.items()}
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.2, {'rots': point}), (0.42, {'rots': point, 'locs': out}),
        (0.5, {'rots': point, 'locs': out, 'fx': {'zap': 1.0}}), (0.62, {'rots': point, 'locs': out, 'fx': {'zap': 0.7}}),
        (0.8, {'rots': point, 'locs': half}), (1.0, {}),
    ])

    la = r.add_joint('launch', 'torso', (0, 0.3, 0.6), rest_loc=True)
    newd = r.add_joint('newdrone', 'launch', (0, 0, 0))
    drone(newd, (0, 0, 0), CHITIN)
    new_parts = list(newd.children)
    r.fx['new'] = new_parts
    mark = [part('ring', j['root'], (0, -0.8, 0.02), (0.8, 0.8, 0.8), m='accent', minor=0.04, verts=6, poly=True)]
    r.fx['mark'] = mark
    wide = {f'drone{k}': (0.82 * math.cos(math.radians(d)), 0.82 * math.sin(math.radians(d)), 0.3) for k, d in enumerate((20, 110, 200, 290))}
    call = {'shoulder_r': (-2.0, 0.4, 0), 'shoulder_l': (-2.0, -0.4, 0), 'elbow_r': 0.4, 'elbow_l': 0.0, 'head': -0.2, 'torso': -0.1}
    r.specials['special'] = (8, lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.25, {'rots': call, 'locs': wide, 'fx': {'new': 1.0}}),
        (0.45, {'rots': call, 'locs': {**wide, 'launch': (0, 0.0, 1.15)}, 'fx': {'new': 1.0, 'mark': 0.7}}),
        (0.65, {'rots': call, 'locs': {**wide, 'launch': (0.12, -0.7, 0.55)}, 'fx': {'new': 1.0, 'mark': 1.0}}),
        (0.85, {'locs': {'launch': (0.12, -0.75, 0.5)}, 'fx': {'new': 1.0}}), (1.0, {}),
    ]))
    return r, {'scale': 3.0, 'target': 1.25, 'token': 2.3, 'token_target': 1.2, 'portrait': (1.45, 1.65)}


# ---------------------------------------------------------------- Aeronaut, skinned: a person in a flight suit
def aeronaut():
    r = Rig(hip_height=0.86, shoulder_x=0.26, shoulder_z=0.54, hip_x=0.1, thigh=0.43, upper_arm=0.28, neck_z=0.64)
    j = r.j
    SUIT, ARMOR, DARK2, SCARF = '#3a4a63/cloth', '#8996a8/metal', '#1c222c/metal', '#5a2c2a/cloth'
    SKIN, HAIR, LEATHER, GLOVE = '#c8956f/cloth', '#8a3a1e/cloth', '#4a3426/cloth', '#24262c/cloth'
    human_body(r, FEMALE, SUIT, GLOVE, SKIN)

    shin = r.hip_height - r.thigh
    for tag in ('l', 'r'):
        kn = j['knee_' + tag]
        part('box', kn, (0, -0.045, 0), (0.1, 0.05, 0.1), m=ARMOR)
        part('box', kn, (0, -0.035, -shin + 0.055), (0.13, 0.24, 0.11), m=DARK2)       # boots
        part('box', kn, (0, 0.0, -shin + 0.15), (0.11, 0.11, 0.12), m=DARK2)
        part('box', j['shoulder_' + tag], (0, 0, -0.02), (0.13, 0.13, 0.08), m=ARMOR)

    hp, t = j['hips'], j['torso']
    part('ring', hp, (0, 0, 0.07), (0.25, 0.2, 0.2), m=DARK2, minor=0.12)
    part('box', hp, (0, -0.1, 0.07), (0.06, 0.02, 0.04), m='accent')
    part('box', t, (0, -0.112, 0.38), (0.24, 0.05, 0.18), m=ARMOR)
    mirror(lambda s: part('box', t, (s * 0.075, -0.125, 0.3), (0.035, 0.02, 0.34), m=DARK2))
    part('box', t, (0, -0.14, 0.42), (0.1, 0.01, 0.022), m='accent')
    sc = r.add_joint('scarf', 'torso', (0, 0.08, 0.6))
    part('ring', t, (0, 0, 0.6), (0.17, 0.16, 0.16), m=SCARF, minor=0.2)
    part('box', sc, (0, 0, -0.22), (0.08, 0.025, 0.46), m=SCARF)

    part('box', t, (0, 0.19, 0.36), (0.3, 0.14, 0.32), m=DARK2)                           # jetpack
    flames = []
    for s in (1, -1):
        part('cyl', t, (s * 0.12, 0.26, 0.32), (0.12, 0.12, 0.38), m=ARMOR, verts=10)
        part('frustum', t, (s * 0.12, 0.26, 0.09), (0.14, 0.14, 0.1), rot=(180, 0, 0), m='dark', verts=10)
        flames.append(part('cone', t, (s * 0.12, 0.26, 0.04), (0.1, 0.1, 0.36), rot=(180, 0, 0), m='accent', base=True, verts=8))
        fin = part('box', t, (s * 0.29, 0.23, 0.44), (0.36, 0.03, 0.11), rot=(0, 25 * s, 20 * s), m=ARMOR)
        part('box', fin, (0, -0.02, -0.05), (0.32, 0.01, 0.02), m='accent')

    h = j['head']
    h.scale = (1.18, 1.18, 1.18)   # a slightly big head reads better at sprite size
    human_head(h, SKIN, HAIR)
    part('ball', h, (0, 0.03, 0.215), (0.215, 0.235, 0.16), m=LEATHER, smooth=True, outline=0.012)   # flight cap
    mirror(lambda s: part('box', h, (s * 0.103, 0.01, 0.12), (0.035, 0.08, 0.1), m=LEATHER))
    part('box', h, (0, -0.09, 0.185), (0.15, 0.035, 0.035), m=HAIR, bevel=0.01)                       # fringe
    mirror(lambda s: part('ball', h, (s * 0.095, -0.03, 0.09), (0.04, 0.06, 0.13), rot=(0, 6 * s, 0), m=HAIR, smooth=True, outline=0.008))
    part('ring', h, (0, 0.03, 0.205), (0.225, 0.245, 0.2), m=DARK2, minor=0.05)
    for s in (1, -1):                                                                                 # goggles, pushed up
        part('cyl', h, (s * 0.043, -0.088, 0.215), (0.07, 0.07, 0.035), rot=(72, 0, 0), m='dark', verts=12, outline=0.01)
        part('ring', h, (s * 0.043, -0.1, 0.22), (0.076, 0.076, 0.076), rot=(72, 0, 0), m='accent', minor=0.1)
        part('ball', h, (s * 0.043, -0.1, 0.22), (0.028, 0.012, 0.028), m='accent')
    pony = r.add_joint('pony', 'head', (0, 0.1, 0.17))
    part('ball', pony, (0, 0, 0), (0.09, 0.09, 0.09), m=HAIR, smooth=True, outline=0.01)
    part('cone', pony, (0, 0.02, -0.02), (0.085, 0.085, 0.26), rot=(180, 0, 0), m=HAIR, base=True, verts=10, smooth=True, outline=0.01)

    def jets(rig):
        fast = rig.action in ('move', 'special')
        for i, f in enumerate(flames):
            f.scale = (1, 1, (1.5 if fast else 1.0) * (1 + 0.22 * math.sin(TAU * 4 * rig.phase + i * 2.1)))
        rig.j['scarf'].rotation_euler[0] = (1.25 if fast else 0.8) + 0.2 * math.sin(TAU * 2 * rig.phase)
        rig.j['pony'].rotation_euler[0] = (1.0 if fast else 0.45) + 0.15 * math.sin(TAU * 2 * rig.phase + 1)
    r.tick.append(jets)

    g = r.add_joint('gun', 'elbow_r', (0, 0, -0.29))
    part('box', g, (0, 0.03, 0), (0.04, 0.09, 0.07), m='dark', outline=0.01)
    part('box', g, (0, -0.04, -0.08), (0.06, 0.1, 0.24), m=DARK2)
    part('cyl', g, (0, -0.04, -0.26), (0.04, 0.04, 0.14), m='metal', verts=8)
    part('box', g, (0, -0.095, -0.08), (0.065, 0.02, 0.16), m='accent')
    r.fx['flash'] = _flash(g, (0, -0.04, -0.32))

    r.ground, r.lift = False, 0.32
    r.set_rest(hip_l=(-0.15, 0, 0), knee_l=(0.35, 0, 0), hip_r=(0.05, 0, 0), knee_r=(0.5, 0, 0),
               shoulder_r=(-0.15, 0.2, 0), elbow_r=(-0.5, 0, 0), shoulder_l=(0.05, -0.25, 0), elbow_l=(-0.4, 0, 0))
    r.overrides['idle'] = lambda rig, t: hover(rig, t, bob=0.06)
    r.overrides['move'] = lambda rig, t: glide(rig, t, lean=0.45)
    aim = {'shoulder_r': (-1.3, -0.2, 0.25), 'elbow_r': 0.45, 'torso': (0, 0, -0.2), 'head': (0.05, 0, 0.15)}
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.25, {'rots': aim}),
        (0.375, {'rots': aim, 'fx': {'flash': 1.0}}), (0.5, {'rots': aim, 'hips': (0, 0.05, 0)}),
        (0.625, {'rots': aim, 'fx': {'flash': 1.0}}), (0.75, {'rots': aim, 'hips': (0, 0.05, 0)}), (1.0, {}),
    ])
    climb = {'torso': -0.2, 'hip_l': 0.1, 'hip_r': 0.2}
    dive = {'torso': 0.55, 'head': -0.4, 'hip_l': 0.6, 'hip_r': 0.7, 'knee_l': 0.2, 'shoulder_r': (-1.0, -0.2, 0.2), 'elbow_r': 0.45}
    r.specials['special'] = (8, lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.25, {'rots': climb, 'hips': (0, 0.12, 0.45)}),
        (0.45, {'rots': dive, 'hips': (0, -0.4, 0.08), 'fx': {'flash': 1.0}}),
        (0.6, {'rots': dive, 'hips': (0, -0.5, 0.02), 'fx': {'flash': 1.0}}),
        (0.8, {'rots': climb, 'hips': (0, -0.3, 0.25)}), (1.0, {}),
    ]))
    return r, {'scale': 3.0, 'target': 1.25, 'token': 2.2, 'token_target': 1.4, 'portrait': (1.3, 1.9)}


CHAMPIONS = {'warden': warden, 'marksman': marksman, 'shade': shade, 'graviton': graviton, 'revenant': revenant,
             'rootwarden': rootwarden, 'swarmkeeper': swarmkeeper, 'aeronaut': aeronaut}
