/** Shared by the public event page, the volunteer's "My events" and Admin → Event requests. */
export const TYPES = [
  ["meditation", "Meditation"],
  ["gathering", "Gathering"],
  ["workshop", "Workshop"],
  ["other", "Other"],
];
export const MODES = [
  ["in_person", "In person"],
  ["online", "Online"],
  ["both", "Both"],
];
export const STATUS = {
  pending: "Waiting for approval",
  changes: "Changes needed",
  approved: "Approved",
  declined: "Not approved",
  cancelled: "Cancelled",
};
export const ZONES = [
  ["Asia/Kolkata", "India"],
  ["Asia/Dubai", "UAE"],
  ["Europe/London", "UK"],
  ["America/New_York", "USA Eastern"],
  ["America/Chicago", "USA Central"],
  ["America/Denver", "USA Mountain"],
  ["America/Los_Angeles", "USA Pacific"],
  ["Asia/Singapore", "Singapore"],
  ["Australia/Sydney", "Australia (Sydney)"],
];

export const labelOf = (list, key) => list.find(([k]) => k === key)?.[1] ?? key;

export function viewerZone() {
  const z = Intl.DateTimeFormat().resolvedOptions().timeZone || "Asia/Kolkata";
  return z === "Asia/Calcutta" ? "Asia/Kolkata" : z;
}

/** "Sunday, 10 January 2027" and "6:30 AM – 8:00 AM, India time", on the clock of `zone`. */
export function whenLines(e, zone = e.timezone) {
  const a = new Date(e.starts_at);
  const b = new Date(e.ends_at);
  const day = (d) => d.toLocaleDateString("en-GB", { weekday: "long", day: "numeric", month: "long", year: "numeric", timeZone: zone });
  const time = (d) => d.toLocaleTimeString("en-US", { hour: "numeric", minute: "2-digit", timeZone: zone });
  const place = labelOf(ZONES, zone).replace(/_/g, " ");
  const end = day(a) === day(b) ? time(b) : `${day(b)}, ${time(b)}`;
  return [day(a), `${time(a)} – ${end}, ${place} time`];
}

/** "Every Sunday until 28 March 2027" for a weekly event, else "". */
export const weekly = (e) =>
  e.repeat_until
    ? `Every ${new Date(e.starts_at).toLocaleDateString("en-GB", { weekday: "long", timeZone: e.timezone })} until ${new Date(`${e.repeat_until}T12:00:00Z`).toLocaleDateString("en-GB", { day: "numeric", month: "long", year: "numeric", timeZone: "UTC" })}`
    : "";

export const placeOf = (e) =>
  e.mode === "online" ? "Online" : [e.venue, e.city].filter(Boolean).join(", ") + (e.mode === "both" ? " and online" : "");

/** Laravel's { field: [message] } → { field: message }. */
export const flatErrors = (err) =>
  Object.fromEntries(Object.entries(err.errors ?? {}).map(([k, v]) => [k, Array.isArray(v) ? v[0] : String(v)]));

export const waNumber = (phone) => {
  const d = String(phone || "").replace(/\D/g, "").replace(/^0+/, "");
  return d.length === 10 ? `91${d}` : d;
};
