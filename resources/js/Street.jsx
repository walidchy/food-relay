import React from 'react';
import { ArrowUpRight } from 'lucide-react';
import { Crate } from './Produce';
import { useLocale } from './RelayLocale';

const ink = '#2c1338';

/** The donor's market stall, where a donation starts. */
function Stall() {
  return <>
    <path d="M34 62h8v88h-8Zm164 0h8v88h-8Z" fill="#7d4c93" /><path d="M46 92h148v58H46Z" fill={ink} opacity=".16" />
    <path d="M28 104h184v14H28Z" fill="#7d4c93" /><path d="M36 118h168v32H36Z" fill="#5a2f6e" /><path d="M48 127h40v14H48Zm52 0h40v14h-40Zm52 0h40v14h-40Z" fill="#7d4c93" />
    <path d="M58 104a11 11 0 0 1 22 0Zm20 0a10 10 0 0 1 20 0Z" fill="#f28a2e" /><path d="M106 104a11 11 0 0 1 22 0Zm20 0a10 10 0 0 1 20 0Z" fill="#e5482d" /><path d="M154 104a11 11 0 0 1 22 0Zm20 0a10 10 0 0 1 20 0Z" fill="#2c8a52" />
    <path d="M30 24h180l16 34H14Z" fill="#fff" /><path d="M30 24h25.700l-7.300 34H14Zm51.400 0h25.700l-2.400 34H74.700Zm51.500 0h25.700l7.300 34h-30.600Zm51.400 0H210l16 34h-34.400Z" fill="#e5482d" />
    <path d="M14 58h30.300v5a15.150 13 0 0 1-30.300 0Zm60.600 0h30.300v5a15.150 13 0 0 1-30.300 0Zm60.600 0h30.300v5a15.150 13 0 0 1-30.300 0Zm60.500 0H226v5a15.150 13 0 0 1-30.300 0Z" fill="#c93a21" />
    <path d="M44.300 58h30.300v5a15.150 13 0 0 1-30.300 0Zm60.600 0h30.300v5a15.150 13 0 0 1-30.300 0Zm60.600 0h30.200v5a15.150 13 0 0 1-30.200 0Z" fill="#f1e6f6" />
    <rect x="82" y="6" width="76" height="24" rx="6" fill={ink} /><path d="M94 18h52" stroke="#ffcf3a" strokeWidth="4" strokeLinecap="round" strokeDasharray="16 8" />
  </>;
}

/** The sorting room between collection and departure. */
function Depot() {
  return <>
    <path d="M18 46 120 14l102 32v104H18Z" fill="#fff" /><path d="M8 48 120 12l112 36v9L120 23 8 57Z" fill="#2c8a52" />
    <rect x="44" y="66" width="152" height="84" fill={ink} /><path d="M44 66h152v15H44Z" fill="#6cc07e" /><path d="M44 71h152M44 76h152" stroke="#2c8a52" strokeWidth="1.600" />
    <path d="M54 116h132" stroke="#7d4c93" strokeWidth="5" /><g fill="#d1904f"><path d="M60 94h30v20H60Zm40 6h26v14h-26Zm38-6h34v20h-34Z" /></g><path d="M60 104h30m10 4h26m12-4h34" stroke="#93592a" strokeWidth="2.200" />
    <circle cx="120" cy="42" r="13" fill="#ffcf3a" /><path d="M113 42h12m-5-5 5 5-5 5" stroke={ink} strokeWidth="3.200" fill="none" strokeLinecap="round" strokeLinejoin="round" />
    <path d="M26 72h10v18H26Zm178 0h10v18h-10Z" fill="#cfe8f5" />
  </>;
}

/** The van that carries a delivery. Its wheels turn while something is on the road. */
function Van({ moving }) {
  return <g className={'street-van' + (moving ? ' is-moving' : '')}>
    <path d="M22 44a10 10 0 0 1 10-10h106v98H22Z" fill="#fff" /><path d="M138 54h38a14 14 0 0 1 12 7l18 31a12 12 0 0 1 2 6v34h-70Z" fill="#e5482d" /><path d="M150 65h24a7 7 0 0 1 6 3.500l12 21.500h-42Z" fill="#d9f0f7" />
    <path d="M22 108h186v18a6 6 0 0 1-6 6H28a6 6 0 0 1-6-6Z" fill="#c93a21" /><path d="M22 96h116v12H22Z" fill="#e5482d" /><path d="M200 106h10v10h-10Z" fill="#ffcf3a" />
    <path d="M80 53c-14-13-31 3-3.500 23 27.500-20 17.500-36 3.500-23Z" transform="translate(3.500 -3)" fill="#2c8a52" /><path d="M146 100h12" stroke={ink} strokeWidth="3.600" strokeLinecap="round" />
    {[62, 170].map(x => <g key={x} transform={`translate(${x} 132)`}><g className="street-wheel"><circle r="18" fill={ink} /><circle r="8" fill="#f1e6f6" /><path d="M0-15v5M0 10v5M-15 0h5M10 0h5" stroke="#7d4c93" strokeWidth="3" strokeLinecap="round" /></g></g>)}
  </g>;
}

