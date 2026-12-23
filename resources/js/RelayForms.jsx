import React, { useEffect, useId, useRef, useState } from 'react';
import { ArrowRight, Ban, Boxes, CalendarCheck, Check, CircleAlert, ClipboardCheck, HandHeart, MapPin, PackageCheck, PackageOpen, Pencil, Phone, Truck, X } from 'lucide-react';
import Produce, { paperFor } from './Produce';
import { actions, donationReference, pickupWindow, relayRequest, resolutions, statuses } from './relay-data';
import { useLocale } from './RelayLocale';
import PartnerContact from './PartnerContact';

export function RelayDialog({ title, onClose, children }) {
  const { t } = useLocale();
  const titleId = useId();
  const ref = useRef(null);
  useEffect(() => {
    const dialog = ref.current;
    dialog.showModal();
    return () => dialog.close();
  }, []);
  return (
    <dialog ref={ref} className="relay-dialog" aria-labelledby={titleId} onCancel={(event) => {
      event.preventDefault();
      onClose();
    }}>
      <header className="dialog-heading">
        <h2 id={titleId}>{title}</h2>
        <button className="icon-button" type="button" onClick={onClose} aria-label={t('Close dialog')}><X size={20} /></button>
      </header>
      {children}
    </dialog>
  );
}

export function Field({ label, children }) {
  const { t } = useLocale();
  const id = useId();
  return <label className="field"><span id={id}>{t(label)}</span>{React.cloneElement(children, { 'aria-labelledby': id })}</label>;
}

export function ActionForm({ children, path, text, onSaved, method, idempotent = false, className = '' }) {
  const { t } = useLocale();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const id = useRef(null);
  const lastPayload = useRef(null);
  const submit = async (event) => {
    event.preventDefault();
    if (busy) return;
    const form = event.currentTarget;
    const values = Object.fromEntries(new FormData(form));
    setBusy(true);
    setError('');
    try {
      if (idempotent) {
        const body = JSON.stringify(values);
        if (lastPayload.current !== body) {
          id.current = crypto.randomUUID();
          lastPayload.current = body;
        }
        values.request_id = id.current;
      }
      const result = await relayRequest(path, { body: values, method });
      id.current = null;
      lastPayload.current = null;
      form.reset();
      await onSaved(result);
    } catch (failure) {
      setError(failure.message);
    } finally {
      setBusy(false);
    }
  };
  return (
    <form onSubmit={submit} className={'action-form ' + className}>
      <fieldset disabled={busy}>{children}</fieldset>
      {error && <p className="error-note" role="alert">{t(error)}</p>}
      <button className="button primary" type="submit" disabled={busy}>{t(busy ? 'Saving…' : text)}<ArrowRight aria-hidden="true" size={16} /></button>
    </form>
  );
}

const donationFieldLabels = {
  product: 'Product', unit: 'Unit', offered_quantity: 'Offered quantity', pickup_date: 'Pickup date',
  best_before_date: 'Best-before date (optional)', pickup_address: 'Pickup address',
};

function DonationFields({ donation }) {
  const { t } = useLocale();
  return <>
    <Field label="Product"><input name="product" defaultValue={donation?.product} required maxLength={120} placeholder={t('e.g. Seasonal vegetables')} /></Field>
    <div className="form-pair">
      <Field label="Offered quantity"><input name="offered_quantity" defaultValue={donation?.offered_quantity} type="number" min={1} max={1000000} required /></Field>
      <Field label="Unit"><select name="unit" defaultValue={donation?.unit ?? 'crates'}>
        <option value="crates">{t('Crates')}</option><option value="kg">{t('Kilograms')}</option>
        <option value="boxes">{t('Boxes')}</option><option value="items">{t('Items')}</option>
      </select></Field>
    </div>
    <Field label="Pickup date"><input name="pickup_date" defaultValue={donation?.requested_pickup_date} type="date" required /></Field>
    <Field label="Best-before date (optional)">
      <input name="best_before_date" defaultValue={donation?.best_before_date ?? ''} type="date" />
    </Field>
    <Field label="Pickup address"><input name="pickup_address" defaultValue={donation?.pickup_address} required maxLength={255} /></Field>
  </>;
}

