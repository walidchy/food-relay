import React from 'react';
import { useLocale } from './RelayLocale';

export default function PartnerContact({ contact, showAddress = true }) {
  const { t } = useLocale();
  const { address, contact_name: name, contact_phone: phone, handoff_instructions: instructions } = contact ?? {};
  const location = showAddress ? address : null;
  if (!location && !name && !phone && !instructions) return null;

  return <dl className="partner-contact">
    {location && <div><dt>{t('Site address')}</dt><dd>{location}</dd></div>}
    {name && <div><dt>{t('Contact person')}</dt><dd>{name}</dd></div>}
    {phone && <div><dt>{t('Contact phone')}</dt><dd><a href={'tel:' + phone.replace(/[^+\d]/g, '')}>{phone}</a></dd></div>}
    {instructions && <div><dt>{t('Handoff instructions')}</dt><dd>{instructions}</dd></div>}
  </dl>;
}
