import React, { useEffect, useRef, useState } from 'react';
import { createRoot } from 'react-dom/client';
import {
  ArrowRight, ArrowUpRight, BarChart3, Bell, Boxes, CalendarDays, CircleAlert, CircleCheck,
  ClipboardList, KeyRound, LayoutGrid, Link, LogOut, Package, Plus, Search, Sprout, Truck, Users,
} from 'lucide-react';
import { demo, donationReference, relayRequest, roleNames, searchText, statuses } from './relay-data';
import { ActionForm, DonationDetails, Field, NewDonation, RelayDialog } from './RelayForms';
import DispatchBoard, { dispatchStages } from './DispatchBoard';
import DiscrepancyBoard from './DiscrepancyBoard';
import PickupBoard from './PickupBoard';
import ReportPanel from './ReportPanel';
import NotificationPanel from './NotificationPanel';
import useNotificationCount from './useNotificationCount';
import TeamBoard from './TeamBoard';
import InviteEntry from './InviteEntry';
import { LanguagePicker, RelayLocale, useLocale } from './RelayLocale';
import '../css/relay.css';

const app = document.getElementById('app');
const demoAccounts = {
  Coordinator: 'coordinator@example.test', Donor: 'donor@example.test', 'Receiving site': 'receiver@example.test',
};
const workspacePages = {
  overview: {
    label: 'Overview', icon: LayoutGrid, title: 'Donation overview',
    description: 'Follow collections and deliveries across your workspace.',
  },
  donations: {
    label: 'Donations', icon: ClipboardList, title: 'Donations',
    description: 'Find donations and open their delivery records.',
  },
  pickups: {
    label: 'Pickups', icon: CalendarDays, title: 'Pickup planner', coordinator: true,
    description: 'Check upcoming pickups and confirm dates or time windows with donors.',
  },
  dispatch: {
    label: 'Dispatch', icon: Truck, title: 'Dispatch queue', coordinator: true,
    description: 'Confirm departures and track deliveries awaiting receipt.',
  },
  discrepancies: {
    label: 'Discrepancies', icon: CircleAlert, title: 'Discrepancy queue', coordinator: true,
    description: 'Review deliveries with shortages and record what happened to the missing quantity.',
  },
  team: {
    label: 'Team', icon: Users, title: 'Team', coordinator: true,
    description: 'Manage organizations, invitations and workspace access.',
  },
  reports: {
    label: 'Reports', icon: BarChart3, title: 'Reports', coordinator: true,
    description: 'Review quantities, deliveries and open discrepancies for a selected period.',
  },
  account: { label: 'Account', icon: KeyRound, title: 'Account', description: 'Manage your sign-in details.' },
  inbox: { title: 'Notifications', description: 'Pickup, dispatch and receipt updates for your workspace.' },
};

function workspaceLocation(role) {
  const params = new URLSearchParams(window.location.search);
  const wanted = params.get('view');
  const view = Object.hasOwn(workspacePages, wanted) && (!workspacePages[wanted].coordinator || role === 'coordinator')
    ? wanted : 'overview';
  const status = params.get('status');
  if (view === 'dispatch') {
    return { view, status: Object.hasOwn(dispatchStages, status) ? status : 'ready' };
  }
  const allowedStatus = (status === 'pending' || Object.hasOwn(statuses, status))
    && (role !== 'receiver' || !['announced', 'ready'].includes(status));
  return { view, status: allowedStatus && ['overview', 'donations'].includes(view) ? status : '' };
}

function workspaceUrl(view, status = '') {
  const url = new URL(window.location.pathname, window.location.origin);
  if (view !== 'overview') url.searchParams.set('view', view);
  if (status) url.searchParams.set('status', status);
  return url;
}

function Brand() {
  return <div className="brand"><span className="brand-mark"><Sprout aria-hidden="true" size={23} /></span>Food Relay</div>;
}

