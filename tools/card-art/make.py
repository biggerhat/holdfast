"""Draw the flat card illustrations: the `cards` art slot (docs/ART.md), shown in the picture window of every card face.

    python3 tools/card-art/make.py [--out resources/art/cards] [--only ram,shockwave]
    node tools/card-art/preview.mjs OUT.png [--only ram,shockwave]       # a contact sheet to look at

Writes OUT/<card id>.svg, 640 x 400 (8:5). Each card is a handful of flat shapes in three tones of one palette on a
dark panel, with a pool of the card frame's colour behind the subject: cyan for actions, magenta for reactions, green
for items. No text, no outlines, no gradients inside the subject: it reads at 150 px wide in a hand and still looks
clean at full size. A card without a file keeps its game-icons.net icon, so cards can be illustrated a few at a time.

To add a card: write a function that returns SVG elements (use the helpers below), and add it to `CARDS`.
"""
import argparse
import math
import os

W, H = 640, 400
CYAN, MAGENTA, GREEN, AMBER, ROSE = '#22d3ee', '#e879f9', '#34d399', '#fbbf24', '#fb7185'
LIGHT, MID, DARK, INK = '#dbe7f5', '#7f95b3', '#3a4b63', '#162133'
WOOD, WOOD2 = '#b08a5a', '#7d5f3a'


# ---------------------------------------------------------------- shapes
def attrs(**kw):
    return ' '.join(f'{k.replace("_", "-")}="{v}"' for k, v in kw.items() if v is not None)


def poly(points, fill, **kw):
    return f'<polygon points="{" ".join(f"{x:g},{y:g}" for x, y in points)}" fill="{fill}" {attrs(**kw)}/>'


def rect(x, y, w, h, fill, rx=0, **kw):
    return f'<rect x="{x:g}" y="{y:g}" width="{w:g}" height="{h:g}" rx="{rx:g}" fill="{fill}" {attrs(**kw)}/>'


def circle(x, y, r, fill, **kw):
    return f'<circle cx="{x:g}" cy="{y:g}" r="{r:g}" fill="{fill}" {attrs(**kw)}/>'


def ellipse(x, y, rx, ry, fill='none', **kw):
    return f'<ellipse cx="{x:g}" cy="{y:g}" rx="{rx:g}" ry="{ry:g}" fill="{fill}" {attrs(**kw)}/>'


def path(d, fill='none', **kw):
    return f'<path d="{d}" fill="{fill}" {attrs(**kw)}/>'


def line(x1, y1, x2, y2, stroke, w=6, **kw):
    return f'<line x1="{x1:g}" y1="{y1:g}" x2="{x2:g}" y2="{y2:g}" stroke="{stroke}" stroke-width="{w:g}" stroke-linecap="round" {attrs(**kw)}/>'


def group(*items, **kw):
    return f'<g {attrs(**kw)}>' + ''.join(items) + '</g>'


def hexagon(cx, cy, r, fill, squash=1.0, **kw):
    pts = [(cx + r * math.cos(math.radians(60 * i)), cy + r * squash * math.sin(math.radians(60 * i))) for i in range(6)]
    return poly(pts, fill, **kw)


def slab(cx, cy, r, top, side, depth=14):
    """A flat hexagonal tile seen from the front: a top face and a thin side."""
    return group(hexagon(cx, cy + depth, r, side, 0.45), rect(cx - r, cy, 2 * r, depth, side), hexagon(cx, cy, r, top, 0.45))


def cube(x, y, w, h, d, top, front, side, strap=None):
    """A box: front face, top face and side face, flat colours."""
    parts = [
        poly([(x, y), (x + d, y - d * 0.6), (x + w + d, y - d * 0.6), (x + w, y)], top),
        rect(x, y, w, h, front),
        poly([(x + w, y), (x + w + d, y - d * 0.6), (x + w + d, y + h - d * 0.6), (x + w, y + h)], side),
    ]
    if strap:
        parts += [rect(x + w * 0.4, y, w * 0.2, h, strap), poly([(x + w * 0.4, y), (x + w * 0.4 + d, y - d * 0.6), (x + w * 0.6 + d, y - d * 0.6), (x + w * 0.6, y)], strap)]
    return group(*parts)


def person(x, y, scale=1.0, body=DARK, visor=CYAN, lean=0):
    """A faceless figure, feet at (x, y): a long coat, a round hood and a lit visor."""
    s = scale
    return group(
        poly([(x - 34 * s, y), (x - 20 * s, y - 120 * s), (x + 20 * s, y - 120 * s), (x + 34 * s, y)], body),
        circle(x, y - 142 * s, 24 * s, body),
        rect(x - 4 * s, y - 150 * s, 24 * s, 8 * s, visor, rx=4 * s),
        transform=f'rotate({lean} {x:g} {y:g})',
    )


