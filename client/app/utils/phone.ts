import { getCountries, getCountryCallingCode, getExampleNumber, parsePhoneNumberFromString } from 'libphonenumber-js/max';
import type { CountryCode } from 'libphonenumber-js/max';
import examples from 'libphonenumber-js/examples.mobile.json';

export const HOME_COUNTRY: CountryCode = 'PH';

const names = new Intl.DisplayNames('en', { type: 'region' });
export const countryName = (code: CountryCode) => names.of(code) ?? code;
export const dialCode = (code: CountryCode) => `+${getCountryCallingCode(code)}`;
/** The files are in the package country-flag-icons, see nuxt.config.ts. */
export const flagUrl = (code: CountryCode) => `/flags/${code}.svg`;

/** For the dropdown: the Philippines first, then all others by name. */
export const phoneCountries = () =>
  getCountries()
    .map((value) => ({ value, label: countryName(value), detail: dialCode(value) }))
    .sort((a, b) => Number(b.value === HOME_COUNTRY) - Number(a.value === HOME_COUNTRY) || a.label.localeCompare(b.label));

/** Without a country code in the text, it is read as a number of this country. */
export const readPhone = (text: string, country: CountryCode = HOME_COUNTRY) => parsePhoneNumberFromString(text, country);
/** "0905 123 4567" */
export const examplePhone = (country: CountryCode) => getExampleNumber(country, examples)?.formatNational() ?? '';
/** "+63 977 117 1913" */
export const showPhone = (text: string | null) => (text ? (readPhone(text)?.formatInternational() ?? text) : '');
