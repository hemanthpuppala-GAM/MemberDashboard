import { useEffect, useMemo, useState } from "react";
import { Link } from "react-router-dom";
import cal from "./calendar2027.json";
import { useMemberSchedule } from "../user/useMemberSchedule";
import { visitorZone } from "../site/liveSessions";
import CalendarBook from "./CalendarBook";
import GoldenRules from "./GoldenRules";
import { drawLeaf } from "./shareLeaf";
import "./today.css";

/** /today: the 2027 calendar on a phone. Today's date, the month's sutra, the next session, the month, and
    "keep it on my phone" (calendar files in public/cal, made by scripts/make-calendar.mjs from the same JSON). */

const BASE = import.meta.env.BASE_URL;
const ART = `${BASE}site/assets/cal2027/`;
const WEEK_TE = ["ఆదివారం", "సోమవారం", "మంగళవారం", "బుధవారం", "గురువారం", "శుక్రవారం", "శనివారం"];
const two = (n) => String(n).padStart(2, "0");
const iso = (d) => `${d.getFullYear()}-${two(d.getMonth() + 1)}-${two(d.getDate())}`;
const dayOf = Object.fromEntries(cal.days.map((d) => [d.date, d]));
const moons = new Set(cal.fullMoons);
const shortDate = (s) => `${Number(s.slice(8))} ${cal.months[Number(s.slice(5, 7)) - 1].en.slice(0, 3)}`;

const ua = navigator.userAgent;
const IS_IOS = /iPhone|iPad|iPod/.test(ua) || (/Macintosh/.test(ua) && navigator.maxTouchPoints > 1);
const IS_ANDROID = /Android/.test(ua);
const standalone = () => window.matchMedia("(display-mode: standalone)").matches || navigator.standalone === true;

const offset = (tz, t) => {
  try {
    return new Intl.DateTimeFormat("en-US", { timeZone: tz, timeZoneName: "longOffset" }).formatToParts(t).find((p) => p.type === "timeZoneName").value;
  } catch {
    return tz;
  }
};
/** The region on the same clock as this phone, else India. */
const myRegion = () => {
  const tz = visitorZone();
  const now = Date.now();
  return cal.regions.find((r) => r.tz === tz) || cal.regions.find((r) => offset(r.tz, now) === offset(tz, now)) || cal.regions[0];
};

/** While this page is open, "Add to Home Screen" makes an icon that opens Today, not the home page. */
function useTodayIcon() {
  useEffect(() => {
    const link = document.querySelector('link[rel="manifest"]');
    const name = document.querySelector('meta[name="apple-mobile-web-app-title"]');
    const old = [link?.getAttribute("href"), name?.content, document.title];
    link?.setAttribute("href", `${BASE}today.webmanifest`);
    if (name) name.content = "Golden Today";
    document.title = "Today · Golden Age calendar 2027";
    return () => {
      if (old[0]) link.setAttribute("href", old[0]);
      if (name) name.content = old[1];
      document.title = old[2];
    };
  }, []);
  const [prompt, setPrompt] = useState(null);
  useEffect(() => {
    const keep = (e) => {
      e.preventDefault();
      setPrompt(e);
    };
    window.addEventListener("beforeinstallprompt", keep);
    return () => window.removeEventListener("beforeinstallprompt", keep);
  }, []);
  return prompt && (() => prompt.prompt().finally(() => setPrompt(null)));
}

function Month({ today }) {
  const start = today.slice(0, 4) === "2027" ? Number(today.slice(5, 7)) - 1 : 0;
  const [m, setM] = useState(start);
  const month = cal.months[m];
  const lead = new Date(2027, m, 1).getDay();
  const count = new Date(2027, m + 1, 0).getDate();
  const id = (d) => `2027-${two(m + 1)}-${two(d)}`;
  const list = Array.from({ length: count }, (_, i) => id(i + 1)).filter((d) => dayOf[d] || moons.has(d));
  return (
    <section className="td-card" aria-label="Month">
      <div className="td-mhead">
        <button type="button" onClick={() => setM(m - 1)} disabled={m === 0} aria-label="Previous month">‹</button>
        <h2>
          {month.en} <span lang="te">{month.te}</span>
        </h2>
        <button type="button" onClick={() => setM(m + 1)} disabled={m === 11} aria-label="Next month">›</button>
      </div>
      <div className="td-grid">
        {["S", "M", "T", "W", "T", "F", "S"].map((d, i) => (
          <i key={i} aria-hidden="true">{d}</i>
        ))}
        {Array.from({ length: lead }, (_, i) => <span key={`x${i}`} />)}
        {Array.from({ length: count }, (_, i) => {
          const d = id(i + 1);
          const cls = [(lead + i) % 7 === 0 && "su", dayOf[d] && "sp", moons.has(d) && "mo", d === today && "now"].filter(Boolean).join(" ");
          return <b key={d} className={cls} aria-current={d === today ? "date" : undefined}>{i + 1}</b>;
        })}
      </div>
      {list.length > 0 && (
        <ul className="td-days">
          {list.map((d) => (
            <li key={d}>
              <b className={moons.has(d) ? "mo" : "sp"}>{Number(d.slice(8))}</b>
              <span>
                {dayOf[d]?.en || "Full moon night"} <em lang="te">{dayOf[d]?.te || "పౌర్ణమి"}</em>
              </span>
            </li>
          ))}
        </ul>
      )}
    </section>
  );
}

