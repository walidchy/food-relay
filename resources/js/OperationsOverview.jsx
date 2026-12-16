import React, { useState } from 'react';
import { ArrowRight, ArrowUpRight, CalendarClock, CalendarDays, CalendarX2, CircleAlert, CircleCheck, Clock3, PackageCheck, PackageOpen, Plus, RefreshCw, Truck } from 'lucide-react';
import { useLocale } from './RelayLocale';
import { donationReference, pickupWindow } from './relay-data';

export function OverviewHeading({ title, description, date, onRefresh, onCreate }) {
  const { displayDate, t } = useLocale();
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
    <header className="page-heading overview-heading">
      <div className="overview-intro">
        <div className="overview-date"><CalendarDays size={15} aria-hidden="true" /><time dateTime={date}>{displayDate(date)}</time></div>
        <h1>{t(title)}</h1>
        <p>{t(description)}</p>
      </div>
      <div className="overview-actions">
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
    {error && <p className="error-note overview-error" role="alert">{t(error)}</p>}
  </>;
}

function MetricCards({ metrics, navigate }) {
  const { number, t } = useLocale();
  return <section aria-label={t('Donation totals')} className="metrics">
    {metrics.map(({ label, value, icon: Icon, tone, view, status }) => <button type="button" key={label} className="metric"
      onClick={() => navigate(view, status)}>
      <span className="metric-top">
        <span className={'metric-icon ' + tone}><Icon size={21} strokeWidth={1.8} aria-hidden="true" /></span>
        <ArrowUpRight size={17} className="metric-arrow" aria-hidden="true" />
      </span>
      <strong>{number(value)}</strong>
      <span>{t(label)}</span>
    </button>)}
  </section>;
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
        <span className="overview-row-icon mint"><PackageOpen size={18} aria-hidden="true" /></span>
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
  const { user, dashboard, pickups, dispatches } = data;
  const coordinator = user.role === 'coordinator';
  const receiver = user.role === 'receiver';
  const metrics = [
    { label: 'Total donations', value: dashboard.donations, icon: PackageOpen, tone: 'mint', view: 'donations' },
    ...(coordinator ? [
      { label: counts.pickups.label, value: counts.pickups.count, icon: CalendarClock, tone: 'blue', view: 'pickups' },
      { label: counts.dispatch.label, value: counts.dispatch.count, icon: Truck, tone: 'purple', view: 'dispatch', status: 'ready' },
      { label: 'Awaiting receipt', value: dispatches.filter((item) => !item.awaiting_dispatch).length, icon: PackageCheck, tone: 'amber', view: 'dispatch', status: 'in_transit' },
    ] : [
      { label: receiver ? 'Awaiting dispatch' : 'Awaiting collection',
        value: dashboard.awaiting_pickup_or_dispatch,
        icon: receiver ? Truck : CalendarDays, tone: 'blue', view: 'donations', status: receiver ? 'ready_dispatch' : 'announced' },
      { label: 'Awaiting receipt', value: dashboard.awaiting_receipt, icon: PackageCheck, tone: 'purple', view: 'donations', status: 'pending' },
      { label: 'Closed donations', value: dashboard.closed, icon: CircleCheck, tone: 'mint', view: 'donations', status: 'closed' },
    ]),
  ];

  return <>
    <MetricCards metrics={metrics} navigate={navigate} />
    {coordinator && <div className="overview-columns">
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
    </div>}
  </>;
}