/** The kitchen that receives and counts the food. */
function Kitchen() {
  return <>
    <path d="M168 10h20v34h-20Z" fill="#7d4c93" /><path className="street-steam" d="M178 4c-6-5 6-8 0-13" stroke="#fff" strokeWidth="5" fill="none" strokeLinecap="round" />
    <path d="M26 62h188v88H26Z" fill="#d9f0f7" /><path d="M12 64 60 22h120l48 42Z" fill="#2f7fb8" /><path d="M12 64h216v7H12Z" fill="#1d5f8f" />
    <path d="M94 84h52v66H94Z" fill={ink} /><path d="M99 89h42v61H99Z" fill="#ffcf3a" /><path d="M99 89h42v22H99Z" fill="#ffe9a8" /><circle cx="133" cy="124" r="3" fill={ink} />
    <rect x="40" y="86" width="40" height="34" rx="3" fill="#fff" /><rect x="160" y="86" width="40" height="34" rx="3" fill="#fff" /><path d="M44 90h32v26H44Zm120 0h32v26h-32Z" fill="#ffe08a" /><path d="M60 90v26m120-26v26" stroke="#fff" strokeWidth="3" />
    <path d="M54 104h12v7a6 6 0 0 1-12 0Zm120 0h12v7a6 6 0 0 1-12 0Z" fill="#e5482d" /><path d="M36 122h48v6H36Zm120 0h48v6h-48Z" fill="#1d5f8f" />
    <circle cx="120" cy="46" r="13" fill="#fff" /><path d="m113 46 5 5 9-10" stroke="#2c8a52" strokeWidth="4" fill="none" strokeLinecap="round" strokeLinejoin="round" />
  </>;
}

const places = { stall: Stall, depot: Depot, van: Van, kitchen: Kitchen };
export function Place({ name, moving }) {
  const Drawing = places[name];
  return <svg className="street-place" viewBox="0 -16 240 166" aria-hidden="true" focusable="false"><Drawing moving={moving} /></svg>;
}

/** Roofs and palms behind the street. */
export function Skyline() {
  return <svg className="street-skyline" viewBox="0 0 1600 220" preserveAspectRatio="xMidYMax slice" aria-hidden="true" focusable="false">
    <path d="M0 220V120h70V92h84v40h60V70h96v52h58V96h30V40h10V26h28v14h10v56h36v36h74V84h110v40h64V62h72v58h80V96h92v36h58V74h88v46h70V100h84V58h100v62h62V88h92v44h72v88Z" fill="#fff" opacity=".5" />
    <path d="M96 106h12v14H96Zm28 0h12v14h-12Zm120-20h12v14h-12Zm28 0h12v14h-12Zm120-34h12v18h-12ZM620 100h12v14h-12Zm30 0h12v14h-12Zm30 0h12v14h-12ZM812 78h12v14h-12Zm26 0h12v14h-12Zm280 12h12v14h-12Zm28 0h12v14h-12Zm256-16h12v14h-12Zm28 0h12v14h-12Zm-460 38h12v14h-12Zm500-8h12v14h-12Z" fill="#ffcf3a" opacity=".8" />
    {[[500, 1], [958, 1.15], [1290, .95], [30, 1.1], [1560, 1.05]].map(([x, scale]) => <g key={x} transform={`translate(${x} 220) scale(${scale})`} fill="#2c8a52">
      <path d="M-4 0C-5-40-3-76 3-104l5 1C3-74 2-40 4 0Z" fill="#8a5a2a" /><path d="M5-104c-16-16-40-14-52 4 18-6 36-8 52-4Zm0 0C-4-126-24-134-42-126c20 4 36 10 47 22Zm0 0c-2-22 8-38 26-42-10 12-20 26-26 42Zm0 0c12-18 34-22 50-8-18-2-36 2-50 8Zm0 0c16-8 38 0 44 20-12-12-28-18-44-20Zm0 0c-14 2-28 14-30 32 8-14 18-26 30-32Z" />
    </g>)}
  </svg>;
}

/** One stop of the relay: how much waits there, and the crates themselves. */
function Station({ stop, open, navigate }) {
  const { number, t } = useLocale();
  const { place, label, value, items = [], late = 0, lateLabel, view, status } = stop;
  const shown = items.slice(0, 4);
  return <div className={'station station-' + place}>
    <button type="button" className="station-label" onClick={() => navigate(view, status)}>
      <strong>{number(value)}</strong><span>{t(label)}</span><ArrowUpRight size={17} aria-hidden="true" />
      {late > 0 && <em>{t(lateLabel)} · {number(late)}</em>}
    </button>
    <div className="station-ground">
      <Place name={place} moving={place === 'van' && value > 0} />
      {shown.length > 0 && <div className="station-crates">
        {shown.map(item => <button type="button" key={item.key} className={item.late ? 'is-late' : ''} title={item.product}
          aria-label={t('Open {product}', { product: item.product })} onClick={() => open(item.donation)}><Crate product={item.product} /></button>)}
        {items.length > shown.length && <span className="station-more">+{number(items.length - shown.length)}</span>}
      </div>}
    </div>
  </div>;
}

export function RelayStreet({ stops, open, navigate }) {
  const { t } = useLocale();
  return <section className="stations" aria-label={t('Donation totals')} style={{ '--stops': stops.length }}>
    {stops.map(stop => <Station key={stop.label} stop={stop} open={open} navigate={navigate} />)}
  </section>;
}

export function StreetScene({ children, className = '' }) {
  return <div className={'street ' + className}><Skyline />{children}</div>;
}
