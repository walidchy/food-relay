import React, { useState } from 'react';
import { ArrowRight, CircleCheck } from 'lucide-react';
import CrateLabel, { CrateCount } from './CrateLabel';
import QueueControls from './QueueControls';
import { ResolveDiscrepancy } from './RelayForms';
import { useLocale } from './RelayLocale';
import { donationReference } from './relay-data';

export default function DiscrepancyBoard({ deliveries, onOpen, onResolved, onRefresh }) {
  const { displayDate, qty, t } = useLocale();
  const [view, setView] = useState('all');
  const partial = deliveries.filter((delivery) => delivery.resolved_quantity > 0);
  const visible = view === 'all' ? deliveries : partial;

  return <section className="donations-panel dispatch-board" aria-label={t('Discrepancy queue')}>
    <QueueControls label="Discrepancy filters" options={[
      { id: 'all', name: 'All open', count: deliveries.length },
      { id: 'partial', name: 'Partially resolved', count: partial.length },
    ]} value={view} onChange={setView} onRefresh={onRefresh} />
    {visible.length === 0 ? <div className="empty-state" role="status">
      <CircleCheck size={24} aria-hidden="true" />
      <p>{t(view === 'all' ? 'No open delivery discrepancies.' : 'No discrepancies are partially resolved.')}</p>
    </div> : <div className="dispatch-grid">
      {visible.map((delivery) => <article className="dispatch-card" key={delivery.id}>
        <CrateLabel product={delivery.product} detail={donationReference(delivery.donation_id)}
          status={<span className="status status-shortage">
            {t('{quantity} to resolve', { quantity: qty(delivery.unresolved_quantity, delivery.unit) })}
          </span>} />
        <CrateCount sent={delivery.quantity} arrived={delivery.received_quantity} resolved={delivery.resolved_quantity} />
        <dl className="dispatch-facts">
          <div><dt>{t('Receiving site')}</dt><dd>{delivery.receiver}</dd></div>
          <div><dt>{t('Allocated')}</dt><dd>{qty(delivery.quantity, delivery.unit)}</dd></div>
          <div><dt>{t('Received')}</dt><dd>{qty(delivery.received_quantity, delivery.unit)}</dd></div>
          {delivery.received_at && <div>
            <dt>{t('Receipt date')}</dt><dd>{displayDate(delivery.received_at, true)}</dd>
          </div>}
        </dl>
        <button type="button" className="button secondary" onClick={() => onOpen(delivery.donation_id)}>
          {t('View donation')}<ArrowRight size={16} aria-hidden="true" />
        </button>
        <ResolveDiscrepancy path={'/api/donations/' + delivery.donation_id + '/allocations/' + delivery.id}
          remaining={delivery.unresolved_quantity} onSaved={onResolved} />
      </article>)}
    </div>}
  </section>;
}
