"""The eight Champions' cards: what each one does on the board, in their own colour (docs/LORE.md for who they are)."""
from kit import *  # noqa: F403


def heavy(x, y, t, s=1.0, arms=True):
    """The Juggernaut: a squat siege-frame walker, broad plates, a single lit slit."""
    return group(
        rect(-52, -150, 104, 120, DARK, rx=14), rect(-52, -150, 104, 22, MID, rx=10),
        rect(-86, -158, 50, 46, MID, rx=12), rect(36, -158, 50, 46, MID, rx=12), rect(-86, -158, 50, 12, LIGHT, rx=6), rect(36, -158, 50, 12, LIGHT, rx=6),
        rect(-30, -196, 60, 52, MID, rx=14), rect(-22, -178, 44, 10, t, rx=5),
        rect(-44, -30, 36, 30, DARK, rx=6), rect(8, -30, 36, 30, DARK, rx=6), rect(-22, -112, 44, 36, t, rx=6, opacity=0.8),
        *([rect(-100, -112, 30, 74, DARK, rx=10), rect(70, -112, 30, 74, DARK, rx=10)] if arms else []),
        transform=f'translate({x:g} {y:g}) scale({s:g})',
    )


def hunter(x, y, t, s=1.0, rifle=True):
    """The Bounty Hunter: a long coat, a wide hat, a rifle."""
    return group(
        poly([(-30, 0), (-18, -118), (18, -118), (30, 0)], DARK), poly([(-30, 0), (-18, -118), (0, -118), (0, 0)], MID, opacity=0.5),
        circle(0, -140, 21, DARK), ellipse(0, -156, 44, 9, MID), rect(-18, -174, 36, 22, MID, rx=8), rect(-4, -144, 22, 7, t, rx=3),
        *([rect(10, -92, 96, 8, MID, rx=3), rect(88, -97, 22, 16, DARK, rx=3)] if rifle else []),
        transform=f'translate({x:g} {y:g}) scale({s:g})',
    )


def shade(x, y, t, s=1.0, lean=0):
    """The Shade: tall, thin, a long hooded head with two pale eyes (a Tessel, not a person in a coat)."""
    return group(
        poly([(-26, 0), (-12, -130), (12, -130), (26, 0)], '#241a3a'),
        path('M-22 -126 Q0 -230 22 -126 Q0 -112 -22 -126 Z', '#241a3a'),
        ellipse(-8, -154, 5, 11, t), ellipse(8, -154, 5, 11, t),
        transform=f'translate({x:g} {y:g}) rotate({lean}) scale({s:g})',
    )


# ---------------------------------------------------------------- Juggernaut (Warden)
@card('ground-slam')
def ground_slam(t):
    rings = [ellipse(320, 318, r, r * 0.26, 'none', stroke=t, stroke_width=w, opacity=o) for r, w, o in ((110, 10, 1), (190, 6, 0.7), (265, 3, 0.4))]
    return group(*rings, heavy(320, 318, t, 1.0), *[burst(x, 300, 22, t, 6) for x in (170, 470)])


@card('hold-fast')
def hold_fast(t):
    return group(heavy(320, 330, t, 1.05), shield(320, 70, 230, t, LIGHT), *[burst(x, 150, 26, LIGHT, 8, 0.4) for x in (150, 490)])


@card('bulwark')
def bulwark(t):
    return group(circle(320, 215, 150, t, opacity=0.16), circle(320, 215, 150, 'none', stroke=t, stroke_width=8), heavy(320, 330, t, 0.95),
                 *[shield(x, 120 + abs(x - 320) * 0.15, 90, MID) for x in (130, 510)])


@card('riposte')
def riposte(t):
    return group(heavy(250, 330, t, 0.95), arrow(560, 150, 420, 230, ROSE, 9, 28), arrow(420, 230, 520, 120, t, 9, 28), burst(420, 232, 34, t, 8))


@card('rampart')
def rampart(t):
    plates = [poly([(150 + i * 110, 300), (180 + i * 110, 120), (230 + i * 110, 120), (250 + i * 110, 300)], MID if i % 2 else DARK) for i in range(4)]
    return group(*plates, *[rect(176 + i * 110, 120, 30, 10, LIGHT, rx=4) for i in range(4)], arrow(600, 70, 480, 170, ROSE, 8, 24), burst(470, 176, 30, t, 8))


@card('hold-the-line')
def hold_the_line(t):
    tilesrow = [tiles(320, 300 - i * 40, 5 - (i % 2), 46, t if i == 1 else MID) for i in range(3)]
    return group(*tilesrow, heavy(320, 262, t, 0.85, arms=False), *[poly([(x, 322), (x + 12, 300), (x + 24, 322)], t) for x in (110, 506)])