function Login({ onLoggedIn, notice }) {
  const { t } = useLocale();
  const [email, setEmail] = useState('');
  const password = useRef(null);
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);

  const signIn = async (event) => {
    event.preventDefault();
    setBusy(true);
    setError('');
    try {
      await relayRequest('/login', { body: { email, password: password.current.value } });
      await onLoggedIn();
    } catch (failure) {
      setError(failure.message);
    } finally {
      setBusy(false);
    }
  };
  return (
    <main className="login-layout">
      <section className="login-brand">
        <Brand />
        <div>
          <h1>{t('Track every food donation')}</h1>
          <p>{t('Coordinate collections, handoffs and receipts across your local network.')}</p>
        </div>
        <div className="login-flow">
          <span><Package size={18} aria-hidden="true" /> {t('Collection')}</span><ArrowRight size={16} aria-hidden="true" />
          <span><Truck size={18} aria-hidden="true" /> {t('Delivery')}</span><ArrowRight size={16} aria-hidden="true" />
          <span><CircleCheck size={18} aria-hidden="true" /> {t('Receipt')}</span>
        </div>
      </section>
      <section className="login-side">
        <div className="login-panel">
          <LanguagePicker className="login-language" />
          <h2>{t('Sign in to your workspace')}</h2>
          <form onSubmit={signIn}>
            <Field label="Email"><input type="email" autoComplete="username" value={email} onChange={(event) => setEmail(event.target.value)} required /></Field>
            <Field label="Password"><input ref={password} type="password" autoComplete="current-password" required /></Field>
            {error && <p className="error-note" role="alert">{t(error)}</p>}
            {notice && !error && <p className="error-note" role="status">{t(notice)}</p>}
            <button className="button primary" type="submit" disabled={busy}>{t(busy ? 'Signing in…' : 'Sign in')}<ArrowRight size={17} aria-hidden="true" /></button>
          </form>
          {demo && <div className="demo-picker">
            <h3>{t('Demo accounts')}</h3>
            <p>{t('Choose a role and enter the demo password set during setup.')}</p>
            <div>{Object.entries(demoAccounts).map(([role, address]) => (
              <button type="button" key={role} onClick={() => { setEmail(address); password.current.focus(); }}>{t(role)}</button>
            ))}</div>
          </div>}
        </div>
      </section>
    </main>
  );
}

function WorkspaceNav({ user, network, view, navigate, onLogout }) {
  const { t } = useLocale();
  const pages = Object.entries(workspacePages).filter(([, page]) => page.label && (!page.coordinator || user.role === 'coordinator'));
  return (
    <aside className="sidebar">
      <Brand />
      <p className="network-name">{network}</p>
      <nav aria-label={t('Workspace')}>
        {pages.map(([id, { label, icon: Icon }]) => <a key={id} href={workspaceUrl(id).href}
          aria-current={view === id ? 'page' : undefined} onClick={(event) => {
            if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            navigate(id);
          }}>
          <Icon size={19} aria-hidden="true" />{t(label)}
        </a>)}
      </nav>
      <div className="sidebar-user">
        <span className="avatar" aria-hidden="true">{user.name.split(/\s+/).slice(0, 2).map((piece) => piece[0]).join('')}</span>
        <div><strong>{user.name}</strong><span>{t(roleNames[user.role])}</span></div>
        <button type="button" className="sign-out" onClick={onLogout} aria-label={t('Sign out')}><LogOut size={18} /></button>
      </div>
    </aside>
  );
}

function Status({ type }) {
  const { t } = useLocale();
  return <span className={'status status-' + type}>{t(statuses[type])}</span>;
}

function AccountPanel({ user, onPasswordChanged }) {
  const { t } = useLocale();
  return <section className="donations-panel account-panel" aria-label={t('Account')}>
    <div className="account-identity"><strong>{user.name}</strong><p>{user.email}</p></div>
    <h2>{t('Change password')}</h2>
    <p>{t('Use at least 12 characters. Changing your password signs you out of other sessions.')}</p>
    <ActionForm path="/api/account/password" text="Save password" onSaved={onPasswordChanged}>
      <Field label="Current password"><input name="current_password" type="password" autoComplete="current-password" required /></Field>
      <Field label="New password"><input name="password" type="password" autoComplete="new-password" minLength={12} maxLength={72} required /></Field>
      <Field label="Confirm new password"><input name="password_confirmation" type="password" autoComplete="new-password" minLength={12} maxLength={72} required /></Field>
    </ActionForm>
  </section>;
}

