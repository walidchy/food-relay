import React, { useCallback, useEffect, useId, useRef, useState } from 'react';
import { createRoot } from 'react-dom/client';
import {
  ArrowRight, Bell, Building2, CalendarDays, ChartColumnIncreasing, ClipboardList, CircleAlert, CircleCheck,
  LayoutDashboard, Link, LogOut, Menu, Package, PackageOpen, Plus, RefreshCw, Settings2, Truck, UsersRound, X,
} from 'lucide-react';
import { demo, relayRequest, roleNames, statuses } from './relay-data';
import { ActionForm, DonationDetails, Field, NewDonation, RelayDialog } from './RelayForms';
import DispatchBoard, { dispatchStages } from './DispatchBoard';
import DiscrepancyBoard from './DiscrepancyBoard';
import Handover from './Handover';
import PickupBoard from './PickupBoard';
import ReportPanel from './ReportPanel';
import NotificationPanel from './NotificationPanel';
import OperationsOverview, { OverviewHeading, OverviewStreet } from './OperationsOverview';
import DonationList from './DonationList';
import useNotificationCount from './useNotificationCount';
import TeamBoard from './TeamBoard';
import InviteEntry from './InviteEntry';
import Brand, { Mark } from './Brand';
import { Place, StreetScene } from './Street';
import { LanguagePicker, RelayLocale, useLocale } from './RelayLocale';
import '@fontsource-variable/bricolage-grotesque/wght.css';
import '@fontsource-variable/instrument-sans/wght.css';
import '../css/relay.css';

const app = document.getElementById('app');
const demoAccounts = {
  Coordinator: 'coordinator@example.test', Donor: 'donor@example.test', 'Receiving site': 'receiver@example.test',
};
const workspacePages = {
  overview: {
    label: 'Overview', icon: LayoutDashboard, title: 'Donation overview',
    description: 'Follow collections and deliveries across your workspace.',
  },
  handover: {
    label: 'Handover', title: 'Shift handover', icon: ClipboardList, coordinator: true,
    description: 'Review open work and print a brief for the next shift.',
  },
  donations: {
    label: 'Donations', icon: PackageOpen, title: 'Donations',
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
    label: 'Team', icon: UsersRound, title: 'Team', coordinator: true,
    description: 'Manage organizations, invitations and workspace access.',
  },
  reports: {
    label: 'Reports', icon: ChartColumnIncreasing, title: 'Reports', coordinator: true,
    description: 'Review quantities, deliveries and open discrepancies for a selected period.',
  },
  account: { label: 'Account', icon: Settings2, title: 'Account', description: 'Manage your sign-in details.' },
  inbox: { title: 'Notifications', description: 'Pickup, dispatch and receipt updates for your workspace.' },
};

const sidebarGroups = [
  { label: 'Operations', pages: ['overview', 'handover', 'donations', 'pickups', 'dispatch', 'discrepancies'] },
  { label: 'Management', pages: ['reports', 'team', 'account'] },
];