def pool(colour, cx=320, cy=240, r=190):
    """The card's colour behind the subject: a big soft disc, a ring and a floor line."""
    return group(
        circle(cx, cy, r, colour, opacity=0.16),
        circle(cx, cy, r * 0.68, colour, opacity=0.14),
        ellipse(cx, cy + 90, r * 1.1, r * 0.2, colour, opacity=0.18),
    )


def stars(seed=1):
    """A few specks, the same for every card so the panels feel like one set."""
    out = []
    for i in range(16):
        x = (i * 211 + seed * 37) % W
        y = (i * 97 + seed * 53) % 190
        out.append(circle(x, 20 + y, 1.6 + (i % 3) * 0.7, LIGHT, opacity=0.35))
    return group(*out)


def frame(accent, subject):
    """The shared panel: night sky, specks, the card's pool of colour and a dark floor."""
    return (
        f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {W} {H}" role="img">'
        '<defs><linearGradient id="sky" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#0a1322"/><stop offset="1" stop-color="#16283f"/></linearGradient></defs>'
        f'<rect width="{W}" height="{H}" fill="url(#sky)"/>'
        + stars()
        + pool(accent)
        + poly([(0, 346), (W, 334), (W, H), (0, H)], '#0d1829')
        + line(0, 346, W, 334, accent, 3, opacity=0.5)
        + subject
        + '</svg>'
    )


# ---------------------------------------------------------------- the cards
def requisition():
    """Gain 2 Energy: crates of charged cells."""
    bolt = poly([(318, 44), (292, 96), (316, 96), (302, 140), (346, 82), (322, 82), (336, 44)], AMBER)
    return group(
        bolt,
        cube(120, 250, 110, 80, 34, LIGHT, MID, DARK, AMBER),
        cube(120, 170, 110, 80, 34, LIGHT, MID, DARK, AMBER),
        cube(265, 290, 120, 60, 36, LIGHT, WOOD, WOOD2, AMBER),
        cube(420, 250, 110, 80, 34, LIGHT, MID, DARK, AMBER),
        cube(420, 170, 110, 80, 34, LIGHT, MID, DARK, AMBER),
        circle(332, 262, 18, AMBER), rect(322, 252, 20, 20, INK, rx=4),
    )


def shockwave():
    """Seismic Pulse: rings of force bursting from the ground, and the rubble they throw."""
    rings = [ellipse(320, 300, r, r * 0.28, 'none', stroke=CYAN, stroke_width=w, opacity=o)
             for r, w, o in ((80, 12, 1), (150, 8, 0.8), (225, 5, 0.55), (290, 3, 0.35))]
    cracks = [path('M320 300 L250 282 L214 296 L168 280', stroke=DARK, stroke_width=7, stroke_linecap='round', stroke_linejoin='round'),
              path('M320 300 L392 284 L430 298 L478 282', stroke=DARK, stroke_width=7, stroke_linecap='round', stroke_linejoin='round')]
    rocks = [poly([(x, y), (x + 34 * s, y - 10 * s), (x + 46 * s, y + 22 * s), (x + 6 * s, y + 30 * s)], MID if i % 2 else DARK)
             for i, (x, y, s) in enumerate(((150, 170, 1.0), (260, 120, 0.8), (400, 140, 1.1), (480, 200, 0.9), (330, 70, 0.7)))]
    return group(*rings, *cracks, *rocks, circle(320, 296, 26, CYAN), circle(320, 296, 12, LIGHT))


def stasis_shard():
    """Stasis Shard: a crystal in a ward."""
    shard = group(
        poly([(320, 60), (372, 150), (350, 300), (320, 320)], '#7dd3fc'),
        poly([(320, 60), (268, 150), (290, 300), (320, 320)], '#bae6fd'),
        poly([(320, 60), (372, 150), (320, 170), (268, 150)], '#e0f2fe'),
        poly([(372, 150), (350, 300), (320, 320), (320, 170)], '#38bdf8'),
    )
    small = [poly([(180, 300), (200, 240), (226, 300)], '#38bdf8'), poly([(430, 300), (452, 250), (474, 300)], '#7dd3fc'),
             poly([(226, 300), (240, 262), (258, 300)], '#bae6fd')]
    ward = group(circle(320, 205, 150, 'none', stroke=GREEN, stroke_width=6),
                 circle(320, 205, 168, 'none', stroke=GREEN, stroke_width=2, opacity=0.5),
                 path('M200 150 A150 150 0 0 1 300 58', stroke=LIGHT, stroke_width=6, stroke_linecap='round', opacity=0.6),
                 circle(320, 205, 150, GREEN, opacity=0.1))
    return group(ward, *small, shard, ellipse(320, 322, 90, 16, DARK))


