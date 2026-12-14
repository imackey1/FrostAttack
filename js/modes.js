// The three image modes. To use stock photos instead of the SVG scenes, point `img` at a square
// JPG/WebP (>= 1200px). Tiles are cut from this one image with CSS background-position.
export const MODES = {
  olaf: {
    id: 'olaf', name: 'Olaf Footsolider', img: 'assets/modes/olaf.svg',
    blurb: 'Frost footsoldiers at the workshop gate. Standard rules.',
    alt: 'Santa faces a frost footsoldier at the frozen workshop gate.',
  },
  iceguard: {
    id: 'iceguard', name: 'Ice Giant Guard', img: 'assets/modes/iceguard.svg',
    blurb: 'A giant of living glacier guards the toy hall.',
    alt: 'Santa stands before an ice giant holding a star shield.',
  },
  jackfrost: {
    id: 'jackfrost', name: 'Jack Frost', img: 'assets/modes/jackfrost.svg',
    blurb: 'The boss: Jack Frost himself, with a bigger victory.',
    alt: 'Santa defends the workshop against Jack Frost and his frost staff.',
  },
};
export const MODE_IDS = Object.keys(MODES);
export const THEME_NAMES = { daybreak: 'Daybreak Frost', midnight: 'Midnight Aurora', golden: 'Golden Glow', deepfreeze: 'Deep Freeze' };
export const LEVEL_NAMES = { 1: 'Easy', 2: 'Normal', 3: 'Hard', 4: 'Expert' };
