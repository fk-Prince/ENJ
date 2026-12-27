let last = 0;
/** To tell new rows of a form apart. Not crypto.randomUUID(), that only exists with https. */
export const newKey = () => `new-${++last}`;
