/** Finds places in the Philippines and their address, with the free service Photon (OpenStreetMap). It needs no key. */
const PHOTON = 'https://photon.komoot.io';
const PHILIPPINES = '116.9,4.5,126.7,21.2';

export interface Spot {
  lat: number;
  lng: number;
}
export interface FoundPlace extends Spot {
  name: string;
  detail: string;
  /** Like "house", "street" or "city". */
  type: string;
  street: string;
  zip_code: string;
  city: string;
  /** Whatever could be the barangay. */
  areas: string[];
  /** Whatever could be the province. */
  regions: string[];
}

interface PhotonAnswer {
  features: { geometry: { coordinates: [number, number] }; properties: Record<string, string | undefined> }[];
}

const read = ({ features }: PhotonAnswer): FoundPlace[] => features
  .filter(({ properties }) => properties.countrycode === 'PH')
  .map(({ geometry: { coordinates: [lng, lat] }, properties: { name = '', street, housenumber, locality, district, city, county, state, postcode, type = '' } }) => {
    const road = [housenumber, street ?? (type === 'street' ? name : '')].filter(Boolean).join(' ');
    return {
      lat, lng, type,
      name: name || road,
      detail: [...new Set([name ? road : '', district ?? locality, city ?? county, state])].filter((part) => part && part !== name).join(', '),
      street: road,
      zip_code: /^\d{4}$/.test(postcode ?? '') ? postcode! : '',
      city: city ?? (['city', 'county'].includes(type) ? name : ''),
      areas: [locality, district, ['locality', 'district'].includes(type) ? name : ''].filter((part): part is string => !!part),
      regions: [state, county].filter((part): part is string => !!part),
    };
  });

export const searchMap = async (text: string, near?: Spot, limit = 6) =>
  read(await $fetch<PhotonAnswer>(`${PHOTON}/api`, { query: { q: text, limit, lang: 'en', bbox: PHILIPPINES, ...(near ? { lat: near.lat, lon: near.lng } : {}) }, timeout: 8000 }));

export const placeAt = async ({ lat, lng }: Spot) =>
  read(await $fetch<PhotonAnswer>(`${PHOTON}/reverse`, { query: { lat, lon: lng, lang: 'en' }, timeout: 8000 }))[0];

/** "City of Peñablanca" and "Penablanca City" are the same. */
const plain = (text: string) => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
  .replace(/\b(island garden |science )?(city|municipality|province) of\b|\b(city|barangay|brgy|bgy|sto|sta|santo|santa)\b\.?/g, (word) => (/^st|^sant/.test(word) ? 's' : ''))
  .replace(/[^a-z0-9]+/g, ' ').trim();

/** The city in our own list that is meant, by province. Undefined when it isn't sure, because many names are there twice. */
export const matchCity = (places: Record<string, Record<string, string | null>>, found: FoundPlace) => {
  // A province can have the name of a city, like Cebu.
  if (!found.city || (found.type === 'county' && places[found.city])) return;
  const name = plain(found.city);
  const all = Object.entries(places).flatMap(([province, cities]) => Object.keys(cities).filter((city) => plain(city) === name).map((city) => ({ province, city })));
  const regions = found.regions.map(plain);
  const near = all.filter(({ province }) => regions.includes(plain(province)));
  const exact = all.filter(({ city }) => city === found.city && city.endsWith(' City'));
  return [near, all, exact].find((list) => list.length === 1)?.[0];
};

/** "Barangay 5 Poblacion" is 5, and "Rizal (Pob.)" is Rizal. */
const plainBarangay = (text: string) => plain(text).replace(/\b(poblacion|pob)\b/g, '').replace(/ +/g, ' ').trim() || plain(text);

export const matchBarangay = (barangays: string[], found: FoundPlace) => {
  // The first area is the smallest one, so it goes first.
  for (const area of found.areas) {
    const same = barangays.find((name) => plain(name) === plain(area)) ?? barangays.find((name) => plainBarangay(name) === plainBarangay(area));
    if (same) return same;
    // "Barangay 5" is 5-A, when there is only one with that number.
    const number = plainBarangay(area).match(/^\d+$/)?.[0];
    const parts = number ? barangays.filter((name) => new RegExp(`^${number} [a-z]$`).test(plainBarangay(name))) : [];
    if (parts.length === 1) return parts[0];
  }
  // "76-A Bucana" is Bucana.
  const areas = found.areas.map(plainBarangay);
  return barangays.filter((name) => plainBarangay(name).length > 3 && areas.some((area) => ` ${area} `.includes(` ${plainBarangay(name)} `))).sort((a, b) => b.length - a.length)[0];
};
