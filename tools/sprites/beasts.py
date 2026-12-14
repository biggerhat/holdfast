"""The Gauntlet bosses' beasts: alien animals GEN caught and books as headliners (resources/game/gauntlet/beasts.json).

Built like the units (units.py) but bigger: each returns a frame with `board_scale`, so render.py draws it on a larger
canvas (the same detail per pixel) and writes the scale into aim.json, and the board draws the sprite that much larger.
They face -Y with their left side on +X; m='accent' is what takes the side's colour. Four-legged ones hang their legs on
joints of their own (`legs`), walked by `quad_moves`.
"""
import math

from kit import Rig, keyed, mirror, part, rod, TAU

BIG = 1.6          # how much larger than a unit a beast is drawn on the board


def frame(r, k=BIG, size=1.0):
    """The unit frame (scale 3, target 1.25) grown by k, which keeps the feet at the same place in the picture; the model
    is grown by k * size too (they are built about a person's size), so it fills its frame as a unit fills its own."""
    r.j['root'].scale = (k * size,) * 3
    return {'scale': 3.0 * k, 'target': 1.25 * k, 'board_scale': k}


def body_rig(height):
    """A rig with no feet of its own: the body hangs on the torso at `height`, and legs are added with `legs`."""
    r = Rig(hip_height=height, shoulder_x=0.3, shoulder_z=0.3, hip_x=0.2, thigh=height * 0.5, upper_arm=0.3, neck_z=0.4)
    r.ground = False
    return r


def legs(r, spots, height, thick, colour, foot_colour=None, claw=None, knee_back=True):
    """Legs hung from the torso at (x, y) spots: an upper leg to a knee and a lower leg to the ground. Returns their names."""
    names = []
    for i, (x, y) in enumerate(spots):
        n = f'leg{i}'
        top = r.add_joint(n, 'torso', (x, y, 0))
        up = height * 0.5
        part('cyl', top, (0, 0, -up / 2), (thick, thick, up + thick * 0.4), m=colour, verts=8)
        kn = r.add_joint(n + 'k', n, (0, 0, -up))
        part('ball', kn, (0, 0, 0), (thick * 1.15, thick * 1.15, thick * 1.15), m=colour, smooth=True, outline=0.01)
        low = height - up
        part('cyl', kn, (0, 0, -low / 2), (thick * 0.8, thick * 0.8, low), m=colour, verts=8)
        part('box', kn, (0, -thick * 0.25, -low + 0.04), (thick * 1.3, thick * 1.7, 0.08), m=foot_colour or colour)
        if claw:
            for dx in (-0.4, 0, 0.4):
                part('cone', kn, (dx * thick, -thick * 1.1, -low + 0.03), (0.05, 0.05, 0.16), rot=(-90, 0, 0), m=claw, verts=5)
        r.set_rest(**{n + 'k': 0.25 if knee_back else -0.25, n: -0.12 if knee_back else 0.12})
        names.append(n)
    return names


def quad_moves(r, names, stride=0.35, bob=0.03, heavy=False):
    """Idle (breathing), a diagonal walk, a flinch. Legs 0/3 step together, then 1/2 (and so on round the body)."""
    def step(rig, t, amount):
        p = TAU * t
        rots = {}
        for i, n in enumerate(names):
            ph = p + (math.pi if i in (1, 2, 5) else 0)
            rots[n] = -amount * math.sin(ph)
            rots[n + 'k'] = 0.35 * amount / 0.35 * max(0.0, math.sin(ph + 1.3))
        return rots

    def idle(rig, t):
        b = math.sin(TAU * t)
        rig.pose({'torso': (0.02 * b, 0, 0), 'head': (-0.04 * b, 0, 0.05 * math.sin(TAU * t * 0.5))}, hips=(0, 0, bob * 0.4 * b))

    def move(rig, t):
        rots = step(rig, t, stride)
        rots['torso'] = (0.04 if heavy else 0.02, 0.03 * math.sin(TAU * t), 0.03 * math.sin(TAU * t))
        rots['head'] = (-0.06, 0, 0)
        rig.pose(rots, hips=(0, 0, bob * abs(math.sin(TAU * t))))

    def hurt(rig, t):
        k = math.sin(math.pi * t)
        rig.pose({'torso': (-0.15 * k, 0.1 * k, 0), 'head': (-0.3 * k, 0, 0.2 * k)}, hips=(0, 0.12 * k, 0))

    r.overrides.update({'idle': idle, 'move': move, 'hit': hurt})


