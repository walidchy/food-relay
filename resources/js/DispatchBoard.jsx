import React, { useState } from 'react';
import { ArrowRight, Truck } from 'lucide-react';
import QueueControls from './QueueControls';
import { DispatchControl } from './RelayForms';
import PartnerContact from './PartnerContact';
import { useLocale } from './RelayLocale';
import { donationReference } from './relay-data';

export default function DispatchBoard({ deliveries, onOpen, onDispatched, onRefresh }) {
  const { displayDate, qty, t } = useLocale();
  const [view, setView] = useState('ready');
  const waiting = deliveries.filter((delivery) => delivery.awaiting_dispatch);
  const enRoute = deliveries.filter((delivery) => !delivery.awaiting_dispatch);
  const ready = view === 'ready';
  const visible = ready ? waiting : enRoute;
  return <section className="donations-panel dispatch-board" aria-label={t('Dispatch queue')}>
    <QueueControls label="Delivery stages" options={[
      { id: 'ready', name: 'To dispatch', count: waiting.length },
      { id: 'in_transit', name: 'Awaiting receipt', count: enRoute.length },
    ]} value={view} onChange={setView} onRefresh={onRefresh} />
    {visible.length === 0 ? <div className="empty-state" role="status">
      <Truck size={24} aria-hidden="true" />
      <p>{t(ready ? 'No deliveries are ready to dispatch.' : 'No deliveries are awaiting receipt.')}</p>
    </div> : <div className="dispatch-grid">
      {visible.map((delivery) => <article className="dispatch-card" key={delivery.id}>
        <div className="delivery-header">
          <div><h2>{delivery.product}</h2><p>{donationReference(delivery.donation_id)}</p></div>
          <span className={'status status-' + (ready ? 'ready_dispatch' : 'in_transit')}>
            {t(ready ? 'Awaiting dispatch' : 'Awaiting receipt')}
          </span>
        </div>
        <dl className="dispatch-facts">
          <div><dt>{t('Receiving site')}</dt><dd>{delivery.receiver}</dd></div>
          <div><dt>{t('Quantity')}</dt><dd>{qty(delivery.quantity, delivery.unit)}</dd></div>
        </dl>
        <PartnerContact contact={delivery.receiver_contact} />
        {delivery.dispatched_at && <p className="delivery-note">
          {t('Dispatched {date}', { date: displayDate(delivery.dispatched_at, true) })}
        </p>}
        <button type="button" className="button secondary" onClick={() => onOpen(delivery.donation_id)}>
          {t('View donation')}<ArrowRight size={16} aria-hidden="true" />
        </button>
        {ready && <DispatchControl
          path={'/api/donations/' + delivery.donation_id + '/allocations/' + delivery.id}
          onSaved={onDispatched}
        />}
      </article>)}
    </div>}
  </section>;
}
