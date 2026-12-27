/** Today's date in the Philippines as YYYY-MM-DD. Shared so server and browser always agree. */
export const useToday = () =>
  useState('today', () => new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Manila' }));
