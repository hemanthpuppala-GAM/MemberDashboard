/**
 * The detox journey is on the test site only until it has been tried and approved.
 * To open it on the main website: set OPEN to true.
 */
const OPEN = false;
export const SHOW_DETOX = OPEN || import.meta.env.BASE_URL !== "/";