# ---------------------------------------------------------------- Ironhide: a shale-plated grazer
def ironhide():
    HIDE, PLATE, DARK, HORN = '#4a4642/cloth', '#6f6a62/metal', '#24221f/cloth', '#cfc6b0/cloth'
    r = body_rig(0.72)
    t, j = r.j['torso'], r.j
    part('ball', t, (0, 0.05, 0.25), (1.15, 1.75, 0.85), m=HIDE, smooth=True, outline=0.02)              # the barrel of a body
    # shale plates down the back, overlapping like a roof, glowing in the cracks
    for row, y in enumerate((-0.6, -0.3, 0.0, 0.3, 0.6)):
        for x in (-0.32, 0.0, 0.32):
            tilt = 25 * (x / 0.32)
            part('gem', t, (x, y, 0.62 - abs(x) * 0.35 - abs(y) * 0.12), (0.36, 0.38, 0.12), rot=(-10, tilt, 0), m=PLATE, outline=0.012)
        part('box', t, (0, y + 0.15, 0.6 - abs(y) * 0.12), (0.7, 0.025, 0.02), m='accent', bevel=0, outline=0)
    mirror(lambda s: part('gem', t, (s * 0.56, 0, 0.2), (0.14, 1.3, 0.5), rot=(0, s * 15, 0), m=PLATE))     # flank plates
    tail = r.add_joint('tail', 'torso', (0, 0.88, 0.25))
    part('cone', tail, (0, 0.25, -0.05), (0.22, 0.22, 0.55), rot=(-100, 0, 0), m=HIDE, verts=8)
    # a low, wide head with a plated brow and two horns swept forward
    r.j['head'].location = (0, -0.95, 0.2)
    h = r.j['head']
    part('ball', h, (0, -0.12, 0), (0.62, 0.7, 0.48), m=HIDE, smooth=True, outline=0.015)
    part('gem', h, (0, -0.15, 0.2), (0.58, 0.5, 0.14), rot=(-15, 0, 0), m=PLATE)
    part('box', h, (0, -0.46, -0.08), (0.4, 0.14, 0.2), m=DARK)                                              # muzzle
    mirror(lambda s: part('ball', h, (s * 0.2, -0.38, 0.1), (0.08, 0.05, 0.05), m='accent'))                 # eyes
    mirror(lambda s: part('cone', h, (s * 0.3, -0.35, 0.05), (0.14, 0.14, 0.5), rot=(-70, s * 25, 0), m=HORN, verts=6))
    names = legs(r, [(0.42, -0.6), (-0.42, -0.6), (0.42, 0.6), (-0.42, 0.6)], 0.72, 0.26, HIDE, DARK)
    quad_moves(r, names, stride=0.28, heavy=True)
    r.fx['shock'] = [part('ring', j['root'], (0, -0.85, 0.03), (1.0, 1.0, 1.0), m='accent', minor=0.05, verts=24)]
    rear = {'torso': -0.35, 'head': 0.15, names[0]: -0.7, names[1]: -0.7}
    slam = {'torso': 0.18, 'head': 0.3, names[0]: 0.2, names[1]: 0.2}
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.35, {'rots': rear, 'hips': (0, 0.15, 0.2)}), (0.5, {'rots': slam, 'hips': (0, -0.2, 0), 'fx': {'shock': 0.6}}),
        (0.7, {'rots': slam, 'hips': (0, -0.2, 0), 'fx': {'shock': 1.1}}), (1.0, {}),
    ])
    return r, frame(r)


# ---------------------------------------------------------------- The Swarm Mother: a wild Choir queen
def swarm_mother():
    CHITIN, SHELL, WING, LEG = '#2b3a2a/metal', '#46603f/metal', '#9fb4a8/cloth', '#1d261c/metal'
    r = body_rig(0.95)
    t, j = r.j['torso'], r.j
    part('ball', t, (0, -0.1, 0.15), (0.75, 0.8, 0.6), m=SHELL, smooth=True, outline=0.015)              # thorax
    ab = r.add_joint('abdomen', 'torso', (0, 0.45, 0.1))
    part('ball', ab, (0, 0.55, 0.1), (1.15, 1.5, 1.0), m=CHITIN, smooth=True, outline=0.02)                # the swollen brood sac
    for i, y in enumerate((0.1, 0.4, 0.7, 1.0)):                                                           # bands, and eggs glowing through
        part('ring', ab, (0, y, 0.1), (1.12 - abs(y - 0.55) * 0.5, 1.0, 0.95 - abs(y - 0.55) * 0.5), rot=(90, 0, 0), m=SHELL, minor=0.04)
    for x, y, z in ((0.3, 0.45, 0.45), (-0.25, 0.7, 0.4), (0.05, 0.95, 0.5), (-0.4, 0.35, 0.2), (0.42, 0.85, 0.15)):
        part('ball', ab, (x, y, z), (0.16, 0.16, 0.16), m='accent')
    mirror(lambda s: [part('box', t, (s * 0.55, 0.2, 0.55), (1.1, 0.42, 0.02), rot=(-15, s * 18, s * 25), m=WING, bevel=0, outline=0.006)
                      for _ in (0,)])
    mirror(lambda s: part('box', t, (s * 0.45, 0.5, 0.5), (0.8, 0.3, 0.02), rot=(-10, s * 10, s * 40), m=WING, bevel=0, outline=0.006))
    r.j['head'].location = (0, -0.55, 0.3)
    h = r.j['head']
    part('ball', h, (0, -0.1, 0), (0.45, 0.42, 0.4), m=SHELL, smooth=True, outline=0.012)
    mirror(lambda s: part('ball', h, (s * 0.16, -0.25, 0.06), (0.16, 0.12, 0.14), m='accent'))           # compound eyes
    mirror(lambda s: part('cone', h, (s * 0.1, -0.35, -0.16), (0.07, 0.07, 0.3), rot=(150, s * 20, 0), m=LEG, verts=5))  # mandibles
    for k, ang in enumerate((-30, -10, 10, 30)):                                                             # a crown of feelers
        rod(h, (ang / 150, -0.05, 0.18), (ang / 60, 0.1, 0.62 - abs(ang) / 200), 0.018, m=LEG)
        part('ball', h, (ang / 60, 0.1, 0.62 - abs(ang) / 200), (0.06, 0.06, 0.06), m='accent')
    names = legs(r, [(0.36, -0.35), (-0.36, -0.35), (0.42, 0.0), (-0.42, 0.0), (0.36, 0.35), (-0.36, 0.35)], 0.95, 0.07, LEG,
                 claw=LEG, knee_back=False)
    for n in names:                                                                                          # legs splay out
        side = 1 if r.j[n].location[0] > 0 else -1
        r.rest[n] = (r.rest[n][0], side * 0.35, 0)
    quad_moves(r, names, stride=0.3, bob=0.04)
    r.fx['spray'] = [part('ball', h, (0, -0.55, -0.05), (0.3, 0.42, 0.3), m='accent')]
    pulse = {'abdomen': -0.25, 'torso': 0.15, 'head': 0.25}
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.3, {'rots': {'abdomen': 0.2, 'torso': -0.12, 'head': -0.2}, 'hips': (0, 0.08, 0.05)}),
        (0.45, {'rots': pulse, 'hips': (0, -0.15, 0), 'fx': {'spray': 1.0}}), (0.6, {'rots': pulse, 'hips': (0, -0.15, 0), 'fx': {'spray': 0.6}}),
        (1.0, {}),
    ])
    return r, frame(r)


