/** Emblem paths for each Champion, drawn about the origin inside a 20px circle. */
export const EMBLEMS: Record<string, string> = {
    warden: 'M-7,-9 H7 L10,0 L6,10 H-6 L-10,0 Z M-5,-2 H5',
    marksman: 'M-9,0 H-3 M3,0 H9 M0,-9 V-3 M0,3 V9 M-5,0 a5,5 0 1,0 10,0 a5,5 0 1,0 -10,0',
    shade: 'M0,-10 L8,0 L0,10 L-8,0 Z M0,-4 L3,0 L0,4 L-3,0 Z',
    revenant:
        'M-7,10 V-2 C-7,-9 7,-9 7,-2 V10 L3.5,6 L0,10 L-3.5,6 Z M-4,-2 a1.2,1.2 0 1,0 2.4,0 a1.2,1.2 0 1,0 -2.4,0 M1.6,-2 a1.2,1.2 0 1,0 2.4,0 a1.2,1.2 0 1,0 -2.4,0',
    swarmkeeper: 'M0,-5 L5,0 L0,5 L-5,0 Z M-10,-8 L-6,-5 M10,-8 L6,-5 M-10,8 L-6,5 M10,8 L6,5',
    rootwarden: 'M0,-10 V2 M0,2 L-6,10 M0,2 L6,10 M0,-2 L-7,-7 M0,-2 L7,-7',
    // Coaches
    commander: 'M-8,6 L0,-2 L8,6 M-8,0 L0,-8 L8,0 M-8,-6 L0,-14 L8,-6',
    saboteur: 'M-9,-9 L9,9 M9,-9 L-9,9 M-12,-4 L-4,-12 M12,4 L4,12',
    gravimetrist: 'M0,-10 V8 M-6,-5 H6 M-9,2 C-8,10 -2,11 0,8 C2,11 8,10 9,2',
    'ghost-operator': 'M-8,10 V-2 C-8,-10 8,-10 8,-2 V10 L4,6 L0,10 L-4,6 Z M-5,-2 h3 M2,-2 h3',
    'celebrity-general': 'M0,-11 L3,-3 L11,-3 L5,2 L7,10 L0,5 L-7,10 L-5,2 L-11,-3 L-3,-3 Z',
    'machine-oracle': 'M-11,0 C-6,-8 6,-8 11,0 C6,8 -6,8 -11,0 Z M-3,0 a3,3 0 1,0 6,0 a3,3 0 1,0 -6,0 M0,-10 V-14 M-8,-8 L-10,-12 M8,-8 L10,-12',
    // Sponsors
    'helix-dynamics': 'M-6,-10 C6,-6 6,-2 -6,2 C6,6 6,10 -6,12 M6,-10 C-6,-6 -6,-2 6,2 C-6,6 -6,10 6,12 M-5,-4 H5 M-5,6 H5',
    'ironclad-industries': 'M-9,-8 H9 V2 C9,8 4,11 0,12 C-4,11 -9,8 -9,2 Z M-5,-4 h2 M3,-4 h2 M-1,0 h2',
    'frontier-extraction': 'M-10,-4 C-6,-10 6,-10 10,-4 M0,-8 V10 M-6,10 H6 M-9,-4 L-12,2 M9,-4 L12,2',
    'black-ledger': 'M-8,-10 H8 V10 H-8 Z M-8,-10 L-12,-6 V12 H4 M-4,-4 H4 M-4,1 H4 M-4,6 H2',
    'prometheus-initiative': 'M0,-12 C6,-4 9,0 9,5 C9,10 5,12 0,12 C-5,12 -9,10 -9,5 C-9,0 -5,-2 0,-12 Z M0,2 C3,5 3,8 0,9 C-3,8 -3,5 0,2',
    'galaxy-entertainment': 'M0,-11 A11,11 0 1,1 -3,10 M0,-6 A6,6 0 1,1 -2,5 M0,0 h0.1 M-11,-8 L-7,-6 M11,8 L7,6',
    aeronaut: 'M0,-10 L10,6 L0,2 L-10,6 Z M0,2 V10',
    graviton: 'M-3,0 a3,3 0 1,0 6,0 a3,3 0 1,0 -6,0 M-7,0 a7,7 0 1,0 14,0 a7,7 0 1,0 -14,0 M-11,0 a11,11 0 1,0 22,0 a11,11 0 1,0 -22,0',
};
export const FILLED = new Set(['warden', 'shade']);