export function NewDonation({ partners, coordinator, onSaved }) {
  const { t } = useLocale();
  const donors = partners.filter((partner) => partner.kind === 'donor');
  return (
    <ActionForm path="/api/donations" text="Announce donation" onSaved={onSaved} idempotent>
      {coordinator && <Field label="Donor">
        <select name="donor_id" required defaultValue=""><option value="" disabled>{t('Select a donor')}</option>
          {donors.map((partner) => <option key={partner.id} value={partner.id}>{partner.name}</option>)}
        </select>
      </Field>}
      <DonationFields />
    </ActionForm>
  );
}

export function DispatchControl({ path, receiptWindowHours, onSaved }) {
  const { t } = useLocale();
  return <details className="dispatch-action">
    <summary>{t('Confirm departure')}</summary>
    <ActionForm path={path + '/dispatch'} text="Confirm departure" onSaved={onSaved}>
      <Field label="Hours to confirm receipt">
        <input name="receipt_hours" type="number" min={1} max={720} defaultValue={receiptWindowHours} required />
      </Field>
      <Field label="Handoff note (optional)"><textarea name="note" rows={2} maxLength={500} /></Field>
    </ActionForm>
  </details>;
}

export function ReceiptControl({ path, quantity, onSaved }) {
  const { t } = useLocale();
  return <details className="dispatch-action">
    <summary>{t('Record receipt')}</summary>
    <ActionForm path={path + '/receive'} text="Confirm receipt" onSaved={onSaved}>
      <Field label="Received quantity"><input name="quantity" type="number" min={0} max={quantity} defaultValue={quantity} required /></Field>
      <Field label="Receipt note (optional)"><textarea name="note" rows={2} maxLength={500} /></Field>
    </ActionForm>
  </details>;
}

export function ReceiptFollowUpControl({ path, onSaved }) {
  const { t } = useLocale();
  return <details className="dispatch-action">
    <summary>{t('Log receipt follow-up')}</summary>
    <ActionForm path={path + '/follow-ups'} text="Save follow-up" onSaved={onSaved} idempotent>
      <Field label="Follow-up note"><textarea name="note" rows={2} maxLength={500} required /></Field>
      <Field label="Check again in hours (optional)"><input name="check_in_hours" type="number" min={1} max={168} /></Field>
    </ActionForm>
  </details>;
}

export function ResolveDiscrepancy({ path, remaining, onSaved }) {
  const { t } = useLocale();
  return <details className="dispatch-action">
    <summary>{t('Resolve discrepancy')}</summary>
    <ActionForm key={remaining} path={path + '/resolve'} text="Save resolution" onSaved={onSaved} idempotent>
      <div className="form-pair">
        <Field label="Quantity to resolve">
          <input name="quantity" type="number" min={1} max={remaining} defaultValue={remaining} required />
        </Field>
        <Field label="Outcome"><select name="resolution" required defaultValue="">
          <option value="" disabled>{t('Select an outcome')}</option>
          {Object.entries(resolutions).map(([value, label]) => <option key={value} value={value}>{t(label)}</option>)}
        </select></Field>
      </div>
      <Field label="Resolution note"><textarea name="note" rows={2} maxLength={500} required /></Field>
    </ActionForm>
  </details>;
}

function CorrectQuantity({ path, title, label, quantity, version, min, max, onSaved }) {
  const { t } = useLocale();
  return <details className="dispatch-action">
    <summary>{t(title)}</summary>
    <ActionForm key={version} path={path} text="Save correction" onSaved={onSaved}>
      <input name="version" type="hidden" value={version} readOnly />
      <Field label={label}>
        <input name="quantity" type="number" min={min} max={max} defaultValue={quantity} required />
      </Field>
      <Field label="Correction reason"><textarea name="note" rows={2} maxLength={500} required /></Field>
    </ActionForm>
  </details>;
}

