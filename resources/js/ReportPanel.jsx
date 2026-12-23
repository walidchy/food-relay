import React, { useEffect, useState } from 'react';
import { ArrowDownToLine, BarChart3 } from 'lucide-react';
import { Field } from './RelayForms';
import { useLocale } from './RelayLocale';
import { relayRequest } from './relay-data';

const unitNames = { crates: 'Crates', kg: 'Kilograms', boxes: 'Boxes', items: 'Items' };
const counterNames = {
  donations: 'Total donations',
  closed: 'Closed donations',
  cancelled: 'Canceled donations',
  awaiting_pickup: 'Awaiting collection',
  awaiting_dispatch: 'Deliveries to dispatch',
  awaiting_receipt: 'Deliveries awaiting receipt',
  overdue_receipts: 'Overdue receipts',
  late_receipts: 'Receipts recorded late',
  open_discrepancies: 'Donations with a discrepancy',
};

function ReportCounts({ counts }) {
  const { number, t } = useLocale();
  return <dl className="report-counts" aria-label={t('Period totals')}>
    {Object.entries(counterNames).map(([key, label]) => (
      <div className={['open_discrepancies', 'overdue_receipts'].includes(key) && counts[key] > 0 ? 'report-count-attention' : ''} key={key}>
        <dt>{t(label)}</dt><dd>{number(counts[key])}</dd>
      </div>
    ))}
  </dl>;
}

function UnitTotals({ units }) {
  const { t, number } = useLocale();
  return <section className="donations-panel report-panel" aria-labelledby="report-totals">
    <h2 id="report-totals">{t('Quantities by unit')}</h2>
    {units.length ? <ul className="report-items">
      {units.map(({ unit, offered, collected, received, unresolved, unallocated_accounted: accounted }) => (
        <li key={unit}>
          <h3>{t(unitNames[unit])}</h3>
          <dl className="report-funnel">
            {[['Offered', offered], ['Collected', collected], ['Received', received]].map(([label, value]) => (
              <div key={label} className={'bar-' + label.toLowerCase()}><dt>{t(label)}</dt><dd>{number(value)}</dd><i aria-hidden="true" style={{ '--share': value / Math.max(offered, collected, 1) }} /></div>
            ))}
          </dl>
          <dl className="report-facts">
            <div><dt>{t('Unresolved quantity')}</dt><dd>{number(unresolved)}</dd></div>
            {accounted > 0 && <div><dt>{t('Unallocated food accounted for')}</dt><dd>{number(accounted)}</dd></div>}
          </dl>
        </li>
      ))}
    </ul> : <p>{t('No quantities recorded for this period.')}</p>}
  </section>;
}

function QuantityTrend({ units, trend, interval }) {
  const { t, qty, number, displayDate, displayMonth } = useLocale();
  const [preference, setPreference] = useState('');
  const unit = units.some((item) => item.unit === preference) ? preference : units[0]?.unit;
  const amounts = trend[unit] ?? [];
  const scale = amounts.reduce((max, row) => Math.max(max, row.collected, row.received), 1);
  return <section className="donations-panel report-panel" aria-labelledby="report-trend">
    <div className="report-heading">
      <h2 id="report-trend">{t('Collection and receipt trend')}</h2>
      {unit && <Field label="Unit"><select value={unit} onChange={(event) => setPreference(event.target.value)}>
        {units.map((item) => <option key={item.unit} value={item.unit}>{t(unitNames[item.unit])}</option>)}
      </select></Field>}
    </div>
    {amounts.some((row) => row.collected || row.received) ? <>
      <p>{t('Quantities are grouped by pickup date.')}</p>
      <p className="report-legend">{['Collected', 'Received'].map(label => <span key={label} className={'bar-' + label.toLowerCase()}><i aria-hidden="true" />{t(label)}</span>)}</p>
      <ol className="report-chart">
        {amounts.map(({ date, collected, received }) => (
          <li key={date}>
            <h3>{interval === 'week' ? t('Week of {date}', { date: displayDate(date) }) : displayMonth(date)}</h3>
            <dl>
              {[['Collected', collected], ['Received', received]].map(([label, value]) => (
                <div className={'report-chart-row bar-' + label.toLowerCase()} key={label}>
                  <dt className="sr-only">{t(label)}</dt>
                  <dd title={qty(value, unit)}><span>{number(value)}</span><i aria-hidden="true" style={{ '--share': value / scale }} /></dd>
                </div>
              ))}
            </dl>
          </li>
        ))}
      </ol>
    </> : <p>{t('No collections or receipts recorded for this unit.')}</p>}
  </section>;
}