function Overview({ donations, filter, dispatchCount, overdueCount, discrepancyCount, onDispatch, onOverdue, onPickups, onDiscrepancies }) {
  const { number: formatNumber, t } = useLocale();
  const stats = [
    { label: 'Total donations', number: donations.length, icon: Boxes, key: '', tone: 'mint' },
    { label: 'Awaiting collection', number: donations.filter((d) => d.status === 'announced').length, icon: CalendarDays, key: 'announced', tone: 'blue' },
    { label: 'Awaiting receipt', number: donations.filter((d) => d.pending > 0).length, icon: CircleCheck, key: 'pending', tone: 'purple' },
    { label: 'Open discrepancies', number: discrepancyCount ?? donations.filter((d) => d.shortage > 0).length, icon: CircleAlert, key: 'shortage', tone: 'amber' },
  ];
  if (dispatchCount != null) {
    stats.splice(2, 0, { label: 'Deliveries to dispatch', number: dispatchCount, icon: Truck, key: 'dispatch', tone: 'mint' });
    stats.splice(4, 0, { label: 'Overdue receipts', number: overdueCount, icon: CircleAlert, key: 'overdue', tone: 'amber' });
  }
  const actions = { dispatch: onDispatch, overdue: onOverdue, announced: onPickups, shortage: onDiscrepancies };
  return <section aria-label={t('Donation totals')} className="metrics">
    {stats.map(({ label, number, icon: Icon, key, tone }) => <button type="button" key={label} className="metric"
      onClick={actions[key] ?? (() => filter(key))}>
      <span className={'metric-icon ' + tone}><Icon size={20} aria-hidden="true" /></span>
      <ArrowUpRight size={15} className="metric-arrow" aria-hidden="true" />
      <strong>{formatNumber(number)}</strong>
      <span>{t(label)}</span>
    </button>)}
  </section>;
}

function DonationList({ donations, status, setStatus, search, setSearch, onOpen, overview, receiver, reset }) {
  const { displayDate, number, qty, t } = useLocale();
  const [page, setPage] = useState(1);
  const terms = searchText(search).split(/\s+/);
  const matches = donations.filter((d) => {
    const description = searchText([d.product, d.donor, d.id, donationReference(d.id)].join(' '));
    const statusMatches = !status || (status === 'pending' ? d.pending > 0 : status === d.status);
    return statusMatches && terms.every((term) => description.includes(term));
  });
  const pageSize = 10;
  const pages = Math.max(1, Math.ceil(matches.length / pageSize));
  const current = Math.min(page, pages);
  return (
    <section className="donations-panel" aria-labelledby="donation-list-heading">
      <header className="list-heading">
        <div>
          <h2 id="donation-list-heading">{t(overview ? 'Recent donations' : 'All donations')}</h2>
          <p role="status">{t(
            (matches.length === 1 ? '{count} donation' : '{count} donations')
              + (matches.length !== donations.length ? ' of {total}' : ''),
            { count: number(matches.length), total: number(donations.length) },
          )}</p>
        </div>
        <div className="list-controls">
          <label className="filter-search"><Search size={17} aria-hidden="true" /><input type="search" aria-label={t('Search donations')}
            placeholder={t('Search donations')} value={search} onChange={(event) => { setPage(1); setSearch(event.target.value); }} /></label>
          <select aria-label={t('Filter by status')} value={status} onChange={(event) => { setPage(1); setStatus(event.target.value); }}>
            <option value="">{t('All statuses')}</option>
            {Object.entries(statuses).filter(([key]) => !receiver || !['announced', 'ready'].includes(key)).map(([key, label]) => (
              <option key={key} value={key}>{t(label)}</option>
            ))}
            <option value="pending">{t('Has a delivery awaiting receipt')}</option>
          </select>
        </div>
      </header>
      {matches.length ? <div className="table-wrap">
        <table role="table">
          <thead role="rowgroup"><tr role="row">
            <th scope="col">{t('Donation')}</th><th scope="col">{t('Donor')}</th><th scope="col">{t('Pickup date')}</th>
            <th scope="col">{t('Quantity')}</th><th scope="col">{t('Status')}</th><th scope="col"><span className="sr-only">{t('Open')}</span></th>
          </tr></thead>
          <tbody role="rowgroup">
            {matches.slice((current - 1) * pageSize, current * pageSize).map((d) => (
              <tr key={d.id} role="row">
                <td role="cell" data-label={t('Donation')}><button type="button" className="donation-link" onClick={() => onOpen(d.id)}>
                  <span className="product-icon"><Package size={18} aria-hidden="true" /></span>
                  <span><strong>{d.product}</strong><small>{donationReference(d.id)}</small></span>
                </button></td>
                <td role="cell" data-label={t('Donor')}>{d.donor}</td>
                <td role="cell" data-label={t('Pickup date')}>{displayDate(d.pickup_date)}</td>
                <td role="cell" data-label={t('Quantity')}>{qty(receiver ? d.assigned : d.collected_quantity ?? d.offered_quantity, d.unit)}</td>
                <td role="cell" data-label={t('Status')}><Status type={d.status} /></td>
                <td role="cell" className="table-action"><button type="button" className="icon-button" onClick={() => onOpen(d.id)} aria-label={t('Open {product}', { product: d.product })}><ArrowRight size={18} /></button></td>
              </tr>
            ))}
          </tbody>
        </table>
      </div> : <div className="empty-state">
        <Package size={25} aria-hidden="true" />
        <p>{t(donations.length ? 'No donations match these filters.' : 'No donations are visible to your account yet.')}</p>
        {donations.length > 0 && <button type="button" className="button secondary" onClick={() => { setPage(1); reset(); }}>{t('Clear filters')}</button>}
      </div>}
      {pages > 1 && <div className="pagination">
        <button type="button" className="button secondary" onClick={() => setPage(current - 1)} disabled={current <= 1}>{t('Previous')}</button>
        <span>{t('Page {current} of {pages}', { current: number(current), pages: number(pages) })}</span>
        <button type="button" className="button secondary" onClick={() => setPage(current + 1)} disabled={current >= pages}>{t('Next')}</button>
      </div>}
    </section>
  );
}

