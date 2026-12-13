"""Composite renders like the game will: lit body, then the accent mask tinted in a seat colour, on the board navy.

    blender -b -P preview.py -- OUT.png DIR              every sheet, token and portrait under DIR/<id>/
    blender -b -P preview.py -- OUT.png a.png b.png ...  stills side by side
"""
import os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import numpy as np
import kit

TINTS = [kit.hex_rgb(h)[:3] for h in ('#22d3ee', '#f472b6', '#a3e635')]
BG = np.array([0.04, 0.07, 0.12, 1.0])


def comp(px, tint):
    h = px.shape[0] // 2
    mask, full = px[:h], px[h:]
    tint = np.array([c ** (1 / 2.2) for c in tint])
    a = full[..., 3:4]
    out = BG[:3] * (1 - a) + full[..., :3] * a
    m = mask[..., 3:4]
    out = out * (1 - m) + tint * m
    return np.concatenate([out, np.ones_like(a)], axis=2)


def stack(rows):
    w = max(r.shape[1] for r in rows)
    rows = [np.concatenate([r, np.tile(BG, (r.shape[0], w - r.shape[1], 1))], axis=1) for r in rows]
    return np.concatenate(rows[::-1], axis=0)  # Blender rows run bottom-up


args = sys.argv[sys.argv.index('--') + 1:]
dst, srcs = args[0], args[1:]
if len(srcs) == 1 and os.path.isdir(srcs[0]):
    rows = []
    for cid in sorted(os.listdir(srcs[0])):
        d = os.path.join(srcs[0], cid)
        for name in ('idle', 'move', 'attack', 'special', 'hit'):
            p = os.path.join(d, name + '.png')
            if os.path.exists(p):
                rows.append(comp(kit.load_px(p), TINTS[0]))
        rows.append(np.concatenate([comp(kit.load_px(os.path.join(d, 'token.png')), TINTS[1]),
                                    comp(kit.load_px(os.path.join(d, 'portrait.png')), TINTS[2])[:256] if False else
                                    comp(kit.load_px(os.path.join(d, 'token.png')), TINTS[2])], axis=1))
        rows.append(comp(kit.load_px(os.path.join(d, 'portrait.png')), TINTS[2]))
    kit.save_px(dst, stack(rows))
else:
    kit.save_px(dst, stack([np.concatenate([comp(kit.load_px(p), TINTS[i % 3]) for i, p in enumerate(srcs)], axis=1)]))
