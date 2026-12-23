import React, { useState } from 'react';
import { ArrowRight, ArrowUpRight, CalendarClock, CalendarDays, CalendarX2, CircleAlert, CircleCheck, Clock3, PackageCheck, PackageOpen, Plus, RefreshCw } from 'lucide-react';
import { useLocale } from './RelayLocale';
import Produce from './Produce';
import { RelayStreet, StreetScene } from './Street';
import { donationReference, pickupWindow } from './relay-data';

export function OverviewHeading({ title, description, date, total, onTotal, onRefresh, onCreate, children }) {
  const { displayDate, number, t } = useLocale();
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');
  const [updated, setUpdated] = useState(false);

  const refresh = async () => {
    setLoading(true);
    setError('');
    setUpdated(false);
    try {
      await onRefresh();
      setUpdated(true);
    } catch (failure) {
      setError(failure.message);
    } finally {
      setLoading(false);
    }
  };

  return <>
    <StreetScene className="overview-street">
      <header className="page-heading overview-heading">
        <div className="overview-intro">
          <div className="overview-date"><CalendarDays size={16} aria-hidden="true" /><time dateTime={date}>{displayDate(date)}</time></div>
          <h1>{t(title)}</h1>
          <p>{t(description)}</p>
        </div>
        <div className="overview-actions">
          <button type="button" className="overview-total" onClick={onTotal}>
            <PackageOpen size={17} aria-hidden="true" />{t(total === 1 ? '{count} donation' : '{count} donations', { count: number(total) })}
          </button>
          {onCreate && <button type="button" className="button primary" onClick={onCreate}>
            <Plus size={19} aria-hidden="true" />{t('New donation')}
          </button>}
          <button type="button" className="icon-button overview-refresh" aria-label={t('Refresh overview')}
            title={t('Refresh overview')} onClick={refresh} disabled={loading} aria-busy={loading}>
            <RefreshCw size={17} aria-hidden="true" />
          </button>
        </div>
        <span role="status" className="sr-only">{updated && t('Overview updated.')}</span>
      </header>
      {children}
    </StreetScene>
    {error && <p className="error-note overview-error" role="alert">{t(error)}</p>}
  </>;
}

/** The four stops between a donor and a kitchen. Partners only see the stops that concern them. */
export function OverviewStreet({ data, counts, navigate, onOpen }) {
  const { user, dashboard, pickups, dispatches, discrepancies } = data;
  const delivery = item => ({ key: item.id, donation: item.donation_id, product: item.product, late: item.receipt_overdue });
  const onRoad = dispatches.filter(item => !item.awaiting_dispatch);
  const stops = user.role === 'coordinator' ? [
    { place: 'stall', label: counts.pickups.label, value: counts.pickups.count, view: 'pickups',
      items: pickups.map(item => ({ key: item.id, donation: item.id, product: item.product, late: item.phase === 'overdue' })),
      late: pickups.filter(item => item.phase === 'overdue').length, lateLabel: 'Overdue pickups' },
    { place: 'depot', label: counts.dispatch.label, value: counts.dispatch.count, view: 'dispatch', status: 'ready',
      items: dispatches.filter(item => item.awaiting_dispatch).map(delivery) },
    { place: 'van', label: 'Awaiting receipt', value: onRoad.length, view: 'dispatch', status: 'in_transit', items: onRoad.map(delivery),
      late: onRoad.filter(item => item.receipt_overdue).length, lateLabel: 'Overdue receipts' },
    { place: 'kitchen', label: counts.discrepancies.label, value: counts.discrepancies.count, view: 'discrepancies', items: discrepancies.map(delivery) },
  ] : [
    user.role === 'receiver'
      ? { place: 'depot', label: 'Awaiting dispatch', value: dashboard.awaiting_pickup_or_dispatch, view: 'donations', status: 'ready_dispatch' }
      : { place: 'stall', label: 'Awaiting collection', value: dashboard.awaiting_pickup_or_dispatch, view: 'donations', status: 'announced' },
    { place: 'van', label: 'Awaiting receipt', value: dashboard.awaiting_receipt, view: 'donations', status: 'pending' },
    { place: 'kitchen', label: 'Closed donations', value: dashboard.closed, view: 'donations', status: 'closed' },
  ];
  return <RelayStreet stops={stops} open={onOpen} navigate={navigate} />;
}

