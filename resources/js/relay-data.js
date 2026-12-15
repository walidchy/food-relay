let csrf = document.querySelector('meta[name="csrf-token"]').content;
export const demo = document.querySelector('#app').dataset.demo === 'true';

export const statuses = {
  announced: 'Announced',
  ready: 'Ready to allocate',
  ready_dispatch: 'Awaiting dispatch',
  in_transit: 'Awaiting receipt',
  shortage: 'Discrepancy',
  closed: 'Closed',
  cancelled: 'Donation canceled',
};

export const actions = {
  announced: 'Donation announced',
  donation_edited: 'Donation details updated',
  pickup_scheduled: 'Pickup schedule confirmed',
  collected: 'Collection confirmed',
  collection_corrected: 'Collection quantity corrected',
  unallocated_accounted: 'Unallocated food accounted for',
  allocated: 'Delivery allocated',
  dispatched: 'Departure confirmed',
  receipt_followed_up: 'Receipt follow-up logged',
  cancelled: 'Delivery canceled',
  donation_cancelled: 'Donation canceled',
  received: 'Receipt recorded',
  receipt_corrected: 'Receipt quantity corrected',
  resolution_recorded: 'Discrepancy partially resolved',
  resolved: 'Discrepancy resolved',
};

export const resolutions = { returned: 'Returned', damaged: 'Damaged', other: 'Other' };
export const roleNames = { coordinator: 'Coordinator', donor: 'Donor', receiver: 'Receiving site' };

const requestErrors = {
  401: 'Your session expired. Refresh the page to continue.',
  403: 'You do not have permission to perform this action.',
  404: 'This record is unavailable for your account.',
  410: 'This invitation is no longer available.',
  419: 'Your session expired. Refresh the page to continue.',
  429: 'Too many attempts. Wait a moment and try again.',
};

export async function relayRequest(path, { body, signal, method = body === undefined ? 'GET' : 'POST' } = {}) {
  if (signal?.aborted) throw signal.reason;
  const controller = new AbortController();
  const cancel = () => controller.abort(signal.reason);
  signal?.addEventListener('abort', cancel, { once: true });
  const deadline = setTimeout(() => controller.abort(), 30_000);
  let response;
  let data;
  try {
    response = await fetch(path, {
      method,
      headers: { Accept: 'application/json', 'Accept-Language': document.documentElement.lang, ...(body === undefined ? {} : {
        'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf,
      }) },
      ...(body === undefined ? {} : { body: JSON.stringify(body) }),
      signal: controller.signal,
    });
    data = await response.json().catch((error) => {
      if (controller.signal.aborted) throw error;
      return null;
    });
  } catch (error) {
    if (signal?.aborted) throw error;
    if (controller.signal.aborted) throw new Error('The server took too long to respond. Review the record before retrying.');
    throw new Error('Check your connection and try again.');
  } finally {
    clearTimeout(deadline);
    signal?.removeEventListener('abort', cancel);
  }
  if (signal?.aborted) throw signal.reason;
  if (typeof data?.csrf === 'string') csrf = data.csrf;
  if (!response.ok) {
    if (response.status === 401) {
      window.dispatchEvent(new Event('relay-access-changed'));
    }
    const validation = response.status === 422 ? Object.values(data?.errors ?? {}).flat()[0] : null;
    const conflict = [409, 419].includes(response.status) ? data?.message : null;
    const message = validation || conflict || requestErrors[response.status] || 'The request could not be completed.';
    throw Object.assign(new Error(message), { status: response.status });
  }
  if (data === null || typeof data !== 'object' || Array.isArray(data)) {
    throw new Error('The server returned an unexpected response. Try again.');
  }
  return data;
}

export const donationReference = (id) => 'FR-' + String(id).padStart(4, '0');
export const pickupWindow = (plan) => plan?.starts_at && plan.ends_at ? plan.starts_at + '–' + plan.ends_at : '';