@card('crushing-blow')
def crushing_blow(t):
    cannon = group(rect(-190, -34, 250, 68, DARK, rx=10), rect(-190, -34, 250, 16, MID, rx=8), rect(40, -44, 40, 88, MID, rx=8), transform='translate(250 200) rotate(-12)')
    return group(cannon, burst(470, 180, 62, t, 10), burst(470, 180, 34, LIGHT, 10), heavy(120, 335, t, 0.6, arms=False))


@card('brace')
def brace(t):
    return group(heavy(320, 335, t, 1.0), *[line(x, 330, x - 40, 350, t, 8) for x in (230, 410)], arrow(600, 100, 440, 190, ROSE, 8, 24), plus(130, 120, 50, GREEN))


@card('take-back')
def take_back(t):
    return group(tiles(240, 330, 3, 52, ROSE, squash=0.45), tiles(400, 330, 3, 52, MID), *[arrow(300 + i * 90, 250, 300 + i * 90 - 60, 250, t, 8, 22) for i in range(1)],
                 tiles(320, 250, 3, 52, t), heavy(320, 190, t, 0.6, arms=False))


@card('forced-march')
def forced_march(t):
    return group(heavy(300, 330, t, 0.95), *[line(60 + i * 8, 200 + i * 30, 170 + i * 8, 200 + i * 30, t, 6, opacity=0.8 - i * 0.15) for i in range(4)],
                 burst(160, 335, 30, t, 7, 0.45), burst(460, 340, 22, AMBER, 7, 0.45))


# ---------------------------------------------------------------- Bounty Hunter (Marksman)
@card('called-shot')
def called_shot(t):
    return group(hunter(160, 335, t, 1.0), line(240, 242, 520, 200, t, 3, opacity=0.6), crosshair(520, 200, 46, t), shade(520, 335, MID, 0.7))


@card('take-cover')
def take_cover(t):
    return group(rect(300, 190, 210, 150, MID, rx=8), rect(300, 190, 210, 24, LIGHT, rx=8), hunter(220, 335, t, 0.95, rifle=False), arrow(160, 120, 230, 190, ROSE, 7, 22))


@card('aimed-shot')
def aimed_shot(t):
    wanted = group(rect(-70, -96, 140, 192, LIGHT, rx=8), rect(-54, -78, 108, 90, DARK, rx=4), circle(0, -34, 26, MID), rect(-40, 28, 80, 10, DARK, rx=4), rect(-40, 46, 60, 8, DARK, rx=4), transform='translate(470 190) rotate(5)')
    return group(wanted, crosshair(470, 160, 56, ROSE), hunter(130, 335, t, 1.0))


@card('snap-shot')
def snap_shot(t):
    pistol = group(rect(-70, -20, 120, 30, DARK, rx=8), rect(20, 0, 30, 58, MID, rx=8), rect(-76, -26, 60, 12, LIGHT, rx=5), transform='translate(250 220) rotate(-8)')
    return group(pistol, burst(180, 196, 34, t, 8), *[line(380 + i * 6, 190 + i * 14, 520 + i * 6, 190 + i * 14, t, 5, opacity=0.8 - i * 0.2) for i in range(3)])


@card('pin-down')
def pin_down(t):
    return group(shade(320, 335, MID, 1.0), *[arrow(x, 60, x, 205, t, 8, 24) for x in (230, 410)], tiles(320, 338, 1, 64, ROSE), padlock(320, 130, 0.9, t))


@card('dead-eye')
def dead_eye(t):
    return group(eye(320, 170, 1.7, t), crosshair(320, 170, 120, t, 7), hunter(110, 335, t, 0.7), skull(540, 310, 0.8, MID))


@card('steady-hands')
def steady_hands(t):
    return group(hunter(220, 335, t, 1.05), crosshair(480, 170, 70, t), playing_card(520, 300, 74, 104, 12, LIGHT), line(330, 218, 440, 184, t, 3, opacity=0.6))


@card('targeting-scope')
def targeting_scope(t):
    return group(circle(320, 200, 130, DARK), circle(320, 200, 130, 'none', stroke=LIGHT, stroke_width=10), line(190, 200, 450, 200, t, 3), line(320, 70, 320, 330, t, 3),
                 circle(320, 200, 60, 'none', stroke=t, stroke_width=3), circle(320, 200, 8, ROSE))