# ---------------------------------------------------------------- The Spinecaster: a quill-throwing stalker of the dust flats
def spinecaster():
    SKIN, BELLY, QUILL, DARK = '#8a6a48/cloth', '#c2a27a/cloth', '#e6dcc4/cloth', '#3a2a1c/cloth'
    r = body_rig(0.55)
    t, j = r.j['torso'], r.j
    part('ball', t, (0, 0.05, 0.1), (0.8, 1.9, 0.55), m=SKIN, smooth=True, outline=0.018)                # long low body
    part('ball', t, (0, 0.05, -0.05), (0.65, 1.6, 0.35), m=BELLY, smooth=True, outline=0.0)
    q = r.add_joint('quills', 'torso', (0, 0.1, 0.32))
    for i, y in enumerate((-0.55, -0.3, -0.05, 0.2, 0.45, 0.7)):                                           # a fan of quills down the spine
        for x in (-0.22, 0.0, 0.22):
            ln = 0.5 + 0.25 * (1 - abs(y - 0.1))
            part('cone', q, (x, y, ln / 2 - 0.05), (0.06, 0.06, ln), rot=(15 + y * 10, x * 90, 0), m=QUILL, verts=5, outline=0.006)
            part('cone', q, (x * 1.05, y + 0.03, ln - 0.08), (0.04, 0.04, 0.14), rot=(15 + y * 10, x * 90, 0), m='accent', verts=5, outline=0)
    tail = r.add_joint('tail', 'torso', (0, 0.95, 0.1))
    part('cone', tail, (0, 0.6, 0.0), (0.3, 0.3, 1.3), rot=(-92, 0, 0), m=SKIN, verts=8)
    part('cone', tail, (0, 1.05, 0.12), (0.18, 0.18, 0.5), rot=(-60, 0, 0), m=QUILL, verts=5)
    r.j['head'].location = (0, -0.95, 0.2)
    h = r.j['head']
    part('ball', h, (0, -0.2, 0), (0.38, 0.7, 0.3), m=SKIN, smooth=True, outline=0.014)                  # a long, flat skull
    part('box', h, (0, -0.48, -0.1), (0.22, 0.3, 0.08), m=DARK)
    mirror(lambda s: part('gem', h, (s * 0.16, -0.25, 0.1), (0.1, 0.12, 0.05), rot=(0, 0, s * 20), m='accent'))
    mirror(lambda s: part('cone', h, (s * 0.12, 0.12, 0.12), (0.06, 0.06, 0.4), rot=(-50, s * 30, 0), m=QUILL, verts=5))
    names = legs(r, [(0.42, -0.6), (-0.42, -0.6), (0.42, 0.55), (-0.42, 0.55)], 0.55, 0.13, SKIN, DARK, claw=DARK)
    for n in names:                                                                                          # lizard legs splay sideways
        side = 1 if r.j[n].location[0] > 0 else -1
        r.rest[n] = (r.rest[n][0], side * 0.45, 0)
    quad_moves(r, names, stride=0.4, bob=0.02)
    r.fx['flash'] = [part('cone', q, (0, -0.9, 0.55), (0.12, 0.12, 0.7), rot=(-80, 0, 0), m='accent', verts=5),
                     part('cone', q, (0.18, -0.85, 0.5), (0.1, 0.1, 0.55), rot=(-80, 0, -10), m='accent', verts=5)]
    raise_ = {'quills': -0.45, 'torso': -0.12, 'tail': 0.3, 'head': -0.15}
    throw = {'quills': 0.35, 'torso': 0.12, 'tail': -0.2, 'head': 0.1}
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.35, {'rots': raise_, 'hips': (0, 0.08, 0.04)}), (0.48, {'rots': throw, 'hips': (0, -0.12, 0), 'fx': {'flash': 1.0}}),
        (0.62, {'rots': throw, 'hips': (0, -0.12, 0), 'fx': {'flash': 0.7}}), (1.0, {}),
    ])
    return r, frame(r)