function ReceivingSites({ sites }) {
  const { t, number } = useLocale();
  return <section className="donations-panel report-panel" aria-labelledby="report-sites">
    <h2 id="report-sites">{t('Receiving sites')}</h2>
    {sites.length ? <ul className="report-items report-site-items">
      {sites.map(({ id, site, unit, received, receipts, pending, unresolved, overdue_receipts: overdue, late_receipts: late }) => (
        <li key={id + '-' + unit}>
          <h3>{site} <span>· {t(unitNames[unit])}</span></h3>
          <dl className="report-facts">
            <div><dt>{t('Received')}</dt><dd>{number(received)}</dd></div>
            <div><dt>{t('Recorded receipts')}</dt><dd>{number(receipts)}</dd></div>
            <div><dt>{t('Pending receipts')}</dt><dd>{number(pending)}</dd></div>
            <div><dt>{t('Overdue receipts')}</dt><dd>{number(overdue)}</dd></div>
            <div><dt>{t('Receipts recorded late')}</dt><dd>{number(late)}</dd></div>
            <div><dt>{t('Unresolved quantity')}</dt><dd>{number(unresolved)}</dd></div>
          </dl>
        </li>
      ))}
    </ul> : <p>{t('No deliveries recorded for this period.')}</p>}
  </section>;
}

export default function ReportPanel() {
  const { t, displayDate } = useLocale();
  const [draft, setDraft] = useState({ from: '', to: '' });
  const [request, setRequest] = useState({ query: '' });
  const [report, setReport] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  useEffect(() => {
    const controller = new AbortController();
    relayRequest('/api/donations/report?' + request.query, { signal: controller.signal }).then((data) => {
      if (controller.signal.aborted) return;
      setReport(data);
      setDraft({ from: data.period.from, to: data.period.to });
    }).catch((failure) => {
      if (!controller.signal.aborted) setError(failure.message);
    }).finally(() => {
      if (!controller.signal.aborted) setLoading(false);
    });
    return () => controller.abort();
  }, [request]);

  const load = (query) => {
    setLoading(true);
    setError('');
    setRequest({ query });
  };
  const setDate = (key, value) => setDraft((current) => ({ ...current, [key]: value }));
  const csv = report && '/api/donations/export?' + new URLSearchParams({ from: report.period.from, to: report.period.to });

  return <div className="report-layout">
    <section className="donations-panel report-panel" aria-labelledby="report-period">
      <div className="report-heading">
        <div>
          <h2 id="report-period">{t('Pickup date range')}</h2>
          <p>{t('The report shows the current status of donations with pickup dates in this range.')}</p>
        </div>
        {csv && <a className="button secondary" href={csv}>
          <ArrowDownToLine size={17} aria-hidden="true" />{t('Download CSV')}
        </a>}
      </div>
      <form className="report-filter" onSubmit={(event) => {
        event.preventDefault();
        load(new URLSearchParams(draft).toString());
      }}>
        <Field label="From"><input name="from" type="date" value={draft.from} disabled={loading}
          onChange={(event) => setDate('from', event.target.value)} required /></Field>
        <Field label="To"><input name="to" type="date" value={draft.to} min={draft.from || undefined} disabled={loading}
          onChange={(event) => setDate('to', event.target.value)} required /></Field>
        <div className="report-filter-actions">
          <button className="button primary" type="submit" disabled={loading}>{t('Apply dates')}</button>
          <button className="button secondary" type="button" disabled={loading} onClick={() => load('')}>{t('Last 30 days')}</button>
        </div>
      </form>
      {error && <p className="error-note" role="alert">{t(error)}</p>}
      {loading ? <p role="status">{t('Preparing report…')}</p> : report && <p className="report-period" role="status">
        {t('Showing {from} to {to}', { from: displayDate(report.period.from), to: displayDate(report.period.to) })}
      </p>}
    </section>
    {report && (report.counts.donations ? <>
      <ReportCounts counts={report.counts} />
      <div className="report-columns">
        <UnitTotals units={report.units} />
        <QuantityTrend units={report.units} trend={report.trend} interval={report.period.interval} />
      </div>
      <ReceivingSites sites={report.sites} />
    </> : <div className="donations-panel empty-state">
      <BarChart3 size={24} aria-hidden="true" />
      <p>{t('No donations in this date range.')}</p>
    </div>)}
  </div>;
}
