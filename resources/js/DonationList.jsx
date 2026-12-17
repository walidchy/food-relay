import React, { useEffect, useRef, useState } from 'react';
import { ArrowRight, Package, Search } from 'lucide-react';
import { donationReference, relayRequest, statuses } from './relay-data';
import { useLocale } from './RelayLocale';

function Status({ type }) {
  const { t } = useLocale();
  return <span className={'status status-' + type}>{t(statuses[type])}</span>;
}

export default function DonationList({ workspace, status, setStatus, search, setSearch, onOpen, overview, receiver, reset }) {
  const { displayDate, number, qty, t } = useLocale();
  const term = search.trim();
  const filters = new URLSearchParams({ status, q: term }).toString();
  const [pageState, setPageState] = useState({ filters, page: 1 });
  const page = pageState.filters === filters ? pageState.page : 1;
  const setPage = (nextPage) => setPageState({ filters, page: nextPage });
  const [retry, setRetry] = useState(0);
  const [response, setResponse] = useState(null);
  const searchInput = useRef(null);
  const delay = term ? 180 : 0;
  const query = `page=${page}&${filters}`;

  useEffect(() => {
    const controller = new AbortController();
    const timer = setTimeout(async () => {
      try {
        const data = await relayRequest('/api/donations?' + query, { signal: controller.signal });
        if (!controller.signal.aborted) setResponse({ query, filters, workspace, retry, data });
      } catch (failure) {
        if (!controller.signal.aborted) setResponse({ query, workspace, retry, error: failure.message });
      }
    }, delay);
    return () => { clearTimeout(timer); controller.abort(); };
  }, [query, filters, workspace, retry, delay]);

  const currentResponse = response?.query === query && response.workspace === workspace && response.retry === retry ? response : null;
  const result = currentResponse?.data;
  const loading = currentResponse === null;
  const shown = result ?? (response?.filters === filters && response.workspace === workspace ? response.data : null);
  const matches = shown?.donations ?? [];
  const clearFilters = () => {
    setPage(1);
    reset();
    requestAnimationFrame(() => searchInput.current?.focus());
  };
  return (
    <section className="donations-panel" aria-labelledby="donation-list-heading" aria-busy={loading}>
      <header className="list-heading">
        <div>
          <h2 id="donation-list-heading">{t(overview ? 'Recent donations' : 'All donations')}</h2>
          <p role="status">{result ? t(
            (result.matched === 1 ? '{count} donation' : '{count} donations')
              + (result.matched !== result.total ? ' of {total}' : ''),
            { count: number(result.matched), total: number(result.total) },
          ) : !currentResponse ? t('Loading donations…') : ''}</p>
        </div>
        <div className="list-controls">
          <label className="filter-search"><Search size={17} aria-hidden="true" /><input ref={searchInput} type="search" aria-label={t('Search donations')}
            placeholder={t('Search donations')} maxLength={160} value={search} onChange={(event) => { setPage(1); setSearch(event.target.value); }} /></label>
          <select aria-label={t('Filter by status')} value={status} onChange={(event) => { setPage(1); setStatus(event.target.value); }}>
            <option value="">{t('All statuses')}</option>
            {Object.entries(statuses).filter(([key]) => !receiver || !['announced', 'ready'].includes(key)).map(([key, label]) => (
              <option key={key} value={key}>{t(label)}</option>
            ))}
            <option value="pending">{t('Has a delivery awaiting receipt')}</option>
          </select>
          {(status || term) && <button type="button" className="button secondary" onClick={clearFilters}>{t('Clear filters')}</button>}
        </div>
      </header>
      {currentResponse?.error && <div className="donation-load-error error-note" role="alert">{t(currentResponse.error)}
        <button type="button" className="button secondary" onClick={() => setRetry(retry + 1)}>{t('Try again')}</button>
      </div>}
      {matches.length > 0 && <div className="table-wrap">
        <table role="table">
          <thead role="rowgroup"><tr role="row">
            <th scope="col">{t('Donation')}</th><th scope="col">{t('Donor')}</th><th scope="col">{t('Pickup date')}</th>
            <th scope="col">{t('Quantity')}</th><th scope="col">{t('Status')}</th><th scope="col"><span className="sr-only">{t('Open')}</span></th>
          </tr></thead>
          <tbody role="rowgroup">
            {matches.map((d) => (
              <tr key={d.id} role="row">
                <td role="cell" data-label={t('Donation')}><button type="button" className="donation-link" onClick={() => onOpen(d.id)}>
                  <span className="product-icon"><Package size={18} aria-hidden="true" /></span>
                  <span><strong>{d.product}</strong><small>{donationReference(d.id)}</small>
                    {d.best_before_date && <small>{t('Best-before: {date}', { date: displayDate(d.best_before_date) })}</small>}
                  </span>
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
      </div>}
      {result && !matches.length && <div className="empty-state">
        <Package size={25} aria-hidden="true" />
        <p>{t(result.total ? 'No donations match these filters.' : 'No donations are visible to your account yet.')}</p>
      </div>}
      {shown?.pages > 1 && <div className="pagination">
        <button type="button" className="button secondary" onClick={() => { if (result) setPage(result.page - 1); }}
          disabled={!result || shown.page <= 1}>{t('Previous')}</button>
        <span>{t('Page {current} of {pages}', { current: number(shown.page), pages: number(shown.pages) })}</span>
        <button type="button" className="button secondary" onClick={() => { if (result) setPage(result.page + 1); }}
          disabled={!result || shown.page >= shown.pages}>{t('Next')}</button>
      </div>}
    </section>
  );
}
