/** The detox journey is open on the main website and the test site. To hide it on the main website: set OPEN to false. */
const OPEN = true;
export const SHOW_DETOX = OPEN || import.meta.env.BASE_URL !== "/";