/** Google Calendar's "new event" screen, filled in; it repeats daily and uses the person's own reminder. */
function googleEvent(title, s, tz, today) {
  const day = (today < "2027-01-01" ? "2027-01-01" : today).replaceAll("-", "");
  const t = (h) => `${day}T${h.replace(":", "")}00`;
  const q = new URLSearchParams({
    action: "TEMPLATE", text: title, dates: `${t(s.start)}/${t(s.end)}`, ctz: tz, recur: "RRULE:FREQ=DAILY;UNTIL=20271231T235900Z",
    details: "Golden Age. Free. Join here: https://goldenagewisdom.org/today",
  });
  return `https://calendar.google.com/calendar/render?${q}`;
}

function OnMyPhone({ today }) {
  const [region, setRegion] = useState(() => myRegion().id);
  const [all, setAll] = useState(true);
  const r = cal.regions.find((x) => x.id === region);
  const file = `${BASE}cal/golden-age-${all ? region : "days"}.ics`;
  const feed = `webcal://${window.location.host}${file}`;
  const morning = r.morning.find((s) => !s.until || s.until >= today) || r.morning.at(-1);
  const google = (
    <a key="g" className="td-btn" href={`https://calendar.google.com/calendar/r?cid=${encodeURIComponent(feed)}`} target="_blank" rel="noopener noreferrer">
      Add to Google Calendar
    </a>
  );
  const apple = (
    <a key="a" className="td-btn" href={feed}>
      Add to iPhone calendar
    </a>
  );
  return (
    <section className="td-card" id="phone">
      <h2>Keep it on my phone</h2>
      <p className="td-te" lang="te">ఈ క్యాలెండర్ మీ ఫోన్‌లో</p>
      <div className="td-pick" role="group" aria-label="What to add">
        <button type="button" aria-pressed={all} onClick={() => setAll(true)}>Everything</button>
        <button type="button" aria-pressed={!all} onClick={() => setAll(false)}>Special days only</button>
      </div>
      {all && (
        <label className="td-region">
          Where do you live?
          <select value={region} onChange={(e) => setRegion(e.target.value)}>
            {cal.regions.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}
          </select>
        </label>
      )}
      {IS_IOS ? apple : IS_ANDROID ? google : [google, apple]}
      {IS_IOS && <p className="td-note">Tap Subscribe, then Add. Sessions remind you 10 minutes before. If they do not, open this calendar’s settings and turn off “Remove Alarms”.</p>}
      {!IS_IOS && <p className="td-note">Google asks “Add calendar?”. Tap Add. It can take a few minutes to appear on your phone.</p>}
      <p className="td-note">
        Did not work? <a href={file} download={`Golden-Age-2027-${all ? region : "special-days"}.ics`}>Download the calendar file</a> and open it.
      </p>
      {all && !IS_IOS && (
        <div className="td-remind">
          <h3>Want a reminder too?</h3>
          <p>Tap a session, then Save.</p>
          {[{ title: "Brahma Muhurta meditation", s: morning, tz: r.tz }, ...cal.world.map((w) => ({ title: w.title, s: w, tz: w.tz }))].map((x) => (
            <a key={x.title} href={googleEvent(x.title, x.s, x.tz, today)} target="_blank" rel="noopener noreferrer">
              {x.title} <span aria-hidden="true">+</span>
            </a>
          ))}
        </div>
      )}
    </section>
  );
}

