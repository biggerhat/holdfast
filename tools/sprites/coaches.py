"""Coach models, for their portraits only (`profile.py --coaches`): Coaches stay off the board, so they need no actions
beyond the idle pose a bust is taken in. Same conventions as characters.py: the figure faces -Y, its left is +X, and
accent parts (m='accent') glow in the site's colour. Who they are: docs/LORE.md, section 7.
"""
import math

from kit import Rig, mirror, part, rod
from characters import FEMALE, GAUNT, HEAVY, boots, human_body, human_head, vesh_head


def _rig(**kw):
    base = dict(hip_height=0.92, shoulder_x=0.28, shoulder_z=0.56, hip_x=0.12, thigh=0.46, upper_arm=0.3, neck_z=0.68)
    return Rig(**{**base, **kw})


FRAME = {'scale': 3.0, 'target': 1.25, 'token': 1.9, 'token_target': 0.85, 'portrait': (1.25, 1.3)}


# ---------------------------------------------------------------- Commander: a Concord officer who never stood down
def commander():
    r = _rig()
    j = r.j
    COAT, TRIM, GOLD, SKIN, HAIR = '#1d2a44/cloth', '#2c3c60/cloth', '#d6a945/metal', '#8a5a3c/cloth', '#b9bcc2/cloth'
    human_body(r, dict(FEMALE, chest=(0.155, 0.118), clav=(0.095, 0.085)), COAT, '#15161a/cloth', SKIN, legs=COAT)
    boots(r, 0.14, 0.27, 0.14, '#16171b/metal')
    t = j['torso']
    part('ring', t, (0, 0.0, 0.6), (0.24, 0.22, 0.22), m=COAT, minor=0.22)                  # standing collar
    part('box', t, (0, -0.118, 0.36), (0.04, 0.02, 0.4), m=TRIM)                              # coat front
    for z in (0.46, 0.38, 0.3, 0.22):                                                          # two rows of buttons
        mirror(lambda s, z=z: part('ball', t, (s * 0.05, -0.128, z), (0.022, 0.012, 0.022), m=GOLD, outline=0))
    for k in range(3):                                                                          # ribbon bar
        part('box', t, (0.075 + k * 0.03, -0.13, 0.47), (0.026, 0.01, 0.022), m=('#b23a3a/cloth', '#e8d9a8/cloth', 'accent')[k], bevel=0, outline=0)
    part('box', t, (-0.08, -0.13, 0.47), (0.05, 0.01, 0.03), m='accent', bevel=0)              # Concord insignia
    for s, tag in ((1, 'l'), (-1, 'r')):                                                       # epaulettes with fringe
        sh = j['shoulder_' + tag]
        part('box', sh, (s * 0.02, 0, 0.06), (0.17, 0.15, 0.035), rot=(0, -12 * s, 0), m=GOLD)
        for k in range(4):
            part('cyl', sh, (s * (0.05 + k * 0.025), -0.05, 0.02), (0.012, 0.012, 0.06), m=GOLD, verts=5, bevel=0, outline=0)
    h = j['head']
    h.scale = (1.15, 1.15, 1.15)
    human_head(h, SKIN, HAIR)
    part('ball', h, (0, 0.03, 0.17), (0.205, 0.215, 0.14), m=HAIR, smooth=True, outline=0.01)    # short grey hair
    part('cyl', h, (0, 0.0, 0.27), (0.23, 0.24, 0.07), m=COAT, verts=16)                         # peaked cap
    part('cyl', h, (0, 0.0, 0.31), (0.25, 0.26, 0.04), m=COAT, verts=16)
    part('box', h, (0, -0.13, 0.245), (0.2, 0.09, 0.015), rot=(-12, 0, 0), m='#0d0f14/metal')    # its peak
    part('ring', h, (0, 0.0, 0.265), (0.235, 0.245, 0.06), m=GOLD, minor=0.08)                   # braid
    part('gem', h, (0, -0.125, 0.295), (0.04, 0.02, 0.045), m='accent')                           # cap badge
    r.set_rest(shoulder_l=(0.05, 0, 0), shoulder_r=(0.05, 0, 0), head=(-0.05, 0, 0))
    return r, FRAME


