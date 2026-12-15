import React, { useEffect, useState } from 'react';
import { LanguagePicker, useLocale } from './RelayLocale';
import { ActionForm, Field } from './RelayForms';
import { relayRequest, roleNames } from './relay-data';

export default function InviteEntry({ token, signedIn, onLogout, onBack, onAccepted, brand }) {
  const { t } = useLocale();
  const [invitation, setInvitation] = useState(null);
  const [requestError, setError] = useState('');
  const [revision, revise] = useState(0);
  const [logoutError, setLogoutError] = useState('');
  const validToken = /^[0-9a-f]{64}$/.test(token);
  const error = validToken ? requestError : 'This invitation is no longer available.';

  useEffect(() => {
    if (signedIn || !validToken) return;
    const controller = new AbortController();
    relayRequest('/api/invitations/preview', { body: { token }, signal: controller.signal }).then(data => {
      if (!controller.signal.aborted) setInvitation(data);
    })
      .catch((failure) => { if (!controller.signal.aborted) setError(failure.message); });
    return () => controller.abort();
  }, [token, signedIn, revision, validToken]);

  return <main className="invite-page">
    <header className="invite-heading">{brand}<LanguagePicker /></header>
    <section className="donations-panel invite-panel">
      <h1>{t('Join Food Relay')}</h1>
      {signedIn ? <>
        <p>{t('Sign out of your current account before accepting this invitation.')}</p>
        {logoutError && <p className="error-note" role="alert">{t(logoutError)}</p>}
        <button type="button" className="button primary" onClick={() => onLogout().catch((failure) => setLogoutError(failure.message))}>
          {t('Sign out')}
        </button>
      </> : error ? <>
        <p className="error-note" role="alert">{t(error)}</p>
        {error !== 'This invitation is no longer available.' && <button type="button" className="button secondary" onClick={() => {
          setError('');
          revise((current) => current + 1);
        }}>{t('Try again')}</button>}
      </> : !invitation ? <p role="status">{t('Opening invitation…')}</p>
        : <>
          <p>{invitation.organization} · {t(roleNames[invitation.role])}</p>
          <p className="invite-email">{invitation.email}</p>
          <ActionForm path="/api/invitations/accept" text="Create account" onSaved={onAccepted}>
            <input type="hidden" name="token" value={token} readOnly />
            <Field label="Full name"><input name="name" autoComplete="name" maxLength={120} required /></Field>
            <Field label="Password"><input name="password" type="password" minLength={12} maxLength={72} autoComplete="new-password" required /></Field>
            <Field label="Confirm password"><input name="password_confirmation" type="password" minLength={12} maxLength={72} autoComplete="new-password" required /></Field>
            <p className="delivery-note">{t('Use at least 12 characters.')}</p>
          </ActionForm>
        </>}
      <button type="button" className="button secondary" onClick={onBack}>{t(signedIn ? 'Back to workspace' : 'Back to sign in')}</button>
    </section>
  </main>;
}
