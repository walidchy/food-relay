import React, { useEffect, useState } from 'react';
import { MapPin, Package, Truck } from 'lucide-react';
import Produce, { paperFor } from './Produce';

/** The paper label on the end of a crate: what is inside, and where it stands. */
export default function CrateLabel({ product, detail, status }) {
  return <header className="crate-label" style={{ '--paper': paperFor(product) }}>
    <Produce product={product} size={74} />
    <div><h2>{product}</h2><p>{detail}</p>{status}</div>
  </header>;
}

/** A delivery between its departure and the moment its receipt is due. */
export function Journey({ from, until, waiting, late }) {
  const [now, setNow] = useState(() => Date.now());
  useEffect(() => {
    const timer = setInterval(() => setNow(Date.now()), 60_000);
    return () => clearInterval(timer);
  }, []);
  const start = Date.parse(from);
  const share = waiting ? 0 : late || !until ? 1 : Math.max(0.04, Math.min(1, (now - start) / (Date.parse(until) - start)));
  return <div className={'journey' + (late ? ' is-late' : waiting ? ' is-waiting' : '')} style={{ '--share': share }} aria-hidden="true">
    <span className="journey-end"><Package size={15} /></span><span className="journey-road"><i><Truck size={16} /></i></span><span className="journey-end"><MapPin size={15} /></span>
  </div>;
}

/** One square for each unit that was sent. The empty ones never arrived. */
export function CrateCount({ sent, arrived, resolved = 0 }) {
  const step = Math.max(1, Math.ceil(sent / 60));
  const squares = Math.ceil(sent / step);
  const kind = index => index < Math.round(arrived / step) ? 'arrived' : index < Math.round((arrived + resolved) / step) ? 'resolved' : 'missing';
  return <div className="crate-count" aria-hidden="true">{Array.from({ length: squares }, (_, index) => <i key={index} className={kind(index)} />)}</div>;
}