@card('tripwire')
def tripwire(t):
    return group(trapjaws(320, 300, 1.5), tiles(320, 330, 3, 60, DARK), sparks([(210, 220), (440, 210), (330, 150)], t))


@card('fall-back')
def fall_back(t):
    return group(hunter(430, 335, t, 0.95), hunter(250, 335, MID, 0.95, rifle=False), *[arrow(560 - i * 20, 130 + i * 40, 470 - i * 20, 130 + i * 40, t, 6, 18) for i in range(2)], burst(110, 200, 36, ROSE, 8))


# ---------------------------------------------------------------- Shade (Infiltrator)
@card('ambush')
def ambush(t):
    return group(shade(220, 335, t, 1.0, lean=-6), line(260, 230, 420, 150, LIGHT, 8), line(262, 228, 420, 150, t, 3), hunter(470, 335, MID, 0.9, rifle=False), burst(430, 160, 34, t, 8))


@card('vanish')
def vanish(t):
    return group(shade(190, 335, t, 1.0), *[group(shade(190 + i * 110, 335, t, 1.0), opacity=0.55 - i * 0.18) for i in range(1, 4)], arrow(560, 100, 420, 180, ROSE, 7, 22))


@card('backstab')
def backstab(t):
    return group(hunter(360, 335, MID, 1.0, rifle=False), shade(250, 335, t, 1.0, lean=8), poly([(270, 220), (380, 210), (390, 226), (272, 232)], LIGHT), burst(392, 218, 40, ROSE, 9))


@card('sprint')
def sprint(t):
    return group(shade(360, 335, t, 1.0, lean=14), *[line(60 + i * 12, 150 + i * 36, 250 + i * 12, 150 + i * 36, t, 6, opacity=0.9 - i * 0.18) for i in range(5)])


@card('cutthroat')
def cutthroat(t):
    return group(shade(230, 335, t, 1.0), hunter(420, 335, MID, 1.0, rifle=False), path('M290 210 Q350 150 410 210', 'none', stroke=LIGHT, stroke_width=10, stroke_linecap='round'), padlock(500, 150, 0.6, ROSE))


@card('seize-ground')
def seize_ground(t):
    return group(tiles(320, 330, 3, 56, MID), target_tile(320, 330, 56, t), shade(320, 330, MID, 1.0, lean=0), arrow(120, 130, 250, 250, t, 7, 22))


@card('servo-boots')
def servo_boots(t):
    boot = group(path('M-50 -90 H10 V0 H60 Q76 0 76 20 V44 H-50 Z', DARK), rect(-50, 30, 126, 16, t), rect(-50, -90, 60, 16, MID), transform='translate(260 160)')
    return group(boot, *[line(340 + i * 12, 190 + i * 26, 500 + i * 12, 190 + i * 26, t, 6, opacity=0.9 - i * 0.2) for i in range(3)], bolt(180, 110, 0.9, t))


@card('scorch')
def scorch(t):
    return group(tiles(320, 330, 3, 54, DARK), tiles(320, 270, 2, 54, MID), burst(320, 250, 120, ROSE, 12, 0.6, opacity=0.35), burst(320, 250, 70, t, 12, 0.55), burst(320, 250, 30, LIGHT, 8, 0.5))


@card('snare')
def snare(t):
    return group(path('M120 290 Q320 160 520 290', 'none', stroke=t, stroke_width=8), *[line(x, 290, x, 335, t, 6) for x in (170, 245, 320, 395, 470)], trapjaws(320, 320, 1.0), shade(560, 335, MID, 0.7))


# ---------------------------------------------------------------- Graviton (Controller)
def savant(x, y, t, s=1.0):
    """The Graviton: a robed figure with a ring of dark light turning behind the shoulders."""
    return group(
        ellipse(0, -120, 70, 24, 'none', stroke=t, stroke_width=6, transform='rotate(-16 0 -120)'),
        poly([(-34, 0), (-20, -118), (20, -118), (34, 0)], '#1e2a4a'), poly([(-34, 0), (-20, -118), (0, -118), (0, 0)], '#2f3f6b', opacity=0.7),
        circle(0, -142, 22, '#1e2a4a'), rect(-4, -148, 22, 7, t, rx=3), circle(0, -60, 10, t),
        transform=f'translate({x:g} {y:g}) scale({s:g})',
    )


def well(x, y, r, t):
    """A gravity well: dark core and rings drawn in."""
    return group(circle(x, y, r, '#04070d'), *[circle(x, y, r * (1.4 + i * 0.5), 'none', stroke=t, stroke_width=5 - i, opacity=0.8 - i * 0.2) for i in range(3)])


