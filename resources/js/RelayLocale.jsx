import React, { createContext, useContext, useLayoutEffect, useState } from 'react';
import { Languages } from 'lucide-react';
import { localeFormatters } from './relay-locale';

const LocaleContext = createContext(null);
const preferenceKey = 'food-relay-language';
const languages = { en: 'English', fr: 'Français' };

function loadLanguage() {
  try {
    const stored = localStorage.getItem(preferenceKey);
    if (Object.hasOwn(languages, stored)) return stored;
  } catch {
    // The page can still use the browser language when storage is unavailable.
  }
  return document.documentElement.lang === 'fr' ? 'fr' : 'en';
}

export function RelayLocale({ children }) {
  const [language, setLanguage] = useState(loadLanguage);

  useLayoutEffect(() => {
    document.documentElement.lang = language;
  }, [language]);

  const changeLanguage = (next) => {
    if (!Object.hasOwn(languages, next)) return;
    try {
      localStorage.setItem(preferenceKey, next);
    } catch {
      // Keep the selected language for the current page.
    }
    setLanguage(next);
  };

  return <LocaleContext.Provider value={{ language, changeLanguage, ...localeFormatters[language] }}>
    {children}
  </LocaleContext.Provider>;
}

export const useLocale = () => useContext(LocaleContext);

export function LanguagePicker({ className = '' }) {
  const { language, changeLanguage, t } = useLocale();
  return <label className={'language-picker ' + className}>
    <Languages size={17} aria-hidden="true" />
    <select aria-label={t('Language')} value={language} onChange={(event) => changeLanguage(event.target.value)}>
      {Object.entries(languages).map(([code, label]) => <option lang={code} value={code} key={code}>{label}</option>)}
    </select>
  </label>;
}
