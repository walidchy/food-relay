import React from 'react';

/** The drawings on the stickers. Each fits a box of 48 × 48. */
const drawings = {
  bread: { paper: '#ffe9a8', art: <>
    <path d="M7 26c0-9 7-14 17-14s17 5 17 13c0 3-1 4-3 5v5a3 3 0 0 1-3 3H13a3 3 0 0 1-3-3v-5c-2-1-3-2-3-4Z" fill="#d18a3d" />
    <path d="M10 26c0-7 6-11 14-11s14 4 14 10c0 2-1 3-3 4v6H13v-6c-2-1-3-1-3-3Z" fill="#f2bd72" />
    <path d="m17 20 4 5m3-7 4 5m3-5 3 4" stroke="#b9732b" strokeWidth="2.4" strokeLinecap="round" fill="none" />
  </> },
  baguette: { paper: '#ffe9a8', art: <>
    <path d="M13 38 32 7c2-3 6-1 5 3L24 40Z" fill="#d18a3d" /><path d="M20 41 38 12c2-3 5-1 4 2L31 41Z" fill="#e7a656" />
    <path d="m24 21 6 2m-9 3 6 2m8-9 4 2m-7 4 5 2" stroke="#a9662a" strokeWidth="2.2" strokeLinecap="round" />
    <path d="M9 26h28l-3 17H12Z" fill="#fff" /><path d="M9 26h28l-.6 3.4H9.6Z" fill="#e5482d" /><path d="M23 34.5c-4-4-8 1-1 5 7-4 4-9 1-5Z" fill="#2c8a52" />
  </> },
  carrot: { paper: '#d5efdb', art: <>
    <path d="M29 17c-2-6-1-10 2-13 2 3 2 6 1 8 3-3 6-4 10-3-1 4-4 6-7 7 3 0 5 1 7 3-4 2-9 2-13-2Z" fill="#2c8a52" />
    <path d="M18 17c5-5 12-3 14 0 3 3 3 8-1 12C25 35 14 41 6 43c2-9 7-20 12-26Z" fill="#f28a2e" />
    <path d="m17 22 5 4m-9 4 5 4m5-16 4 4" stroke="#cf6614" strokeWidth="2.3" strokeLinecap="round" />
  </> },
  apple: { paper: '#d9f0f7', art: <>
    <path d="M24 15c5-4 16-3 17 8 1 9-6 19-12 19-2 0-3-1-5-1s-3 1-5 1C13 42 6 32 7 23c1-11 12-12 17-8Z" fill="#e5482d" />
    <path d="M13 22c1-3 3-4 5-4" stroke="#ff9d85" strokeWidth="3" strokeLinecap="round" fill="none" />
    <path d="M24 15c0-4 1-7 4-9" stroke="#6b3b22" strokeWidth="2.6" strokeLinecap="round" fill="none" /><path d="M26 11c3-5 8-6 12-4-2 4-7 6-12 4Z" fill="#2c8a52" />
  </> },
  orange: { paper: '#ffe0d3', art: <>
    <circle cx="24" cy="27" r="16.5" fill="#f28a2e" /><path d="M13 24c1-4 4-6 7-7" stroke="#ffc07e" strokeWidth="3" strokeLinecap="round" fill="none" />
    <path d="M23 12c2-5 9-7 14-4-3 5-9 7-14 4Z" fill="#2c8a52" /><circle cx="23" cy="13" r="2.2" fill="#6b3b22" />
    <path d="M30 33h.1M25 38h.1M34 26h.1" stroke="#cf6614" strokeWidth="2.6" strokeLinecap="round" />
  </> },
  tomato: { paper: '#d5efdb', art: <>
    <path d="M24 15c9-5 19 1 18 12-1 10-9 15-18 15S7 37 6 27C5 16 15 10 24 15Z" fill="#e5482d" /><path d="M12 25c0-3 2-5 4-6" stroke="#ff9d85" strokeWidth="3" strokeLinecap="round" fill="none" />
    <path d="M24 7v8m0 0c-4 0-7-1-9-3 4-2 7-1 9 3Zm0 0c4 0 7-1 9-3-4-2-7-1-9 3Zm0 0c-3 2-4 4-4 7 3-1 5-4 4-7Zm0 0c3 2 4 4 4 7-3-1-5-4-4-7Z" fill="#2c8a52" stroke="#2c8a52" strokeWidth="1.6" strokeLinejoin="round" />
  </> },
  greens: { paper: '#fff0b8', art: <>
    <path d="M24 43C10 41 4 32 7 24c2-1 3-2 3-4 1-6 6-9 10-7 3-5 11-5 14 0 5-1 8 3 7 8 3 2 3 5 2 8-2 8-9 13-19 14Z" fill="#2c8a52" />
    <path d="M24 42c-8-3-12-9-10-16 1-5 5-8 10-8s9 3 10 8c2 7-2 13-10 16Z" fill="#6cc07e" />
    <path d="M24 41V25m0 9-6-6m6 1 6-6" stroke="#fff" strokeWidth="2.4" strokeLinecap="round" fill="none" />
  </> },
  banana: { paper: '#e9dcf3', art: <>
    <path d="M12 8c-1 12 4 23 25 25 3 1 5 3 4 5-2 4-13 5-21 1C9 34 4 21 8 9c1-3 4-3 4-1Z" fill="#ffcf3a" /><path d="M14 13c0 11 8 20 24 22" stroke="#e0a010" strokeWidth="2.2" fill="none" strokeLinecap="round" />
    <path d="M8 9c0-3 4-4 4-1l-.3 3-3.6-.5Z" fill="#6b3b22" /><path d="M41 38c1-2 0-4-3-5l2 5Z" fill="#6b3b22" />
  </> },
  milk: { paper: '#cfe8f5', art: <>
    <path d="M18 5h12v6l4 8v21a3 3 0 0 1-3 3H17a3 3 0 0 1-3-3V19l4-8Z" fill="#fff" /><path d="M14 25h20v11H14Z" fill="#2f7fb8" /><path d="M24 27.5c2 3 3 4 3 5.500a3 3 0 0 1-6 0c0-1.500 1-2.500 3-5.500Z" fill="#fff" />
    <rect x="17" y="4" width="14" height="6" rx="2" fill="#2f7fb8" />
  </> },
  cheese: { paper: '#e9dcf3', art: <>
    <path d="M5 26 30 10c8 1 13 7 13 16Z" fill="#ffdf6b" /><path d="M5 26h38v13a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2Z" fill="#ffcf3a" />
    <circle cx="15" cy="34" r="3.4" fill="#e0a010" /><circle cx="29" cy="31" r="2.600" fill="#e0a010" /><circle cx="36" cy="37" r="2" fill="#e0a010" /><circle cx="29" cy="20" r="2.300" fill="#f0bb20" />
  </> },
  potato: { paper: '#ffe0d3', art: <>
    <ellipse cx="17" cy="31" rx="11.500" ry="9.500" transform="rotate(-18 17 31)" fill="#c58f52" /><ellipse cx="32" cy="30" rx="11" ry="9" transform="rotate(22 32 30)" fill="#b57d42" /><ellipse cx="25" cy="19" rx="12" ry="9.500" transform="rotate(8 25 19)" fill="#d8a565" />
    <path d="M21 16h.1M29 20h.1M15 31h.1M33 33h.1M22 22h.1" stroke="#8a5a2a" strokeWidth="2.600" strokeLinecap="round" />
  </> },
  sack: { paper: '#d5efdb', art: <>
    <path d="M14 15C7 22 6 31 8 39a4 4 0 0 0 4 3h24a4 4 0 0 0 4-3c2-8 1-17-6-24Z" fill="#e2c38f" /><path d="M13 6c4 2 7 0 11 0s7 2 11 0l-3 9H16Z" fill="#e2c38f" /><path d="M15 13h18v4H15Z" fill="#e5482d" />
    <path d="M24 38V25m0 5c-4 0-5-2-5-5 3 0 5 2 5 5Zm0 0c4 0 5-2 5-5-3 0-5 2-5 5Zm0 6c-4 0-5-2-5-5 3 0 5 2 5 5Zm0 0c4 0 5-2 5-5-3 0-5 2-5 5Z" fill="#a8722c" stroke="#a8722c" strokeWidth="1.400" strokeLinejoin="round" />
  </> },
  eggs: { paper: '#d9f0f7', art: <>
    <path d="M9 28c0-6 3-12 7-12s7 6 7 12Zm8 0c0-7 3-14 7-14s7 7 7 14Zm8 0c0-6 3-12 7-12s7 6 7 12Z" fill="#fff" /><path d="M17 28c0-7 3-14 7-14s7 7 7 14Z" fill="#fbe3c8" />
    <path d="M5 26h38l-3 12a3 3 0 0 1-3 2H11a3 3 0 0 1-3-2Z" fill="#8a6fa3" /><path d="M5 26h38l-.8 3.200H5.800Z" fill="#6d5287" />
  </> },
  fish: { paper: '#fff0b8', art: <>
    <path d="M4 25C12 13 26 12 35 23l8-7c1 6 1 12 0 18l-8-7C26 38 12 37 4 25Z" fill="#2f7fb8" /><path d="M4 25C12 37 26 38 35 27c-10 4-21 4-31-2Z" fill="#8cc3e3" />
    <circle cx="14" cy="23" r="2.300" fill="#fff" /><path d="M21 18c3 4 3 9 0 14" stroke="#1d5f8f" strokeWidth="2.200" fill="none" strokeLinecap="round" />
  </> },
  meal: { paper: '#ffe0d3', art: <>
    <path d="M17 13c-3-3 3-4 0-8m8 8c-3-3 3-4 0-8m8 8c-3-3 3-4 0-8" stroke="#8a6fa3" strokeWidth="2.600" fill="none" strokeLinecap="round" />
    <path d="M8 23h32v11a8 8 0 0 1-8 8H16a8 8 0 0 1-8-8Z" fill="#5a2f6e" /><path d="M6 18h36a2 2 0 0 1 2 2v2a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-2a2 2 0 0 1 2-2Z" fill="#7d4c93" /><path d="M14 30v3a4 4 0 0 0 4 4" stroke="#b58cc9" strokeWidth="2.600" fill="none" strokeLinecap="round" />
  </> },
  crate: { paper: '#ffe9a8', art: <>
    <path d="M12 21c0-6 4-9 8-7 2-5 9-5 10 0 5-1 8 2 7 7Z" fill="#6cc07e" /><circle cx="18" cy="19" r="5" fill="#e5482d" /><circle cx="30" cy="19" r="5" fill="#f28a2e" />
    <path d="M6 21h36v19a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2Z" fill="#c58145" /><path d="M6 27.500h36M6 34.500h36" stroke="#8a5426" strokeWidth="2.200" /><path d="M8 21h5v21H8Zm27 0h5v21h-5Z" fill="#a8672f" />
  </> },
};

