# Holdfast: world and story (draft)

Status: **v1, agreed 2026-12-13.** This builds on the setting paragraph of the design guide (a contested alien frontier,
rival corporations, lost technology) and on the lore the game already showed. Decisions taken: the world is called Moor,
the Shade is an alien (a Tessel), the Tessel and the Echo are in, and the story shows both as flavour text in the games and
on a Lore page (`/lore`). Section 12 lists where the story lives in the game.

What players read comes from the data, not from this file: `components.json` (`lore`, `quote`),
`resources/game/lore.json` (the Lore page) and the `flavor` lines in `gauntlet/units.json`, `bosses.json` and
`relics.json`. Keep them in line with this document.

Labels, as in the design guide:

- **Canon**: already said in the game's text. Keep it unless we decide otherwise.
- **Proposal**: new here. Take it, change it or drop it.
- **Open**: a question for us to settle.

## 1. The pitch

Moor is a broken world that should have flown apart a million years ago. It didn't, because someone pinned it: great
machines called the Anchors still hold its shattered crust together, and their current is the only power on the planet.
Humans came through a Gate to claim it, under a Charter that says ground belongs to whoever walks it. Then the Gate went
dark, the convoys stopped coming, and the colony was left with a failing world, a law nobody can enforce and a dozen
powers ready to settle who owns it. They settle it on the board.

**Holdfast** is that fight: champions walking claims across Anchor ground, backed by a corporation and directed by a
strategist. **The Gauntlet** is the same war as a broadcast sport: a network's proving grounds, where Champions lead
hired companies for an audience of millions who have nothing else to watch.

## 2. The world of Moor

- **A pinned planet** (Proposal). Moor is a cracked world: its crust is plates over a restless core, and by rights it
  should have come apart. It is held together by the **Anchors**, machines buried at the seams, each a column of dark
  alloy kilometres deep with its head standing above ground. Nobody built them who is still here.
- **Anchor current = Energy** (Proposal). The Anchors leak power through the ground as they work. It can be tapped,
  banked and spent: every card's Energy cost is current drawn from the local seam. It is why the colony exists, and
  why it is worth fighting over.
- **The Holdfast** (Canon name, Proposal meaning). The colony's citadel city, built around the largest Anchor, the
  Gate Anchor, which also powered the Gate. It gave the colony its name. "The Holdfast keeps no record" (the Revenant)
  is said of its Claims Office. "When the gate is under threat" (the Juggernaut) means this Gate.
- **The Seams** (Proposal). The open country between Anchors is surveyed into hexagonal **claim cells**, a grid the
  first surveyors laid over the whole planet. Every board is one sector of it.
- **Terrain, in-world** (Proposal):
  - **Plains**: scoured shale and dust over the plates.
  - **Forest**: Understory growth (section 5), which is why it is slow to cross and why the Rootwarden is at home in it.
  - **Mountains**: pressure ridges where two plates grind together. They are impassable and block sight.
  - **Reactor Core**: an Anchor head breaking the surface, where current comes up strongest.
  - **Energy Well**: a pocket where current has pooled, drained once.
  - **Communications Array**: a relay mast of the old survey network that still sees the whole sector.
  - **Walls**: claim pylons and barricades, put up to mark and hold a line.
- **The sky** (Proposal). Moor orbits a dim orange star, and the Gate hangs in orbit as a dark ring. Days are long and
  the light is low, which suits the board's navy-and-neon look.

## 3. History

All Proposal unless marked Canon.