function UnallocatedFood({ path, donation, onSaved }) {
  const { t, qty } = useLocale();
  return <details className="dispatch-action">
    <summary>{t('Account for unallocated food')}</summary>
    <p className="delivery-note">{t('{quantity} available to allocate or account for.', { quantity: qty(donation.unassigned, donation.unit) })}</p>
    <ActionForm key={donation.unassigned} path={path + '/account-unallocated'} text="Save outcome" onSaved={onSaved} idempotent>
      <div className="form-pair">
        <Field label="Quantity"><input name="quantity" type="number" min={1} max={donation.unassigned} required /></Field>
        <Field label="Outcome"><select name="outcome" required defaultValue="">
          <option value="" disabled>{t('Select an outcome')}</option>
          {Object.entries(resolutions).map(([value, label]) => <option key={value} value={value}>{t(label)}</option>)}
        </select></Field>
      </div>
      <Field label="Outcome note"><textarea name="note" rows={2} maxLength={500} required /></Field>
    </ActionForm>
  </details>;
}

function Delivery({ donation, allocation, coordinator, receiptWindowHours, onSaved }) {
  const { t, qty, displayDate } = useLocale();
  const { id, receiver, quantity, received_quantity: received, unresolved_quantity: remaining, resolutions: entries } = allocation;
  const path = '/api/donations/' + donation.id + '/allocations/' + id;
  const cancelled = allocation.cancelled_at != null;
  const awaitingDispatch = allocation.awaiting_dispatch;
  const status = cancelled ? 'cancelled' : remaining > 0 ? 'shortage'
    : awaitingDispatch ? 'ready_dispatch' : allocation.receipt_overdue ? 'overdue'
    : received == null ? 'in_transit' : 'closed';
  const statusLabels = {
    cancelled: 'Canceled', ready_dispatch: 'Awaiting dispatch', in_transit: 'Awaiting receipt',
    overdue: 'Receipt overdue',
    closed: allocation.resolved_at ? 'Discrepancy resolved' : 'Received',
  };
  return (
    <li className="delivery">
      <div className="delivery-header">
        <div><h4>{receiver}</h4><p>{t('{quantity} allocated', { quantity: qty(quantity, donation.unit) })}</p></div>
        <span className={'status status-' + (status === 'overdue' ? 'shortage' : status)}>
          {status === 'shortage'
            ? t('{quantity} to resolve', { quantity: qty(remaining, donation.unit) })
            : t(statusLabels[status])}
        </span>
      </div>
      {!cancelled && <PartnerContact contact={allocation.receiver_contact} />}
      {allocation.dispatched_at && <p className="delivery-note">
        {t('Dispatched {date}', { date: displayDate(allocation.dispatched_at, true) })} {allocation.dispatch_note}
      </p>}
      {received == null && allocation.receipt_due_at && <p className="delivery-note">
        {t('Receipt due {date}', { date: displayDate(allocation.receipt_due_at, true) })}
      </p>}
      {cancelled && <p className="delivery-note">{allocation.cancellation_note}</p>}
      {coordinator && awaitingDispatch && <>
        <DispatchControl path={path} receiptWindowHours={receiptWindowHours} onSaved={onSaved} />
        <details>
          <summary>{t('Cancel delivery')}</summary>
          <p className="delivery-note">{t('Canceling releases this quantity for another delivery.')}</p>
          <ActionForm path={path + '/cancel'} text="Cancel delivery" onSaved={onSaved}>
            <Field label="Cancellation reason"><textarea name="note" rows={2} maxLength={500} required /></Field>
          </ActionForm>
        </details>
      </>}
      {received != null && <p className="delivery-note">
        {t('{quantity} received.', { quantity: qty(received, donation.unit) })} {!allocation.receipt_correction_note && allocation.receipt_note}
      </p>}
      {allocation.receipt_correction_note && <div className="delivery-note">
        <p><strong>{t('Receipt correction')}</strong> · {allocation.receipt_correction_note}</p>
        {allocation.receipt_note && <p><strong>{t('Original receipt note')}</strong> · {allocation.receipt_note}</p>}
      </div>}
      {allocation.resolved_quantity > 0 && <div className="resolution-history">
        <p className="delivery-note"><strong>
          {t('{quantity} accounted for.', { quantity: qty(allocation.resolved_quantity, donation.unit) })}
        </strong></p>
        {entries.length > 0 ? <ul>
          {entries.map((entry) => <li key={entry.id} className="delivery-note">
            <strong>{qty(entry.quantity, donation.unit)} · {t(resolutions[entry.outcome])}</strong>
            <span>{displayDate(entry.created_at, true)}</span>
            <p>{entry.note}</p>
          </li>)}
        </ul> : <p className="delivery-note">{t(resolutions[allocation.resolution])} · {allocation.resolution_note}</p>}
      </div>}
      {received == null && !awaitingDispatch && !cancelled && (
        <ReceiptControl path={path} quantity={quantity} onSaved={onSaved} />
      )}
      {coordinator && remaining > 0 && <ResolveDiscrepancy path={path} remaining={remaining} onSaved={onSaved} />}
      {coordinator && allocation.can_correct_receipt && <CorrectQuantity path={path + '/receive/correct'}
        title="Correct receipt" label="Received quantity" quantity={received} version={allocation.receipt_version}
        min={0} max={quantity} onSaved={onSaved} />}
    </li>
  );
}

