import React, { useEffect, useState } from 'react';
import { ArrowRight, Bell, CheckCheck, RefreshCw } from 'lucide-react';
import { useLocale } from './RelayLocale';
import { actions, donationReference, pickupWindow, relayRequest } from './relay-data';

function NotificationRow({ entry, onOpen, disabled }) {
  const { t, qty, displayDate } = useLocale();
  const label = entry.shortage !== null ? 'Receipt with a shortage' : actions[entry.action];
  const pickup = entry.pickup?.date && [displayDate(entry.pickup.date), pickupWindow(entry.pickup)].filter(Boolean).join(' · ');
  return <li>
    <button className="notification-row" type="button" onClick={() => onOpen(entry)} data-unread={entry.unread} disabled={disabled}>
      <span className="notification-indicator" aria-hidden="true" />
      <span className="notification-copy">
        <strong>{t(label)}</strong>
        <span>{entry.product} <span aria-hidden="true">·</span> {donationReference(entry.donation_id)}</span>
        {pickup && <span>{pickup}</span>}
        {entry.shortage !== null ? <span className="notification-shortage">{t('{quantity} missing', { quantity: qty(entry.shortage, entry.unit) })}</span>
          : entry.quantity !== null && <span>{qty(entry.quantity, entry.unit)}</span>}
      </span>
      <span className="notification-meta">
        {entry.unread && <span className="status status-ready_dispatch">{t('Not yet read')}</span>}
        <time dateTime={entry.occurred_at}>{displayDate(entry.occurred_at, true)}</time>
      </span>
      <ArrowRight size={17} aria-hidden="true" className="notification-arrow" />
    </button>
  </li>;
}

export default function NotificationPanel({ unreadCount, onCount, onOpen }) {
  const { t, number } = useLocale();
  const [query, setQuery] = useState({ unread: false, before: null });
  const [result, setResult] = useState(null);
  const [loading, setLoading] = useState(true);
  const [markingAll, setMarkingAll] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    const controller = new AbortController();
    const params = new URLSearchParams({ unread: query.unread ? '1' : '0' });
    if (query.before !== null) params.set('before', query.before);
    relayRequest('/api/notifications?' + params, { signal: controller.signal }).then((data) => {
      if (controller.signal.aborted) return;
      onCount(data.unread_count);
      setResult((current) => query.before !== null && current ? {
        ...current, notifications: [...current.notifications, ...data.notifications], next_before: data.next_before,
      } : data);
    }).catch((failure) => {
      if (!controller.signal.aborted) setError(failure.message);
    }).finally(() => {
      if (!controller.signal.aborted) setLoading(false);
    });
    return () => controller.abort();
  }, [query, onCount]);

  const load = (unread, before = null) => {
    setLoading(true);
    setError('');
    setQuery({ unread, before });
  };
  const open = async (entry) => {
    onOpen(entry.donation_id);
    if (!entry.unread) return;
    try {
      const data = await relayRequest('/api/notifications/' + entry.id + '/read', { body: {} });
      onCount(data.unread_count);
      setResult((current) => current && ({
        ...current,
        notifications: current.notifications.map((item) => item.id === entry.id ? { ...item, unread: false } : item),
      }));
    } catch (failure) {
      setError(failure.message);
    }
  };
  const markAll = async () => {
    setMarkingAll(true);
    setError('');
    try {
      const data = await relayRequest('/api/notifications/read-all', { body: { through: result.latest_id } });
      onCount(data.unread_count);
      load(query.unread);
    } catch (failure) {
      setError(failure.message);
    } finally {
      setMarkingAll(false);
    }
  };
  const entries = result?.notifications.filter((entry) => !query.unread || entry.unread) ?? [];
  const unread = unreadCount ?? result?.unread_count ?? 0;

  return <section className="donations-panel notification-panel" aria-label={t('Notification inbox')}>
    <div className="notification-toolbar">
      <div className="dispatch-tabs" role="group" aria-label={t('Notification filters')}>
        <button className="button secondary" type="button" aria-pressed={!query.unread} disabled={markingAll}
          onClick={() => load(false)}>{t('All notifications')}</button>
        <button className="button secondary" type="button" aria-pressed={query.unread} disabled={markingAll}
          onClick={() => load(true)}>{t('Unread')} <span>{number(unread)}</span></button>
      </div>
      <div className="notification-toolbar">
        <button className="button secondary" type="button" disabled={loading || markingAll}
          onClick={() => load(query.unread)}>
          <RefreshCw size={16} aria-hidden="true" />{t('Refresh notifications')}
        </button>
        <button className="button secondary" type="button" disabled={loading || markingAll || !result?.latest_id || unread === 0}
          onClick={markAll}>
          <CheckCheck size={17} aria-hidden="true" />{t('Mark all as read')}
        </button>
      </div>
    </div>
    {error && <p className="error-note notification-error" role="alert">{t(error)}</p>}
    {loading && <p className="notification-state" role="status">{t('Loading notifications…')}</p>}
    {entries.length ? <ul className="notification-list">
      {entries.map((entry) => <NotificationRow key={entry.id} entry={entry} onOpen={open} disabled={loading || markingAll} />)}
    </ul> : !loading && !error && <div className="empty-state" role="status">
      <Bell size={24} aria-hidden="true" />
      <p>{t(query.unread ? 'No unread notifications.' : 'No notifications yet.')}</p>
    </div>}
    {result?.next_before !== null && result?.next_before !== undefined &&
      <div className="notification-more">
        <button className="button secondary" type="button" disabled={loading || markingAll}
          onClick={() => load(query.unread, result.next_before)}>{t('Load earlier updates')}</button>
      </div>}
  </section>;
}