/** The calendar widget every phone already has shows our sessions and days once the calendar above is added. */
function Widget() {
  const iphone = [
    <>Hold an empty spot on the home screen</>,
    <>Tap <b>Edit</b>, then <b>Add Widget</b></>,
    <>Choose <b>Calendar</b>, pick a size, tap <b>Add Widget</b></>,
  ];
  const android = [
    <>Hold an empty spot on the home screen</>,
    <>Tap <b>Widgets</b>, then <b>Google Calendar</b></>,
    <>Drag <b>Schedule</b> or <b>Month</b> to the screen</>,
  ];
  const kinds = [!IS_ANDROID && ["iPhone", iphone], !IS_IOS && ["Android", android]].filter(Boolean);
  return (
    <section className="td-card">
      <h2>See it as a widget</h2>
      <p className="td-te" lang="te">హోమ్ స్క్రీన్ విడ్జెట్</p>
      <p className="td-note">First add the calendar above. Then your phone’s own calendar widget shows our sessions and special days.</p>
      {kinds.map(([name, steps]) => (
        <div key={name}>
          {kinds.length > 1 && <h3 className="td-kind">{name}</h3>}
          <ol className="td-steps">{steps.map((x, i) => <li key={i}>{x}</li>)}</ol>
        </div>
      ))}
    </section>
  );
}