@card('singularity')
def singularity(t):
    return group(well(470, 190, 44, t), savant(130, 335, t, 1.0), *[arrow(410 - i * 10, 130 + i * 70, 350 - i * 10, 130 + i * 70, t, 6, 18) for i in range(1)], shade(350, 335, MID, 0.8), burst(360, 200, 36, ROSE, 8))


@card('phase-shift')
def phase_shift(t):
    return group(savant(320, 335, t, 1.0), *[group(savant(320, 335, t, 1.0), opacity=0.25, transform=f'translate({d} 0)') for d in (-90, 90)], *[line(60, 120 + i * 40, 160, 120 + i * 40, ROSE, 5, opacity=0.6) for i in range(3)])


@card('tractor-beam')
def tractor_beam(t):
    return group(poly([(210, 190), (430, 120), (430, 300), (210, 214)], t, opacity=0.25), savant(150, 335, t, 1.0), shade(470, 335, MID, 0.9), *[arrow(420, 150 + i * 60, 270, 190 + i * 30, t, 6, 18) for i in range(2)])


@card('repulsor')
def repulsor(t):
    return group(savant(130, 335, t, 1.0), *[ellipse(260 + i * 50, 210, 20 + i * 14, 60 + i * 24, 'none', stroke=t, stroke_width=7 - i * 2, opacity=1 - i * 0.25) for i in range(3)], shade(470, 335, MID, 0.9, lean=-12), rect(560, 90, 24, 260, DARK, rx=6))


@card('mass-shift')
def mass_shift(t):
    return group(savant(170, 335, t, 0.95), shade(470, 335, MID, 0.95), path('M230 130 Q320 40 410 130', 'none', stroke=t, stroke_width=7), path('M410 150 Q320 230 230 150', 'none', stroke=t, stroke_width=7, stroke_dasharray='14 10'), poly([(404, 112), (424, 140), (396, 140)], t), poly([(236, 168), (216, 140), (244, 140)], t))


@card('event-horizon')
def event_horizon(t):
    ring = [shade(320 + 150 * math.cos(a), 300 + 60 * math.sin(a), MID, 0.5) for a in (0.3, 1.5, 2.6, 3.8, 5.0)]
    return group(*ring, well(320, 290, 36, t), savant(320, 250, t, 0.45))


@card('gravity-crush')
def gravity_crush(t):
    return group(target_tile(320, 330, 100, DARK), poly([(160, 90), (480, 90), (400, 310), (240, 310)], t, opacity=0.2), *[arrow(x, 80, x, 290, t, 7, 20) for x in (230, 320, 410)], shade(320, 335, MID, 0.8, lean=0), burst(320, 330, 40, ROSE, 8, 0.5))


@card('riptide')
def riptide(t):
    return group(*[path(f'M80 {150 + i * 46} Q200 {110 + i * 46} 320 {150 + i * 46} T560 {150 + i * 46}', 'none', stroke=t, stroke_width=9 - i * 2, stroke_linecap='round', opacity=1 - i * 0.2) for i in range(3)], savant(120, 335, t, 0.9), shade(520, 335, MID, 0.8))


@card('gravity-assist')
def gravity_assist(t):
    return group(circle(190, 230, 70, '#1e2a4a'), ellipse(190, 230, 120, 30, 'none', stroke=t, stroke_width=5, transform='rotate(-20 190 230)'), path('M110 330 Q220 100 520 150', 'none', stroke=t, stroke_width=6, stroke_dasharray='4 14', stroke_linecap='round'),
                 savant(520, 190, t, 0.5), plus(560, 90, 40))


@card('energy-strike')
def energy_strike(t):
    return group(savant(130, 335, t, 1.0), circle(300, 190, 34, LIGHT), circle(300, 190, 54, t, opacity=0.4), *[line(340 + i * 10, 190 + (i - 1) * 16, 500 + i * 10, 190 + (i - 1) * 16, t, 6, opacity=0.8) for i in range(3)], burst(520, 190, 36, t, 8))


@card('advance')
def advance(t):
    return group(savant(280, 335, t, 1.0), *[arrow(380, 250 + i * 30, 540, 250 + i * 30, t, 8, 22) for i in range(1)], tiles(480, 330, 2, 50, MID), plus(110, 110, 44))