# ---------------------------------------------------------------- The Veilstalker: a predator half out of the world
def veilstalker():
    HIDE, DARK, BONE, SKULL = '#2a2533/cloth', '#141118/cloth', '#bdb4c8/cloth', '#6e6680/cloth'
    r = body_rig(1.0)
    t, j = r.j['torso'], r.j
    part('ball', t, (0, 0.1, 0.15), (0.6, 1.45, 0.55), rot=(-12, 0, 0), m=HIDE, smooth=True, outline=0.016)    # lean, deep-chested
    part('ball', t, (0, -0.45, 0.25), (0.62, 0.6, 0.65), m=HIDE, smooth=True, outline=0.014)
    for y in (-0.35, -0.05, 0.25, 0.55):                                                                   # veil stripes that shimmer
        part('ring', t, (0, y, 0.15 - y * 0.15), (0.58, 0.58, 0.52), rot=(90, 0, 0), m='accent', minor=0.025, verts=16)
    for y in (-0.6, -0.4, -0.2, 0.0, 0.2, 0.4):                                                            # a ridge of spines
        part('cone', t, (0, y, 0.5 - y * 0.15), (0.06, 0.06, 0.32 - abs(y) * 0.2), rot=(25, 0, 0), m=DARK, verts=5)
    tail = r.add_joint('tail', 'torso', (0, 0.8, 0.2))
    for k in range(4):
        part('ball', tail, (0, 0.2 + k * 0.22, 0.08 * k), (0.22 - k * 0.04, 0.3, 0.2 - k * 0.04), m=HIDE if k < 3 else 'accent', smooth=True)
    r.j['head'].location = (0, -0.75, 0.45)
    h = r.j['head']
    part('ball', h, (0, -0.28, 0.0), (0.34, 0.9, 0.3), m=SKULL, smooth=True, outline=0.014)                # a long, narrow skull
    part('gem', h, (0, -0.2, 0.13), (0.26, 0.6, 0.1), m=BONE)                                              # its bony crest
    part('ball', h, (0, 0.05, 0.03), (0.42, 0.42, 0.4), m=HIDE, smooth=True)
    for x in (-0.16, -0.06, 0.06, 0.16):                                                                    # four eyes across
        part('ball', h, (x, -0.34, 0.1), (0.06, 0.04, 0.05), m='accent')
    part('box', h, (0, -0.5, -0.12), (0.18, 0.4, 0.05), m=DARK)                                             # the jaw
    for x in (-0.07, 0.07):
        part('cone', h, (x, -0.68, -0.08), (0.04, 0.04, 0.12), rot=(180, 0, 0), m=BONE, verts=4)             # fangs
    names = legs(r, [(0.3, -0.5), (-0.3, -0.5), (0.28, 0.6), (-0.28, 0.6)], 1.0, 0.11, HIDE, DARK, claw=BONE)
    # sickle claws on the forelegs
    for n in names[:2]:
        part('cone', r.j[n + 'k'], (0, -0.2, -0.35), (0.07, 0.07, 0.5), rot=(-120, 0, 0), m=BONE, verts=5)
    quad_moves(r, names, stride=0.45, bob=0.05)
    r.fx['slash'] = [part('arc', j['root'], (0, -0.85, 0.7), (0.9, 0.9, 0.9), rot=(80, 0, 0), m='accent', minor=0.04, verts=20)]
    coil = {'torso': -0.15, 'head': 0.15, names[0]: 0.3, names[1]: 0.3, names[2]: 0.3, names[3]: 0.3}
    lunge = {'torso': 0.2, 'head': 0.25, names[0]: -1.0, names[1]: -0.8, names[2]: 0.5, names[3]: 0.5}
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.3, {'rots': coil, 'hips': (0, 0.15, -0.12)}), (0.45, {'rots': lunge, 'hips': (0, -0.55, 0.1), 'fx': {'slash': 1.0}}),
        (0.6, {'rots': lunge, 'hips': (0, -0.55, 0.05), 'fx': {'slash': 0.8}}), (1.0, {}),
    ])
    return r, frame(r)