/** Product names are free text in English or French, so the drawing follows the words in them. */
const words = [
  ['baguette', /baguette/], ['bread', /bread|pain|brioche|pastr|viennoiserie|croissant|khobz/], ['carrot', /carrot|carotte/], ['apple', /apple|pomme(?!s? de terre)|pear|poire/],
  ['orange', /orange|citrus|agrume|mandarin|clementine|citron|lemon/], ['tomato', /tomato|tomate/], ['banana', /banan/], ['potato', /potato|pomme.? de terre|onion|oignon/],
  ['cheese', /cheese|fromage/], ['milk', /milk|lait|dairy|yog/], ['eggs', /egg|oeuf|œuf/], ['fish', /fish|poisson|sardine|tuna|thon/],
  ['meal', /meal|repas|soup|harira|couscous|cooked|cuisine|plat/], ['sack', /rice|riz|flour|farine|lentil|pasta|pates|semoul|bean|haricot|pois|dry|sec/],
  ['greens', /vegetable|legume|salad|lettuce|laitue|cabbage|chou|spinach|epinard|herb|mint|courgette|zucchini/],
];
export function produceFor(product = '') {
  const name = product.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();
  return words.find(([, pattern]) => pattern.test(name))?.[0] ?? 'crate';
}

/** The paper colour of a product's sticker, for the card it is on. */
export const paperFor = product => drawings[produceFor(product)].paper;

