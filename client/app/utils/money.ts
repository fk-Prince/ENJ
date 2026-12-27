const PESO = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'PHP' });
/** "₱5,000.00" */
export const peso = (amount: number) => PESO.format(amount);