# ---------------------------------------------------------------- The Seam Colossus: a mountain on legs
def seam_colossus():
    HIDE, ROCK, DARK = '#5b5048/cloth', '#7c736a/metal', '#2a2420/cloth'
    r = body_rig(1.05)
    t, j = r.j['torso'], r.j
    part('ball', t, (0, 0.1, 0.3), (1.35, 1.5, 1.1), m=HIDE, smooth=True, outline=0.02)                  # hunched trunk
    # half a mountain on its back: rough blocks, and a glowing seam running through them
    for x, y, z, s in ((0, 0.2, 0.95, 0.75), (0.35, 0.0, 0.85, 0.5), (-0.38, 0.35, 0.8, 0.55), (0.1, 0.55, 0.85, 0.5),
                       (-0.15, -0.2, 0.88, 0.42), (0.28, 0.45, 1.15, 0.38), (-0.05, 0.25, 1.35, 0.4)):
        part('gem', t, (x, y, z), (s, s * 1.1, s * 0.9), rot=(x * 40, y * 50, x * y * 90), m=ROCK, outline=0.015)
    rod(t, (-0.3, -0.25, 0.85), (0.05, 0.2, 1.4), 0.03, m='accent')
    rod(t, (0.05, 0.2, 1.4), (0.35, 0.5, 1.0), 0.03, m='accent')
    rod(t, (0.05, 0.2, 1.4), (-0.4, 0.4, 0.9), 0.025, m='accent')
    r.j['head'].location = (0, -0.75, 0.45)
    h = r.j['head']
    part('ball', h, (0, -0.1, 0), (0.55, 0.5, 0.45), m=HIDE, smooth=True, outline=0.015)                  # a small head, slung low
    part('gem', h, (0, -0.05, 0.2), (0.6, 0.4, 0.18), m=ROCK)
    mirror(lambda s: part('ball', h, (s * 0.15, -0.32, 0.05), (0.07, 0.04, 0.05), m='accent'))
    part('box', h, (0, -0.33, -0.15), (0.32, 0.12, 0.12), m=DARK)
    # huge forearms it walks on, knuckles down, and short hind legs
    for side, tag in ((1, 'a'), (-1, 'b')):
        arm = r.add_joint('arm_' + tag, 'torso', (side * 0.62, -0.4, 0.5))
        part('ball', arm, (0, 0, 0), (0.45, 0.45, 0.45), m=HIDE, smooth=True)
        part('cyl', arm, (0, 0, -0.35), (0.34, 0.34, 0.7), m=HIDE, verts=10)
        fist = r.add_joint('fist_' + tag, 'arm_' + tag, (0, 0, -0.75))
        part('cyl', fist, (0, 0, -0.3), (0.42, 0.42, 0.6), m=HIDE, verts=10)
        part('gem', fist, (0, -0.05, -0.68), (0.55, 0.5, 0.35), m=ROCK)
        part('box', fist, (0, -0.28, -0.6), (0.3, 0.02, 0.05), m='accent')
    r.set_rest(arm_a=(0.1, 0.2, 0), arm_b=(0.1, -0.2, 0))
    names = legs(r, [(0.45, 0.6), (-0.45, 0.6)], 1.05, 0.32, HIDE, DARK)

    def move(rig, t):
        p = TAU * t
        s = math.sin(p)
        rig.pose({'arm_a': (0.1 - 0.35 * s, 0.2, 0), 'arm_b': (0.1 + 0.35 * s, -0.2, 0), 'fist_a': 0.2 * max(0, s), 'fist_b': 0.2 * max(0, -s),
                  names[0]: 0.3 * s, names[1]: -0.3 * s, 'torso': (0.05, 0.04 * s, 0.05 * s), 'head': -0.05},
                 hips=(0, 0, 0.04 * abs(s)))

    quad_moves(r, names, stride=0.2, heavy=True)
    r.overrides['move'] = move
    r.fx['shock'] = [part('ring', j['root'], (0, -0.85, 0.03), (1.1, 1.1, 1.0), m='accent', minor=0.06, verts=24)]
    up = {'arm_a': (-2.4, 0.3, 0), 'arm_b': (-2.4, -0.3, 0), 'torso': -0.3, 'head': -0.2}
    down = {'arm_a': (-0.6, 0.15, 0), 'arm_b': (-0.6, -0.15, 0), 'fist_a': 0.3, 'fist_b': 0.3, 'torso': 0.25, 'head': 0.2}
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.35, {'rots': up, 'hips': (0, 0.12, 0.25)}), (0.5, {'rots': down, 'hips': (0, -0.25, 0), 'fx': {'shock': 0.6}}),
        (0.7, {'rots': down, 'hips': (0, -0.25, 0), 'fx': {'shock': 1.2}}), (1.0, {}),
    ])
    return r, frame(r, 1.75, 0.95)


