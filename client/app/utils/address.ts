import type { Address } from '~/api/types';

/** The fields of an address in a form. */
export const addressForm = (address?: Partial<Address> | null) => ({
  province: address?.province ?? '', city: address?.city ?? '', barangay: address?.barangay ?? '', street: address?.street ?? '', zip_code: address?.zip_code ?? '',
});
export type AddressFormData = ReturnType<typeof addressForm>;

/** "Roxas Avenue, Buhangin, Davao City, Davao del Sur 8000" */
export const addressText = (address?: Partial<Address> | null) => {
  const { street, barangay, city, province, zip_code } = address ?? {};
  return [[street, barangay, city, province].filter(Boolean).join(', '), zip_code].filter(Boolean).join(' ');
};