# ---------------------------------------------------------------- Saboteur: a demolitions engineer who quit Frontier Extraction
def saboteur():
    r = _rig()
    j = r.j
    JACKET, SUIT, STRIPE, SKIN, HAIR = '#c25a16/cloth', '#262a2f/cloth', '#e6e1c8/cloth', '#d1a385/cloth', '#8e3a1c/cloth'
    human_body(r, FEMALE, JACKET, '#3a3028/cloth', SKIN, legs=SUIT)
    boots(r, 0.15, 0.27, 0.16, '#3a3028/metal')
    t = j['torso']
    for z in (0.44, 0.24):                                                                       # reflective bands
        part('ring', t, (0, 0, z), (0.29, 0.25, 0.03), m=STRIPE, minor=0.18)
    part('box', t, (0.02, -0.12, 0.32), (0.05, 0.02, 0.52), rot=(0, -32, 0), m='#4a3a2e/cloth')   # satchel strap
    part('box', t, (-0.12, -0.12, 0.26), (0.08, 0.03, 0.14), rot=(0, -32, 0), m='#4a3a2e/cloth')   # its pouch
    part('box', t, (0.1, -0.13, 0.44), (0.06, 0.03, 0.09), m='#2a2c30/metal')                     # detonator clipped on
    part('box', t, (0.1, -0.148, 0.47), (0.03, 0.01, 0.02), m='#ef4444/glow', bevel=0)
    part('ring', t, (0, 0.0, 0.58), (0.22, 0.2, 0.16), m='#2e5c58/cloth', minor=0.25)            # bandana round the neck
    h = j['head']
    h.scale = (1.15, 1.15, 1.15)
    human_head(h, SKIN, HAIR)
    part('ball', h, (0, 0.03, 0.19), (0.21, 0.225, 0.16), m=HAIR, smooth=True, outline=0.01)     # red hair
    part('ball', h, (0, 0.17, 0.12), (0.09, 0.12, 0.09), m=HAIR, smooth=True, outline=0.008)     # tied back
    part('cone', h, (0, 0.22, 0.02), (0.06, 0.06, 0.2), rot=(160, 0, 0), m=HAIR, base=True, verts=10, smooth=True)
    part('ring', h, (0, 0.0, 0.25), (0.215, 0.23, 0.06), m='#2a2c30/cloth', minor=0.15)          # goggle strap
    for s in (1, -1):                                                                             # goggles pushed up
        part('cyl', h, (s * 0.055, -0.1, 0.27), (0.075, 0.075, 0.05), rot=(70, 0, 0), m='#2a2c30/metal', verts=12)
        part('cyl', h, (s * 0.055, -0.12, 0.28), (0.06, 0.06, 0.01), rot=(70, 0, 0), m='accent', verts=12, outline=0)
    part('box', h, (-0.06, -0.11, 0.12), (0.04, 0.008, 0.008), rot=(0, 30, 0), m='#7a4636/cloth', bevel=0, outline=0)  # a scar
    r.set_rest(shoulder_r=(-0.1, 0.1, 0), head=(-0.04, 0, 0.12))
    return r, FRAME


# ---------------------------------------------------------------- Gravimetrist: a Tessel tide-house engineer who feels the Anchors
def gravimetrist():
    r = _rig(hip_height=0.95, shoulder_x=0.25, shoulder_z=0.58, thigh=0.48, upper_arm=0.32, neck_z=0.72)
    j = r.j
    ROBE, MANTLE, BRASS, SKIN = '#173a3f/cloth', '#24585c/cloth', '#a88a52/metal', '#5f8f8a/cloth'
    human_body(r, GAUNT, ROBE, '#1d2026/cloth', SKIN, fore_len=0.29, legs=ROBE)
    boots(r, 0.12, 0.23, 0.1, '#1d2026/metal')
    t = j['torso']
    part('cone', t, (0, 0.0, 0.5), (0.36, 0.3, 0.22), m=MANTLE, verts=16, smooth=True)          # mantle over the shoulders
    part('ring', t, (0, 0.0, 0.6), (0.2, 0.19, 0.12), m=BRASS, minor=0.15)                       # tide-house collar
    for k in range(5):                                                                            # beads of the house's debts
        a = math.radians(-60 + k * 30)
        part('ball', t, (0.19 * math.sin(a), -0.15 * math.cos(a) - 0.01, 0.5 - 0.03 * abs(k - 2)), (0.028, 0.028, 0.028), m=BRASS, outline=0)
    part('cyl', t, (0, -0.14, 0.38), (0.09, 0.09, 0.02), rot=(90, 0, 0), m=BRASS, verts=16)      # a gravimeter dial
    part('cyl', t, (0, -0.152, 0.38), (0.07, 0.07, 0.005), rot=(90, 0, 0), m='accent', verts=16, outline=0)
    part('box', t, (0.015, -0.158, 0.39), (0.01, 0.004, 0.05), rot=(0, 35, 0), m='#0b0d10/metal', bevel=0, outline=0)
    h = j['head']
    h.scale = (1.05, 1.05, 1.05)
    vesh_head(h, SKIN)
    for k, (tilt, size) in enumerate(((20, 0.42), (-28, 0.36))):                                   # the field they feel, drawn as rings
        ring = r.add_joint(f'halo{k}', 'head', (0, 0.02, 0.2))
        r.rest[f'halo{k}'] = (math.radians(tilt), math.radians(12 * (k * 2 - 1)), 0)
        part('ring', ring, (0, 0, 0), (size, size, size), m='accent', minor=0.008, verts=48)
        part('gem', ring, (size / 2, 0, 0), (0.04, 0.04, 0.05), m='#5a6070/metal')               # a pebble riding it
    return r, FRAME


