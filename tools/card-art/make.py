"""Draw the flat card illustrations: the `cards` art slot (docs/ART.md), shown in the picture window of every card face.

    python3 tools/card-art/make.py [--out resources/art/cards] [--only ram,shockwave]
    node tools/card-art/preview.mjs OUT.png [--only ram,shockwave]       # a contact sheet to look at

Writes OUT/<card id>.svg, 640 x 400 (8:5). Each card is a handful of flat shapes in three tones of one palette on a dark
panel. The pool of light behind the subject is the card frame's colour (cyan for actions, magenta for reactions, green for
items) and the details that say who plays it use the tone of the character, coach or sponsor it belongs to (`TONES`).
No text, no outlines, no gradients inside the subject: it reads at 150 px wide in a hand and still looks clean at full size.
A card without a file keeps its game-icons.net icon, so cards can be illustrated a few at a time.

To add a card: write a function in `cards/<group>.py` that returns SVG elements (use `kit.py`), register it with `@card('id')`.
"""
import argparse
import json
import os
import sys

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)

import kit  # noqa: E402
from cards import pilot, champions, coaches, sponsors, neutral  # noqa: E402,F401  (importing registers the cards)

GAME = os.path.join(HERE, '..', '..', 'resources', 'game')
TYPE_COLOUR = {'action': kit.CYAN, 'reaction': kit.MAGENTA, 'item': kit.GREEN}

# who a card belongs to gives its details a colour
TONES = {
    'warden': '#f59e0b', 'marksman': '#fb7185', 'shade': '#a78bfa', 'graviton': '#818cf8', 'revenant': '#f43f5e',
    'rootwarden': '#4ade80', 'swarmkeeper': '#bef264', 'aeronaut': '#38bdf8',
    'commander': '#94a3b8', 'saboteur': '#f97316', 'gravimetrist': '#a5b4fc', 'ghost-operator': '#67e8f9', 'celebrity-general': '#f472b6', 'machine-oracle': '#2dd4bf',
    'helix-dynamics': '#2dd4bf', 'ironclad-industries': '#fb923c', 'frontier-extraction': '#facc15', 'black-ledger': '#c084fc', 'prometheus-initiative': '#7dd3fc', 'galaxy-entertainment': '#f0abfc',
}


def owners():
    """Card id -> the id of the character, coach or sponsor that plays it (the first, if several do)."""
    out = {}
    with open(os.path.join(GAME, 'components.json')) as f:
        comp = json.load(f)
    for kind in comp.values():
        for who in kind:
            sig = who.get('signature') or {}
            for cid in [v for v in sig.values() if isinstance(v, str)] + list(who['cards']):
                out.setdefault(cid, who['id'])
    return out


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--out', default=os.path.join(HERE, '..', '..', 'resources', 'art', 'cards'))
    ap.add_argument('--only', default='')
    args = ap.parse_args()
    os.makedirs(args.out, exist_ok=True)
    with open(os.path.join(GAME, 'cards.json')) as f:
        types = {c['id']: c['type'] for c in json.load(f)}
    owner = owners()
    for cid in [i for i in args.only.split(',') if i] or list(kit.CARDS):
        fn = kit.CARDS[cid]
        tone = TONES.get(owner.get(cid), kit.LIGHT)
        subject = fn(tone) if fn.__code__.co_argcount else fn()
        out = os.path.join(args.out, f'{cid}.svg')
        with open(out, 'w') as f:
            f.write(kit.frame(TYPE_COLOUR[types[cid]], subject))
    print(f'[card-art] {len(kit.CARDS)} cards registered')


if __name__ == '__main__':
    main()