# ---------------------------------------------------------------- The Wellmaw: a beast that drinks the current
def wellmaw():
    SKIN, BELLY, DARK, TOOTH = '#3f4a5e/cloth', '#6b7a8e/cloth', '#151a24/cloth', '#dcd6c6/cloth'
    r = body_rig(0.35)
    t, j = r.j['torso'], r.j
    # a coil on the ground, rising into a neck that ends in a round maw
    for k in range(9):
        a = TAU * k / 9
        part('ball', t, (0.55 * math.cos(a), 0.3 + 0.5 * math.sin(a), 0.0), (0.5, 0.5, 0.42), m=SKIN, smooth=True, outline=0.014)
        part('ring', t, (0.55 * math.cos(a), 0.3 + 0.5 * math.sin(a), 0.0), (0.42, 0.42, 0.42), rot=(90, 0, math.degrees(a)), m='accent',
             minor=0.03, verts=12)
    neck = r.add_joint('neck', 'torso', (0, -0.25, 0.1))
    for k in range(5):
        part('ball', neck, (0, -0.08 * k, 0.22 + k * 0.28), (0.46 - k * 0.03, 0.46 - k * 0.03, 0.4), m=SKIN if k % 2 else BELLY, smooth=True)
    r.j['head'].location = (0, 0, 0)
    r.j['head'].parent = neck
    r.j['head'].location = (0, -0.45, 1.6)
    h = r.j['head']
    part('ball', h, (0, 0, 0), (0.9, 0.7, 0.9), m=SKIN, smooth=True, outline=0.016)
    part('cyl', h, (0, -0.34, 0), (0.62, 0.62, 0.08), rot=(90, 0, 0), m=DARK, verts=16)                    # the open maw
    for k in range(12):                                                                                    # a ring of teeth
        a = TAU * k / 12
        part('cone', h, (0.26 * math.cos(a), -0.38, 0.26 * math.sin(a)), (0.07, 0.07, 0.16), rot=(90, 0, 0), m=TOOTH, verts=4)
    part('ball', h, (0, -0.33, 0), (0.24, 0.05, 0.24), m='accent')                                         # the current it holds
    for k, (x, z) in enumerate(((0.38, 0.32), (-0.38, 0.32), (0.45, -0.1), (-0.45, -0.1))):              # feelers
        rod(h, (x * 0.8, -0.1, z * 0.8), (x * 1.7, -0.2, z * 1.6 + 0.2), 0.03, m=SKIN)
        part('ball', h, (x * 1.7, -0.2, z * 1.6 + 0.2), (0.07, 0.07, 0.07), m='accent')

    def idle(rig, t):
        b = math.sin(TAU * t)
        rig.pose({'neck': (0.05 * b, 0.04 * math.cos(TAU * t), 0), 'head': (-0.05 * b, 0, 0)}, hips=(0, 0, 0.01 * b))

    def move(rig, t):
        b = math.sin(TAU * t)
        rig.pose({'neck': (0.15, 0.1 * b, 0.08 * b), 'torso': (0, 0, 0.05 * b), 'head': (-0.1, 0, 0)}, hips=(0.03 * b, 0, 0))

    def hurt(rig, t):
        k = math.sin(math.pi * t)
        rig.pose({'neck': (-0.35 * k, 0.15 * k, 0), 'head': (-0.3 * k, 0, 0)})

    r.overrides.update({'idle': idle, 'move': move, 'hit': hurt})
    r.fx['drain'] = [part('ball', h, (0, -0.9, 0), (0.35, 0.6, 0.35), m='accent')]
    back = {'neck': -0.35, 'head': -0.2}
    lunge = {'neck': 0.45, 'head': 0.15}
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.3, {'rots': back}), (0.45, {'rots': lunge, 'fx': {'drain': 1.0}}), (0.65, {'rots': lunge, 'fx': {'drain': 0.7}}), (1.0, {}),
    ])
    return r, frame(r)


# ---------------------------------------------------------------- Hollowhorn: a shaggy grazer whose skull is a horn
def hollowhorn():
    FUR, DARK, HORN, SKIN = '#5e4a3a/cloth', '#2c2219/cloth', '#d8cdb4/cloth', '#7a6656/cloth'
    r = body_rig(0.85)
    t, j = r.j['torso'], r.j
    part('ball', t, (0, 0.1, 0.3), (1.25, 1.8, 1.0), m=FUR, smooth=True, outline=0.02)                    # the shaggy bulk
    part('ball', t, (0, -0.45, 0.55), (1.15, 0.8, 0.9), m=FUR, smooth=True, outline=0.016)                 # a high hump of shoulder
    for y in (-0.6, -0.3, 0.0, 0.3, 0.6):                                                                  # long fur hanging down the flanks
        for side in (1, -1):
            part('cone', t, (side * 0.58, y, -0.08), (0.18, 0.18, 0.45), rot=(180, side * 12, 0), m=DARK, verts=5)
    # the throat sac it bellows through, glowing when it fills
    part('ball', t, (0, -0.85, 0.0), (0.5, 0.4, 0.45), m=SKIN, smooth=True)
    part('ball', t, (0, -0.92, 0.0), (0.32, 0.25, 0.3), m='accent')
    r.j['head'].location = (0, -1.0, 0.55)
    h = r.j['head']
    part('ball', h, (0, -0.15, 0), (0.55, 0.65, 0.5), m=FUR, smooth=True, outline=0.015)
    part('box', h, (0, -0.48, -0.1), (0.36, 0.2, 0.22), m=DARK)                                              # muzzle
    mirror(lambda s: part('ball', h, (s * 0.2, -0.38, 0.12), (0.07, 0.05, 0.05), m='accent'))
    # the hollow horns: two great curls swept back and round, ringed where they resound
    for s in (1, -1):
        # a ram's curl on each side of the head: up and back from the brow, round, and forward again under itself
        for k in range(9):
            a = k * 0.7
            rr = 0.36 - 0.025 * k
            pos = (s * (0.36 + 0.035 * k), 0.05 - rr * math.sin(a), 0.12 + rr * math.cos(a))
            sz = 0.26 - 0.017 * k
            part('ball', h, pos, (sz, sz, sz), m=HORN, smooth=True, outline=0.008)
            if k in (2, 5):
                part('ring', h, pos, (sz * 1.05,) * 3, rot=(0, 90, 0), m='accent', minor=0.022, verts=12)
    names = legs(r, [(0.45, -0.6), (-0.45, -0.6), (0.45, 0.65), (-0.45, 0.65)], 0.85, 0.24, FUR, DARK)
    quad_moves(r, names, stride=0.3, heavy=True)
    r.fx['bellow'] = [part('ring', h, (0, -0.6 - 0.15 * k, 0.0), (0.35 + 0.18 * k,) * 3, rot=(90, 0, 0), m='accent', minor=0.035, verts=20)
                      for k in range(3)]
    rear = {'torso': -0.2, 'head': -0.4}
    roar = {'torso': 0.1, 'head': 0.25}
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.35, {'rots': rear, 'hips': (0, 0.1, 0.08)}), (0.5, {'rots': roar, 'hips': (0, -0.15, 0), 'fx': {'bellow': 0.7}}),
        (0.72, {'rots': roar, 'hips': (0, -0.15, 0), 'fx': {'bellow': 1.15}}), (1.0, {}),
    ])
    return r, frame(r)