function PickupDetails({ donation, canSchedule, today, timezone, onSaved }) {
  const { t, displayDate } = useLocale();
  const { pickup, requested_pickup_date: requestedDate } = donation;
  const timeWindow = pickupWindow(pickup);

  return <div className="pickup-record">
    <dl className="dispatch-facts">
      <div><dt>{t(pickup.confirmed ? 'Scheduled pickup' : 'Requested date')}</dt><dd>{displayDate(pickup.date)}</dd></div>
      {pickup.date !== requestedDate && <div><dt>{t('Requested date')}</dt><dd>{displayDate(requestedDate)}</dd></div>}
      {timeWindow && <div><dt>{t('Pickup window')}</dt><dd>{timeWindow}</dd></div>}
    </dl>
    {timeWindow && <p className="delivery-note">{t('Times are in {timezone}.', { timezone })}</p>}
    {canSchedule && <details className="dispatch-action">
      <summary>{t(pickup.confirmed ? 'Change pickup schedule' : 'Confirm pickup schedule')}</summary>
      <ActionForm key={pickup.version} path={'/api/donations/' + donation.id + '/pickup'} text="Save pickup schedule" onSaved={onSaved}>
        <input name="version" type="hidden" value={pickup.version} readOnly />
        <Field label="Pickup date"><input name="date" type="date" defaultValue={pickup.date} min={today} required /></Field>
        <div className="form-pair">
          <Field label="Start time"><input name="starts_at" type="time" defaultValue={pickup.starts_at ?? ''} /></Field>
          <Field label="End time"><input name="ends_at" type="time" defaultValue={pickup.ends_at ?? ''} /></Field>
        </div>
        <p className="delivery-note">{t('Time window is optional. Enter both times to set one.')} {t('Times are in {timezone}.', { timezone })}</p>
      </ActionForm>
    </details>}
  </div>;
}

const steps = [
  { label: 'Announced', icon: HandHeart }, { label: 'Collected', icon: PackageOpen }, { label: 'Dispatched', icon: Truck }, { label: 'Received', icon: PackageCheck },
];
/** How far a donation has come. The first step that is not finished is the one to work on. */
function DonationSteps({ donation }) {
  const { t } = useLocale();
  const { collected_quantity: collected, allocations = [], status, cancelled_at: cancelled } = donation;
  if (cancelled) return null;
  const sent = allocations.filter(item => !item.cancelled_at);
  const finished = status === 'closed' ? 4 : collected == null && !['in_transit', 'ready_dispatch', 'shortage'].includes(status) ? 1
    : status === 'in_transit' ? 3 : status === 'shortage' || (sent.length > 0 && sent.every(item => item.received_quantity != null)) ? 3 : 2;
  return <ol className="detail-steps">{steps.map(({ label, icon: Icon }, index) => (
    <li key={label} className={index < finished ? 'done' : index === finished ? 'current' : ''} aria-current={index === finished ? 'step' : undefined}>
      <i>{index < finished ? <Check size={18} aria-hidden="true" /> : <Icon size={18} aria-hidden="true" />}</i>{t(label)}
    </li>
  ))}</ol>;
}

