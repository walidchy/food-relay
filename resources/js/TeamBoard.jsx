import React, { useEffect, useState } from 'react';
import { Link2, Plus } from 'lucide-react';
import { ActionForm, Field, RelayDialog } from './RelayForms';
import PartnerContact from './PartnerContact';
import { Place } from './Street';
import { useLocale } from './RelayLocale';
import { relayRequest, roleNames } from './relay-data';

const views = [
  ['organizations', 'Organizations'], ['members', 'Members'], ['invitations', 'Invitations'],
];
const invitationStatuses = {
  pending: 'Pending', accepted: 'Accepted', revoked: 'Revoked', expired: 'Expired',
};

function InvitationLink({ invitation }) {
  const { displayDate, t } = useLocale();
  const [copied, setCopied] = useState(false);
  const url = new URL(window.location.pathname, window.location.origin);
  url.hash = 'invite=' + invitation.token;

  return <div className="team-invite-link">
    <p>{t('Share this link with the invited person. It works once and expires on {date}.', { date: displayDate(invitation.expires_at, true) })}</p>
    <Field label="Invitation link"><input value={url.href} readOnly onFocus={(event) => event.target.select()} /></Field>
    {navigator.clipboard && <button type="button" className="button primary" onClick={async () => {
      try { await navigator.clipboard.writeText(url.href); setCopied(true); }
      catch { setCopied(false); }
    }}><Link2 size={17} aria-hidden="true" />{t('Copy link')}</button>}
    {copied && <p role="status">{t('Link copied.')}</p>}
  </div>;
}

function PartnerRow({ partner, onChange }) {
  const { t } = useLocale();
  const { id, name, kind, contact_version: version } = partner;
  return <li className="team-row">
    <span className="team-place"><Place name={{ donor: 'stall', receiver: 'kitchen', coordinator: 'depot' }[kind]} /></span>
    <div className="team-identity"><strong>{name}</strong><span className="status">{t(roleNames[kind])}</span></div>
    {kind !== 'coordinator' && <>
      <PartnerContact contact={partner} />
      <details className="dispatch-action team-row-action partner-edit">
        <summary>{t('Edit contact details')}</summary>
        <ActionForm key={version} path={'/api/team/organizations/' + id + '/contact'} text="Save contact details" onSaved={onChange}>
          <input name="version" value={version} type="hidden" readOnly />
          <Field label="Site address"><input name="address" maxLength={255} defaultValue={partner.address ?? ''} /></Field>
          <div className="form-pair">
            <Field label="Contact person"><input name="contact_name" maxLength={120} defaultValue={partner.contact_name ?? ''} /></Field>
            <Field label="Contact phone"><input name="contact_phone" type="tel" maxLength={40} defaultValue={partner.contact_phone ?? ''} /></Field>
          </div>
          <Field label="Handoff instructions"><textarea name="handoff_instructions" rows={2} maxLength={500} defaultValue={partner.handoff_instructions ?? ''} /></Field>
        </ActionForm>
      </details>
    </>}
  </li>;
}

function TeamRows({ view, team, onChange, onContactSaved }) {
  const { t, displayDate } = useLocale();

  if (view === 'organizations') {
    return <ul className="team-list is-cards">{team.organizations.map((partner) => (
      <PartnerRow key={partner.id} partner={partner} onChange={onContactSaved} />
    ))}</ul>;
  }
  if (view === 'members') {
    return <ul className="team-list">{team.members.map(({ id, name, email, organization, role, disabled }) => (
      <li key={id} className="team-row">
        <span className="team-face" aria-hidden="true">{name.trim().split(/\s+/).slice(0, 2).map(piece => piece[0]).join('')}</span>
        <div className="team-identity">
          <strong>{name}</strong><span>{email}</span><span>{organization} · {t(roleNames[role])}</span>
        </div>
        <span className={'status ' + (disabled ? 'status-cancelled' : 'status-closed')}>{t(disabled ? 'Suspended' : 'Active')}</span>
        {id !== team.current_member_id ? <details className="dispatch-action team-row-action">
          <summary>{t(disabled ? 'Restore access' : 'Suspend access')}</summary>
          <ActionForm path={'/api/team/members/' + id + '/access'} text={disabled ? 'Restore access' : 'Suspend access'} onSaved={onChange}>
            <input type="hidden" name="enabled" value={disabled ? '1' : '0'} readOnly />
            <p className="delivery-note">{t(disabled ? 'The member can sign in again.' : 'The member will lose access, including any current sessions.')}</p>
          </ActionForm>
        </details> : <span className="team-self">{t('Your account')}</span>}
      </li>
    ))}</ul>;
  }
  return team.invitations.length ? <ul className="team-list">{team.invitations.map(({ id, email, organization, role, status, expires_at: expires }) => (
    <li key={id} className="team-row">
      <div className="team-identity">
        <strong>{email}</strong><span>{organization} · {t(roleNames[role])}</span>
        {status === 'pending' && <span>{t('Expires {date}', { date: displayDate(expires, true) })}</span>}
      </div>
      <span className={'status ' + (status === 'accepted' ? 'status-closed' : '')}>{t(invitationStatuses[status])}</span>
      {status === 'pending' && <details className="dispatch-action team-row-action">
        <summary>{t('Revoke link')}</summary>
        <ActionForm path={'/api/team/invitations/' + id + '/revoke'} text="Revoke link" onSaved={onChange}>
          <p className="delivery-note">{t('This invitation link will stop working.')}</p>
        </ActionForm>
      </details>}
    </li>
  ))}</ul> : <p className="empty-state">{t('No invitations yet.')}</p>;
}