# ---------------------------------------------------------------- Revenant (Undying)
def revenant(x, y, t, s=1.0, lean=0):
    """The Revenant: a scarred soldier, a burning crack across the chest."""
    return group(
        poly([(-32, 0), (-24, -120), (24, -120), (32, 0)], '#2b1d24'), path('M-10 -112 L4 -86 L-8 -66 L8 -38', 'none', stroke=t, stroke_width=7, stroke_linecap='round', stroke_linejoin='round'),
        circle(0, -144, 22, '#3a2a30'), rect(-3, -150, 18, 7, t, rx=3), rect(-30, -126, 60, 16, '#4a3640', rx=6),
        transform=f'translate({x:g} {y:g}) rotate({lean}) scale({s:g})',
    )


@card('grudge')
def grudge(t):
    return group(revenant(180, 335, t, 1.0), *[burst(300 + i * 60, 200, 22 + i * 4, t, 6) for i in range(3)], arrow(260, 200, 520, 200, t, 10, 30), skull(540, 240, 0.8, MID))


@card('last-stand')
def last_stand(t):
    return group(revenant(320, 335, t, 1.1, lean=-4), *[arrow(x, 80, 320 - (320 - x) * 0.5, 200, ROSE, 6, 18) for x in (90, 180, 470, 560)], circle(320, 215, 120, 'none', stroke=t, stroke_width=5, stroke_dasharray='8 10'), plus(320, 360, 1))


@card('death-rattle')
def death_rattle(t):
    return group(skull(320, 190, 1.6, MID), burst(320, 190, 130, t, 12, 0.7, opacity=0.25), arrow(470, 150, 560, 70, t, 8, 24), arrow(170, 150, 80, 70, t, 8, 24), plus(560, 330, 40))


@card('grave-mark')
def grave_mark(t):
    cross = group(rect(-16, -120, 32, 180, MID, rx=4), rect(-60, -80, 120, 30, MID, rx=4), transform='translate(320 300) rotate(8)')
    return group(tiles(320, 330, 3, 56, DARK), cross, mine(320, 340, 0.8, t), sparks([(200, 200), (440, 210)], t))


@card('second-wind')
def second_wind(t):
    return group(revenant(250, 335, t, 1.0), *[path(f'M{410 + i * 36} 300 Q{400 + i * 36} 220 {440 + i * 36} 150', 'none', stroke=t, stroke_width=8, stroke_linecap='round', opacity=1 - i * 0.2) for i in range(3)], plus(520, 120, 60, GREEN))


@card('haunt')
def haunt(t):
    ghost = path('M-44 40 V-20 A44 52 0 0 1 44 -20 V40 L26 24 L10 40 L-10 24 L-26 40 Z', LIGHT, opacity=0.8)
    return group(group(ghost, circle(-16, -14, 9, INK), circle(16, -14, 9, INK), transform='translate(250 170) scale(1.6)'), revenant(500, 335, t, 0.85), arrow(330, 220, 430, 240, t, 7, 22), plus(130, 90, 36, GREEN))


@card('cheat-death')
def cheat_death(t):
    return group(skull(190, 170, 1.4, MID), revenant(440, 335, t, 1.0), line(130, 100, 270, 250, ROSE, 8), path('M290 120 Q360 60 430 120', 'none', stroke=t, stroke_width=6, stroke_dasharray='8 10'))


@card('combat-stim')
def combat_stim(t):
    syringe = group(rect(-100, -16, 150, 32, LIGHT, rx=8), rect(-100, -16, 90, 32, t, rx=8), rect(50, -6, 70, 12, MID), rect(-120, -24, 14, 48, MID, rx=4), transform='translate(320 190) rotate(-20)')
    return group(syringe, *[line(60 + i * 12, 280 + i * 24, 200 + i * 12, 280 + i * 24, t, 6, opacity=0.9 - i * 0.2) for i in range(3)], plus(500, 120, 40))


@card('claymore')
def claymore(t):
    return group(*[group(rect(-40, -10, 80, 20, MID, rx=6), circle(0, 0, 8, t), transform=f'translate({x} {y}) rotate({r})') for x, y, r in ((320, 300, 0),)],
                 tiles(320, 330, 3, 56, DARK), mine(320, 300, 1.2, t), *[line(320, 280, 320 + dx, 190, t, 5, opacity=0.7) for dx in (-90, -45, 0, 45, 90)])


@card('static-mine')
def static_mine(t):
    return group(tiles(320, 330, 3, 56, DARK), mine(320, 300, 1.3, t), *[path(f'M{320 + d} 240 l-12 -30 l18 -4 l-10 -34', 'none', stroke=t, stroke_width=5, stroke_linejoin='round', stroke_linecap='round') for d in (-70, 0, 70)])