# ---------------------------------------------------------------- Ghost Operator: a Choir sub-swarm wearing a human voice
def ghost_operator():
    r = _rig()
    j = r.j
    CLOAK, LINING, CHITIN = '#16141c/cloth', '#24212e/cloth', '#3f4a5a/metal'
    human_body(r, FEMALE, CLOAK, CLOAK, LINING, legs=CLOAK)
    boots(r, 0.14, 0.26, 0.12, '#101014/metal')
    t = j['torso']
    part('cone', t, (0, 0.02, 0.36), (0.4, 0.34, 0.5), m=CLOAK, verts=16, smooth=True)          # a cloak hung from nothing
    h = j['head']
    h.scale = (1.15, 1.15, 1.15)
    part('ball', h, (0, 0.11, 0.18), (0.27, 0.3, 0.33), m=CLOAK, smooth=True, outline=0.012)     # the hood, open at the front
    part('ring', h, (0, -0.05, 0.16), (0.24, 0.3, 0.2), rot=(90, 0, 0), m=LINING, minor=0.1)      # its rim, framing the opening
    part('ball', h, (0, -0.02, 0.15), (0.19, 0.08, 0.25), m='#020306/cloth', smooth=True, outline=0)   # and no face in it
    # where a face would be, a swarm of small fliers keeping its shape; a few carry a light
    for k in range(40):
        a, z = k * 2.39996, 0.04 + 0.22 * ((k * 13) % 40) / 39
        x = 0.085 * math.cos(a) * (1.05 - abs(z - 0.15) * 1.8)
        lit = k % 4 == 0
        part('gem', h, (x, -0.075 - 0.02 * abs(math.sin(a)), z), (0.024, 0.012, 0.018) if not lit else (0.016, 0.01, 0.016),
             rot=(k * 31, k * 17, k * 11), m='accent' if lit else '#6f7f95/metal', outline=0)
    # the headset it speaks through: the only human thing about it
    part('ring', h, (0, 0.02, 0.2), (0.3, 0.3, 0.3), rot=(0, 90, 0), m='#2a2c34/metal', minor=0.04)
    part('cyl', h, (0.15, 0.0, 0.14), (0.08, 0.08, 0.05), rot=(0, 90, 0), m='#2a2c34/metal', verts=12)
    part('cyl', h, (0.178, 0.0, 0.14), (0.05, 0.05, 0.01), rot=(0, 90, 0), m='accent', verts=12, outline=0)
    rod(h, (0.15, -0.03, 0.1), (0.05, -0.17, 0.06), 0.01, m='#2a2c34/metal')
    part('ball', h, (0.045, -0.175, 0.06), (0.035, 0.035, 0.03), m='accent')
    return r, FRAME