function AttentionQueue({ queues, navigate }) {
  const { number, t } = useLocale();
  const active = queues.filter(({ count }) => count > 0);
  return <section className="donations-panel overview-panel" aria-labelledby="attention-title">
    <header className="overview-panel-heading">
      <span className="overview-panel-icon amber"><CircleAlert size={19} aria-hidden="true" /></span>
      <h2 id="attention-title">{t('Needs attention')}</h2>
    </header>
    {active.length ? <ul className="overview-rows">
      {active.map(({ label, count, icon: Icon, view, status }) => <li key={label}>
        <button className="overview-row" type="button" onClick={() => navigate(view, status)}>
          <span className="overview-row-icon amber"><Icon size={18} aria-hidden="true" /></span>
          <strong>{t(label)}</strong>
          <span className="overview-count">{number(count)}</span>
          <ArrowRight size={17} aria-hidden="true" />
        </button>
      </li>)}
    </ul> : <div className="overview-empty"><CircleCheck size={23} aria-hidden="true" />
      <p>{t('No overdue tasks or open delivery discrepancies.')}</p>
    </div>}
  </section>;
}

function PickupRows({ pickups, showDate, onOpen }) {
  const { displayDate, t } = useLocale();
  return <ul className="overview-rows">
    {pickups.map(({ id, product, donor, pickup }) => <li key={id}>
      <button type="button" className="overview-row overview-pickup-row" onClick={() => onOpen(id)}>
        <Produce product={product} size={42} />
        <span><strong>{product}</strong><small>{donor} · {donationReference(id)}</small></span>
        <span className="overview-window">
          {showDate && <time dateTime={pickup.date}>{displayDate(pickup.date)}</time>}
          <span>{pickupWindow(pickup) || t('No time window')}</span>
        </span>
        <ArrowRight size={17} aria-hidden="true" />
      </button>
    </li>)}
  </ul>;
}

function TodaysPickups({ pickups, onOpen, navigate }) {
  const { number, t } = useLocale();
  const today = pickups.filter(({ phase }) => phase === 'today').slice(0, 3);
  const allUpcoming = pickups.filter(({ phase }) => phase === 'upcoming');
  const upcoming = allUpcoming.slice(0, 2);
  return <section className="donations-panel overview-panel" aria-labelledby="today-title">
    <header className="overview-panel-heading">
      <span className="overview-panel-icon mint"><CalendarClock size={19} aria-hidden="true" /></span>
      <h2 id="today-title">{t('Today’s pickups')}</h2>
      <button type="button" className="overview-text-button" onClick={() => navigate('pickups', 'today')}>
        {t('View planner')}<ArrowUpRight size={16} aria-hidden="true" />
      </button>
    </header>
    {today.length ? <PickupRows pickups={today} onOpen={onOpen} /> : <div className="overview-empty"><CalendarDays size={23} aria-hidden="true" />
      <p>{t('No pickups are planned for today.')}</p>
    </div>}
    {upcoming.length > 0 && <>
      <div className="overview-agenda-heading">
        <h3 className="overview-agenda-title">{t('Upcoming pickups ({count})', { count: number(allUpcoming.length) })}</h3>
        <button type="button" className="overview-text-button" onClick={() => navigate('pickups', 'upcoming')}>
          {t('View all upcoming')}<ArrowUpRight size={16} aria-hidden="true" />
        </button>
      </div>
      <PickupRows pickups={upcoming} showDate onOpen={onOpen} />
    </>}
  </section>;
}

export default function OperationsOverview({ data, navigate, onOpen, counts }) {
  const { pickups, dispatches } = data;
  return <div className="overview-columns">
    <AttentionQueue navigate={navigate} queues={[
      { label: 'Overdue pickups', count: pickups.filter(({ phase }) => phase === 'overdue').length,
        icon: CalendarX2, view: 'pickups', status: 'overdue' },
      { label: 'Overdue receipts', count: dispatches.filter((item) => item.receipt_overdue).length,
        icon: CircleAlert, view: 'dispatch', status: 'overdue' },
      { label: 'Follow-ups due', count: dispatches.filter((item) => item.follow_up?.due).length,
        icon: Clock3, view: 'dispatch', status: 'followups' },
      { ...counts.discrepancies, icon: PackageCheck, view: 'discrepancies' },
    ]} />
    <TodaysPickups pickups={pickups} onOpen={onOpen} navigate={navigate} />
  </div>;
}
