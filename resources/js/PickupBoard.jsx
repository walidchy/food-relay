import React from 'react';
import { ArrowRight, CalendarDays, MapPin } from 'lucide-react';
import CrateLabel from './CrateLabel';
import QueueControls from './QueueControls';
import PartnerContact from './PartnerContact';
import { useLocale } from './RelayLocale';
import { donationReference, pickupWindow } from './relay-data';

const phases = { today: 'Today', upcoming: 'Upcoming', overdue: 'Overdue' };

export default function PickupBoard({ pickups, timezone, stage, setStage, onOpen, onRefresh }) {
  const { displayDate, qty, t } = useLocale();
  const visible = stage === 'all' ? pickups : pickups.filter(({ phase }) => phase === stage);
  const options = [
    { id: 'all', name: 'All pickups', count: pickups.length },
    ...Object.entries(phases).map(([id, name]) => ({ id, name, count: pickups.filter(({ phase }) => phase === id).length })),
  ];

  return <section className="donations-panel dispatch-board" aria-label={t('Pickup planner')}>
    <QueueControls label="Pickup filters" options={options} value={stage} onChange={setStage} onRefresh={onRefresh} />
    <p className="pickup-timezone">{t('Times are in {timezone}.', { timezone })}</p>
    {visible.length === 0 ? <div className="empty-state" role="status">
      <CalendarDays size={24} aria-hidden="true" />
      <p>{t(pickups.length ? 'No pickups match this filter.' : 'No pickups are waiting to be collected.')}</p>
    </div> : <div className="dispatch-grid">
      {visible.map(({ id, product, donor, donor_contact: contact, pickup_address: address, offered_quantity: quantity, unit, pickup, phase }) => (
        <article className="dispatch-card" key={id}>
          <CrateLabel product={product} detail={donationReference(id) + ' · ' + donor}
            status={<span className={'status status-' + ({ overdue: 'overdue', today: 'ready', upcoming: 'ready_dispatch' }[phase])}>{t(phases[phase])}</span>} />
          <dl className="dispatch-facts">
            <div><dt>{t(pickup.confirmed ? 'Scheduled pickup' : 'Requested date')}</dt><dd>{displayDate(pickup.date)}</dd></div>
            <div><dt>{t('Pickup window')}</dt><dd>{pickupWindow(pickup) || t('No time window')}</dd></div>
            <div><dt>{t('Offered quantity')}</dt><dd>{qty(quantity, unit)}</dd></div>
          </dl>
          <p className="pickup-card-address"><MapPin size={16} aria-hidden="true" />{address}</p>
          <PartnerContact contact={contact} showAddress={false} />
          <button type="button" className="button secondary" onClick={() => onOpen(id)}>
            {t('View donation')}<ArrowRight size={16} aria-hidden="true" />
          </button>
        </article>
      ))}
    </div>}
  </section>;
}
