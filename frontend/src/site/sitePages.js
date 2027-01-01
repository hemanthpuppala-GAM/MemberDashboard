/** Header page links, identical on Home and every sub-page (design: content.subPages). */
export const SITE_PAGES = [
  { key: "about", label: "About", to: "/about" },
  { key: "mission", label: "Mission", to: "/mission" },
  { key: "meditation", label: "Meditation", to: "/meditation" },
  { key: "wisdom", label: "Wisdom", to: "/wisdom" },
  { key: "wellness", label: "Wellness", to: "/wellness" },
  { key: "events", label: "Events", to: "/events" },
];

/** Utility row above the header (≥NAV_INLINE_MIN) / inside the hamburger menu (below). Donate lives here, not in the page links, so the header never wraps. */
export const UTILITY_LINKS = [
  { label: "✦ Ask Dhyana Mitra", to: "/mitra", accent: true },
  { label: "Calendar 2027", to: "/today" },
  { label: "Member support", to: "/ask" },
  { label: "Volunteer", to: "/volunteer" },
  { label: "Privacy", to: "/privacy" },
  { label: "Grievance", to: "/grievance" },
  { label: "Donate", to: "/donate" },
];

/** Pages whose copy is editable in Admin → CMS → Pages → {page} → Page copy. */
export const EDITABLE_PAGES = ["home", "about", "mission", "meditation", "wisdom", "wellness", "events"];

/** The organisation's mailboxes (GoDaddy cPanel): general enquiries, member help, and giving / receipts. */
export const INFO_EMAIL = "info@goldenagewisdom.org";
export const SUPPORT_EMAIL = "support@goldenagewisdom.org";
export const CONTACT_EMAIL = "contact@goldenagewisdom.org";
/** General enquiries: privacy requests, volunteering. */
export const OFFICIAL_EMAIL = INFO_EMAIL;
export const YOUTUBE_URL = "https://www.youtube.com/@GoldenAgeGurus";
/** Opens the channel with YouTube's "Subscribe?" confirmation already showing. */
export const YOUTUBE_SUBSCRIBE_URL = `${YOUTUBE_URL}?sub_confirmation=1`;
/** "Watch live" goes to the channel's live/streams tab, not the channel home. */
export const YOUTUBE_LIVE_URL = "https://www.youtube.com/@GoldenAgeGurus/streams";

/** Side gutter used by the header / utility row. */
export const GUTTER = "clamp(16px,5vw,72px)";

/** Width at which the page links fit inline in the header (else they move into the menu). */
export const NAV_INLINE_MIN = 1200;
