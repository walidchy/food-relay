import React, { useState } from 'react';
import { ArrowRight, RefreshCw, Truck } from 'lucide-react';
import { DispatchControl } from './RelayForms';
import { useLocale } from './RelayLocale';
import { donationReference } from './relay-data';

export default function DispatchBoard({ deliveries, onOpen, onDispatched, onRefresh }) {
  const { displayDate, number, qty, t } = useLocale();
  const [view, setView] = useState('ready');
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState('');
  const waiting = deliveries.filter((delivery) => delivery.awaiting_dispatch);
  const enRoute = deliveries.filter((delivery) => !delivery.awaiting_dispatch);
  const ready = view === 'ready';
  const visible = ready ? waiting : enRoute;
  const refresh = async () => {
    setRefreshing(true);
    setError('');
    try {
      await onRefresh();
    } catch (failure) {
      setError(failure.message);
    } finally {
      setRefreshing(false);
    }
  };

  return <section className="donations-panel dispatch-board" aria-label={t('Dispatch queue')}>
    <div className="dispatch-controls">
      <div className="dispatch-tabs" role="group" aria-label={t('Delivery stages')}>
        <button type="button" className="button secondary" aria-pressed={ready} onClick={() => setView('ready')}>
          {t('To dispatch')} <span>{number(waiting.length)}</span>
        </button>
        <button type="button" className="button secondary" aria-pressed={!ready} onClick={() => setView('in_transit')}>
          {t('Awaiting receipt')} <span>{number(enRoute.length)}</span>
        </button>
      </div>
      <button type="button" className="button secondary" onClick={refresh} disabled={refreshing}>
        <RefreshCw size={16} aria-hidden="true" />{t(refreshing ? 'Refreshing…' : 'Refresh queue')}
      </button>
    </div>
    {error && <p className="error-note" role="alert">{t(error)}</p>}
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
