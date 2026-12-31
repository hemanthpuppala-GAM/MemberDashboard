import { useEffect, useRef, useState } from "react";
import { Link, useParams } from "react-router-dom";
import { CalendarDays, MapPin, Backpack, Languages, UserRound, Phone, Video, Users } from "lucide-react";
import { SitePage, SiteHeader, Breadcrumb } from "../site/SiteChrome";
import { memberAuthApi, signInAndReturn } from "../lib/memberAuth";
import { useMemberAuth } from "../auth/MemberAuthContext";
import { TYPES, flatErrors, labelOf, placeOf, viewerZone, weekly, whenLines } from "./eventUtil";
import "./hosting.css";

const PAD = "clamp(20px,5vw,72px)";
const keyOf = (slug) => `gaw_event_${slug}`;
const saved = (slug) => {
  try {
    return localStorage.getItem(keyOf(slug)) || "";
  } catch {
    return "";
  }
};
const keep = (slug, token) => {
  try {
    localStorage.setItem(keyOf(slug), token);
  } catch {
    /* storage blocked: the email still opens the details */
  }
};

/**
 * /event/:slug — an approved event held by a volunteer. Address, join link, WhatsApp link and the host's number come
 * only after registering (signed-in members), or from the link in the email (?r=token; &go=whatsapp opens the group as it is set today).
 */
export default function EventPage() {
  const { slug } = useParams();
  const { user, loading } = useMemberAuth();
  const [data, setData] = useState(null);
  const [missing, setMissing] = useState(false);

  useEffect(() => {
    if (loading) return; // a member who registered sees the details on any device
    const q = new URLSearchParams(window.location.search);
    const fromMail = q.get("r");
    // Out of the address bar, so sharing the page never shares someone's private link.
    if (fromMail) window.history.replaceState(window.history.state, "", window.location.pathname);
    memberAuthApi
      .event(slug, fromMail || saved(slug))
      .then((res) => {
        if (fromMail && res.details) keep(slug, fromMail);
        setData(res);
        if (q.get("go") === "whatsapp" && res.details?.whatsapp_url) window.location.assign(res.details.whatsapp_url);
      })
      .catch(() => setMissing(true));
  }, [slug, loading, user?.id]);

  const e = data?.event;
  useEffect(() => {
    if (e) document.title = `${e.title} · Golden Age Wisdom`;
  }, [e]);

  return (
    <SitePage>
      <SiteHeader />
      <Breadcrumb current="Event" />
      <main style={{ padding: `clamp(20px,3vw,40px) ${PAD} 80px`, minHeight: "70vh" }}>
        {missing && (
          <div className="ev-card" style={{ maxWidth: 560 }}>
            <h2 className="serif">This event is not open</h2>
            <p>The link may be old, or the event is still waiting for approval.</p>
            <Link to="/events" className="hf-btn gold">See all events</Link>
          </div>
        )}
        {!missing && !e && <p style={{ color: "#5A5546" }}>Loading…</p>}
        {e && (
          <div className="ev">
            <About e={e} details={data.details} />
            <Side e={e} details={data.details} onDone={(res) => { keep(slug, res.token); setData(res); window.scrollTo({ top: 0, behavior: "smooth" }); }} />
          </div>
        )}
      </main>
    </SitePage>
  );
}

function Fact({ icon: Icon, children }) {
  return (
    <div>
      <Icon size={20} strokeWidth={1.75} aria-hidden="true" />
      <dd>{children}</dd>
    </div>
  );
}

function About({ e, details }) {
  const [day, time] = whenLines(e);
  const mine = viewerZone();
  const [myDay, myTime] = whenLines(e, mine);
  const differs = whenLines(e).join().replace(/,[^,]*$/, "") !== [myDay, myTime].join().replace(/,[^,]*$/, "");
  return (
    <article>
      <p className="ev-kind">{labelOf(TYPES, e.type)}, free for everyone</p>
      <h1 className="serif">{e.title}</h1>
      <dl className="ev-facts">
        <Fact icon={CalendarDays}>
          <strong>{day}</strong>
          <br />
          {time}
          {e.repeat_until && <small>{weekly(e)}. Register once for all the weeks.</small>}
          {differs && <small>For you: {myDay === day ? "" : `${myDay}, `}{myTime}</small>}
        </Fact>
        <Fact icon={e.mode === "online" ? Video : MapPin}>
          {placeOf(e)}
          {e.city_slug && <small><Link to={`/city/${e.city_slug}`}>All sessions in {e.city}</Link></small>}
          {details?.address && <small>{details.address}</small>}
          {details?.map_url && <small><a href={details.map_url} target="_blank" rel="noopener noreferrer">Open the map</a></small>}
        </Fact>
        {e.language && <Fact icon={Languages}>{e.language}</Fact>}
        {e.bring && <Fact icon={Backpack}>Please bring: {e.bring}</Fact>}
        <Fact icon={UserRound}>Hosted by {e.host_name}, volunteer</Fact>
        {details?.contact_phone && <Fact icon={Phone}><a href={`tel:${details.contact_phone}`}>{details.contact_phone}</a></Fact>}
        {e.seats_left !== null && !e.is_over && <Fact icon={Users}>{e.seats_left ? `${e.seats_left} of ${e.capacity} places left` : "All places are taken"}</Fact>}
      </dl>
      <p className="ev-about">{e.description}</p>
    </article>
  );
}

