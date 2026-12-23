import React from 'react';
import { ArrowUpRight, CalendarClock, CircleAlert, Clock3, Printer } from 'lucide-react';
import Produce from './Produce';
import QueueControls from './QueueControls';
import { useLocale } from './RelayLocale';
import { donationReference, pickupWindow } from './relay-data';

function groupTasks({ pickups, dispatches, discrepancies }) {
  const urgent = [];
  const transport = [];
  const waiting = [];
  for (const item of pickups) {
    const late = item.phase === 'overdue';
    const group = late ? urgent : transport;
    group.push({
      key: 'pickup-' + item.id, donation: item.id, product: item.product, partner: item.donor,
      quantity: item.offered_quantity, unit: item.unit, pickup: item.pickup,
      action: late ? 'Overdue pickup' : 'Awaiting collection', note: item.pickup_address,
    });
  }
  for (const item of dispatches) {
    const task = {
      key: 'delivery-' + item.id, donation: item.donation_id, product: item.product,
      partner: item.receiver, quantity: item.quantity, unit: item.unit,
    };
    if (item.awaiting_dispatch) {
      transport.push({ ...task, action: 'To dispatch' });
      continue;
    }
    const group = item.receipt_overdue || item.follow_up?.due ? urgent : waiting;
    group.push({
      ...task, action: item.receipt_overdue ? 'Receipt overdue' : 'Awaiting receipt',
      deadline: item.receipt_due_at, followUp: item.follow_up, note: item.follow_up?.note,
    });
  }
  for (const item of discrepancies) {
    urgent.push({
      key: 'shortage-' + item.id, donation: item.donation_id, product: item.product,
      partner: item.receiver, quantity: item.unresolved_quantity, unit: item.unit, action: 'Discrepancy',
    });
  }
  return [
    { id: 'urgent', name: 'Priority actions', icon: CircleAlert, tasks: urgent },
    { id: 'transport', name: 'Pickups and departures', icon: CalendarClock, tasks: transport },
    { id: 'waiting', name: 'Awaiting receipt', icon: Clock3, tasks: waiting },
  ];
}

export default function Handover({ data, stage, setStage, onOpen, onRefresh }) {
  const { t, qty, number, displayDate, language } = useLocale();
  const groups = groupTasks(data);
  const total = groups.reduce((sum, group) => sum + group.tasks.length, 0);
  const options = [
    { id: '', name: 'All tasks', count: total },
    ...groups.map(({ id, name, tasks }) => ({ id, name, count: tasks.length })),
  ];
  const visible = groups.filter(group => group.tasks.length && (!stage || group.id === stage));
  const format = new Intl.DateTimeFormat(language, {
    timeZone: data.pickup_timezone, dateStyle: 'medium', timeStyle: 'short',
  });

  return <section className="donations-panel handover" aria-label={t('Shift handover')}>
    <QueueControls label="Handover filters" options={options} value={stage} onChange={setStage} onRefresh={onRefresh} />
    <div className="handover-tools">
      <p>{data.network} · {displayDate(data.pickup_today)} · {data.pickup_timezone}</p>
      <button type="button" className="button secondary" disabled={!visible.length} onClick={() => window.print()}>
        <Printer size={16} aria-hidden="true" />{t('Print selection')}
      </button>
    </div>
    {!visible.length && <p className="empty-state" role="status">{t('No tasks in this selection.')}</p>}
    {visible.map(({ id, name, tasks, icon: Icon }) => <section key={id} className={'handover-group ' + id}>
      <h2><Icon size={18} aria-hidden="true" />{t(name)} <span>{number(tasks.length)}</span></h2>
      {tasks.map(task => <button className="handover-task" type="button" key={task.key} onClick={() => onOpen(task.donation)}>
        <Produce product={task.product} size={42} />
        <span><strong>{task.product}</strong>{donationReference(task.donation)} · {task.partner}</span>
        <span><strong>{t(task.action)}</strong>{qty(task.quantity, task.unit)}</span>
        <span>
          {task.pickup && <strong>{displayDate(task.pickup.date)} {pickupWindow(task.pickup)}</strong>}
          {task.deadline && <strong>{t('Receipt deadline')} · {format.format(new Date(task.deadline))}</strong>}
          {task.followUp?.next_check_at && <strong>
            {t(task.followUp.due ? 'Follow-up due' : 'Next receipt check')} · {format.format(new Date(task.followUp.next_check_at))}
          </strong>}
          {task.note}
        </span>
        <ArrowUpRight size={17} aria-hidden="true" />
      </button>)}
    </section>)}
  </section>;
}
