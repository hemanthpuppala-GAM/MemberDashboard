// Writes the 2027 phone calendars (public/cal/*.ics) from src/today/calendar2027.json: one per region
// (daily sessions + special days) and "days" (special days only).
// Change the JSON, raise REV, run `node scripts/make-calendar.mjs`, commit. People who subscribed get the change by
// themselves, usually within a day. Never rename the files or the UIDs: phones already point at them.
import { readFileSync, writeFileSync } from "node:fs";

const REV = 0;
const STAMP = "20261230T000000Z";
const PAGE = "https://goldenagewisdom.org/today";
const at = (p) => new URL(p, import.meta.url);
const cal = JSON.parse(readFileSync(at("../src/today/calendar2027.json"), "utf8"));

const esc = (s) => s.replace(/[\\;,]/g, "\\$&").replace(/\n/g, "\\n");
/** Lines over 75 bytes continue on the next line after a space, never inside a letter. */
function fold(line) {
  const out = [];
  let cur = "";
  let size = 0;
  for (const ch of line) {
    const n = Buffer.byteLength(ch);
    if (size + n > 73) {
      out.push(cur);
      cur = " ";
      size = 1;
    }
    cur += ch;
    size += n;
  }
  return [...out, cur].join("\r\n");
}

const fixed = (id, off, name) => ["BEGIN:VTIMEZONE", `TZID:${id}`, "BEGIN:STANDARD", "DTSTART:19700101T000000", `TZOFFSETFROM:${off}`, `TZOFFSETTO:${off}`, `TZNAME:${name}`, "END:STANDARD", "END:VTIMEZONE"];
const usa = (id, std, dst, a, b) => [
  "BEGIN:VTIMEZONE", `TZID:${id}`,
  "BEGIN:DAYLIGHT", "DTSTART:20070311T020000", "RRULE:FREQ=YEARLY;BYMONTH=3;BYDAY=2SU", `TZOFFSETFROM:${std}`, `TZOFFSETTO:${dst}`, `TZNAME:${b}`, "END:DAYLIGHT",
  "BEGIN:STANDARD", "DTSTART:20071104T020000", "RRULE:FREQ=YEARLY;BYMONTH=11;BYDAY=1SU", `TZOFFSETFROM:${dst}`, `TZOFFSETTO:${std}`, `TZNAME:${a}`, "END:STANDARD",
  "END:VTIMEZONE",
];
const ZONES = {
  "Asia/Kolkata": fixed("Asia/Kolkata", "+0530", "IST"),
  "Asia/Dubai": fixed("Asia/Dubai", "+0400", "GST"),
  "Europe/London": [
    "BEGIN:VTIMEZONE", "TZID:Europe/London",
    "BEGIN:DAYLIGHT", "DTSTART:19960331T010000", "RRULE:FREQ=YEARLY;BYMONTH=3;BYDAY=-1SU", "TZOFFSETFROM:+0000", "TZOFFSETTO:+0100", "TZNAME:BST", "END:DAYLIGHT",
    "BEGIN:STANDARD", "DTSTART:19961027T020000", "RRULE:FREQ=YEARLY;BYMONTH=10;BYDAY=-1SU", "TZOFFSETFROM:+0100", "TZOFFSETTO:+0000", "TZNAME:GMT", "END:STANDARD",
    "END:VTIMEZONE",
  ],
  "America/New_York": usa("America/New_York", "-0500", "-0400", "EST", "EDT"),
  "America/Chicago": usa("America/Chicago", "-0600", "-0500", "CST", "CDT"),
  "America/Los_Angeles": usa("America/Los_Angeles", "-0800", "-0700", "PST", "PDT"),
};

const ymd = (d) => d.replaceAll("-", "");
const nextDay = (d) => new Date(Date.parse(d) + 864e5).toISOString().slice(0, 10);
const event = (uid, lines) => ["BEGIN:VEVENT", `UID:${uid}@goldenagewisdom.org`, `DTSTAMP:${STAMP}`, `SEQUENCE:${REV}`, ...lines, `URL:${PAGE}`, "END:VEVENT"];

