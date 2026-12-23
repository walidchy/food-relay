import React from 'react';
import { ArrowRight, Truck } from 'lucide-react';
import CrateLabel, { Journey } from './CrateLabel';
import QueueControls from './QueueControls';
import { DispatchControl, ReceiptControl, ReceiptFollowUpControl } from './RelayForms';
import PartnerContact from './PartnerContact';
import { useLocale } from './RelayLocale';
import { donationReference } from './relay-data';

export const dispatchStages = {
  ready: { label: 'To dispatch', empty: 'No deliveries are ready to dispatch.' },
  in_transit: { label: 'Awaiting receipt', empty: 'No deliveries are awaiting receipt.' },
  overdue: { label: 'Overdue receipts', empty: 'No receipts are overdue.' },
  followups: { label: 'Follow-ups due', empty: 'No receipt follow-ups are due.' },
};

export default function DispatchBoard({ deliveries, stage, setStage, receiptWindowHours, onOpen, onSaved, onRefresh }) {
  const { displayDate, qty, t } = useLocale();
  const groups = {
    ready: deliveries.filter((delivery) => delivery.awaiting_dispatch),
    in_transit: deliveries.filter((delivery) => !delivery.awaiting_dispatch),
    overdue: deliveries.filter((delivery) => delivery.receipt_overdue),
    followups: deliveries.filter((delivery) => delivery.follow_up?.due)
      .sort((first, second) => first.follow_up.next_check_at.localeCompare(second.follow_up.next_check_at)),
  };
  const ready = stage === 'ready';
  const visible = groups[stage];
  return <section className="donations-panel dispatch-board" aria-label={t('Dispatch queue')}>
    <QueueControls label="Delivery stages" options={Object.entries(dispatchStages).map(([id, { label }]) => ({
      id, name: label, count: groups[id].length,
    }))} value={stage} onChange={setStage} onRefresh={onRefresh} />
    {visible.length === 0 ? <div className="empty-state" role="status">
      <Truck size={24} aria-hidden="true" />
      <p>{t(dispatchStages[stage].empty)}</p>
    </div> : <div className="dispatch-grid">
      {visible.map((delivery) => {
        const path = '/api/donations/' + delivery.donation_id + '/allocations/' + delivery.id;
        const followUp = delivery.follow_up;
        return <article className="dispatch-card" key={delivery.id}>
          <CrateLabel product={delivery.product} detail={donationReference(delivery.donation_id)}
            status={<span className={'status status-' + (ready ? 'ready_dispatch' : delivery.receipt_overdue ? 'overdue' : 'in_transit')}>
              {t(ready ? 'Awaiting dispatch' : delivery.receipt_overdue ? 'Receipt overdue' : 'Awaiting receipt')}
            </span>} />
          <Journey from={delivery.dispatched_at} until={delivery.receipt_due_at} waiting={ready} late={delivery.receipt_overdue} />
          <dl className="dispatch-facts">
            <div><dt>{t('Receiving site')}</dt><dd>{delivery.receiver}</dd></div>
            <div><dt>{t('Quantity')}</dt><dd>{qty(delivery.quantity, delivery.unit)}</dd></div>
            {delivery.receipt_due_at && <div><dt>{t('Receipt deadline')}</dt><dd>
              <time dateTime={delivery.receipt_due_at}>{displayDate(delivery.receipt_due_at, true)}</time>
            </dd></div>}
            {followUp?.next_check_at && <div><dt>{t(followUp.due ? 'Follow-up due' : 'Next receipt check')}</dt><dd>
              <time dateTime={followUp.next_check_at}>{displayDate(followUp.next_check_at, true)}</time>
            </dd></div>}
          </dl>
          <PartnerContact contact={delivery.receiver_contact} />
          {delivery.dispatched_at && <p className="delivery-note">
            {t('Dispatched {date}', { date: displayDate(delivery.dispatched_at, true) })}
          </p>}
          {followUp && <div className="delivery-note">
            <p><strong>{t('Last receipt follow-up')}</strong> · {followUp.name} · <time dateTime={followUp.created_at}>
              {displayDate(followUp.created_at, true)}
            </time></p>
            <p className="event-reason">{followUp.note}</p>
          </div>}
          <button type="button" className="button secondary" onClick={() => onOpen(delivery.donation_id)}>
            {t('View donation')}<ArrowRight size={16} aria-hidden="true" />
          </button>
          {ready ? <DispatchControl path={path} receiptWindowHours={receiptWindowHours} onSaved={onSaved} />
            : <>
              {delivery.dispatched_at && <ReceiptFollowUpControl path={path} onSaved={onSaved} />}
              <ReceiptControl path={path} quantity={delivery.quantity} onSaved={onSaved} />
            </>}
        </article>;
      })}
    </div>}
  </section>;
}
