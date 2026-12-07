/**
 * Champion portraits: flat neon busts drawn in a -60 -70 120 140 window. Each is a list of SVG elements as markup.
 * `currentColor` is the seat or pack accent; the rest are fixed dark tones so a portrait reads on any background.
 */
const BODY = '#0b1626';
const EDGE = '#1d3a52';
const GLOW = 'filter="url(#pglow)"';

const shoulders = (w = 44) =>
    `<path d="M${-w},70 C${-w},40 -26,34 0,34 C26,34 ${w},40 ${w},70 Z" fill="${BODY}" stroke="${EDGE}" stroke-width="1.5"/>`;

export const PORTRAITS: Record<string, string> = {
    warden: `${shoulders(50)}
        <path d="M-50,48 L-34,36 L-34,60 Z M50,48 L34,36 L34,60 Z" fill="currentColor" fill-opacity=".35" stroke="currentColor" stroke-width="1.5"/>
        <path d="M-24,-18 C-24,-44 24,-44 24,-18 V10 C24,24 12,32 0,34 C-12,32 -24,24 -24,10 Z" fill="${BODY}" stroke="currentColor" stroke-width="2"/>
        <path d="M-18,-6 H18 M0,-26 V20" stroke="currentColor" stroke-width="2.5" ${GLOW}/>
        <path d="M-14,-6 H14 V2 H-14 Z" fill="currentColor" fill-opacity=".5"/>
        <path d="M-6,-46 L0,-58 L6,-46" fill="currentColor" fill-opacity=".6" stroke="currentColor" stroke-width="1.5"/>`,
    marksman: `${shoulders(40)}
        <path d="M-30,30 C-34,-30 34,-30 30,30 L18,14 V-6 H-18 V14 Z" fill="${BODY}" stroke="${EDGE}" stroke-width="1.5"/>
        <path d="M-22,-10 C-22,-34 22,-34 22,-10 V14 H-22 Z" fill="#0f2238" stroke="currentColor" stroke-width="1.8"/>
        <circle cx="8" cy="-4" r="10" fill="#05080f" stroke="currentColor" stroke-width="2.2" ${GLOW}/>
        <circle cx="8" cy="-4" r="4" fill="currentColor"/>
        <path d="M-2,-4 H-8 M8,-18 V-14 M8,6 V10 M18,-4 H22" stroke="currentColor" stroke-width="1.5"/>
        <path d="M-10,2 H-18" stroke="currentColor" stroke-width="3" stroke-opacity=".5"/>
        <path d="M-56,48 L40,40" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-opacity=".6"/>`,
    shade: `${shoulders(38)}
        <path d="M0,-52 L24,-14 L14,26 L0,34 L-14,26 L-24,-14 Z" fill="${BODY}" stroke="currentColor" stroke-width="2"/>
        <path d="M-17,-8 L-3,-2 L-17,2 Z M17,-8 L3,-2 L17,2 Z" fill="currentColor" ${GLOW}/>
        <path d="M-14,16 L0,26 L14,16 L0,34 Z" fill="currentColor" fill-opacity=".25"/>
        <path d="M-36,40 L0,22 L36,40" fill="none" stroke="currentColor" stroke-opacity=".5" stroke-width="2"/>`,
    revenant: `${shoulders(34)}
        <path d="M-22,-4 C-26,-40 26,-40 22,-4 L22,12 L12,8 L6,16 L0,8 L-6,16 L-12,8 L-22,12 Z" fill="#101c2c" stroke="currentColor" stroke-width="2"/>
        <ellipse cx="-9" cy="-8" rx="6" ry="8" fill="#05080f" stroke="currentColor" stroke-width="1.5"/>
        <ellipse cx="9" cy="-8" rx="6" ry="8" fill="#05080f" stroke="currentColor" stroke-width="1.5"/>
        <circle cx="-9" cy="-6" r="2" fill="currentColor" ${GLOW}/><circle cx="9" cy="-6" r="2" fill="currentColor" ${GLOW}/>
        <path d="M-6,6 L0,0 L6,6" fill="none" stroke="currentColor" stroke-width="1.5"/>
        <path d="M-34,-20 C-44,-34 -30,-46 -36,-58 M34,-20 C44,-34 30,-46 36,-58 M0,-40 C-6,-52 6,-58 0,-68" fill="none" stroke="currentColor" stroke-opacity=".6" stroke-width="2" stroke-linecap="round"/>`,
    swarmkeeper: `${shoulders(36)}
        <path d="M0,-34 L22,-20 V6 L0,20 L-22,6 V-20 Z" fill="${BODY}" stroke="currentColor" stroke-width="2"/>
        <path d="M-14,-8 H14 M-10,2 H10" stroke="currentColor" stroke-width="3" ${GLOW}/>
        <path d="M-8,-34 L-14,-52 M8,-34 L14,-52" stroke="currentColor" stroke-width="1.8"/>
        <g fill="currentColor" fill-opacity=".55" stroke="currentColor" stroke-width="1.2"><path d="M-44,-30 l6,6 l-6,6 l-6,-6 Z"/><path d="M46,-24 l5,5 l-5,5 l-5,-5 Z"/><path d="M-50,10 l5,5 l-5,5 l-5,-5 Z"/><path d="M40,16 l6,6 l-6,6 l-6,-6 Z"/><path d="M0,-62 l5,5 l-5,5 l-5,-5 Z"/></g>`,
    rootwarden: `${shoulders(42)}
        <path d="M-20,-12 C-22,-40 22,-40 20,-12 V10 C20,22 8,28 0,28 C-8,28 -20,22 -20,10 Z" fill="#0d2a1c" stroke="currentColor" stroke-width="2"/>
        <path d="M-10,-6 L-4,-4 M10,-6 L4,-4" stroke="currentColor" stroke-width="3" stroke-linecap="round" ${GLOW}/>
        <path d="M-16,-28 C-30,-34 -34,-50 -26,-64 M-26,-48 L-40,-50 M-30,-40 L-44,-38 M16,-28 C30,-34 34,-50 26,-64 M26,-48 L40,-50 M30,-40 L44,-38" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/>
        <path d="M-40,-50 q-6,-6 0,-10 q6,4 0,10 M40,-50 q6,-6 0,-10 q-6,4 0,10" fill="currentColor" fill-opacity=".55"/>
        <path d="M0,28 V40 M0,36 L-10,48 M0,36 L10,48" stroke="currentColor" stroke-width="2" stroke-opacity=".7"/>`,
    graviton: `${shoulders(40)}
        <path d="M-22,-10 C-22,-38 22,-38 22,-10 V8 C22,20 10,26 0,26 C-10,26 -22,20 -22,8 Z" fill="${BODY}" stroke="${EDGE}" stroke-width="1.5"/>
        <path d="M-16,-8 H16 V4 H-16 Z" fill="#05080f" stroke="currentColor" stroke-width="1.5"/>
        <circle r="3" cx="0" cy="-2" fill="currentColor" ${GLOW}/>
        <g fill="none" stroke="currentColor" stroke-width="1.6"><ellipse cx="0" cy="-8" rx="46" ry="14" stroke-opacity=".7"/><ellipse cx="0" cy="-8" rx="34" ry="9" stroke-opacity=".45"/></g>
        <circle cx="46" cy="-8" r="4" fill="currentColor" ${GLOW}/>`,
    aeronaut: `${shoulders(40)}
        <path d="M-22,-8 C-22,-36 22,-36 22,-8 V12 C22,22 10,28 0,28 C-10,28 -22,22 -22,12 Z" fill="${BODY}" stroke="currentColor" stroke-width="2"/>
        <circle cx="-9" cy="-6" r="8" fill="#05080f" stroke="currentColor" stroke-width="2"/><circle cx="9" cy="-6" r="8" fill="#05080f" stroke="currentColor" stroke-width="2"/>
        <circle cx="-9" cy="-6" r="3" fill="currentColor" ${GLOW}/><circle cx="9" cy="-6" r="3" fill="currentColor" ${GLOW}/>
        <path d="M-9,-14 H9 M-22,-8 L-30,-14 M22,-8 L30,-14" stroke="currentColor" stroke-width="2"/>
        <path d="M-52,40 L-34,10 L-30,44 Z M52,40 L34,10 L30,44 Z" fill="currentColor" fill-opacity=".3" stroke="currentColor" stroke-width="1.5"/>
        <path d="M-46,50 L-42,66 M-38,52 L-36,70 M46,50 L42,66 M38,52 L36,70" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-opacity=".7" ${GLOW}/>`,
};
