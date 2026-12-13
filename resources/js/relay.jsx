import React, { useEffect, useRef, useState } from 'react';
import { createRoot } from 'react-dom/client';
import {
  ArrowDownToLine, ArrowRight, ArrowUpRight, Boxes, CalendarDays, CircleAlert, CircleCheck,
  ClipboardList, LayoutGrid, LogOut, Package, Plus, Search, Sprout, Truck,
} from 'lucide-react';
import { displayDate, demo, qty, relayRequest, searchText, statuses } from './relay-data';
import { DonationDetails, Field, NewDonation, RelayDialog } from './RelayForms';
import '../css/relay.css';

const app = document.getElementById('app');
const roleNames = { coordinator: 'Coordinator', donor: 'Donor', receiver: 'Receiving site' };
const demoAccounts = {
  Coordinator: 'coordinator@example.test', Donor: 'donor@example.test', 'Receiving site': 'receiver@example.test',
};

function Brand() {
  return <div className="brand"><span className="brand-mark"><Sprout aria-hidden="true" size={23} /></span>Food Relay</div>;
}

function Login({ onLoggedIn }) {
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
          <h1>Track every food donation</h1>
          <p>Coordinate collections, handoffs and receipts across your local network.</p>
        </div>
        <div className="login-flow">
          <span><Package size={18} aria-hidden="true" /> Collection</span><ArrowRight size={16} aria-hidden="true" />
          <span><Truck size={18} aria-hidden="true" /> Delivery</span><ArrowRight size={16} aria-hidden="true" />
          <span><CircleCheck size={18} aria-hidden="true" /> Receipt</span>
        </div>
      </section>
      <section className="login-side">
        <div className="login-panel">
          <h2>Sign in to your workspace</h2>
          <form onSubmit={signIn}>
            <Field label="Email"><input type="email" autoComplete="username" value={email} onChange={(event) => setEmail(event.target.value)} required /></Field>
            <Field label="Password"><input ref={password} type="password" autoComplete="current-password" required /></Field>
            {error && <p className="error-note" role="alert">{error}</p>}
            <button className="button primary" type="submit" disabled={busy}>{busy ? 'Signing in…' : 'Sign in'}<ArrowRight size={17} aria-hidden="true" /></button>
          </form>
          {demo && <div className="demo-picker">
            <h3>Demo accounts</h3>
            <p>Choose a role and enter the demo password set during setup.</p>
            <div>{Object.entries(demoAccounts).map(([role, address]) => (
              <button type="button" key={role} onClick={() => { setEmail(address); password.current.focus(); }}>{role}</button>
            ))}</div>
          </div>}
        </div>
      </section>
    </main>
  );
}

function WorkspaceNav({ user, network, view, navigate, onLogout }) {
  const pages = [
    ['overview', 'Overview', LayoutGrid],
    ['donations', 'Donations', ClipboardList],
    ...(user.role === 'coordinator' ? [['reports', 'Export', ArrowDownToLine]] : []),
  ];
  return (
    <aside className="sidebar">
      <Brand />
      <p className="network-name">{network}</p>
      <nav aria-label="Workspace">
        {pages.map(([id, label, Icon]) => <button type="button" key={id}
          aria-current={view === id ? 'page' : undefined} onClick={() => navigate(id)}>
          <Icon size={19} aria-hidden="true" />{label}
        </button>)}
      </nav>
      <div className="sidebar-user">
        <span className="avatar" aria-hidden="true">{user.name.split(/\s+/).slice(0, 2).map((piece) => piece[0]).join('')}</span>
        <div><strong>{user.name}</strong><span>{roleNames[user.role]}</span></div>
        <button type="button" className="sign-out" onClick={onLogout} aria-label="Sign out"><LogOut size={18} /></button>
      </div>
    </aside>
  );
}

function Status({ type }) {
  return <span className={'status status-' + type}>{statuses[type]}</span>;
}

function Overview({ donations, filter }) {
  const stats = [
    { label: 'Total donations', number: donations.length, icon: Boxes, key: '', tone: 'mint' },
    { label: 'Awaiting collection', number: donations.filter((d) => d.status === 'announced').length, icon: CalendarDays, key: 'announced', tone: 'blue' },
    { label: 'Awaiting receipt', number: donations.filter((d) => d.pending > 0).length, icon: Truck, key: 'pending', tone: 'purple' },
    { label: 'Open discrepancies', number: donations.filter((d) => d.shortage > 0).length, icon: CircleAlert, key: 'shortage', tone: 'amber' },
  ];
  return <section aria-label="Donation totals" className="metrics">
    {stats.map(({ label, number, icon: Icon, key, tone }) => <button type="button" key={label} className="metric" onClick={() => filter(key)}>
      <span className={'metric-icon ' + tone}><Icon size={20} aria-hidden="true" /></span>
      <ArrowUpRight size={15} className="metric-arrow" aria-hidden="true" />
      <strong>{number}</strong>
      <span>{label}</span>
    </button>)}
  </section>;
}