# ---------------------------------------------------------------- The Ashwing: a gliding ray that breathes what it burns
def ashwing():
    SKIN, BELLY, MEMBRANE, DARK = '#3a2f36/cloth', '#6a5560/cloth', '#7a4f52/cloth', '#1a1418/cloth'
    r = body_rig(1.15)
    t, j = r.j['torso'], r.j
    part('ball', t, (0, 0.05, 0), (0.6, 1.3, 0.42), m=SKIN, smooth=True, outline=0.016)                    # a flat, wide body
    part('ball', t, (0, 0.05, -0.1), (0.45, 1.05, 0.25), m=BELLY, smooth=True)
    for y in (-0.3, 0.0, 0.3):                                                                             # embers glowing through the back
        part('ball', t, (0, y, 0.18), (0.12, 0.12, 0.08), m='accent')
    tail = r.add_joint('tail', 'torso', (0, 0.7, 0))
    for k in range(5):
        part('ball', tail, (0, 0.18 + k * 0.22, -0.03 * k), (0.16 - k * 0.025, 0.26, 0.12 - k * 0.015), m=SKIN, smooth=True)
    part('cone', tail, (0, 1.3, -0.15), (0.14, 0.14, 0.3), rot=(-100, 0, 0), m='accent', verts=5)
    # wings: three ribbed panels each side, on joints of their own so they beat
    for side, tag in ((1, 'a'), (-1, 'b')):
        w = r.add_joint('wing_' + tag, 'torso', (side * 0.25, -0.05, 0.05))
        # a swept wing: a broad inner panel and a narrower tip, with a glowing leading edge
        part('box', w, (side * 0.45, 0.05, 0), (0.75, 0.85, 0.03), m=MEMBRANE, bevel=0, outline=0.006)
        part('box', w, (side * 0.95, 0.22, 0), (0.45, 0.55, 0.03), rot=(0, 0, side * 18), m=MEMBRANE, bevel=0, outline=0.006)
        rod(w, (side * 0.1, -0.35, 0.02), (side * 1.15, 0.0, 0.02), 0.03, m='accent')
        rod(w, (side * 0.45, -0.3, 0.02), (side * 0.6, 0.45, 0.02), 0.02, m=DARK)
    r.j['head'].location = (0, -0.7, 0.05)
    h = r.j['head']
    part('ball', h, (0, -0.15, 0), (0.42, 0.5, 0.3), m=SKIN, smooth=True, outline=0.012)
    mirror(lambda s: part('cone', h, (s * 0.2, -0.32, 0.0), (0.09, 0.09, 0.3), rot=(-110, s * 25, 0), m=DARK, verts=5))  # horn-lobes
    mirror(lambda s: part('ball', h, (s * 0.12, -0.36, 0.08), (0.06, 0.04, 0.04), m='accent'))
    part('box', h, (0, -0.42, -0.08), (0.24, 0.1, 0.05), m='accent')                                      # a mouth full of coals

    def flap(amount, speed=1.0):
        def pose(rig, t):
            b = math.sin(TAU * t * speed)
            rig.pose({'wing_a': (0, -amount * b, 0), 'wing_b': (0, amount * b, 0), 'tail': (0.1 * b, 0, 0.12 * math.cos(TAU * t)),
                      'torso': (0.04 * b, 0, 0)}, hips=(0, 0, 0.06 * b))
        return pose

    def hurt(rig, t):
        k = math.sin(math.pi * t)
        rig.pose({'wing_a': (0, 0.6 * k, 0), 'wing_b': (0, -0.6 * k, 0), 'torso': (-0.3 * k, 0, 0)}, hips=(0, 0.1 * k, -0.15 * k))

    r.overrides.update({'idle': flap(0.25), 'move': flap(0.55), 'hit': hurt})
    r.fx['breath'] = [part('cone', h, (0, -0.95, -0.1), (0.35, 0.35, 0.9), rot=(90, 0, 0), m='accent', verts=10)]
    up = {'wing_a': (0, -0.7, 0), 'wing_b': (0, 0.7, 0), 'torso': -0.25, 'head': -0.25}
    breathe = {'wing_a': (0, 0.35, 0), 'wing_b': (0, -0.35, 0), 'torso': 0.15, 'head': 0.3}
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.3, {'rots': up, 'hips': (0, 0.1, 0.15)}), (0.48, {'rots': breathe, 'hips': (0, -0.1, -0.05), 'fx': {'breath': 1.0}}),
        (0.7, {'rots': breathe, 'hips': (0, -0.1, -0.05), 'fx': {'breath': 0.8}}), (1.0, {}),
    ])
    return r, frame(r, BIG, 0.75)


