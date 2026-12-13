import React, { useState } from 'react';
import { RefreshCw } from 'lucide-react';
import { useLocale } from './RelayLocale';

export default function QueueControls({ label, options, value, onChange, onRefresh }) {
  const { number, t } = useLocale();
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState('');

  const refresh = async () => {
    setRefreshing(true);
    setError('');
    try {
      await onRefresh();
    } catch (failure) {
      setError(failure.message);
    } finally {
      setRefreshing(false);
    }
  };

  return <>
    <div className="dispatch-controls">
      <div className="dispatch-tabs" role="group" aria-label={t(label)}>
        {options.map(({ id, name, count }) => (
          <button type="button" className="button secondary" key={id}
            aria-pressed={value === id} onClick={() => onChange(id)}>
            {t(name)} <span>{number(count)}</span>
          </button>
        ))}
      </div>
      <button type="button" className="button secondary" onClick={refresh} disabled={refreshing}>
        <RefreshCw size={16} aria-hidden="true" />{t(refreshing ? 'Refreshing…' : 'Refresh queue')}
      </button>
    </div>
    {error && <p className="error-note" role="alert">{t(error)}</p>}
  </>;
}
