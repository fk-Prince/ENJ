/** Whether the login dialog is open. Shared by every "Log in" button. */
export const useLoginDialog = () => useState('login-dialog-open', () => false);