function selectedDonationId() {
  const value = new URLSearchParams(window.location.search).get('donation');
  const id = Number(value);
  return /^[1-9]\d*$/.test(value ?? '') && Number.isSafeInteger(id) ? id : null;
}

function CopyDonationLink({ id }) {
  const { t } = useLocale();
  const [result, setResult] = useState('');
  const url = new URL(window.location.pathname, window.location.origin);
  url.searchParams.set('donation', id);
  const copy = async () => {
    try {
      await navigator.clipboard.writeText(url.href);
      setResult('copied');
    } catch {
      setResult('manual');
    }
  };

  return <div className="donation-share">
    <button type="button" className="button secondary" onClick={copy}>
      <Link size={16} aria-hidden="true" />{t('Copy donation link')}
    </button>
    {result === 'copied' && <span role="status">{t('Link copied.')}</span>}
    {result === 'manual' && <Field label="Donation link">
      <input readOnly value={url.href} onFocus={(event) => event.target.select()} />
    </Field>}
  </div>;
}

function Workspace({ data, refresh, onLogout }) {
  const { t, number } = useLocale();
  const {
    user, network, partners, donations, dispatches, discrepancies, pickups,
    pickup_today: pickupToday, pickup_timezone: pickupTimezone,
    receipt_window_hours: receiptWindowHours,
  } = data;
  const [{ view, status }, setLocation] = useState(() => workspaceLocation(user.role));
  const [search, setSearch] = useState('');
  const [selectedId, setSelectedId] = useState(selectedDonationId);
  const [detail, setDetail] = useState(null);
  const [detailError, setDetailError] = useState('');
  const [newDonation, setNewDonation] = useState(false);
  const [message, setMessage] = useState('');
  const [detailRevision, reviseDetail] = useState(0);
  const [inboxRevision, reviseInbox] = useState(0);
  const { count: unread, apply: applyUnread } = useNotificationCount();
  const coordinator = user.role === 'coordinator';
  const { title, description } = workspacePages[view];

  useEffect(() => {
    const sync = () => {
      const next = workspaceLocation(user.role);
      setLocation(next);
      if (next.view !== view) {
        setSearch('');
        setMessage('');
      }
      const id = selectedDonationId();
      if (id === selectedId) return;
      setDetail(null);
      setDetailError('');
      setSelectedId(id);
    };
    window.addEventListener('popstate', sync);
    return () => window.removeEventListener('popstate', sync);
  }, [selectedId, user.role, view]);

  useEffect(() => {
    if (!selectedId) return;
    const controller = new AbortController();
    relayRequest('/api/donations/' + selectedId, { signal: controller.signal }).then((record) => {
      if (!controller.signal.aborted) setDetail(record);
    }).catch((failure) => { if (!controller.signal.aborted) setDetailError(failure.message); });
    return () => controller.abort();
  }, [selectedId, detailRevision]);

  const setStatus = (nextStatus) => {
    const url = new URL(window.location.href);
    if (nextStatus) url.searchParams.set('status', nextStatus);
    else url.searchParams.delete('status');
    window.history.replaceState(window.history.state, '', url);
    setLocation({ view, status: nextStatus });
  };
  const reset = () => { setStatus(''); setSearch(''); };
  const navigate = (target, nextStatus = '') => {
    if (target === 'inbox' && view === 'inbox') reviseInbox((value) => value + 1);
    const url = workspaceUrl(target, nextStatus);
    if (url.href !== window.location.href) window.history.pushState(null, '', url);
    setLocation({ view: target, status: nextStatus });
    setMessage('');
    setSearch('');
  };
  const open = (id) => {
    const url = new URL(window.location.href);
    url.searchParams.set('donation', id);
    window.history.pushState({ foodRelayDonation: id }, '', url);
    setDetail(null);
    setDetailError('');
    setSelectedId(id);
  };
  const close = () => {
    if (window.history.state?.foodRelayDonation === selectedId) {
      window.history.back();
      return;
    }
    const url = new URL(window.location.href);
    url.searchParams.delete('donation');
    window.history.replaceState(window.history.state, '', url);
    setSelectedId(null);
    setDetail(null);
    setDetailError('');
  };
  const reload = async () => {
    setDetailError('');
    reviseDetail((value) => value + 1);
    try {
      await refresh();
      setMessage('Donation record updated.');
    } catch {
      setMessage('Saved. Refresh the page to see the updated list.');
    }
  };
  const announce = async ({ id }) => {
    setNewDonation(false);
    reset();
    try {
      await refresh();
      open(id);
      setMessage('Donation announced.');
    } catch {
      setMessage('Donation announced. Refresh the page to see it.');
    }
  };
  const signOut = async () => {
    try { await onLogout(); } catch (failure) { setMessage(failure.message); }
  };

  return (
    <div className="workspace">
      <WorkspaceNav user={user} network={network} view={view} navigate={navigate} onLogout={signOut} />
      <main className="workspace-content" id="workspace-main">
        <div className="content-bar">
          <span>{user.organization}</span>
          <div className="content-tools">
            {demo && <span className="demo-indicator">{t('Fictional demo data')}</span>}
            <button type="button" className="button secondary notification-trigger"
              aria-label={t('Notifications')} aria-current={view === 'inbox' ? 'page' : undefined}
              aria-describedby={unread > 0 ? 'workspace-unread' : undefined} onClick={() => navigate('inbox')}>
              <Bell size={17} aria-hidden="true" /><span>{t('Notifications')}</span>
              {unread > 0 && <>
                <span className="notification-badge" aria-hidden="true">{unread > 99 ? '99+' : number(unread)}</span>
                <span id="workspace-unread" className="sr-only">{t('{count} unread', { count: number(unread) })}</span>
              </>}
            </button>
            <LanguagePicker />
          </div>
        </div>
        <div className="content-body">
          <header className="page-heading">
            <div>
              <h1>{t(title)}</h1>
              <p>{t(description)}</p>
            </div>
            {(view === 'overview' || view === 'donations') && user.role !== 'receiver' &&
              <button type="button" className="button primary" onClick={() => setNewDonation(true)}><Plus size={19} aria-hidden="true" /> {t('New donation')}</button>}
          </header>
          {message && <div className="workspace-message" role="status">{t(message)}</div>}
          {view === 'inbox' ? <NotificationPanel key={inboxRevision} unreadCount={unread} onCount={applyUnread} onOpen={open} />
          : view === 'reports' ? <ReportPanel /> : view === 'team' ? (
            <TeamBoard onPartnersChanged={refresh} />
          ) : view === 'pickups' ? (
            <PickupBoard pickups={pickups} timezone={pickupTimezone} onOpen={open} onRefresh={refresh} />
          ) : view === 'dispatch' ? (
            <DispatchBoard deliveries={dispatches} stage={status || 'ready'} setStage={setStatus}
              receiptWindowHours={receiptWindowHours} onOpen={open} onSaved={reload} onRefresh={refresh} />
          ) : view === 'discrepancies' ? (
            <DiscrepancyBoard deliveries={discrepancies} onOpen={open} onResolved={reload} onRefresh={refresh} />
          ) : view === 'account' ? (
            <AccountPanel user={user} onPasswordChanged={() => setMessage('Password updated.')} />
          ) : <>
            {view === 'overview' && <Overview donations={donations}
              filter={(value) => navigate('donations', value)}
              dispatchCount={coordinator ? dispatches.filter((delivery) => delivery.awaiting_dispatch).length : null}
              overdueCount={coordinator ? dispatches.filter((delivery) => delivery.receipt_overdue).length : null}
              discrepancyCount={coordinator ? discrepancies.length : null}
              onDispatch={() => navigate('dispatch')} onPickups={coordinator ? () => navigate('pickups') : undefined}
              onOverdue={() => navigate('dispatch', 'overdue')}
              onDiscrepancies={coordinator ? () => navigate('discrepancies') : undefined} />}
            <DonationList key={view} donations={donations} status={status} setStatus={setStatus} search={search}
              setSearch={setSearch} onOpen={open} overview={view === 'overview'} receiver={user.role === 'receiver'} reset={reset} />
          </>}
        </div>
      </main>
      {newDonation && <RelayDialog title={t('Announce a donation')} onClose={() => setNewDonation(false)}>
        <div className="dialog-body">
          <NewDonation partners={partners} coordinator={coordinator} onSaved={announce} />
        </div>
      </RelayDialog>}
      {selectedId && <RelayDialog title={detail?.product || t('Donation details')} onClose={close}>
        <div className="dialog-body">
          {detailError && <div className="error-note" role="alert">{t(detailError)}
            <button type="button" className="button secondary" onClick={() => { setDetailError(''); reviseDetail((value) => value + 1); }}>{t('Try again')}</button>
          </div>}
          {detail ? <>
            <CopyDonationLink key={detail.id} id={detail.id} />
            <DonationDetails donation={detail} role={user.role} partners={partners}
              pickupToday={pickupToday} pickupTimezone={pickupTimezone} receiptWindowHours={receiptWindowHours} onSaved={reload} />
          </> : !detailError && <p role="status">{t('Loading donation…')}</p>}
        </div>
      </RelayDialog>}
    </div>
  );
}

