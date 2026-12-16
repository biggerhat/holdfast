"""The kit every card illustration is built from: colours, flat shapes, small figures and the shared panel.

A card is a function that returns SVG elements; `@card('id')` registers it. It may take one argument, the tone of the
character, coach or sponsor the card belongs to (see `TONES` in make.py), for the parts that say who plays it.
"""
import math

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


CARDS = {}


def card(*ids):
    def register(fn):
        for i in ids:
            CARDS[i] = fn
        return fn

    return register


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




# ---------------------------------------------------------------- motifs
def burst(x, y, r, fill, points=9, inner=0.5, rot=0, **kw):
    """A spiky explosion: the mark of damage."""
    pts = []
    for i in range(points * 2):
        a = math.radians(rot + i * 180 / points)
        rr = r if i % 2 == 0 else r * inner
        pts.append((x + rr * math.cos(a), y + rr * math.sin(a)))
    return poly(pts, fill, **kw)


def arrow(x1, y1, x2, y2, colour, w=10, head=26):
    """A line with a triangular head at (x2, y2)."""
    a = math.atan2(y2 - y1, x2 - x1)
    bx, by = x2 - head * math.cos(a), y2 - head * math.sin(a)
    px, py = -math.sin(a) * head * 0.7, math.cos(a) * head * 0.7
    return group(line(x1, y1, bx, by, colour, w), poly([(x2, y2), (bx + px, by + py), (bx - px, by - py)], colour))


def crosshair(x, y, r, colour, w=6):
    return group(
        circle(x, y, r, 'none', stroke=colour, stroke_width=w),
        circle(x, y, r * 0.18, colour),
        *[line(x + dx * r * 0.55, y + dy * r * 0.55, x + dx * r * 1.3, y + dy * r * 1.3, colour, w) for dx, dy in ((1, 0), (-1, 0), (0, 1), (0, -1))],
    )


def shield(x, y, s, fill, rim=None):
    """A heater shield, top centre at (x, y), s tall."""
    w = s * 0.78
    body = path(f'M{x - w / 2:g} {y:g} H{x + w / 2:g} V{y + s * 0.5:g} Q{x + w / 2:g} {y + s * 0.85:g} {x:g} {y + s:g} Q{x - w / 2:g} {y + s * 0.85:g} {x - w / 2:g} {y + s * 0.5:g} Z', fill)
    inner = path(f'M{x - w / 2 * 0.72:g} {y + s * 0.1:g} H{x + w / 2 * 0.72:g} V{y + s * 0.5:g} Q{x + w / 2 * 0.72:g} {y + s * 0.76:g} {x:g} {y + s * 0.88:g} Q{x - w / 2 * 0.72:g} {y + s * 0.76:g} {x - w / 2 * 0.72:g} {y + s * 0.5:g} Z', rim or LIGHT, opacity=0.35)
    return group(body, inner)


def drone(x, y, s=1.0, tone=AMBER, tilt=0):
    """A little quad-rotor: a body, four arms and a lit eye."""
    return group(
        line(-44, -10, 44, -10, DARK, 7), ellipse(-44, -14, 20, 5, MID), ellipse(44, -14, 20, 5, MID),
        ellipse(0, 4, 30, 20, LIGHT), ellipse(0, 10, 30, 14, MID), circle(0, 4, 9, tone),
        transform=f'translate({x:g} {y:g}) rotate({tilt}) scale({s:g})',
    )


def playing_card(x, y, w, h, rot, fill, mark=None):
    """A card seen from the front, turned by `rot`; `mark` is an optional colour for a stripe across it."""
    body = [rect(-w / 2, -h / 2, w, h, fill, rx=8), rect(-w / 2 + 8, -h / 2 + 8, w - 16, h * 0.42, DARK, rx=4, opacity=0.35)]
    if mark:
        body.append(rect(-w / 2 + 8, h * 0.18, w - 16, 10, mark, rx=5))
    return group(*body, transform=f'translate({x:g} {y:g}) rotate({rot})')


def coin(x, y, r, fill=AMBER):
    return group(circle(x, y, r, fill), circle(x, y, r * 0.72, 'none', stroke=INK, stroke_width=3, opacity=0.35), rect(x - r * 0.1, y - r * 0.45, r * 0.2, r * 0.9, INK, opacity=0.35, rx=2))


def cells(x, y, n, lit, colour=AMBER, w=34, h=62, gap=12):
    """A row of energy cells, the first `lit` of them full."""
    return group(*[group(rect(x + i * (w + gap), y, w, h, DARK, rx=6), rect(x + i * (w + gap) + 5, y + 5, w - 10, h - 10, colour if i < lit else INK, rx=4, opacity=1 if i < lit else 0.6)) for i in range(n)])


def bolt(x, y, s, fill=AMBER):
    pts = [(0, -50), (-26, 6), (-4, 6), (-16, 52), (28, -8), (6, -8), (20, -50)]
    return poly([(x + px * s, y + py * s) for px, py in pts], fill)


def plus(x, y, s, fill=GREEN):
    return group(rect(x - s * 0.18, y - s * 0.5, s * 0.36, s, fill, rx=s * 0.1), rect(x - s * 0.5, y - s * 0.18, s, s * 0.36, fill, rx=s * 0.1))