function Side({ e, details, onDone }) {
  const { user } = useMemberAuth();
  if (e.status === "cancelled") {
    return <div className="ev-card"><h2 className="serif">This event is cancelled</h2><p>We are sorry. Please see our other events.</p><Link to="/events" className="hf-btn gold">See all events</Link></div>;
  }
  if (details) {
    return (
      <div className="ev-card done" role="status">
        <h2 className="serif">You are registered</h2>
        <p>
          {details.whatsapp_url
            ? "Now join the WhatsApp group. Your host shares updates there. We also sent you an email with all the details."
            : "We sent you an email with all the details. Your host will share updates with you."}
        </p>
        {details.whatsapp_url && <a href={details.whatsapp_url} target="_blank" rel="noopener noreferrer" className="hf-btn gold">Join the WhatsApp group</a>}
        {details.join_url && <a href={details.join_url} target="_blank" rel="noopener noreferrer" className="hf-btn">Open the online link</a>}
      </div>
    );
  }
  if (e.is_over || e.seats_left === 0) {
    return <div className="ev-card"><h2 className="serif">{e.is_over ? "This event is over" : "This event is full"}</h2><Link to="/events" className="hf-btn gold">See all events</Link></div>;
  }
  return user ? <Register e={e} user={user} onDone={onDone} /> : <SignInFirst e={e} />;
}

function SignInFirst({ e }) {
  return (
    <div className="ev-card">
      <h2 className="serif">Register</h2>
      <p>Please sign in as a member first. If you are new, this makes your free membership.</p>
      <button type="button" className="hf-btn gold" onClick={() => signInAndReturn(`/event/${e.slug}#register`)}>Continue with Google</button>
      <p style={{ fontSize: 13, color: "#5A5546" }}>You come back to this page to finish. {e.mode === "online" ? "You get the joining link" : "You get the full address"} right after you register.</p>
    </div>
  );
}

function Register({ e, user, onDone }) {
  const box = useRef(null);
  const [typed, setTyped] = useState({});
  const [errs, setErrs] = useState({});
  const [busy, setBusy] = useState(false);
  const v = { name: user.name || "", email: user.email || "", phone: user.phone || "", city: "", people: 1, ...typed };
  // Back from Google: on a phone the form is below the details, so bring it into view.
  useEffect(() => {
    if (window.location.hash !== "#register") return;
    window.history.replaceState(window.history.state, "", window.location.pathname);
    box.current?.scrollIntoView({ block: "start" });
  }, []);
  const set = (k) => (ev) => {
    setTyped((o) => ({ ...o, [k]: ev.target.value }));
    setErrs((x) => ({ ...x, [k]: undefined, form: undefined }));
  };

  const submit = async (ev) => {
    ev.preventDefault();
    setBusy(true);
    try {
      onDone(await memberAuthApi.registerForEvent(e.slug, { ...v, city: v.city || null, people: Number(v.people) }));
    } catch (err) {
      const flat = flatErrors(err);
      setErrs({ ...flat, form: flat.event || (Object.keys(flat).length ? "Please check the marked boxes." : err.message) });
      setBusy(false);
    }
  };
  const field = (k, label, props) => (
    <label className="hf-field">
      <span>{label}</span>
      <input className={`hf-input ${errs[k] ? "bad" : ""}`} value={v[k]} onChange={set(k)} {...props} />
      {errs[k] && <small className="hf-err" role="alert">{errs[k]}</small>}
    </label>
  );

  return (
    <form ref={box} className="ev-card" style={{ scrollMarginTop: 96 }} onSubmit={submit} noValidate>
      <h2 className="serif">Register</h2>
      <p>It is free. {e.mode === "online" ? "You get the joining link" : "You get the full address"} right after you register.</p>
      {field("name", "Your name *", { autoComplete: "name" })}
      {field("phone", "WhatsApp number *", { type: "tel", autoComplete: "tel" })}
      {user.email
        ? <p style={{ overflowWrap: "anywhere" }}>The details go to your member email: <strong>{user.email}</strong></p>
        : field("email", "Email *", { type: "email", autoComplete: "email" })}
      {field("city", "City", { autoComplete: "address-level2" })}
      <label className="hf-field">
        <span>How many people are coming? *</span>
        <select className="hf-input" value={v.people} onChange={set("people")}>
          {Array.from({ length: Math.min(10, e.seats_left ?? 10) }, (_, i) => <option key={i} value={i + 1}>{i + 1}</option>)}
        </select>
        {errs.people && <small className="hf-err" role="alert">{errs.people}</small>}
      </label>
      {errs.form && <p className="hf-err" role="alert">{errs.form}</p>}
      <button type="submit" className="hf-btn gold" disabled={busy}>{busy ? "Registering…" : "Register"}</button>
      <p style={{ fontSize: 13, color: "#5A5546" }}>Your name, phone, email and city are shared with the host of this event and our team, only for this event.</p>
    </form>
  );
}