const allDay = (uid, date, title, about) =>
  event(uid, [`DTSTART;VALUE=DATE:${ymd(date)}`, `DTEND;VALUE=DATE:${ymd(nextDay(date))}`, `SUMMARY:${esc(title)}`, `DESCRIPTION:${esc(about)}`, "TRANSP:TRANSPARENT"]);

/** The repeat rule's end must be in UTC: the moment the last session starts. */
function untilUtc(date, start, tz) {
  const guess = Date.parse(`${date}T${start}:00Z`);
  const wall = new Date(guess).toLocaleString("sv-SE", { timeZone: tz });
  return `${new Date(guess - (Date.parse(`${wall.replace(" ", "T")}Z`) - guess)).toISOString().replace(/[-:]/g, "").slice(0, 15)}Z`;
}
function daily(uid, title, about, { start, end, from = "2027-01-01", until = "2027-12-31" }, tz) {
  const t = (d, h) => `${ymd(d)}T${h.replace(":", "")}00`;
  return event(uid, [
    `DTSTART;TZID=${tz}:${t(from, start)}`, `DTEND;TZID=${tz}:${t(from, end)}`, `RRULE:FREQ=DAILY;UNTIL=${untilUtc(until, start, tz)}`,
    `SUMMARY:${esc(title)}`, `DESCRIPTION:${esc(about)}`, "TRANSP:TRANSPARENT",
    "BEGIN:VALARM", "ACTION:DISPLAY", `DESCRIPTION:${esc(title)}`, "TRIGGER:-PT10M", "END:VALARM",
  ]);
}

const special = [
  ...cal.months.map((m, i) => allDay(`gaw-2027-sutra-${i + 1}`, `2027-${String(i + 1).padStart(2, "0")}-01`, `సూత్రం ${i + 1} · ${m.theme}`, `${m.sutra.join("\n")}\n\n${PAGE}`)),
  ...cal.days.map((d) => allDay(`gaw-2027-day-${ymd(d.date)}`, d.date, `${d.en} · ${d.te}`, cal.fullMoons.includes(d.date) ? `Full moon night (India)\n${PAGE}` : PAGE)),
  ...cal.fullMoons.filter((d) => !cal.days.some((x) => x.date === d)).map((d) => allDay(`gaw-2027-moon-${ymd(d)}`, d, "Full moon night · పౌర్ణమి", `India\n${PAGE}`)),
].flat();

function write(id, name, zones, body) {
  const lines = [
    "BEGIN:VCALENDAR", "VERSION:2.0", "PRODID:-//Golden Age Wisdom//Calendar 2027//EN", "CALSCALE:GREGORIAN", "METHOD:PUBLISH",
    `NAME:${name}`, `X-WR-CALNAME:${name}`, "COLOR:goldenrod", "X-APPLE-CALENDAR-COLOR:#C9A24A", "REFRESH-INTERVAL;VALUE=DURATION:PT12H", "X-PUBLISHED-TTL:PT12H",
    ...zones.flatMap((z) => ZONES[z]), ...body, "END:VCALENDAR",
  ];
  writeFileSync(at(`../public/cal/golden-age-${id}.ics`), lines.map(fold).join("\r\n") + "\r\n");
}

const join = `Free. Join here: ${PAGE}`;
write("days", "Golden Age 2027", [], special);
for (const r of cal.regions) {
  write(r.id, "Golden Age 2027", [...new Set([r.tz, ...cal.world.map((w) => w.tz)])], [
    ...r.morning.flatMap((m, i) => daily(`gaw-morning-${r.id}${i ? `-${i + 1}` : ""}`, "Brahma Muhurta meditation · బ్రహ్మ ముహూర్త ధ్యానం", join, m, r.tz)),
    ...cal.world.flatMap((w) => daily(`gaw-${w.id}`, `${w.title} · ${w.te}`, join, w, w.tz)),
    ...special,
  ]);
}