const teeth = 15;
/** The wavy edge of a fruit sticker. */
const edge = Array.from({ length: 120 }, (_, index) => {
  const angle = index / 120 * Math.PI * 2;
  const radius = 46.4 + 2.6 * Math.cos(angle * teeth);
  return `${index ? 'L' : 'M'}${(50 + radius * Math.sin(angle)).toFixed(1)} ${(50 - radius * Math.cos(angle)).toFixed(1)}`;
}).join('') + 'Z';

export default function Produce({ product, kind = produceFor(product), size = 44, className = '' }) {
  const { paper, art } = drawings[kind];
  return <svg className={'produce ' + className} width={size} height={size} viewBox="0 0 100 100" aria-hidden="true" focusable="false">
    <path d={edge} fill={paper} /><g transform="translate(18.500 18) scale(1.313)">{art}</g>
  </svg>;
}

/** A crate seen from the front, with its produce on top. */
export function Crate({ product, kind = produceFor(product) }) {
  return <svg className="crate" viewBox="0 0 64 60" aria-hidden="true" focusable="false">
    <g transform="translate(10 0) scale(.9)">{drawings[kind].art}</g>
    <path d="M3 28h58v27a3 3 0 0 1-3 3H6a3 3 0 0 1-3-3Z" fill="#d1904f" /><path d="M3 37.500h58M3 47.500h58" stroke="#93592a" strokeWidth="2.600" /><path d="M6 28h7v30H6Zm45 0h7v30h-7Z" fill="#b57238" /><rect x="21" y="34" width="22" height="17" rx="2" fill="#fff" /><path d="M25 40h14M25 45h9" stroke="#2c1338" strokeWidth="2.400" strokeLinecap="round" />
  </svg>;
}

export const kinds = Object.keys(drawings);