function Amount({ label, value, of, unit, bar }) {
  const { t, qty } = useLocale();
  return <div className={bar}><dt>{t(label)}</dt><dd>{qty(value, unit)}</dd><i aria-hidden="true" style={{ '--share': of ? Math.min(1, (value ?? 0) / of) : 0 }} /></div>;
}

const eventIcons = {
  announced: HandHeart, donation_edited: Pencil, pickup_scheduled: CalendarCheck, collected: PackageOpen, allocated: Boxes, dispatched: Truck,
  receipt_followed_up: Phone, cancelled: Ban, donation_cancelled: Ban, received: PackageCheck, resolution_recorded: ClipboardCheck, resolved: Check, unallocated_accounted: ClipboardCheck,
};

export function DonationDetails({ donation, role, partners, pickupToday, pickupTimezone, receiptWindowHours, toolbar, onSaved }) {
  const { t, qty, displayDate } = useLocale();
  const d = donation;
  const path = '/api/donations/' + d.id;
  const coordinator = role === 'coordinator';
  const canEdit = role !== 'receiver' && d.collected_quantity == null && !d.cancelled_at;
  const receivers = partners.filter((partner) => partner.kind === 'receiver');
  const most = Math.max(d.offered_quantity ?? 0, d.collected_quantity ?? 0, d.assigned ?? 0);
  return (
    <div className="donation-detail">
      <div className="detail-overview" style={{ '--paper': paperFor(d.product) }}>
        <div className="detail-identity"><Produce product={d.product} size={72} />
          <div><strong>{donationReference(d.id)}</strong>
            <p>{d.donor}{!d.pickup && <> <span aria-hidden="true">·</span> {displayDate(d.pickup_date)}</>}</p>
          </div>
        </div>
        <span className={'status status-' + d.status}>{t(statuses[d.status])}</span>
        {d.pickup_address && <p className="pickup-address"><MapPin size={16} aria-hidden="true" />{d.pickup_address}</p>}
        {toolbar}
      </div>
      <DonationSteps donation={d} />
      <PartnerContact contact={d.donor_contact} showAddress={false} />
      {d.cancelled_at && <p className="cancellation-notice">{t('Donation canceled')} · {d.cancellation_note}</p>}
      {d.pickup && <PickupDetails donation={d} canSchedule={coordinator && d.collected_quantity == null && !d.cancelled_at}
        today={pickupToday} timezone={pickupTimezone} onSaved={onSaved} />}
      {canEdit && <details className="detail-section dispatch-action">
        <summary><Pencil size={16} aria-hidden="true" /> {t('Edit donation details')}</summary>
        <ActionForm key={d.details_version} path={path} method="PATCH" text="Save donation details" onSaved={onSaved}>
          <input name="version" type="hidden" value={d.details_version} readOnly />
          {d.pickup.confirmed && <p className="delivery-note">{t('Changing the pickup date or address requires a new confirmation.')}</p>}
          <DonationFields donation={d} />
        </ActionForm>
      </details>}
      <dl className="quantity-grid">
        {d.best_before_date && <div><dt>{t('Best-before date')}</dt><dd>{displayDate(d.best_before_date)}</dd></div>}
        {role !== 'receiver' && <Amount label="Offered" value={d.offered_quantity} of={most} unit={d.unit} bar="bar-offered" />}
        {role !== 'receiver' && <Amount label="Collected" value={d.collected_quantity} of={most} unit={d.unit} bar="bar-collected" />}
        {d.unassigned > 0 && <Amount label="Unallocated" value={d.unassigned} of={most} unit={d.unit} bar="bar-open" />}
        {d.unallocated_accounted > 0 && <Amount label="Unallocated food accounted for" value={d.unallocated_accounted} of={most} unit={d.unit} bar="bar-offered" />}
        <Amount label="Allocated" value={d.assigned} of={most} unit={d.unit} bar="bar-collected" />
        <Amount label="Received" value={d.received} of={most} unit={d.unit} bar="bar-received" />
      </dl>
      {d.shortage > 0 && <p className="discrepancy-note"><CircleAlert size={18} aria-hidden="true" /> {t('{quantity} remain unresolved.', { quantity: qty(d.shortage, d.unit) })}</p>}
      {coordinator && d.collected_quantity == null && !d.cancelled_at && (
        <section className="detail-section"><h3>{t('Confirm collection')}</h3>
          <ActionForm path={path + '/collect'} text="Confirm collection" onSaved={onSaved}>
            <input name="details_version" type="hidden" value={d.details_version} readOnly />
            <input name="pickup_version" type="hidden" value={d.pickup.version} readOnly />
            <Field label="Collected quantity"><input name="quantity" type="number" min={1} max={1000000} defaultValue={d.offered_quantity} required /></Field>
          </ActionForm>
        </section>
      )}
      {coordinator && d.collected_quantity != null && <CorrectQuantity path={path + '/collect/correct'}
        title="Correct collection" label="Collected quantity" quantity={d.collected_quantity} version={d.collection_version}
        min={Math.max(1, d.assigned + d.unallocated_accounted)} max={1000000} onSaved={onSaved} />}
      {coordinator && d.unassigned > 0 && (
        <section className="detail-section"><h3>{t('Allocate a delivery')}</h3>
          <ActionForm path={path + '/allocations'} text="Allocate delivery" onSaved={onSaved} idempotent>
            <Field label="Receiving site"><select name="receiver_id" required defaultValue="">
              <option value="" disabled>{t('Select a site')}</option>
              {receivers.map((partner) => <option key={partner.id} value={partner.id}>{partner.name}</option>)}
            </select></Field>
            <Field label="Allocation quantity"><input name="quantity" type="number" min={1} max={d.unassigned} required /></Field>
          </ActionForm>
          <UnallocatedFood path={path} donation={d} onSaved={onSaved} />
        </section>
      )}
      {canEdit && <details className="detail-section dispatch-action">
        <summary>{t('Cancel donation')}</summary>
        <p className="delivery-note">{t('Canceling removes this donation from the pickup agenda.')}</p>
        <ActionForm path={path + '/cancel'} text="Cancel donation" onSaved={onSaved}>
          <Field label="Cancellation reason"><textarea name="note" rows={2} maxLength={500} required /></Field>
        </ActionForm>
      </details>}
      {d.allocations?.length > 0 && <section className="detail-section">
        <h3>{t('Deliveries')}</h3>
        <ul className="deliveries">{d.allocations.map((allocation) => (
          <Delivery key={allocation.id} allocation={allocation} donation={d} coordinator={coordinator}
            receiptWindowHours={receiptWindowHours} onSaved={onSaved} />
        ))}</ul>
      </section>}
      {d.events.length > 0 && <section className="detail-section">
        <h3>{t('Activity history')}</h3>
        <ol className="history">{d.events.map((event) => <li key={event.id}>
          {React.createElement(eventIcons[event.action] ?? Pencil, { 'aria-hidden': true, size: 17 })}
          <div><strong>{t(actions[event.action])}{event.quantity != null && event.previous_quantity == null && ' · ' + qty(event.quantity, d.unit)}
            {event.outcome && ' · ' + t(resolutions[event.outcome])}</strong>
            {event.pickup && <p>{displayDate(event.pickup.date)}{pickupWindow(event.pickup) && ' · ' + pickupWindow(event.pickup)}</p>}
            {event.previous_quantity != null && <p>{t('Changed from {before} to {after}.', {
              before: qty(event.previous_quantity, d.unit), after: qty(event.quantity, d.unit),
            })}</p>}
            {event.receiver && <p>{event.receiver}</p>}
            {event.edited_fields && <p>{t('Updated {fields}', { fields: event.edited_fields.map((field) => t(donationFieldLabels[field])).join(', ') })}</p>}
            {event.pickup_reset && <p>{t('The pickup schedule needs a new confirmation.')}</p>}
            {event.reason && <p className="event-reason">{event.reason}</p>}
            {event.next_check_at && <p>{t('Next receipt check')} · <time dateTime={event.next_check_at}>
              {displayDate(event.next_check_at, true)}
            </time></p>}
            <p>{event.name} <span aria-hidden="true">·</span> {displayDate(event.created_at, true)}</p></div>
        </li>)}</ol>
      </section>}
    </div>
  );
}
