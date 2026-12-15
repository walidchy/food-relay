import React from 'react';
import { ArrowRight, ArrowUpRight, CalendarDays, CalendarX2, CircleAlert, CircleCheck, ClipboardList, Clock3, PackageCheck, Truck } from 'lucide-react';
import { useLocale } from './RelayLocale';
import { donationReference, pickupWindow } from './relay-data';

function MetricCards({ metrics, navigate }) {
  const { number, t } = useLocale();
  return <section aria-label={t('Donation totals')} className="metrics overview-metrics">
    {metrics.map(({ label, value, icon: Icon, tone, view, status }) => <button type="button" key={label} className="metric"
      onClick={() => navigate(view, status)}>
      <span className={'metric-icon ' + tone}><Icon size={19} aria-hidden="true" /></span>
      <ArrowUpRight size={16} className="metric-arrow" aria-hidden="true" />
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
      <h2 id="attention-title">{t('Needs attention')}</h2>
      <p>{t('Exceptions that need a coordinator.')}</p>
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

function TodaysPickups({ pickups, date, onOpen, navigate }) {
  const { displayDate, t } = useLocale();
  return <section className="donations-panel overview-panel" aria-labelledby="today-title">
    <header className="overview-panel-heading overview-panel-heading-action">
      <div><h2 id="today-title">{t('Today’s pickups')}</h2><p><time dateTime={date}>{displayDate(date)}</time></p></div>
      <button type="button" className="overview-text-button" onClick={() => navigate('pickups', 'today')}>
        {t('View planner')}<ArrowUpRight size={16} aria-hidden="true" />
      </button>
    </header>
    {pickups.length ? <ul className="overview-rows">
      {pickups.slice(0, 3).map(({ id, product, donor, pickup }) => <li key={id}>
        <button type="button" className="overview-row overview-pickup-row" onClick={() => onOpen(id)}>
          <span className="overview-row-icon mint"><CalendarDays size={18} aria-hidden="true" /></span>
          <span><strong>{product}</strong><small>{donor} · {donationReference(id)}</small></span>
          <span className="overview-window">{pickupWindow(pickup) || t('No time window')}</span>
          <ArrowRight size={17} aria-hidden="true" />
        </button>
      </li>)}
    </ul> : <div className="overview-empty"><CalendarDays size={23} aria-hidden="true" />
      <p>{t('No pickups are planned for today.')}</p>
    </div>}
  </section>;
}

export default function OperationsOverview({ data, navigate, onOpen }) {
  const { user, donations, pickups, dispatches, discrepancies, pickup_today: today } = data;
  const coordinator = user.role === 'coordinator';
  const receiver = user.role === 'receiver';
  const metrics = [
    { label: 'Total donations', value: donations.length, icon: ClipboardList, tone: 'mint', view: 'donations' },
    ...(coordinator ? [
      { label: 'Awaiting collection', value: pickups.length, icon: CalendarDays, tone: 'blue', view: 'pickups' },
      { label: 'Deliveries to dispatch', value: dispatches.filter((item) => item.awaiting_dispatch).length, icon: Truck, tone: 'purple', view: 'dispatch', status: 'ready' },
      { label: 'Awaiting receipt', value: dispatches.filter((item) => !item.awaiting_dispatch).length, icon: PackageCheck, tone: 'mint', view: 'dispatch', status: 'in_transit' },
    ] : [
      { label: receiver ? 'Awaiting dispatch' : 'Awaiting collection',
        value: donations.filter((item) => item.status === (receiver ? 'ready_dispatch' : 'announced')).length,
        icon: receiver ? Truck : CalendarDays, tone: 'blue', view: 'donations', status: receiver ? 'ready_dispatch' : 'announced' },
      { label: 'Awaiting receipt', value: donations.filter((item) => item.pending > 0).length, icon: PackageCheck, tone: 'purple', view: 'donations', status: 'pending' },
      { label: 'Closed donations', value: donations.filter((item) => item.status === 'closed').length, icon: CircleCheck, tone: 'mint', view: 'donations', status: 'closed' },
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
        { label: 'Open discrepancies', count: discrepancies.length, icon: PackageCheck, view: 'discrepancies' },
      ]} />
      <TodaysPickups pickups={pickups.filter(({ phase }) => phase === 'today')} date={today} onOpen={onOpen} navigate={navigate} />
    </div>}
  </>;
}