| When | What happened |
|---|---|
| Deep past | The **Anchorwrights** pin Moor. Why, and where they went, is unknown. Nobody uses a grander name for them (the cards' *Anchorwright Lens*, *Alien Reactor* and *Relic Cache* are their work: Canon names). |
| About 200 years ago | A survey ship finds Moor through the **Gate**, a ring the Anchorwrights left in orbit, tied to the Gate Anchor. The **Concord**, the offworld authority, issues the **Charter** and opens the planet to claims. |
| Colonial era | Corporations take Charter licences (the Sponsors). The Holdfast is built. The **Tessel** arrive through the Gate as traders and engineers (section 5). |
| The Survey Wars | Early claim disputes are settled with violence. The Concord answers with the **Claims Code** (section 4): duels under rules instead of wars without them. |
| 12 years ago | **The Lapse.** The Gate goes dark, and no convoy, signal or ship has come through since. Canon: "the day the convoys stopped coming" (the Juggernaut). |
| Since the Lapse | No Concord means no enforcement. The Charter is still the only law anybody shares, so every power keeps using its duels, because the alternative is open war over a planet that would not survive one. |
| Now | The Anchors are failing. Current is surging and dropping, seams are opening and the long contests have started to bite (the overload rule). Everyone is racing to hold the Anchors before they go, and some think the right Anchor would open the Gate again. |

## 4. Why the rules are true (mechanics in the world)

Proposal throughout. The point is that a player who reads the lore finds that the rules make sense.

| Rule | In the world |
|---|---|
| Walking a tile claims it | The Charter's **walked claim**: a claim is valid when a licensed claimant's beacon has crossed the cell. The Champion is that claimant. |
| Win at 51% of the board | The Charter grants title to a sector to whoever holds a majority of its surveyed cells. |
| Champion, Coach, Sponsor | A claim needs a licensed claimant (Champion), a licence holder who pays for it (Sponsor) and, since the Lapse, a strategist directing it from the Holdfast (Coach). Each brings its own kit, so 20 cards each. |
| Energy | Anchor current drawn from the seam under the claimant. Capped because a body and its rig can only hold so much charge. |
| Power Struggle and pitching cards | Two claimants pouring current into the same cell, which settles the dispute by force. A pitched card is gear burnt out to push more current through. **Spoils** is the salvage of the gear the loser burnt. |
| Respawning, and its tile cost | Sponsors keep a body on file: a fallen Champion is reprinted in a Holdfast clinic and walks back in. The reprint is paid for in claimed ground, signed over as collateral, which is why a Champion with no land left to pledge is out. |
| Veteran Champions (round 8) | Long contests teach the field to a claimant, and the rig adapts. |
| Overload (round 15) | The longer a contest runs, the more current is drawn from one Anchor and the more it destabilises. The surge hurts whoever holds the least ground, because they have the fewest pylons to earth it. |
| Round limit | The Claims Office rules on the sector when the contest window closes: most ground wins, then the healthiest claimant. |
| Traps, drones and hidden information | Ordinary claim-war kit. The Communications Array sees through it because it is the survey network itself. |
| Towers, Depots, Barricades | Claim infrastructure: a Tower is a defence mast, a Depot a current bank. They only work for whoever holds the cell, because they key to the claim beacon. |
| Teams | Joint claims: two claimants filing together and sharing the title. |
| Bots | Contract claimants hired by the Claims Office to fill a contest. |

## 5. Peoples and powers

### Humans (Canon)
Most of the colony. Born on Moor or stranded by the Lapse, living in the Holdfast and in claim towns across the
seams. Every current Champion is human or was once human.

### The Anchorwrights (Proposal)
The builders, long gone. They left the Anchors, the Gate and fragments of technology (Latchkey' relics). Nobody has
found a body, a picture or a word of their language. The one trace is the Anchors' maintenance logs, still sent on schedule
to an address nobody on Moor recognises (the Machine Oracle, section 7, knows where). The Oracle also suspects that the
Anchors are not holding Moor together at all, but holding the Gate in place, with Moor as its mooring post: a failing
Anchor and the Lapse are then the same story.

### The Tessel (Proposal: a new alien people)
They feel gravity the way we feel heat and know each Anchor's strain, and a Tessel is known by what they owe. Tall and sea-green, with big wide-set eyes with
slit pupils, a row of sensing pits along the brow and two weighted plumb-lines hanging from the back of the skull (the
organ that tells them which way is down), from a heavier world. They came
through the Gate as traders and engineers soon after humans did, and were stranded by the Lapse too. Tessel can feel
the Anchors' strain, which makes them the colony's best Anchor engineers and its most nervous citizens. Their society is
a web of family **tide-houses** that trade debt like currency.
- The Gravimetrist (Coach) and the Black Ledger (Sponsor) are proposed as Tessel (section 12).

### The Understory (Proposal: native alien life)
Moor's own life is a planet-wide mat of root and fungus under the shale, a slow mind spread across the seams that feeds
on Anchor current. Its forests are where it breaks the surface. It has started making claims: its growth crosses
cells, so the Claims Office must decide whether the Charter counts it as a claimant.
- The Rootwarden "seeded a dying colony with something that learned faster than she did" (Canon): what she seeded it
  with was a graft of Understory, and now it answers to her, or she to it.
- The Grove units (Thornkeeper, Grove Guard, Briar Sower, Rootbinder, Elder Warden, sprouts) are people the Understory
  has adopted, and things it has grown. The Elder Warden is no longer a person, if it ever was.
- Helix Dynamics harvests it. That makes Helix and the Rootwarden natural enemies.

### The Choir (Proposal: native alien hive)
Small chitinous fliers that live in vast colonies in the ridges, and share one mind per colony. "She wasn't the first
to talk to the colony, but she was the first it answered" (Canon, the Swarmkeeper): the colony she means is a Choir
hive, not the human colony.
- The Swarm units (gnats, drones, the Hive Node, the Choir Matron) are Choir, with some human-built carriers the
  Swarmkeeper uses to move them.
- The Mothersong (a Gauntlet boss's beast) is a wild hive queen that never answered anyone.

### The Echo (Proposal: Anchor memory)
The Anchors record what happens near them, the dead included, and sometimes they play it back. An Echo is a person
replayed: solid, stubborn and not quite the same each time.
- The Revenant has died and returned more often than the Holdfast keeps record of (Canon). She is the clearest proof
  that the Echo is real, and she is not sure she is still the woman who first died.
- The Undying units (the Husk, the Grave Walker, the Wraith, The Returned) are Echoes of different strengths. Husks
  are faint, and The Returned are nearly whole.
- Respawning (section 4) is the corporate, paid-for version of the same trick, done with clinics and contracts.
  Whether the clinics really reprint bodies or just steer the Echo is a secret worth keeping.

### Machine minds (Canon and Proposal)
Defence grids, survey AIs and the Claims Office's own arbitration engine.
- The Machine Oracle is one that outlived its colony (Canon). A Claims Office engine still rules on cases for claimants
  who died years ago.

### The Concord (Proposal)
The offworld authority behind the Charter. It has been silent for 12 years. Everyone still quotes its law, and nobody
knows whether it is still there.

## 6. The Champions

Canon lore is kept. Each gets a want, a tie to the world and an open thread for later story.

- **Juggernaut** (siege frame, human pilot).
  - **Canon:** a marshal sealed into an ancient frame since the convoys stopped.
  - **Proposal:** she was the Gate's last marshal, sworn to keep the Gate Anchor for the Concord. She still files her
    claims in the Concord's name, the only Champion who does.
  - **Not a Dreadnought:** the frame moves without her; she is the one who remembers where it was going.
  - **Wants:** to hold the Gate Anchor until someone comes back.
  - **Thread:** the frame is Anchorwright work, older than the colony (Canon). What happens when she finally climbs out?
- **Bounty Hunter** (tracker, human).
  - **Canon:** a decade of warrants collected across the frontier worlds.
  - **Proposal:** the Lapse trapped her on Moor mid-contract, with a warrant whose target she has never found. The
    Claims Office still pays bounties, so she takes claim work.
  - **Wants:** to close the last warrant.
  - **Thread:** the warrant's name is someone on the board (the Shade?).
- **Shade** (infiltrator, **a Tessel**).
  - **Canon:** nobody knows their name, and that is the point. Since 2026-12-13 the Shade is a Tessel: tall, sea-green and
    long-limbed, always hooded and masked (the model uses `vesh_head` in `tools/sprites/characters.py`).
  - **Story:** they left a tide-house owing a debt nobody will name. Their crews (the Shade units) are humans and Tessel
    working off tide-house debts. "They", always.
  - **Wants:** what they want is the mystery.
  - **Thread:** the Bounty Hunter's warrant, and the debt.
- **Graviton** (controller, human, changed).
  - **Canon:** a deep-field engineer whose drive core cracked and never healed, leaving gravity bending around him.
  - **Proposal:** the core he was testing was a piece of an Anchor. He carries a fragment of the machine that pins
    Moor, which is why the Tessel avoid him.
  - **Wants:** to be rid of it, without being the cause of a seam opening.
- **Revenant** (undying, human Echo).
  - **Canon:** the first of the claim party to die and the first to come back.
  - **Proposal:** she is the Echo's oldest survivor and knows what the clinics are really doing.
  - **Wants:** to collect her debts (Canon) from whoever profits from bringing people back.
- **Rootwarden** (roots, human grafted to the Understory).
  - **Canon:** grafted something that learned faster than she did.
  - **Proposal:** the dying colony she saved was a claim town Frontier Extraction had abandoned. Now the roots under it
    answer her, and the Understory is waking up because of her.
  - **Wants:** to keep the ground alive. Helix wants a sample of her.
- **Swarmkeeper** (swarm, human speaking for the Choir).
  - **Canon:** the colony answered her.
  - **Proposal:** she speaks for a Choir hive that is losing its ridges to mining. The hive treats her as one of its
    own, and she is no longer sure where she ends.
  - **Wants:** ground the Choir can keep.
- **Aeronaut** (flight, human).
  - **Canon:** bought a surplus jetpack for scrap and found the fuel was still good.
  - **Proposal:** a salvager who flies the old survey routes. She is the only Champion who has been close to the Gate
    in orbit since the Lapse, and she saw lights on it.
  - **Wants:** fuel, fame and a ride up.

**Future Champions** (Proposal), to grow the cast beyond humans and the Shade:
- A **Tessel tide-reader** who walks claims by feeling the Anchor seams (a terrain and Anchor Champion).
- A **Choir queen's voice**, the hive itself fielded as a Champion.
- An **Anchorwright construct** that woke up (a guardian).

## 7. The Coaches

Coaches stay off the board, so their only art is a portrait (`tools/sprites/coaches.py`), which still makes them the cheapest place to bring in aliens.

- **Commander.** Canon: her orders carry farthest. Proposal: a former Concord officer who still runs the Holdfast's
  militia as if the Concord were coming back. She and the Juggernaut are the last two loyalists.
- **Saboteur.** Canon: removes walls other people count on. Proposal: a demolitions engineer who used to fell pylons
  for Frontier Extraction, until they shorted her pay.
- **Gravimetrist.** Canon (since 2026-12-13): **a Tessel**, a tide-house engineer who has spent forty years keeping the
  Anchors in tune and can feel each one failing. "They".
- **Ghost Operator.** Canon: no confirmed name, and a file of things that did not happen. Proposal: not one person but
  a **Choir sub-swarm** that learned to wear a human voice on the comms. Nobody has met her because there is no "her" to
  meet.
- **Celebrity General.** Canon: never lost a battle on the record, because his press office writes the record.
  Proposal: GEN's own creation. He is human, and as real as the ratings need him to be.
- **Machine Oracle.** Canon: a defence-grid brain that ran every possible tomorrow. Proposal: it once ran the Claims
  Office's arbitration, and it knows something about the Lapse that it will not say.

## 8. The Sponsors

- **Helix Dynamics** (biotech). Proposal: its upgrades are cultured from the Understory, so every dose is a little of
  Moor growing in you ("you are already one of ours", Canon). Rivals the Rootwarden.
- **Ironclad Industries** (arms). Proposal: runs the foundry that makes every pylon, frame and gun on the planet, and
  sells to both sides (Canon). Built the Juggernaut's frame's newer parts.
- **Frontier Extraction Group** (mining). Canon: bought the deed to the frontier. Proposal: it mines the alloy around
  the Anchors, which is making them fail faster, and it knows.
- **The Black Ledger** (criminal). Canon: nobody knows who runs it. Proposal: it is run by the **Tessel tide-houses**,
  whose debt networks are older than the colony's banks. They lend current, and every page of the Ledger is a debt
  owed to a house.
- **Latchkey Initiative** (research). Canon: studies what the old civilisation left behind and has stopped asking
  whether it should. Proposal: it wants to restart the Gate Anchor and open the Gate, whatever that does to the planet.
- **Galaxy Entertainment Network** (media). Canon: broadcasts every war. Proposal: GEN owns the Holdfast's last working
  uplink, so it is the only voice everyone still hears. It runs the Gauntlet.

## 9. The Gauntlet in the world

Proposal throughout.

- **What it is:** GEN's **Proving Grounds**, an arena circuit built around a tapped Anchor head (the Reactor Core in the
  middle of every arena). It began as a recruiting show for claim companies and became the planet's favourite sport.
- **Commanders:** the eight Champions, each leading a company of hired fighters of their own kind. The unit lines are
  each Champion's people:
  - **Juggernaut:** marshal engineers and their machines.
  - **Bounty Hunter:** licensed guns.
  - **Shade:** street crews.
  - **Graviton:** field engineers.
  - **Revenant:** Echoes.
  - **Rootwarden:** the Understory's people.
  - **Swarmkeeper:** the Choir.
  - **Aeronaut:** fliers.
- **Gold, the shop, rerolls and interest:** GEN's purse and the recruiting market. A reroll is a new crop of hopefuls,
  and interest is sponsorship money on unspent funds.
- **The table of eight:** a season bracket. Losing health is losing the audience, and at zero GEN drops you.
- **Ghosts:** GEN's archive, which replays real companies' past formations as holo-sims. That is why you fight other
  players' boards without them being there.
- **Bosses:** GEN headliners every fifth round: alien beasts of Moor, caught, caged under the arena and let out to lead
  a squad of handlers' picks (`beasts.json`; each is a unit of its own, drawn larger on the board).
  - **Shalehide:** a grazer from the shale shelf whose hide set like rock. Ironclad sponsors its cage.
  - **The Mothersong:** a wild Choir queen, caught and kept; her brood was born in the cage.
  - **The Spinecaster:** a dust-flat stalker that throws its own quills. The Bounty Hunter wants one.
  - **The Veilstalker:** a predator that lives half a step out of the world, where the Tessel go when they fold.
  - **The Seam Colossus:** something that came up out of a mine seam with half the mountain on its back.
  - **The Wellmaw:** a coil that drinks the current out of the ground; the arena runs on what it leaves.
  - **Hollowhorn:** a high-moor grazer whose skull grows into hollow horns; its bellow makes everything turn to it.
  - **The Ashwing:** a ray that glides the thermals over the slag fields and breathes the embers back out.
  - **The Coilback:** a serpent of the drowned seams that hooks its prey with its jaw tendrils and reels it in.
- **Item drops:** gear is not sold. It is what the beasts were wearing when the handlers took them down (two pieces a
  boss), and what a knocked-out company leaves behind (one piece).
- **Relics:** prizes from the boss fights, Anchorwright fragments and trophies. The Commander keepsakes (Siege Banner,
  Hunter's Trophy, Shroud Pin, Gravity Prism, Heartwood Seed, Hive Beacon, Grave Candle, Wind Vane) are each line's
  standards.
- **Camp visitors:** life between broadcasts (the merchant, the old veteran, the gambler).
- **Arena conditions:** the run modifiers (Static Field, Heavy Plating and the rest) are the arena's settings for the
  season, set by GEN for drama.

## 10. Story threads for later

These are mysteries with no answer yet, to pay out over updates, events or a campaign. All Proposal.

1. **The Lapse.** Why the Gate went dark. Possible answers: the Concord fell, the Concord shut it on purpose, or the
   Gate Anchor is failing. Latchkey wants to find out by turning it back on.
2. **The Anchors are failing.** Is it Frontier Extraction's mining, the claim wars drawing too much current, or
   the Gate straining on its mooring (the Oracle's fear)?
3. **What the Anchors moor.** Are they holding the Gate in place, with Moor as its mooring post, and where do their
   maintenance logs go? The big secret. Answering it would end the setting, so keep it unanswered for a long time. Related
   open threads: the Understory has started making claims, and a Claims Office engine still rules for dead claimants.
4. **The Echo.** What the clinics really do, and what the Revenant knows.
5. **Who the Shade is,** and the Bounty Hunter's warrant.
6. **The lights on the Gate,** which the Aeronaut saw.

Possible in-game hooks:
- Seasonal Gauntlet modifiers named after story events, such as "Seam Quake week".
- A boss tied to each thread.
- Card flavour lines that drop hints (done).
- An "Archive" page that unlocks entries as you play (done: `/archive`).

## 11. Voice and style

- **Plain and specific.** Short sentences and concrete things (cells, pylons, current, the Holdfast), not grand
  prophecy.
- **Grit with a wink.** Corporations are cynical, Champions are tired professionals and the quotes are dry. Match the
  existing quotes ("Take your time. I have all of it.").
- **Names in play, never ids.** "Juggernaut", not `warden` (a project rule).
- **Pronouns as written in the lore.** The Tessel are "they" (the Shade, the Gravimetrist, the Nightblade). A new alien
  people gets its pronouns stated once, here, and then used everywhere.
- **Aliens are people, not monsters.** The Tessel trade and argue. The Choir and the Understory are strange minds with
  their own interests, not enemies to clear.
- **Terms to keep consistent:** Moor, the Holdfast, the Anchors, Anchor current, the Gate, the Lapse, the Charter,
  the Claims Office, the Concord, claim cells, the Tessel, the Understory, the Choir, the Echo, the Anchorwrights (the
  colonists' name; do not call them Precursors, Forerunners or Ancients).

## 12. Where the story lives in the game

- **Champions, Coaches, Sponsors:** `lore` in `components.json`, shown on the Characters page and the pickers. Every
  one was rewritten on 2026-12-13 to tie it to Moor: the Shade and the Gravimetrist are Tessel, the Swarmkeeper's colony
  is a Choir hive, the Ghost Operator may be a Choir voice, the Tessel tide-houses run the Black Ledger.
- **The Lore page** (`/lore`, `resources/game/lore.json`): the world, its history, the law of the claim, the peoples,
  the powers, the Gauntlet and the open mysteries. No answers to section 10's threads.
- **Gauntlet flavour:** a `flavor` line on every unit (shown on the whole unit card: the Units page and the unit
  dialog), boss (the boss banner) and relic (the relic and augment offer). `tests/Feature/LoreTest.php` fails if one is
  missing.
- **One line of setting** on the front door, the Holdfast landing page, the Gauntlet start page and the Gauntlet rules
  (the ghosts are GEN's archive).
- **Card flavour:** a `flavor` line on every card in `cards.json`, shown under the card on the Cards page. It is kept out
  of `CardDefinition::toArray()` (a match sends every card with each move), so it does not show in a match.
- **Arena rules, camp visitors and items:** `flavor` in `modifiers.json` (on the Gauntlet rules page, and as the run
  HUD's tooltip), `events.json` (in the visitor's dialog) and `items.json` (on the Gauntlet rules page).
- **The Archive** (`/archive`, `resources/game/archive.json`, `App\Services\Lore\Archive`): in-world documents that
  unlock as a signed-in player finishes Holdfast matches and Gauntlet runs (worked out from seats and
  `gauntlet_results`, no table of its own). One per Champion, Coach and Sponsor (played in either game), plus
  milestones. They hint at section 10's threads and answer none of them; a locked entry's text never leaves the
  server.
- **Not done yet:** a boss tied to each story thread, and seasonal modifiers named after story events.

## 13. Decisions

1. The world is **Moor**.
2. The **Shade is alien**: a Tessel. The other Champions stay human for now; future Champions can be alien (section 6).
3. **The Tessel and the Echo** are in.
4. The story shows **both** as flavour text in the games and on a Lore page.

- **2026-12 name pass** (checked against other fiction): the Vesh are now the **Tessel** (Starfinder has the Vesk), the
  Silence is the **Lapse** (Doctor Who has the Silence), Prometheus Initiative is **Latchkey**, Ironhide is
  **Shalehide**, the Swarm Queen is the **Choir Matron**, the Swarm Mother is **The Mothersong**, the Symbiote card is
  **Grafted Bond**, and Precursors are gone (Anchorwrights only). Ids (`prometheus`, `ironhide`, `vesh_head`) kept. The
  Anchors may be moorings for the Gate (the Oracle's suspicion), and the Understory has started making claims.