function workspaceLocation(role) {
  const params = new URLSearchParams(window.location.search);
  const wanted = params.get('view');
  const view = Object.hasOwn(workspacePages, wanted) && (!workspacePages[wanted].coordinator || role === 'coordinator')
    ? wanted : 'overview';
  const status = params.get('status');
  if (view === 'handover') {
    return { view, status: ['urgent', 'transport', 'waiting'].includes(status) ? status : '' };
  }
  if (view === 'dispatch') {
    return { view, status: Object.hasOwn(dispatchStages, status) ? status : 'ready' };
  }
  if (view === 'pickups') {
    return { view, status: ['today', 'upcoming', 'overdue'].includes(status) ? status : '' };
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
      <StreetScene className="login-brand">
        <Brand />
        <div className="login-words">
          <h1>{t('Track every food donation')}</h1>
          <p>{t('Coordinate collections, handoffs and receipts across your local network.')}</p>
        </div>
        <ol className="login-flow">
          <li><Place name="stall" /><span><Package size={18} aria-hidden="true" /> {t('Collection')}</span></li>
          <li><Place name="van" moving /><span><Truck size={18} aria-hidden="true" /> {t('Delivery')}</span></li>
          <li><Place name="kitchen" /><span><CircleCheck size={18} aria-hidden="true" /> {t('Receipt')}</span></li>
        </ol>
      </StreetScene>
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

function WorkspaceNav({ user, network, view, navigate, onLogout, counts }) {
  const { t, number } = useLocale();
  const [menuOpen, setMenuOpen] = useState(false);
  const sidebar = useRef(null);
  const toggle = useRef(null);
  const panelId = useId();
  const coordinator = user.role === 'coordinator';
  const closeMenu = () => {
    setMenuOpen(false);
    toggle.current?.focus();
  };
  useEffect(() => {
    if (!menuOpen) return;
    const dismiss = (event) => {
      if (!sidebar.current?.contains(event.target)) setMenuOpen(false);
    };
    document.addEventListener('pointerdown', dismiss);
    document.addEventListener('focusin', dismiss);
    return () => {
      document.removeEventListener('pointerdown', dismiss);
      document.removeEventListener('focusin', dismiss);
    };
  }, [menuOpen]);

  return (
    <aside className="sidebar" ref={sidebar} data-menu-open={menuOpen} onKeyDown={(event) => {
      if (event.key === 'Escape' && menuOpen) closeMenu();
    }}>
      <div className="sidebar-heading">
        <Brand />
        <button type="button" ref={toggle} className="sidebar-toggle" aria-label={t('Workspace menu')}
          aria-expanded={menuOpen} aria-controls={panelId} onClick={() => setMenuOpen(!menuOpen)}>
          {menuOpen ? <X size={20} aria-hidden="true" /> : <Menu size={20} aria-hidden="true" />}
        </button>
      </div>
      <div className="sidebar-panel" id={panelId}>
        <div className="sidebar-network"><Building2 size={18} aria-hidden="true" /><p>{network}</p></div>
        <nav aria-label={t('Workspace')}>
          {sidebarGroups.map(({ label, pages }) => <div className="sidebar-group" key={label}>
            {coordinator && <p className="sidebar-group-label">{t(label)}</p>}
            {pages.filter(id => coordinator || !workspacePages[id].coordinator).map(id => {
              const { label, icon: Icon } = workspacePages[id];
              const queue = counts?.[id];
              const description = queue?.count ? panelId + '-' + id : undefined;
              return <a key={id} href={workspaceUrl(id).href} aria-describedby={description} aria-current={view === id ? 'page' : undefined} onClick={(event) => {
                if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
                event.preventDefault();
                if (menuOpen) closeMenu();
                navigate(id);
              }}>
                <Icon size={19} strokeWidth={1.85} aria-hidden="true" />{t(label)}
                {description && <>
                  <span className="sidebar-count" aria-hidden="true" title={t(queue.label)}>
                    {queue.count > 99 ? '99+' : number(queue.count)}
                  </span>
                  <span className="sr-only" id={description} aria-hidden="true">{t(queue.label)} {number(queue.count)}</span>
                </>}
              </a>;
            })}
          </div>)}
        </nav>
        <div className="sidebar-user">
          <span className="avatar" aria-hidden="true">{user.name.trim().split(/\s+/).slice(0, 2).map((piece) => piece[0]).join('')}</span>
          <div><strong>{user.name}</strong><span>{t(roleNames[user.role])}</span></div>
          <button type="button" className="sign-out" onClick={onLogout} aria-label={t('Sign out')} title={t('Sign out')}>
            <LogOut size={18} aria-hidden="true" />
          </button>
        </div>
      </div>
    </aside>
  );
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

function selectedDonationId() {
  const value = new URLSearchParams(window.location.search).get('donation');
  const id = Number(value);
  return /^[1-9]\d*$/.test(value ?? '') && Number.isSafeInteger(id) ? id : null;
}

function DonationRecordTools({ id, onRefresh }) {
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
    <button type="button" className="button secondary" onClick={onRefresh}>
      <RefreshCw size={16} aria-hidden="true" />{t('Refresh record')}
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
    user, network, partners, dispatches, discrepancies, pickups,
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
  const counts = user.role === 'coordinator' ? {
    pickups: { count: pickups.length, label: 'Awaiting collection' },
    dispatch: { count: dispatches.filter(item => item.awaiting_dispatch).length, label: 'Deliveries to dispatch' },
    discrepancies: { count: discrepancies.length, label: 'Open discrepancies' },
  } : null;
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
    if (target !== view) window.scrollTo(0, 0);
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
  const refreshDetail = () => {
    setDetail(null);
    setDetailError('');
    reviseDetail((value) => value + 1);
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
      <WorkspaceNav counts={counts} user={user} network={network} view={view} navigate={navigate} onLogout={signOut} />
      <main className="workspace-content" id="workspace-main">
        <div className="content-bar">
          <div className="workspace-identity"><span>{user.organization}</span>
            {demo && <span className="demo-indicator">{t('Fictional demo data')}</span>}
          </div>
          <div className="content-tools">
            <button type="button" className="button secondary notification-trigger"
              aria-label={t('Notifications')} aria-current={view === 'inbox' ? 'page' : undefined}
              aria-describedby={unread > 0 ? 'workspace-unread' : undefined} onClick={() => navigate('inbox')}>
              <Bell size={17} aria-hidden="true" /><span className="notification-label">{t('Notifications')}</span>
              {unread > 0 && <>
                <span className="notification-badge" aria-hidden="true">{unread > 99 ? '99+' : number(unread)}</span>
                <span id="workspace-unread" className="sr-only">{t('{count} unread', { count: number(unread) })}</span>
              </>}
            </button>
            <LanguagePicker />
          </div>
        </div>
        <div className="content-body">
          {view === 'overview' ? <OverviewHeading title={title} description={description} date={pickupToday} onRefresh={refresh}
            total={data.dashboard.donations} onTotal={() => navigate('donations')}
            onCreate={user.role === 'receiver' ? null : () => setNewDonation(true)}>
            <OverviewStreet data={data} counts={counts} navigate={navigate} onOpen={open} />
          </OverviewHeading> : <header className="page-heading">
            <div>
              <h1>{t(title)}</h1>
              <p>{t(description)}</p>
            </div>
            {view === 'donations' && user.role !== 'receiver' &&
              <button type="button" className="button primary" onClick={() => setNewDonation(true)}><Plus size={19} aria-hidden="true" /> {t('New donation')}</button>}
          </header>}
          {message && <div className="workspace-message" role="status">{t(message)}</div>}
          {view === 'inbox' ? <NotificationPanel key={inboxRevision} unreadCount={unread} onCount={applyUnread} onOpen={open} />
          : view === 'handover' ? <Handover data={data} stage={status} setStage={setStatus} onOpen={open} onRefresh={refresh} />
          : view === 'reports' ? <ReportPanel /> : view === 'team' ? (
            <TeamBoard onPartnersChanged={refresh} />
          ) : view === 'pickups' ? (
            <PickupBoard pickups={pickups} timezone={pickupTimezone} stage={status || 'all'} setStage={(value) => setStatus(value === 'all' ? '' : value)}
              onOpen={open} onRefresh={refresh} />
          ) : view === 'dispatch' ? (
            <DispatchBoard deliveries={dispatches} stage={status || 'ready'} setStage={setStatus}
              receiptWindowHours={receiptWindowHours} onOpen={open} onSaved={reload} onRefresh={refresh} />
          ) : view === 'discrepancies' ? (
            <DiscrepancyBoard deliveries={discrepancies} onOpen={open} onResolved={reload} onRefresh={refresh} />
          ) : view === 'account' ? (
            <AccountPanel user={user} onPasswordChanged={() => setMessage('Password updated.')} />
          ) : <>
            {view === 'overview' && coordinator && <OperationsOverview counts={counts} data={data} navigate={navigate} onOpen={open} />}
            <DonationList workspace={data} status={status} setStatus={setStatus} search={search}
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
            <button type="button" className="button secondary" onClick={refreshDetail}>{t('Try again')}</button>
          </div>}
          {detail ? <DonationDetails donation={detail} role={user.role} partners={partners}
            toolbar={<DonationRecordTools key={detail.id} id={detail.id} onRefresh={refreshDetail} />} pickupToday={pickupToday}
            pickupTimezone={pickupTimezone} receiptWindowHours={receiptWindowHours} onSaved={reload} />
            : !detailError && <div className="detail-loading" role="status">
              <p>{t('Loading donation…')}</p><div className="relay-state-progress" aria-hidden="true" />
            </div>}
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
  const hasWorkspace = useRef(false);
  const refresh = useCallback(async (signal) => {
    const version = ++requestVersion.current;
    const workspace = await relayRequest('/api/workspace?summary=1', { signal });
    if (version === requestVersion.current && !signal?.aborted) {
      hasWorkspace.current = true;
      setData(workspace);
    }
    return workspace;
  }, []);
  const loadWorkspace = useCallback(async (signal) => {
    try { await refresh(signal); } catch (failure) {
      if (!signal?.aborted && failure.status !== 401) setError(failure.message);
    } finally {
      if (!signal?.aborted) setLoading(false);
    }
  }, [refresh]);
  const boot = useCallback(() => {
    setLoading(true);
    setError('');
    return loadWorkspace();
  }, [loadWorkspace]);
  useEffect(() => {
    const controller = new AbortController();
    const clearAccess = () => {
      requestVersion.current += 1;
      setData(null);
      if (hasWorkspace.current) setNotice('Workspace access changed. Sign in again.');
      hasWorkspace.current = false;
    };
    const recheckHistory = (event) => { if (event.persisted) boot(); };
    window.addEventListener('relay-access-changed', clearAccess);
    window.addEventListener('pageshow', recheckHistory);
    const initial = window.setTimeout(() => loadWorkspace(controller.signal), 0);
    return () => {
      window.clearTimeout(initial);
      controller.abort();
      window.removeEventListener('relay-access-changed', clearAccess);
      window.removeEventListener('pageshow', recheckHistory);
    };
  }, [boot, loadWorkspace]);

  const dismissInvite = () => {
    const url = new URL(window.location.href);
    url.hash = '';
    window.history.replaceState(window.history.state, '', url);
    setInviteToken(null);
  };
  const logout = async () => {
    await relayRequest('/logout', { body: {} });
    requestVersion.current += 1;
    hasWorkspace.current = false;
    setData(null);
    setNotice('');
  };
  const signedIn = async () => {
    await refresh();
    setNotice('');
  };

  if (loading || error) return <main className="relay-state">
    <div className="relay-state-card">
      <p className="relay-state-brand"><Mark size={34} />Food Relay</p>
      {loading ? <>
        <h1><span role="status">{t('Opening workspace…')}</span></h1>
        <div className="relay-state-progress" aria-hidden="true" />
      </> : <>
        <h1>{t('Workspace unavailable')}</h1>
        <p className="relay-state-copy" role="alert">{t(error)}</p>
        <button type="button" className="relay-state-action" onClick={boot}>{t('Try again')}</button>
      </>}
    </div>
  </main>;

  if (inviteToken !== null) return <InviteEntry brand={<Brand />} token={inviteToken} signedIn={Boolean(data)}
    onLogout={logout} onBack={dismissInvite} onAccepted={async () => { dismissInvite(); await boot(); }} />;
  if (!data) return <Login onLoggedIn={signedIn} notice={notice} />;
  return <Workspace key={data.user.email} data={data} refresh={refresh} onLogout={logout} />;
}

createRoot(app).render(<RelayLocale><App /></RelayLocale>);