def radio_silence():
    """Radio Silence: a dish whose signal is cut."""
    waves = [path(f'M{320 - r} 175 A{r} {r} 0 0 1 {320 + r} 175', stroke=CYAN, stroke_width=11 - i * 3, stroke_linecap='round', opacity=1 - i * 0.2)
             for i, r in enumerate((60, 105, 150))]
    dish = group(
        path('M240 220 A80 70 0 0 0 400 220 Z', MID),
        path('M240 220 A80 70 0 0 0 320 250 L320 220 Z', LIGHT),
        ellipse(320, 220, 80, 18, LIGHT),
        line(320, 140, 320, 220, DARK, 7), circle(320, 136, 12, CYAN),
        line(320, 270, 270, 330, DARK, 10), line(320, 270, 370, 330, DARK, 10), line(320, 270, 320, 332, DARK, 10),
    )
    cut = group(circle(320, 160, 108, 'none', stroke=MAGENTA, stroke_width=14), line(246, 84, 394, 236, MAGENTA, 14))
    return group(*waves, dish, cut)


def smoke_screen():
    """Smoke Screen: a runner slipping through a bank of smoke."""
    puffs = [(130, 230, 70), (210, 190, 84), (320, 170, 96), (430, 190, 84), (510, 235, 68), (260, 270, 70), (390, 275, 74), (320, 120, 60)]
    cloud = [circle(x, y, r, '#c3d0e0' if i % 2 else '#a7b8cc') for i, (x, y, r) in enumerate(puffs)]
    lit = [circle(x - r * 0.25, y - r * 0.3, r * 0.55, '#e3ecf6', opacity=0.7) for (x, y, r) in puffs[:5]]
    return group(*cloud, *lit, person(320, 335, 1.3, lean=-6))


def singularity_seed():
    """Singularity Seed: a dark sphere pulling everything in."""
    orbits = [ellipse(320, 190, rx, rx * 0.34, 'none', stroke=c, stroke_width=w, transform='rotate(-18 320 190)', opacity=o)
              for rx, c, w, o in ((95, GREEN, 9, 1), (150, AMBER, 5, 0.9), (215, CYAN, 3, 0.6))]
    inward = [line(320 + math.cos(a) * 250, 190 + math.sin(a) * 120, 320 + math.cos(a) * 150, 190 + math.sin(a) * 72, c, 4, opacity=0.8)
              for a, c in ((0.3, AMBER), (1.2, GREEN), (2.4, CYAN), (3.6, AMBER), (4.5, GREEN), (5.5, CYAN))]
    return group(*orbits, *inward, circle(320, 190, 64, '#04070d'), circle(320, 190, 64, 'none', stroke=LIGHT, stroke_width=3, opacity=0.5),
                 path('M276 170 A50 50 0 0 1 320 138', stroke=LIGHT, stroke_width=5, stroke_linecap='round', opacity=0.7))


def piston_fist():
    """Piston Fist: a hydraulic fist driving a plate away."""
    return group(
        rect(60, 120, 70, 190, DARK, rx=8),
        rect(130, 188, 120, 54, MID), rect(130, 188, 120, 12, LIGHT),
        rect(250, 150, 110, 130, MID, rx=14), rect(250, 150, 110, 28, LIGHT, rx=14),
        *[rect(332, 168 + i * 26, 40, 20, LIGHT, rx=8) for i in range(4)],
        poly([(470, 90), (500, 80), (520, 330), (490, 340)], LIGHT), poly([(500, 80), (520, 330), (540, 322), (524, 74)], MID),
        poly([(410, 215), (440, 175), (432, 215), (462, 205), (436, 235), (456, 262), (422, 244), (410, 280), (402, 240), (372, 250), (396, 226)], AMBER),
    )


def ram():
    """Ram: a battering ram at a charge, the tiles behind it claimed."""
    trail = [hexagon(120 + i * 62, 322, 28, CYAN, 0.42, opacity=0.9 - i * 0.2) for i in range(3)]
    speed = [line(40 + i * 8, 130 + i * 28, 190 + i * 8, 130 + i * 28, CYAN, 5, opacity=0.7 - i * 0.1) for i in range(4)]
    return group(
        *trail, *speed,
        rect(170, 195, 250, 52, WOOD, rx=14), rect(170, 195, 250, 14, '#d8b887', rx=7),
        *[rect(x, 188, 14, 66, DARK, rx=4) for x in (230, 330)],
        poly([(420, 190), (500, 205), (520, 221), (500, 237), (420, 252)], MID), poly([(420, 190), (500, 205), (520, 221), (420, 221)], LIGHT),
        *[line(x, 252, x - 12, 318, DARK, 9) for x in (225, 340)], circle(212, 322, 22, DARK), circle(330, 322, 22, DARK),
        circle(212, 322, 8, MID), circle(330, 322, 8, MID),
    )