function App() {
  const { t } = useLocale();
  const [data, setData] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [inviteToken, setInviteToken] = useState(() => new URLSearchParams(window.location.hash.slice(1)).get('invite'));
  const requestVersion = useRef(0);
  const refresh = async () => {
    const version = ++requestVersion.current;
    const workspace = await relayRequest('/api/workspace');
    if (version === requestVersion.current) setData(workspace);
    return workspace;
  };
  const boot = async () => {
    setLoading(true);
    setError('');
    try { await refresh(); } catch (failure) {
      if (failure.status !== 401) setError(failure.message);
    } finally { setLoading(false); }
  };
  useEffect(() => { boot(); }, []);
  useEffect(() => {
    const clearAccess = () => {
      requestVersion.current += 1;
      setData(null);
      setNotice('Workspace access changed. Sign in again.');
    };
    window.addEventListener('relay-access-changed', clearAccess);
    return () => window.removeEventListener('relay-access-changed', clearAccess);
  }, []);

  const dismissInvite = () => {
    const url = new URL(window.location.href);
    url.hash = '';
    window.history.replaceState(window.history.state, '', url);
    setInviteToken(null);
  };
  const logout = async () => {
    await relayRequest('/logout', { body: {} });
    requestVersion.current += 1;
    setData(null);
    setNotice('');
  };
  const signedIn = async () => {
    await refresh();
    setNotice('');
  };

  if (loading || error) return <main className="app-state">
    <Brand />
    {loading ? <p role="status">{t('Opening workspace…')}</p> : <div role="alert"><p>{t(error)}</p>
      <button type="button" className="button primary" onClick={boot}>{t('Try again')}</button></div>}
  </main>;

  if (inviteToken !== null) return <InviteEntry brand={<Brand />} token={inviteToken} signedIn={Boolean(data)}
    onLogout={logout} onBack={dismissInvite} onAccepted={async () => { dismissInvite(); await boot(); }} />;
  if (!data) return <Login onLoggedIn={signedIn} notice={notice} />;
  return <Workspace data={data} refresh={refresh} onLogout={logout} />;
}

createRoot(app).render(<RelayLocale><App /></RelayLocale>);