/** Today's leaf as a picture: the share sheet where the phone has one, else a download. */
function ShareToday({ leaf }) {
  const [file, setFile] = useState(null);
  const key = JSON.stringify(leaf);
  // Drawn ahead of the tap: phones open the share sheet only straight after one.
  useEffect(() => {
    let on = true;
    drawLeaf(JSON.parse(key))
      .then((b) => on && b && setFile(new File([b], `Golden-Age-${leaf.date}-${leaf.month.replace(" ", "-")}.jpg`, { type: "image/jpeg" })))
      .catch(() => {});
    return () => {
      on = false;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [key]);
  if (!file) return null;
  const canShare = (IS_IOS || IS_ANDROID) && navigator.canShare?.({ files: [file] });
  const tap = () => {
    if (canShare) return navigator.share({ files: [file] }).catch(() => {});
    const a = document.createElement("a");
    a.href = URL.createObjectURL(file);
    a.download = file.name;
    a.click();
    return setTimeout(() => URL.revokeObjectURL(a.href), 5000);
  };
  return <button type="button" className="td-share" onClick={tap}>{canShare ? "Share today’s page" : "Save today’s page"}</button>;
}

function HomeIcon({ install }) {
  const [done] = useState(standalone);
  if (done) return null;
  return (
    <section className="td-card">
      <h2>Open Today with one tap</h2>
      <p className="td-te" lang="te">హోమ్ స్క్రీన్ మీద పెట్టుకోండి</p>
      {install ? (
        <button type="button" className="td-btn" onClick={install}>Put it on my home screen</button>
      ) : (
        <ol className="td-steps">
          <li>{IS_IOS ? <>Tap the <b>Share</b> button in Safari</> : <>Tap the <b>⋮</b> menu in Chrome</>}</li>
          <li>Choose <b>Add to Home Screen</b></li>
          <li>Tap <b>Add</b></li>
        </ol>
      )}
    </section>
  );
}

export default function TodayPage() {
  const { sits, zoom, now } = useMemberSchedule();
  const install = useTodayIcon();
  const d = new Date(now);
  const today = iso(d);
  const in27 = today.slice(0, 4) === "2027";
  const mi = in27 ? d.getMonth() : today < "2027" ? 0 : d.getMonth();
  const month = cal.months[mi];
  const special = dayOf[today];
  const upcoming = cal.days.find((x) => x.date > today);
  const nth = Math.round((Date.UTC(d.getFullYear(), d.getMonth(), d.getDate()) - Date.UTC(2027, 0, 1)) / 864e5);

  // World sessions for everyone; an early-morning sit only where it is early morning.
  const mine = useMemo(() => {
    const here = offset(visitorZone(), now);
    const regional = (s) => s.region !== "Worldwide" && (s.tz !== "Asia/Kolkata" || /brahma/i.test(s.title));
    return sits.filter((s) => !regional(s) || offset(s.tz, now) === here);
  }, [sits, now]);
  const name = (s) => (/^(USA|United|UK|UAE|Brahma)/.test(s.title) ? "Brahma Muhurta meditation" : s.title);
  const [first, ...rest] = mine;

  return (
    <div className="td">
      <header className="td-top">
        <Link to="/" className="td-brand">
          <img src={`${ART}coin.webp`} alt="" width="38" height="38" />
          <span>Golden Age <small>Calendar 2027</small></span>
        </Link>
        <a href="#phone" className="td-chip">Add to phone</a>
      </header>
      <main>
        <section className="td-hero">
          <img src={`${ART}${two(mi + 1)}.webp`} alt="Guruji Dr. Harikrishna" width="900" height="799" />
          <div className="td-date">
            <b>{d.getDate()}</b>
            <div>
              <h1>{d.toLocaleDateString("en-GB", { weekday: "long" })}</h1>
              <p>
                {cal.months[d.getMonth()].en} {d.getFullYear()}
              </p>
              <p lang="te">
                {cal.months[d.getMonth()].te} · {WEEK_TE[d.getDay()]}
              </p>
            </div>
          </div>
          {(special || moons.has(today)) && (
            <p className="td-special">
              {special?.en || "Full moon night"} <span lang="te">{special?.te || "పౌర్ణమి"}</span>
            </p>
          )}
          {in27 && (
            <p className="td-round">
              Lamp {nth + 1} of 365 <span>Day {(nth % 41) + 1} of 41</span>
            </p>
          )}
          {in27 && (
            <ShareToday
              key={today}
              leaf={{
                art: `${ART}${two(mi + 1)}.webp`,
                logo: `${ART}coin.webp`,
                date: d.getDate(),
                weekday: d.toLocaleDateString("en-GB", { weekday: "long" }),
                month: `${month.en} 2027`,
                telugu: `${month.te} · ${WEEK_TE[d.getDay()]}`,
                special: special ? `${special.en} · ${special.te}` : moons.has(today) ? "Full moon night · పౌర్ణమి" : "",
                sutra: month.sutra,
                lamp: `Lamp ${nth + 1} of 365`,
              }}
            />
          )}
          {today < "2027" && <p className="td-round">Our 2027 calendar begins on 1 January</p>}
        </section>

        <section className="td-sutra">
          <h2>
            <span lang="te">సూత్రం {mi + 1}</span> · {month.theme}
          </h2>
          <p lang="te">
            {month.sutra[0]}
            <strong>{month.sutra[1]}</strong>
          </p>
        </section>

        {first && (
          <section className="td-next">
            <h2>{first.live ? "Live now" : "Next session"}</h2>
            <p className="td-name">{name(first)}</p>
            <p className="td-time">
              {first.startLocal} <span>{first.live ? `until ${first.endLocal}` : `${first.day} · ${first.inLabel}`}</span>
            </p>
            <a className="td-btn" href={first.joinUrl} target="_blank" rel="noopener noreferrer">
              {first.kind === "youtube" ? "Watch on YouTube" : "Join on Zoom"}
            </a>
            {first.kind === "zoom" && zoom.id && (
              <p className="td-zoom">
                Meeting ID {zoom.id} · Passcode {zoom.passcode}
              </p>
            )}
            <ul>
              {rest.map((s) => (
                <li key={`${s.title}${s.tz}`}>
                  <a href={s.joinUrl} target="_blank" rel="noopener noreferrer">
                    <b>{s.startLocal}</b> {name(s)}
                  </a>
                </li>
              ))}
            </ul>
            <small>Every day, free. Times are in your phone’s own time.</small>
          </section>
        )}

        <CalendarBook start={in27 ? mi + 1 : 0} />

        <Month key={today.slice(0, 7)} today={today} />
        {upcoming && (
          <p className="td-up">
            Next special day: <b>{upcoming.en}</b>, {shortDate(upcoming.date)}
          </p>
        )}

        <a className="td-ask" href={month.clip} target="_blank" rel="noopener noreferrer">
          <small>Guruji answers</small>
          <b>{month.question}</b>
          <span>▶ His talk in {month.clipLang}, at that exact moment</span>
        </a>

        <GoldenRules key={today} today={today} />

        <OnMyPhone today={today} />
        <Widget />
        <HomeIcon install={install} />

        <section className="td-card td-lock">
          <img src={`${ART}lock/${two(mi + 1)}.jpg`} alt={`${month.en} lock-screen picture`} width="1290" height="2796" loading="lazy" />
          <div>
            <h2>{month.en} on my lock screen</h2>
            <p className="td-te" lang="te">లాక్ స్క్రీన్ చిత్రం</p>
            <a className="td-btn" href={`${ART}lock/${two(mi + 1)}.jpg`} download={`Golden-Age-${month.en}-2027.jpg`}>Save picture</a>
          </div>
        </section>
      </main>
      <footer>
        <a href="https://www.youtube.com/@GoldenAgeGurus" target="_blank" rel="noopener noreferrer">YouTube</a>
        <a href="https://www.instagram.com/golden.age.spiritual.movement/" target="_blank" rel="noopener noreferrer">Instagram</a>
        <Link to="/">goldenagewisdom.org</Link>
      </footer>
    </div>
  );
}