export default function TeamBoard({ onPartnersChanged }) {
  const { t } = useLocale();
  const [view, setView] = useState('organizations');
  const [team, setTeam] = useState(null);
  const [revision, setRevision] = useState(0);
  const [error, setError] = useState('');
  const [dialog, setDialog] = useState('');
  const [invitation, setInvitation] = useState(null);

  useEffect(() => {
    const controller = new AbortController();
    relayRequest('/api/team', { signal: controller.signal }).then((result) => {
      if (!controller.signal.aborted) setTeam(result);
    }).catch((failure) => {
      if (!controller.signal.aborted) setError(failure.message);
    });
    return () => controller.abort();
  }, [revision]);

  const reload = () => { setError(''); setRevision((value) => value + 1); };
  const syncPartners = async () => {
    reload();
    try { await onPartnersChanged(); } catch (failure) { setError(failure.message); }
  };
  const addPartner = async () => {
    setDialog('');
    setView('organizations');
    await syncPartners();
  };
  const showLink = (created) => {
    setInvitation(created);
    setDialog('link');
    setView('invitations');
    reload();
  };
  const close = () => { setDialog(''); setInvitation(null); };

  return <section className="donations-panel team-panel" aria-label={t('Team management')}>
    <div className="team-toolbar">
      <div className="dispatch-tabs" role="group" aria-label={t('Team views')}>
        {views.map(([id, label]) => <button className="button secondary" type="button"
          aria-pressed={view === id} key={id} onClick={() => setView(id)}>{t(label)}</button>)}
      </div>
      <div className="team-actions">
        <button className="button secondary" type="button" onClick={() => setDialog('organization')}>
          <Plus size={16} aria-hidden="true" />{t('Add partner')}
        </button>
        <button className="button primary" type="button" disabled={!team} onClick={() => setDialog('invite')}>
          <Link2 size={16} aria-hidden="true" />{t('Invite member')}
        </button>
      </div>
    </div>
    {error && <div className="error-note team-error" role="alert">{t(error)} <button type="button" className="button secondary" onClick={reload}>{t('Try again')}</button></div>}
    {team ? <TeamRows view={view} team={team} onChange={reload} onContactSaved={syncPartners} /> : !error && <p className="empty-state" role="status">{t('Loading team…')}</p>}

    {dialog && <RelayDialog title={t({ organization: 'Add partner', invite: 'Invite member', link: 'Invitation link' }[dialog])} onClose={close}>
      <div className="dialog-body">
        {dialog === 'organization' ? <ActionForm path="/api/team/organizations" text="Create partner" onSaved={addPartner}>
          <Field label="Organization name"><input name="name" required maxLength={120} /></Field>
          <Field label="Role"><select name="kind" defaultValue="donor">
            <option value="donor">{t('Donor')}</option><option value="receiver">{t('Receiving site')}</option>
          </select></Field>
        </ActionForm> : dialog === 'invite' ? <ActionForm path="/api/team/invitations" text="Create invitation link" onSaved={showLink}>
          <Field label="Email"><input type="email" name="email" required maxLength={254} /></Field>
          <Field label="Organization"><select name="organization_id" required defaultValue="">
            <option value="" disabled>{t('Choose an organization')}</option>
            {team.organizations.map(({ id, name, kind }) => <option key={id} value={id}>{name} · {t(roleNames[kind])}</option>)}
          </select></Field>
        </ActionForm> : <InvitationLink invitation={invitation} />}
      </div>
    </RelayDialog>}
  </section>;
}