def field_repair():
    """Field Repair: a cross of green light over a patched tile, mending sparks rising."""
    sparks = [path(f'M{x} {y - 9} v18 M{x - 9} {y} h18', stroke=GREEN, stroke_width=5, stroke_linecap='round', opacity=0.9)
              for x, y in ((190, 120), (450, 110), (150, 210), (500, 200), (250, 60), (390, 52))]
    cross = group(rect(282, 84, 76, 196, GREEN, rx=10), rect(222, 144, 196, 76, GREEN, rx=10),
                  rect(292, 94, 22, 176, '#86efac', rx=8), rect(232, 154, 176, 22, '#86efac', rx=8))
    return group(*sparks, slab(320, 300, 160, MID, DARK, 22), cross,
                 rect(436, 292, 80, 38, LIGHT, rx=6), rect(436, 292, 80, 10, MAGENTA), line(430, 332, 524, 332, DARK, 5))


def muster():
    """Muster: a banner raised over cards fanned out."""
    cards = [group(rect(-44, -64, 88, 124, LIGHT if i % 2 else CYAN, rx=8), rect(-34, -54, 68, 40, DARK if i % 2 else INK, rx=4, opacity=0.35),
                   transform=f'translate({320 + (i - 2) * 66} {300 - abs(i - 2) * 10}) rotate({(i - 2) * 11})') for i in range(5)]
    return group(
        line(320, 40, 320, 250, DARK, 9),
        path('M324 52 H470 L440 98 L470 144 H324 Z', CYAN), path('M324 52 H470 L440 98 L324 98 Z', '#67e8f9'),
        path('M366 92 l22 -22 l22 22 l-22 22 Z', INK),
        circle(320, 40, 12, AMBER),
        *cards,
        person(120, 330, 0.8), person(520, 330, 0.8),
    )


def shadowstep():
    """Shadowstep: a figure and its shadow already across the gap."""
    arc = [circle(180 + (i / 8) * 280, 250 - math.sin(math.pi * i / 8) * 130, 6, CYAN) for i in range(9)]
    return group(
        slab(150, 330, 80, MID, DARK, 16), slab(490, 330, 80, CYAN, DARK, 16),
        *arc, person(150, 320, 1.0), group(person(490, 320, 1.0, body='#0b2a33', visor=LIGHT), opacity=0.95),
        ellipse(490, 322, 52, 10, CYAN, opacity=0.35),
    )


def hit_and_run():
    """Hit and Run: a cut, then the runner is gone."""
    slash = group(path('M120 270 C140 100 360 40 520 150 C380 100 200 140 120 270 Z', CYAN),
                  path('M150 250 C190 130 340 80 470 130 C360 110 230 150 150 250 Z', LIGHT, opacity=0.85))
    blade = group(line(150, 320, 330, 150, LIGHT, 12), line(150, 320, 330, 150, MID, 4), rect(126, 312, 46, 14, DARK, rx=6, transform='rotate(-48 150 320)'))
    speed = [line(430 + i * 14, 250 + i * 28, 580 + i * 14, 250 + i * 28, CYAN, 6, opacity=0.8 - i * 0.18) for i in range(3)]
    return group(slash, blade, *speed, person(390, 330, 0.9, lean=18))


CARDS = {
    'requisition': (requisition, CYAN), 'shockwave': (shockwave, CYAN), 'stasis-shard': (stasis_shard, GREEN),
    'radio-silence': (radio_silence, CYAN), 'smoke-screen': (smoke_screen, CYAN), 'singularity-seed': (singularity_seed, GREEN),
    'shield-bash': (piston_fist, CYAN), 'ram': (ram, CYAN), 'garrison': (field_repair, CYAN), 'muster': (muster, CYAN),
    'shadowstep': (shadowstep, CYAN), 'hit-and-run': (hit_and_run, CYAN),
}


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--out', default=os.path.join(os.path.dirname(__file__), '..', '..', 'resources', 'art', 'cards'))
    ap.add_argument('--only', default='')
    args = ap.parse_args()
    os.makedirs(args.out, exist_ok=True)
    for cid in [i for i in args.only.split(',') if i] or list(CARDS):
        build, accent = CARDS[cid]
        out = os.path.join(args.out, f'{cid}.svg')
        with open(out, 'w') as f:
            f.write(frame(accent, build()))
        print(f'[card-art] {cid} {os.path.getsize(out) // 1024 or 1} KB')


if __name__ == '__main__':
    main()