@card('restless-step')
def restless_step(t):
    return group(revenant(280, 335, t, 1.0, lean=8), tiles(460, 330, 2, 50, MID), shield(520, 100, 90, t), *[line(60 + i * 12, 230 + i * 30, 200 + i * 12, 230 + i * 30, t, 6, opacity=0.8 - i * 0.2) for i in range(3)])


# ---------------------------------------------------------------- Rootwarden (Roots)
def rootling(x, y, t, s=1.0):
    """The Rootwarden: a stooped figure in bark and moss, antlers of branch, roots at the feet."""
    return group(
        *[path(f'M{d} 0 q{d * 0.6} 20 {d * 1.6} 22', 'none', stroke='#6b4f2a', stroke_width=8, stroke_linecap='round') for d in (-26, 0, 26)],
        poly([(-30, 0), (-20, -116), (20, -116), (30, 0)], '#5a4630'), poly([(-30, 0), (-20, -116), (0, -116), (0, 0)], '#7d6040', opacity=0.7), ellipse(0, -76, 22, 10, t, opacity=0.7),
        circle(0, -140, 21, '#5a4630'), rect(-3, -146, 18, 6, t, rx=3),
        path('M-14 -158 l-24 -38 m10 18 l-22 -4 M14 -158 l24 -38 m-10 18 l22 -4', 'none', stroke='#7d6040', stroke_width=6, stroke_linecap='round'),
        transform=f'translate({x:g} {y:g}) scale({s:g})',
    )


def roots_net(t, y=330):
    """A network of roots spreading along the ground."""
    return group(*[path(f'M{x} {y} q{dx} -34 {dx * 2} 0', 'none', stroke=t, stroke_width=6, stroke_linecap='round', opacity=0.8) for x, dx in ((60, 60), (170, 50), (290, 70), (420, 60), (520, 50))], path(f'M40 {y} H600', 'none', stroke='#6b4f2a', stroke_width=8, stroke_linecap='round'))


@card('overload')
def taproot_strike(t):
    return group(roots_net(t), rootling(150, 322, t, 1.0), path('M260 318 Q340 330 400 280 T520 200', 'none', stroke='#7d6040', stroke_width=14, stroke_linecap='round'), poly([(500, 220), (560, 150), (530, 230)], t), burst(540, 190, 34, t, 8))


@card('ground-out')
def bark_skin(t):
    return group(rootling(320, 335, t, 1.1), *[rect(230 + i * 36, 100 + (i % 2) * 20, 30, 150, '#7d6040', rx=10, opacity=0.5) for i in range(5)], arrow(580, 90, 470, 170, ROSE, 7, 22))


@card('arc-lash')
def thorn_lash(t):
    return group(rootling(150, 335, t, 1.0), path('M240 250 Q330 130 440 190 T540 120', 'none', stroke='#7d6040', stroke_width=12, stroke_linecap='round'), *[poly([(380 + i * 40, 160 + (i % 2) * 30), (392 + i * 40, 140 + (i % 2) * 30), (398 + i * 40, 166 + (i % 2) * 30)], t) for i in range(3)], burst(540, 120, 30, t, 8))


@card('surge')
def strangling_vines(t):
    return group(shade(320, 335, MID, 1.0), *[path(f'M{250 + (i % 2) * 140} {330 - i * 44} q70 -30 {70 - (i % 2) * 140} -44', 'none', stroke=t, stroke_width=10, stroke_linecap='round') for i in range(4)], *[leaf(250 + i * 70, 120 + (i % 2) * 20, 0.6, t, 20 * i) for i in range(3)])


@card('blackout')
def choking_spores(t):
    spores = [circle(x, y, r, t, opacity=0.5) for x, y, r in ((260, 200, 40), (330, 150, 34), (390, 220, 46), (300, 260, 30), (440, 150, 26), (210, 140, 22))]
    return group(shade(320, 335, MID, 0.9), *spores, *[circle(x, y, 8, LIGHT, opacity=0.7) for x, y in ((250, 200), (330, 150), (400, 220), (300, 262))], playing_card(540, 110, 70, 98, 20, LIGHT))


@card('splice')
def graft(t):
    return group(tiles(320, 330, 3, 56, MID), target_tile(320, 330, 56, t), leaf(320, 250, 1.4, t), bolt(500, 150, 0.9, AMBER), rootling(120, 335, t, 0.8))


@card('live-rail')
def snare_root(t):
    return group(tiles(320, 335, 3, 56, DARK), *[path(f'M{320 + d} 330 q{d * 0.4} -70 {-d * 0.3} -130', 'none', stroke='#7d6040', stroke_width=11, stroke_linecap='round') for d in (-70, -20, 30, 80)], leaf(250, 180, 0.7, t, -20), leaf(390, 190, 0.7, t, 20), sparks([(320, 110)], t))