function DonationList({ donations, status, setStatus, search, setSearch, onOpen, overview, receiver, reset }) {
  const [page, setPage] = useState(1);
  const matches = donations.filter((d) => {
    const description = searchText([d.product, d.donor, d.id].join(' '));
    const statusMatches = !status || (status === 'pending' ? d.pending > 0 : status === d.status);
    return statusMatches && searchText(search).split(/\s+/).every((term) => description.includes(term));
  });
  const pageSize = 10;
  const pages = Math.max(1, Math.ceil(matches.length / pageSize));
  const current = Math.min(page, pages);
  return (
    <section className="donations-panel" aria-labelledby="donation-list-heading">
      <header className="list-heading">
        <div>
          <h2 id="donation-list-heading">{overview ? 'Recent donations' : 'All donations'}</h2>
          <p role="status">{matches.length} {matches.length === 1 ? 'donation' : 'donations'}{matches.length !== donations.length ? ' of ' + donations.length : ''}</p>
        </div>
        <div className="list-controls">
          <label className="filter-search"><Search size={17} aria-hidden="true" /><input type="search" aria-label="Search donations"
            placeholder="Search donations" value={search} onChange={(event) => { setPage(1); setSearch(event.target.value); }} /></label>
          <select aria-label="Filter by status" value={status} onChange={(event) => { setPage(1); setStatus(event.target.value); }}>
            <option value="">All statuses</option>
            {Object.entries(statuses).filter(([key]) => !receiver || !['announced', 'ready'].includes(key)).map(([key, label]) => (
              <option key={key} value={key}>{label}</option>
            ))}
            <option value="pending">Has a delivery awaiting receipt</option>
          </select>
        </div>
      </header>
      {matches.length ? <div className="table-wrap">
        <table role="table">
          <thead role="rowgroup"><tr role="row">
            <th scope="col">Donation</th><th scope="col">Donor</th><th scope="col">Pickup date</th>
            <th scope="col">Quantity</th><th scope="col">Status</th><th scope="col"><span className="sr-only">Open</span></th>
          </tr></thead>
          <tbody role="rowgroup">
            {matches.slice((current - 1) * pageSize, current * pageSize).map((d) => (
              <tr key={d.id} role="row">
                <td role="cell" data-label="Donation"><button type="button" className="donation-link" onClick={() => onOpen(d)}>
                  <span className="product-icon"><Package size={18} aria-hidden="true" /></span>
                  <span><strong>{d.product}</strong><small>FR-{String(d.id).padStart(4, '0')}</small></span>
                </button></td>
                <td role="cell" data-label="Donor">{d.donor}</td>
                <td role="cell" data-label="Pickup date">{displayDate(d.pickup_date)}</td>
                <td role="cell" data-label="Quantity">{qty(receiver ? d.assigned : d.collected_quantity ?? d.offered_quantity, d.unit)}</td>
                <td role="cell" data-label="Status"><Status type={d.status} /></td>
                <td role="cell" className="table-action"><button type="button" className="icon-button" onClick={() => onOpen(d)} aria-label={'Open ' + d.product}><ArrowRight size={18} /></button></td>
              </tr>
            ))}
          </tbody>
        </table>
      </div> : <div className="empty-state">
        <Package size={25} aria-hidden="true" />
        <p>{donations.length ? 'No donations match these filters.' : 'No donations are visible to your account yet.'}</p>
        {donations.length > 0 && <button type="button" className="button secondary" onClick={() => { setPage(1); reset(); }}>Clear filters</button>}
      </div>}
      {pages > 1 && <div className="pagination">
        <button type="button" className="button secondary" onClick={() => setPage(current - 1)} disabled={current <= 1}>Previous</button>
        <span>Page {current} of {pages}</span>
        <button type="button" className="button secondary" onClick={() => setPage(current + 1)} disabled={current >= pages}>Next</button>
      </div>}
    </section>
  );
}

