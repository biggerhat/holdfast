"""Large inspection stills: idle, attack peak, special peak for the given champions."""
import os, sys, math, tempfile
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import kit, characters
a = sys.argv[sys.argv.index('--')+1:]
out, ids = a[0], a[1].split(',')
for cid in ids:
    kit.reset(); kit.bpy.context.scene.cycles.samples = 12
    rig, fr = characters.CHAMPIONS[cid](); rig.rest['root'] = (0, 0, math.radians(kit.FACING))
    tmp = tempfile.mkdtemp()
    shots = [('idle', 0), ('attack', 0.45)] + ([('special', 0.6)] if rig.specials else [])
    for act, t in shots:
        kit.apply_action(rig, act, t); kit.camera(fr['scale'], fr['target'], w=384, h=384)
        kit.render_still(os.path.join(out, f'{cid}-{act}.png'), tmp)
