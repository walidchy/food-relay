let csrf = document.querySelector('meta[name="csrf-token"]').content;
export const demo = document.querySelector('#app').dataset.demo === 'true';

export const statuses = {
  announced: 'Announced',
  ready: 'Ready to allocate',
  in_transit: 'Awaiting receipt',
  shortage: 'Discrepancy',
  closed: 'Closed',
};

export const actions = {
  announced: 'Donation announced',
  collected: 'Collection confirmed',
  allocated: 'Delivery allocated',
  received: 'Receipt recorded',
  resolved: 'Discrepancy resolved',
};

export const resolutions = { returned: 'Returned', damaged: 'Damaged', other: 'Other' };

export async function relayRequest(path, { body, signal } = {}) {
  const response = await fetch(path, {
    method: body === undefined ? 'GET' : 'POST',
    headers: { Accept: 'application/json', ...(body === undefined ? {} : {
      'Content-Type': 'application/json',
      'X-CSRF-TOKEN': csrf,
    }) },
    ...(body === undefined ? {} : { body: JSON.stringify(body) }),
    signal,
  });
  const data = await response.json().catch(() => ({}));
  if (!response.ok) {
    const message = response.status === 419
      ? 'Your session expired. Refresh the page to continue.'
      : Object.values(data.errors ?? {}).flat()[0] || data.message || 'The request could not be completed.';
    throw Object.assign(new Error(message), { status: response.status });
  }
  if (data.csrf) csrf = data.csrf;
  return data;
}

export function displayDate(value, includeTime = false) {
  if (!value) return '—';
  const date = new Date(value);
  return new Intl.DateTimeFormat(undefined, includeTime
    ? { dateStyle: 'medium', timeStyle: 'short' }
    : { month: 'short', day: 'numeric', year: 'numeric', timeZone: 'UTC' }).format(date);
}

export const qty = (value, unit) => value == null ? '—' : new Intl.NumberFormat().format(value) + ' ' + unit;

export function searchText(value) {
  return value.normalize('NFD').replace(/\p{Diacritic}/gu, '').trim().toLowerCase();
}