@card('feedback')
def thorns(t):
    return group(rootling(250, 335, t, 1.0), *[poly([(320 + i * 14, 120 + i * 34), (360 + i * 14, 134 + i * 34), (320 + i * 14, 148 + i * 34)], t) for i in range(4)], arrow(560, 130, 430, 180, ROSE, 7, 22), plus(130, 100, 36))


@card('substation')
def bloom(t):
    petals = [ellipse(320 + 70 * math.cos(math.radians(a)), 200 + 70 * math.sin(math.radians(a)), 44, 20, t, transform=f'rotate({a} {320 + 70 * math.cos(math.radians(a)):g} {200 + 70 * math.sin(math.radians(a)):g})') for a in range(0, 360, 60)]
    return group(tiles(320, 335, 5, 40, MID), *petals, circle(320, 200, 32, AMBER), playing_card(520, 110, 70, 98, 18, LIGHT))


@card('cut-them-off')
def sever(t):
    return group(tiles(320, 330, 3, 56, t), tiles(320, 330, 1, 56, MID), path('M180 130 Q320 250 460 130', 'none', stroke='#7d6040', stroke_width=12, stroke_linecap='round'), line(250, 80, 390, 220, LIGHT, 9), line(250, 80, 390, 220, t, 3))


@card('overgrowth')
def overgrowth(t):
    trees = [group(rect(-8, 0, 16, 50, '#7d6040'), circle(0, -10, 40, t), circle(-24, 10, 28, t), circle(24, 10, 28, t), transform=f'translate({x} {y}) scale({s})') for x, y, s in ((160, 240, 1.2), (320, 220, 1.5), (480, 240, 1.2))]
    return group(tiles(320, 335, 5, 46, '#2f4a35'), *trees)


# ---------------------------------------------------------------- Swarmkeeper (Swarm)
def keeper(x, y, t, s=1.0):
    """The Swarmkeeper: a hooded figure with a control rig on the back, drones in orbit."""
    return group(
        poly([(-30, 0), (-18, -116), (18, -116), (30, 0)], '#2c3a2a'), rect(-34, -112, 24, 50, MID, rx=6), circle(0, -140, 21, '#2c3a2a'), rect(-3, -146, 18, 7, t, rx=3),
        circle(-22, -86, 6, t), line(-22, -112, -22, -150, LIGHT, 4),
        transform=f'translate({x:g} {y:g}) scale({s:g})',
    )


@card('hive-mind')
def hive_mind(t):
    return group(keeper(170, 335, t, 1.0), drone(300, 150, 0.9, t), drone(420, 110, 0.7, t), drone(480, 210, 1.0, t), *[line(210, 190, x, y, t, 3, opacity=0.6, stroke_dasharray='6 8') for x, y in ((300, 150), (420, 110), (480, 210))])


@card('dispersal')
def dispersal(t):
    return group(keeper(320, 335, t, 1.0), *[drone(320 + 160 * math.cos(a), 220 + 80 * math.sin(a), 0.5, t) for a in (0.2, 1.4, 2.6, 3.8, 5.0)], arrow(570, 110, 450, 170, ROSE, 6, 20))


@card('launch-drone')
def launch_drone(t):
    return group(keeper(150, 335, t, 1.0), drone(430, 160, 1.4, t, -8), *[line(250 + i * 10, 250 - i * 30, 340 + i * 10, 220 - i * 30, t, 5, opacity=0.8 - i * 0.2) for i in range(3)], target_tile(500, 335, 50, t))


@card('sting')
def sting(t):
    return group(drone(250, 170, 1.3, t, 6), line(290, 200, 430, 270, t, 4), burst(440, 276, 30, t, 8), shade(480, 335, MID, 0.8), keeper(90, 335, t, 0.7))


@card('focus-fire')
def focus_fire(t):
    ds = [drone(110 + i * 90, 120 + (i % 2) * 40, 0.7, t) for i in range(3)]
    return group(*ds, *[line(110 + i * 90, 150 + (i % 2) * 40, 470, 280, t, 4, opacity=0.8) for i in range(3)], crosshair(470, 290, 44, ROSE), burst(470, 290, 26, t, 8))


@card('warp-jump')
def warp_jump(t):
    return group(drone(470, 300, 1.0, t), ellipse(470, 335, 70, 16, t, opacity=0.5), keeper(150, 335, t, 0.9), path('M210 200 Q330 60 450 220', 'none', stroke=t, stroke_width=6, stroke_dasharray='4 14', stroke_linecap='round'), burst(470, 250, 40, LIGHT, 10, 0.4, opacity=0.35))