# ---------------------------------------------------------------- The Coilback: a serpent that reels its prey in
def coilback():
    SCALE, BELLY, DARK, FRILL = '#2f4a44/cloth', '#9db8a2/cloth', '#122420/cloth', '#3f6a5c/cloth'
    r = body_rig(0.3)
    t, j = r.j['torso'], r.j
    # an S of body on the ground behind, banded, rising at the front into a hooded neck
    for k in range(11):
        a = k / 10
        x, y = 0.45 * math.sin(a * 2.6 * math.pi), 0.1 + 1.25 * a
        sz = 0.42 - 0.18 * a
        part('ball', t, (x, y, 0.0), (sz, sz * 1.2, sz * 0.85), m=SCALE, smooth=True, outline=0.012)
        if k % 2 == 0:
            part('ring', t, (x, y, 0.0), (sz * 0.95,) * 3, rot=(90, 0, 0), m='accent', minor=0.02, verts=12)
    neck = r.add_joint('neck', 'torso', (0, -0.1, 0.1))
    for k in range(5):
        part('ball', neck, (0, -0.06 * k, 0.15 + k * 0.24), (0.42 - k * 0.02, 0.4, 0.36), m=SCALE if k % 2 else BELLY, smooth=True)
    r.j['head'].parent = neck
    r.j['head'].location = (0, -0.35, 1.35)
    h = r.j['head']
    part('ball', h, (0, -0.15, 0), (0.42, 0.6, 0.3), m=SCALE, smooth=True, outline=0.014)
    # a wide hood behind the head, ribbed with glowing lines
    part('ball', h, (0, 0.12, -0.05), (1.15, 0.18, 0.95), m=FRILL, smooth=True, outline=0.012)
    for a in (-50, -25, 0, 25, 50):
        rod(h, (0, 0.05, -0.05), (0.52 * math.sin(math.radians(a)), 0.08, 0.4 * math.cos(math.radians(a)) - 0.05), 0.018, m='accent')
    mirror(lambda s: part('ball', h, (s * 0.15, -0.36, 0.08), (0.07, 0.05, 0.05), m='accent'))
    # the tendrils it reels with, hanging from its jaw
    for s in (1, -1):
        rod(h, (s * 0.12, -0.38, -0.12), (s * 0.3, -0.6, -0.55), 0.03, m=DARK)
        part('ball', h, (s * 0.3, -0.6, -0.55), (0.07, 0.07, 0.07), m='accent')

    def idle(rig, t):
        b = math.sin(TAU * t)
        rig.pose({'neck': (0.06 * b, 0.08 * math.cos(TAU * t), 0.05 * b), 'head': (-0.06 * b, 0, 0)})

    def move(rig, t):
        b = math.sin(TAU * t)
        rig.pose({'torso': (0, 0, 0.12 * b), 'neck': (0.12, 0, -0.15 * b), 'head': (-0.05, 0, 0.05 * b)}, hips=(0.05 * b, 0, 0))

    def hurt(rig, t):
        k = math.sin(math.pi * t)
        rig.pose({'neck': (-0.4 * k, 0.2 * k, 0), 'head': (-0.3 * k, 0, 0)})

    r.overrides.update({'idle': idle, 'move': move, 'hit': hurt})
    r.fx['lash'] = [rod(h, (0, -0.4, -0.05), (0, -1.6, -0.2), 0.05, m='accent'),
                    part('ball', h, (0, -1.6, -0.2), (0.16, 0.16, 0.16), m='accent')]
    back = {'neck': -0.4, 'head': -0.2}
    strike = {'neck': 0.5, 'head': 0.2}
    r.attack = lambda rig, t: keyed(rig, t, [
        (0.0, {}), (0.32, {'rots': back}), (0.46, {'rots': strike, 'fx': {'lash': 1.0}}), (0.66, {'rots': strike, 'fx': {'lash': 0.7}}), (1.0, {}),
    ])
    return r, frame(r)


BEASTS = {
    'ironhide': ironhide, 'swarm-mother': swarm_mother, 'spinecaster': spinecaster, 'veilstalker': veilstalker,
    'seam-colossus': seam_colossus, 'wellmaw': wellmaw, 'hollowhorn': hollowhorn, 'ashwing': ashwing, 'coilback': coilback,
}