# ---------------------------------------------------------------- Celebrity General: GEN's war hero, as real as the ratings need
def celebrity_general():
    r = _rig(shoulder_x=0.36, shoulder_z=0.6, neck_z=0.74)
    j = r.j
    DRESS, SASH, GOLD, SKIN, HAIR = '#cfc5ae/cloth', '#b0275f/cloth', '#e0b44c/metal', '#c48a62/cloth', '#2a1d14/cloth'
    human_body(r, HEAVY, DRESS, '#f4f1ea/cloth', SKIN, fore_len=0.27, legs='#1f2233/cloth')
    boots(r, 0.15, 0.28, 0.18, '#14151a/metal')
    t = j['torso']
    part('box', t, (0.0, -0.14, 0.34), (0.07, 0.02, 0.62), rot=(0, -36, 0), m=SASH)             # sash
    part('ring', t, (0, 0.0, 0.62), (0.27, 0.25, 0.14), m=GOLD, minor=0.15)                      # gold collar
    for row, z in enumerate((0.5, 0.44, 0.38)):                                                   # far too many medals
        for k in range(4 - row):
            x = -0.04 - k * 0.04
            part('box', t, (x, -0.148, z), (0.032, 0.01, 0.022), m=('#2563eb/cloth', '#b23a3a/cloth', '#e8d9a8/cloth', '#16a34a/cloth')[(k + row) % 4], bevel=0, outline=0)
            part('cyl', t, (x, -0.152, z - 0.035), (0.028, 0.028, 0.008), rot=(90, 0, 0), m=GOLD, verts=10, outline=0)
    part('gem', t, (0.1, -0.15, 0.46), (0.07, 0.02, 0.07), m='accent')                            # the GEN star
    for s, tag in ((1, 'l'), (-1, 'r')):                                                         # big epaulettes
        sh = j['shoulder_' + tag]
        part('ball', sh, (s * 0.03, 0, 0.06), (0.22, 0.2, 0.07), m=GOLD, smooth=True)
        for k in range(5):
            part('cyl', sh, (s * (0.02 + k * 0.03), -0.07, 0.01), (0.014, 0.014, 0.08), m=GOLD, verts=5, bevel=0, outline=0)
    part('box', t, (0, 0.16, 0.2), (0.44, 0.04, 0.8), rot=(-6, 0, 0), m=SASH)                     # cape
    h = j['head']
    h.scale = (1.15, 1.15, 1.15)
    human_head(h, SKIN, HAIR)
    part('ball', h, (0, -0.05, 0.065), (0.16, 0.12, 0.09), m=SKIN, smooth=True, outline=0)        # a square jaw
    part('box', h, (0, -0.108, 0.085), (0.06, 0.012, 0.012), m='#f8fafc/cloth', bevel=0, outline=0)   # the smile
    part('ball', h, (0, 0.02, 0.2), (0.21, 0.225, 0.15), m=HAIR, smooth=True, outline=0.01)
    part('ball', h, (0.02, -0.07, 0.27), (0.16, 0.12, 0.09), rot=(-20, 0, -8), m=HAIR, smooth=True, outline=0.008)   # pompadour
    part('box', h, (0, -0.112, 0.145), (0.2, 0.02, 0.045), m='#0b0d12/metal', outline=0.006)      # sunglasses
    part('box', h, (0.05, -0.124, 0.155), (0.06, 0.004, 0.012), m='accent', bevel=0, outline=0)   # a glint
    r.set_rest(head=(-0.12, 0, 0.1), torso=(-0.05, 0, 0))
    return r, FRAME


# ---------------------------------------------------------------- Machine Oracle: the defence grid's brain, running every tomorrow
def machine_oracle():
    r = _rig()
    j = r.j
    SHELL, PLATE, CABLE = '#3a4150/metal', '#565f72/metal', '#1d2128/cloth'
    # no body: a casing on a mount where a person's chest would be, cables hanging into the dark
    t = j['torso']
    part('cyl', t, (0, 0, 0.3), (0.42, 0.34, 0.4), m=SHELL, verts=8)
    part('cyl', t, (0, 0, 0.52), (0.28, 0.24, 0.06), m=PLATE, verts=8)
    for k in range(6):                                                                             # cables
        a = math.radians(-150 + k * 24)
        rod(t, (0.16 * math.cos(a), 0.12 * math.sin(a) - 0.05, 0.5), (0.24 * math.cos(a), 0.2 * math.sin(a) - 0.08, 0.08), 0.02, m=CABLE)
    for z in (0.18, 0.3, 0.42):                                                                    # status strips
        part('box', t, (0, -0.172, z), (0.2, 0.01, 0.018), m='accent', bevel=0)
    h = j['head']
    h.scale = (1.2, 1.2, 1.2)
    part('ball', h, (0, 0, 0.16), (0.3, 0.3, 0.3), m=SHELL, smooth=True, outline=0.012)           # the core
    part('ring', h, (0, 0, 0.16), (0.36, 0.36, 0.36), m=PLATE, minor=0.06)                         # its equator
    part('ball', h, (0, -0.12, 0.17), (0.13, 0.06, 0.13), m='#05080f/metal', smooth=True, outline=0)
    part('ball', h, (0, -0.15, 0.17), (0.07, 0.02, 0.07), m='accent')                              # the one great eye
    for k in range(8):                                                                             # and the small ones, every tomorrow
        a = math.radians(k * 45 + 22)
        part('ball', h, (0.13 * math.cos(a), -0.1 + 0.02 * math.sin(a * 2), 0.17 + 0.12 * math.sin(a)), (0.02, 0.012, 0.02), m='accent', outline=0)
    for k, (tilt, size) in enumerate(((65, 0.46), (-50, 0.42))):                                   # forecast rings
        ring = r.add_joint(f'forecast{k}', 'head', (0, 0, 0.16))
        r.rest[f'forecast{k}'] = (math.radians(tilt), math.radians(25 * (1 - 2 * k)), 0)
        part('ring', ring, (0, 0, 0), (size, size, size), m='accent', minor=0.01, verts=48)
    r.ground = False
    return r, FRAME


COACHES = {'commander': commander, 'saboteur': saboteur, 'gravimetrist': gravimetrist, 'ghost-operator': ghost_operator,
           'celebrity-general': celebrity_general, 'machine-oracle': machine_oracle}