function ExportPanel() {
  const [from, setFrom] = useState('');
  return (
    <section className="donations-panel export-panel">
      <h2>Download donation records</h2>
      <p>Export quantities, receipt counts and unresolved discrepancies. You can limit the export by pickup date.</p>
      <form action="/api/donations/export" method="get">
        <div className="form-pair">
          <Field label="From"><input type="date" name="from" value={from} onChange={(event) => setFrom(event.target.value)} /></Field>
          <Field label="To"><input type="date" name="to" min={from || undefined} /></Field>
        </div>
        <button type="submit" className="button primary"><ArrowDownToLine size={17} aria-hidden="true" /> Download CSV</button>
      </form>
    </section>
  );
}

function Workspace({ data, refresh, onLogout }) {
  const { user, network, partners, donations } = data;
  const [view, setView] = useState('overview');
  const [status, setStatus] = useState('');
  const [search, setSearch] = useState('');
  const [selected, setSelected] = useState(null);
  const [detail, setDetail] = useState(null);
  const [detailError, setDetailError] = useState('');
  const [newDonation, setNewDonation] = useState(false);
  const [message, setMessage] = useState('');
  const [detailRevision, reviseDetail] = useState(0);
  const coordinator = user.role === 'coordinator';

  useEffect(() => {
    if (!selected) return;
    const controller = new AbortController();
    relayRequest('/api/donations/' + selected.id, { signal: controller.signal }).then(setDetail)
      .catch((failure) => { if (!controller.signal.aborted) setDetailError(failure.message); });
    return () => controller.abort();
  }, [selected, detailRevision]);

  const reset = () => { setStatus(''); setSearch(''); };
  const navigate = (target) => { setView(target); reset(); };
  const open = (donation) => { setDetail(null); setDetailError(''); setSelected(donation); };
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
      const workspace = await refresh();
      open(workspace.donations.find((donation) => donation.id === id) ?? { id, product: 'Donation details' });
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
        <div className="content-bar"><span>{user.organization}</span>{demo && <span className="demo-indicator">Fictional demo data</span>}</div>
        <div className="content-body">
          <header className="page-heading">
            <div>
              <h1>{view === 'overview' ? 'Donation overview' : view === 'donations' ? 'Donations' : 'Export'}</h1>
              <p>{view === 'overview' ? 'Follow collections and deliveries across your workspace.'
                : view === 'donations' ? 'Find donations and open their delivery records.' : 'Save your workspace records as a CSV file.'}</p>
            </div>
            {view !== 'reports' && user.role !== 'receiver' &&
              <button type="button" className="button primary" onClick={() => setNewDonation(true)}><Plus size={19} aria-hidden="true" /> New donation</button>}
          </header>
          {message && <div className="workspace-message" role="status">{message}</div>}
          {view === 'reports' ? <ExportPanel /> : <>
            {view === 'overview' && <Overview donations={donations} filter={(value) => { setSearch(''); setStatus(value); setView('donations'); }} />}
            <DonationList key={view} donations={donations} status={status} setStatus={setStatus} search={search}
              setSearch={setSearch} onOpen={open} overview={view === 'overview'} receiver={user.role === 'receiver'} reset={reset} />
          </>}
        </div>
      </main>
      {newDonation && <RelayDialog title="Announce a donation" onClose={() => setNewDonation(false)}>
        <div className="dialog-body">
          <NewDonation partners={partners} coordinator={coordinator} onSaved={announce} />
        </div>
      </RelayDialog>}
      {selected && <RelayDialog title={detail?.product || selected.product} onClose={() => setSelected(null)}>
        <div className="dialog-body">
          {detailError && <div className="error-note" role="alert">{detailError}
            <button type="button" className="button secondary" onClick={() => { setDetailError(''); reviseDetail((value) => value + 1); }}>Try again</button>
          </div>}
          {detail ? <DonationDetails donation={detail} role={user.role} partners={partners} onSaved={reload} />
            : !detailError && <p role="status">Loading donation…</p>}
        </div>
      </RelayDialog>}
    </div>
  );
}

function App() {
  const [data, setData] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const refresh = async () => {
    const workspace = await relayRequest('/api/workspace');
    setData(workspace);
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

  if (loading || error) return <main className="app-state">
    <Brand />
    {loading ? <p role="status">Opening workspace…</p> : <div role="alert"><p>{error}</p>
      <button type="button" className="button primary" onClick={boot}>Try again</button></div>}
  </main>;

  if (!data) return <Login onLoggedIn={refresh} />;
  return <Workspace data={data} refresh={refresh} onLogout={async () => {
    await relayRequest('/logout', { body: {} });
    setData(null);
  }} />;
}

createRoot(app).render(<App />);