@card('kamikaze')
def kamikaze(t):
    return group(burst(320, 210, 130, t, 12, 0.6, opacity=0.35), burst(320, 210, 84, AMBER, 12, 0.55), burst(320, 210, 40, LIGHT, 10, 0.5), drone(150, 150, 0.7, t, -30), shade(500, 335, MID, 0.7), *[circle(x, y, 8, LIGHT) for x, y in ((220, 100), (440, 90), (520, 190), (130, 270))])


@card('scorched-wake')
def scorched_wake(t):
    return group(tiles(320, 330, 5, 46, DARK), tiles(320, 330, 3, 46, '#4a3a2a'), drone(320, 190, 1.2, t), *[line(320 + d * 14, 230, 320 + d * 30, 300, AMBER, 5, opacity=0.8) for d in (-3, -1, 1, 3)], burst(320, 330, 44, ROSE, 10, 0.5, opacity=0.5))


@card('overclock')
def overclock(t):
    return group(keeper(120, 335, t, 0.9), drone(330, 170, 1.0, t), drone(470, 250, 0.8, t), gear(320, 290, 40, MID), *[line(200 + i * 10, 120 + i * 30, 270 + i * 10, 120 + i * 30, t, 5, opacity=0.8 - i * 0.2) for i in range(3)], bolt(540, 110, 0.8, AMBER))


# ---------------------------------------------------------------- Aeronaut (Flight)
def pilot(x, y, t, s=1.0, lean=0):
    """The Aeronaut: a flier in a rigid wing-pack and goggles."""
    return group(
        wing(-14, -90, 1.0, MID), wing(14, -90, 1.0, MID, -1),
        poly([(-24, 0), (-16, -112), (16, -112), (24, 0)], '#33475f'), circle(0, -136, 20, '#33475f'), rect(-14, -142, 30, 10, t, rx=5),
        transform=f'translate({x:g} {y:g}) rotate({lean}) scale({s:g})',
    )


@card('air-raid')
def air_raid(t):
    bomb_row = [group(ellipse(0, 0, 10, 22, MID), poly([(-10, -16), (0, -30), (10, -16)], t), transform=f'translate({270 + i * 60} {190 + i * 30})') for i in range(3)]
    return group(pilot(210, 180, t, 0.9, -10), *bomb_row, burst(450, 300, 40, t, 9), tiles(450, 335, 2, 44, DARK))


@card('barrel-roll')
def barrel_roll(t):
    return group(*[group(pilot(320, 230, t, 0.8), opacity=0.4 - i * 0.1, transform=f'rotate({-i * 90} 320 200)') for i in range(1, 4)], pilot(320, 230, t, 0.8, 0), path('M170 120 A150 150 0 1 1 168 290', 'none', stroke=t, stroke_width=6, stroke_dasharray='4 14', stroke_linecap='round'))


@card('strafing-run')
def strafing_run(t):
    return group(pilot(200, 170, t, 0.9, 10), *[line(230 + i * 4, 190 + i * 40, 530 + i * 4, 270 + i * 4, t, 4, opacity=0.8) for i in range(3)], *[burst(500 + i * 30, 300 + i * 8, 16, t, 6) for i in range(3)], tiles(440, 338, 3, 40, DARK))


@card('dive-bomb')
def dive_bomb(t):
    return group(pilot(250, 190, t, 0.9, 40), arrow(290, 150, 420, 260, t, 8, 24), burst(450, 300, 70, AMBER, 12, 0.55), burst(450, 300, 36, LIGHT, 10, 0.5), tiles(450, 338, 3, 44, DARK))


@card('wing-clip')
def wing_clip(t):
    return group(pilot(200, 200, t, 0.9), wing(440, 250, 0.8, MID), poly([(380, 232), (400, 150), (418, 240)], LIGHT), burst(410, 240, 30, ROSE, 8), arrow(470, 200, 570, 150, t, 8, 22), rect(580, 90, 24, 250, DARK, rx=6))


@card('afterburner')
def afterburner(t):
    return group(pilot(430, 220, t, 1.0, 14), *[poly([(250 - i * 24, 230 + i * 10), (330 - i * 8, 236 + i * 6), (250 - i * 24, 262 + i * 10)], AMBER if i % 2 else t, opacity=0.9 - i * 0.2) for i in range(3)], plus(540, 100, 40, GREEN))