def tiles(cx, cy, n, r, fill, gap=4, squash=0.45):
    """A row of n flat hex tiles centred on (cx, cy)."""
    step = r * 1.74 + gap
    x0 = cx - (n - 1) * step / 2
    return group(*[hexagon(x0 + i * step, cy, r, fill, squash) for i in range(n)])


def eye(x, y, s=1.0, tone=CYAN):
    return group(
        path('M-60 0 Q0 -50 60 0 Q0 50 -60 0 Z', LIGHT), circle(0, 0, 24, tone), circle(0, 0, 11, INK), circle(8, -8, 5, LIGHT),
        transform=f'translate({x:g} {y:g}) scale({s:g})',
    )


def padlock(x, y, s=1.0, fill=MID):
    return group(
        path('M-26 -4 V-30 A26 26 0 0 1 26 -30 V-4', 'none', stroke=LIGHT, stroke_width=11, stroke_linecap='round'),
        rect(-42, -6, 84, 62, fill, rx=10), circle(0, 22, 9, INK), rect(-3, 24, 6, 18, INK),
        transform=f'translate({x:g} {y:g}) scale({s:g})',
    )


def leaf(x, y, s=1.0, fill=GREEN, rot=0):
    return group(path('M0 40 C-34 10 -30 -30 0 -50 C30 -30 34 10 0 40 Z', fill), line(0, 40, 0, -34, INK, 3, opacity=0.35),
                 transform=f'translate({x:g} {y:g}) rotate({rot}) scale({s:g})')


def wing(x, y, s=1.0, fill=LIGHT, flip=1):
    return group(path('M0 0 L-150 -34 L-120 -8 L-160 12 L-110 18 L-130 44 L0 30 Z', fill), path('M0 0 L-150 -34 L-120 -8 L0 8 Z', WHITE_A, opacity=0.4),
                 transform=f'translate({x:g} {y:g}) scale({s * flip:g} {s:g})')


def gear(x, y, r, fill=MID, teeth=8):
    pts = []
    for i in range(teeth * 4):
        a = math.radians(i * 90 / teeth - 90 / teeth / 2)
        rr = r if (i % 4) in (0, 1) else r * 0.78
        pts.append((x + rr * math.cos(a), y + rr * math.sin(a)))
    return group(poly(pts, fill), circle(x, y, r * 0.35, INK, opacity=0.5))


def skull(x, y, s=1.0, fill=LIGHT):
    return group(path('M-40 10 A40 44 0 1 1 40 10 V26 H-40 Z', fill), rect(-26, 24, 52, 26, fill, rx=6), circle(-16, 2, 11, INK), circle(16, 2, 11, INK), poly([(-5, 20), (5, 20), (0, 10)], INK),
                 *[rect(-18 + i * 12, 34, 6, 16, INK, opacity=0.5) for i in range(3)], transform=f'translate({x:g} {y:g}) scale({s:g})')


def bomb(x, y, s=1.0, tone=AMBER):
    return group(circle(0, 0, 36, DARK), circle(-10, -10, 10, MID, opacity=0.7), rect(-8, -50, 16, 18, MID), path('M0 -50 Q14 -70 30 -66', 'none', stroke=LIGHT, stroke_width=4), burst(32, -68, 14, tone, 6),
                 transform=f'translate({x:g} {y:g}) scale({s:g})')


def mine(x, y, s=1.0, tone=ROSE):
    return group(ellipse(0, 14, 56, 14, DARK), path('M-44 12 A44 40 0 0 1 44 12 Z', MID), path('M-44 12 A44 40 0 0 1 0 -28 L0 12 Z', LIGHT, opacity=0.5), circle(0, -14, 8, tone),
                 transform=f'translate({x:g} {y:g}) scale({s:g})')


def trapjaws(x, y, s=1.0):
    teeth = [poly([(-60 + i * 24, 0), (-48 + i * 24, -34), (-36 + i * 24, 0)], LIGHT) for i in range(5)]
    return group(ellipse(0, 6, 76, 12, DARK), *teeth, *[poly([(-60 + i * 24, 0), (-48 + i * 24, 34), (-36 + i * 24, 0)], MID) for i in range(5)], transform=f'translate({x:g} {y:g}) scale({s:g})')


def target_tile(x, y, r, tone, squash=0.45):
    """A highlighted tile: the thing a card is aimed at."""
    return group(hexagon(x, y + 12, r, DARK, squash), hexagon(x, y, r, tone, squash, opacity=0.9), hexagon(x, y, r * 0.55, INK, squash, opacity=0.3))


def sparks(points, tone):
    return group(*[group(line(x - 9, y, x + 9, y, tone, 4), line(x, y - 9, x, y + 9, tone, 4), opacity=0.9) for x, y in points])


def rays(x, y, r1, r2, n, colour, w=5, rot=0, opacity=0.8):
    return group(*[line(x + r1 * math.cos(math.radians(rot + i * 360 / n)), y + r1 * math.sin(math.radians(rot + i * 360 / n)),
                        x + r2 * math.cos(math.radians(rot + i * 360 / n)), y + r2 * math.sin(math.radians(rot + i * 360 / n)), colour, w, opacity=opacity) for i in range(n)])


WHITE_A = '#ffffff'
