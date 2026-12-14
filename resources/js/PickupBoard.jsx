import React, { useState } from 'react';
import { ArrowRight, CalendarDays } from 'lucide-react';
import QueueControls from './QueueControls';
import PartnerContact from './PartnerContact';
import { useLocale } from './RelayLocale';
import { donationReference, pickupWindow } from './relay-data';

const phases = { today: 'Today', upcoming: 'Upcoming', overdue: 'Overdue' };

export default function PickupBoard({ pickups, timezone, onOpen, onRefresh }) {
  const { displayDate, qty, t } = useLocale();
  const [view, setView] = useState('all');
  const visible = view === 'all' ? pickups : pickups.filter(({ phase }) => phase === view);
  const options = [
    { id: 'all', name: 'All pickups', count: pickups.length },
    ...Object.entries(phases).map(([id, name]) => ({ id, name, count: pickups.filter(({ phase }) => phase === id).length })),
  ];

  return <section className="donations-panel dispatch-board" aria-label={t('Pickup planner')}>
    <QueueControls label="Pickup filters" options={options} value={view} onChange={setView} onRefresh={onRefresh} />
    <p className="pickup-timezone">{t('Times are in {timezone}.', { timezone })}</p>
    {visible.length === 0 ? <div className="empty-state" role="status">
      <CalendarDays size={24} aria-hidden="true" />
      <p>{t(pickups.length ? 'No pickups match this filter.' : 'No pickups are waiting to be collected.')}</p>
    </div> : <div className="dispatch-grid">
      {visible.map(({ id, product, donor, donor_contact: contact, pickup_address: address, offered_quantity: quantity, unit, pickup, phase }) => (
        <article className="dispatch-card" key={id}>
          <div className="delivery-header">
            <div><h2>{product}</h2><p>{donationReference(id)} · {donor}</p></div>
            <span className={'status status-' + (phase === 'overdue' ? 'shortage' : 'ready_dispatch')}>{t(phases[phase])}</span>
          </div>
          <dl className="dispatch-facts">
            <div><dt>{t(pickup.confirmed ? 'Scheduled pickup' : 'Requested date')}</dt><dd>{displayDate(pickup.date)}</dd></div>
            <div><dt>{t('Pickup window')}</dt><dd>{pickupWindow(pickup) || t('No time window')}</dd></div>
            <div><dt>{t('Offered quantity')}</dt><dd>{qty(quantity, unit)}</dd></div>
          </dl>
          <p className="pickup-card-address">{address}</p>
          <PartnerContact contact={contact} showAddress={false} />
          <button type="button" className="button secondary" onClick={() => onOpen(id)}>
            {t('View donation')}<ArrowRight size={16} aria-hidden="true" />
          </button>
        </article>
      ))}
    </div>}
  </section>;
}
