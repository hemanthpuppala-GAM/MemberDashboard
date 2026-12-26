import { useEffect, useRef, useState } from "react";
import { Link } from "react-router-dom";
import { SitePage, SiteHeader, Breadcrumb, SiteFooter } from "../SiteChrome";
import { useViewportWidth } from "../useViewport";
import { OFFICIAL_EMAIL } from "../sitePages";
import { publicApi } from "../../lib/api";
import { useLanguage } from "../../lib/LanguageContext";
import { useSiteContent } from "../useSiteContent";
import "./volunteer.css";
import CmsExtraSections from "../cms/CmsExtraSections";
import { VOLUNTEER_LANGS, VOLUNTEER_TEXT } from "./volunteerI18n";

const PAD = "clamp(20px,5vw,72px)";
const KICKER = { display: "inline-flex", alignItems: "center", gap: 10, fontSize: 11, fontWeight: 700, letterSpacing: ".3em", textTransform: "uppercase", color: "#7A5E22" };
const LABEL = { display: "inline-flex", alignItems: "center", gap: 10, fontSize: 10.5, fontWeight: 700, letterSpacing: ".2em", textTransform: "uppercase", color: "#7A5E22" };
const FIELD_LABEL = { fontSize: 12.5, fontWeight: 600, color: "#3A3128" };
const FIELD_ERR = { fontSize: 12.5, fontWeight: 500, lineHeight: 1.4, color: "#9B2C2C" };
const CARD = { borderRadius: 22, background: "rgba(255,253,248,.7)", border: "1px solid rgba(255,255,255,.75)", boxShadow: "0 1px 0 rgba(255,255,255,.8) inset,0 14px 34px -16px rgba(60,42,16,.32)" };
const PILL = { display: "inline-flex", alignItems: "center", justifyContent: "center", gap: 8, minHeight: 48, padding: "0 26px", borderRadius: 999, fontFamily: "inherit", fontSize: 11.5, fontWeight: 700, letterSpacing: ".12em", textTransform: "uppercase" };
const rise = (delay = 0) => ({ animation: `gaw-rise .9s ${delay}s both` });
const inputStyle = (bad) => ({
  width: "100%",
  minHeight: 48,
  padding: "12px 15px",
  borderRadius: 14,
  border: `1px solid ${bad ? "#B04646" : "rgba(138,111,52,.38)"}`,
  background: "#FFFDF8",
  color: "#12201A",
  fontSize: 15,
});

/** Offline fallback team cards; the live wording comes from page content (`teams`). Slugs = volunteer_categories.slug. */
const TEAMS = [
  { id: "events-setup", glyph: "△", title: "Events — on the ground", desc: "Setting up halls, chairs, mats, sound and signage. Arrive early, leave last." },
  { id: "helpline", glyph: "☎", title: "Helpline — first level", desc: "Answer the first message or call, understand what is being asked, and pass it to the right team." },
  { id: "local-event", glyph: "◎", title: "Local event volunteer", desc: "Host or help run sits and gatherings in your own city." },
  {
    id: "kundalini-share",
    glyph: "✦",
    title: "Experiences & doubts — for seasoned meditators",
    desc: "Members write in about what rose in meditation — kundalini stirrings, heat, fear, something they cannot name. You have sat long enough to answer plainly and leave them unworried.",
  },
  { id: "donor", glyph: "❋", title: "Donor member", desc: "Give regularly so the teachings stay free for everyone else." },
  { id: "social-media", glyph: "☾", title: "Social media", desc: "Write, film, edit and post — carry the work to people who have not heard of it." },
  { id: "tech", glyph: "▽", title: "Tech", desc: "The website, the streams, the member tools. Anything that has to keep working." },
  { id: "as-needed", glyph: "✧", title: "Anything else — as needed", desc: "Happy to help wherever a hand is needed. Tell us in the note what you are good at." },
];

/** Same strings as VolunteerApplication::AVAILABILITY: always sent in English, shown in the page language. */
const AVAILS = ["An hour or two a week", "A few hours a week", "Events only", "Whenever I am needed"];


const EMPTY = { name: "", email: "", phone: "", city: "", note: "", honey: "", consent: false };

/** Laravel 422 `errors` → { field: firstMessage }, folding teams.N into teams. */
function fieldErrors(errors) {
  const out = {};
  for (const [key, msgs] of Object.entries(errors || {})) {
    const k = key.startsWith("teams") || key === "category_id" ? "teams" : key;
    if (!out[k]) out[k] = Array.isArray(msgs) ? msgs[0] : String(msgs);
  }
  return out;
}

/** /volunteer — design: Volunteer.dc.html */
export default function VolunteerPage() {
  const { language, setLanguage } = useLanguage();
  // ?lang=te opens the form in that language (for links shared in groups); else the site language, when we have it.
  const [lang, setLang] = useState(() => {
    const asked = new URLSearchParams(window.location.search).get("lang")?.toLowerCase();
    return [asked, language].find((l) => l && Object.hasOwn(VOLUNTEER_TEXT, l)) || "en";
  });
  const pickLang = (code) => {
    setLang(code);
    setLanguage(code); // remembered for the next visit
    setError("");
    setErrs({});
  };
  const tr = VOLUNTEER_TEXT[lang];
  const ui = tr.ui;
  const content = useSiteContent("volunteer");
  const c = { ...content, ...tr.page };
  const steps = (Array.isArray(c.steps) ? c.steps : []).filter(Boolean);
  const w = useViewportWidth();
  const twoCol = w > 860;
  const twoRow = w > 620;

  const [categories, setCategories] = useState(null);
  const [picked, setPicked] = useState([]);
  const [avail, setAvail] = useState("");
  const [form, setForm] = useState(EMPTY);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [errs, setErrs] = useState({});
  const [sent, setSent] = useState(null);
  const [ackTo, setAckTo] = useState(""); // address the confirmation mail is on its way to, "" when none is
  const sentRef = useRef(null);
  // The form collapses into a short thank-you card: bring it into view, or a phone is left at the footer.
  useEffect(() => {
    if (sent === null) return;
    sentRef.current?.scrollIntoView({ block: "center" });
    sentRef.current?.focus({ preventScroll: true });
  }, [sent]);
  const [step, setStep] = useState(1); // 1: how you'd like to help, 2: about you

  useEffect(() => {
    let alive = true;
    publicApi
      .volunteerCategories()
      .then((list) => alive && Array.isArray(list) && setCategories(list))
      .catch(() => {}); // backend down → design list
    return () => {
      alive = false;
    };
  }, []);

  // Active categories from the API (admin order) with the design's glyph + copy for known slugs; design list as fallback.
  const copy = Array.isArray(content.teams) && content.teams.length ? content.teams : TEAMS;
  const known = Object.fromEntries([...TEAMS, ...copy].map((t) => [t.id, t]));
  const active = (categories || []).filter((cat) => cat.slug && cat.is_active !== false);
  const teams = active.length ? active.map((cat) => known[cat.slug] || { id: cat.slug, glyph: "✦", title: cat.name, desc: cat.description || "" }) : copy;
  // A team added later in Admin has no translation: it shows in English until it is added to volunteerI18n.js.
  const teamText = (t) => tr.teams?.[t.id] || [t.title, t.desc];

  const clearErr = (k) => setErrs((e) => (e[k] ? { ...e, [k]: undefined } : e));
  const set = (k) => (e) => {
    setForm((f) => ({ ...f, [k]: e.target.value }));
    clearErr(k === "note" ? "notes" : k);
  };
  const toggle = (id) => {
    setPicked((p) => (p.includes(id) ? p.filter((x) => x !== id) : [...p, id]));
    setError("");
    clearErr("teams");
  };

  const again = () => {
    setSent(null);
    setAckTo("");
    setStep(1);
    setPicked([]);
    setAvail("");
    setForm(EMPTY);
    setErrs({});
    setError("");
  };

  const submit = async (e) => {
    e.preventDefault();
    if (busy) return;
    if (!picked.length) {
      setStep(1);
      return setError(ui.errTeams);
    }
    if (!form.name.trim()) return setError(ui.errName);
    if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(form.email.trim())) return setError(ui.errEmail);
    if (!form.phone.trim()) return setError(ui.errPhone);
    if (!form.consent) {
      setErrs({ consent: ui.errConsent });
      return setError("");
    }
    setBusy(true);
    setError("");
    setErrs({});

    // Honeypot filled → a bot. Pretend success, send nothing.
    if (form.honey) {
      setBusy(false);
      setSent(true);
      return;
    }

    try {
      const res = await publicApi.submitVolunteerApplication({
        name: form.name.trim(),
        email: form.email.trim(),
        phone: form.phone.trim(),
        city: form.city.trim() || null,
        teams: picked,
        availability: avail || null,
        notes: form.note.trim() || null,
        lang: lang.toUpperCase(),
        consent: true,
      });
      setBusy(false);
      setAckTo(res?.ack_queued ? form.email.trim() : "");
      setSent(true);
    } catch (err) {
      setBusy(false);
      if (err?.status === 422) {
        const fe = fieldErrors(err.errors);
        // The server answers in English; other languages get our own words for the same field.
        if (lang !== "en") {
          const own = { teams: ui.errTeams, name: ui.errName, email: ui.errEmail, phone: ui.errPhone, consent: ui.errConsent };
          for (const k of Object.keys(fe)) fe[k] = own[k] || ui.errGeneric;
        }
        setErrs(fe);
        // Field messages show beside their field; the box carries what has no field of its own.
        setError(fe.teams || fe.availability || fe.lang || (Object.keys(fe).length ? "" : lang === "en" ? err.message : ui.errGeneric));
        if (fe.teams || fe.availability) setStep(1);
      } else if (err?.status) {
        setError((lang === "en" && err.message) || ui.errGeneric);
      } else {
        setError(ui.errServer.replace("{email}", OFFICIAL_EMAIL));
      }
    }
  };

  const field = (key, label, props, errKey = key) => (
    <label style={{ display: "flex", flexDirection: "column", gap: 7 }}>
      <span style={FIELD_LABEL}>{label}</span>
      <input
        value={form[key]}
        onChange={set(key)}
        aria-invalid={errs[errKey] ? true : undefined}
        aria-describedby={errs[errKey] ? `vol-err-${errKey}` : undefined}
        style={inputStyle(!!errs[errKey])}
        {...props}
      />
      {errs[errKey] && (
        <span id={`vol-err-${errKey}`} role="alert" style={FIELD_ERR}>
          {errs[errKey]}
        </span>
      )}
    </label>
  );

  // Step 1 → 2: a team is the one thing we need before the details.
  const toDetails = () => {
    if (!picked.length) return setError(ui.errTeams);
    setError("");
    setStep(2);
    document.querySelector(".vol-steps")?.scrollIntoView({ behavior: "smooth", block: "start" });
  };

  const pickedSummary = picked.length ? (picked.length === 1 ? ui.chosenOne : ui.chosenMany.replace("{n}", picked.length)) : ui.chosenNone;

  return (
    <SitePage>
      <SiteHeader />
      <Breadcrumb current={ui.crumb} />

      <main
        className={`vol-main${lang === "en" ? "" : " is-indic"}`}
        lang={lang}
        data-screen-label="Volunteer"
        style={{ flex: 1, width: "100%", maxWidth: 1120, margin: "0 auto", padding: `clamp(22px,4vh,44px) ${PAD} clamp(40px,6vh,72px)`, display: "flex", flexDirection: "column", gap: "clamp(22px,4vh,36px)" }}
      >
        {!sent && (
          <div role="group" aria-label={ui.pickLang} className="vol-langs">
            {VOLUNTEER_LANGS.map(([code, name]) => (
              <button key={code} type="button" lang={code} aria-pressed={lang === code} onClick={() => pickLang(code)} className={`vol-avail${lang === code ? " is-on" : ""}`}>
                {name}
              </button>
            ))}
          </div>
        )}
        {!sent && (
          <header style={{ display: "flex", flexDirection: "column", gap: 14, maxWidth: 660 }}>
            <span style={{ ...KICKER, ...rise() }}>
              <span aria-hidden="true" style={{ width: 6, height: 6, borderRadius: "50%", background: "#C9A24A" }} />
              {c.kicker}
            </span>
            <h1 className="serif" style={{ margin: 0, fontWeight: 500, fontSize: "clamp(34px,4.2vw,58px)", lineHeight: 1.02, letterSpacing: "-.015em", textWrap: "balance", color: "#12201A", ...rise(0.1) }}>
              {c.title} <em style={{ color: "#8A6F34" }}>{c.titleAccent}</em>
            </h1>
            <p style={{ margin: 0, fontSize: "clamp(15px,1.15vw,17px)", lineHeight: 1.6, color: "#3A3128", textWrap: "pretty", ...rise(0.2) }}>
              {c.intro}
            </p>
          </header>
        )}

        {sent ? (
          <div ref={sentRef} tabIndex={-1} role="status" style={{ ...CARD, outline: "none", maxWidth: 660, padding: "28px 30px", ...rise(0) }}>
            <span style={{ ...LABEL, color: "#2F6B45" }}>
              <span aria-hidden="true" style={{ width: 8, height: 8, borderRadius: "50%", background: "#3F8A5A", boxShadow: "0 0 0 4px rgba(63,138,90,.18)" }} />
              {ui.received}
            </span>
            <h2 className="serif" style={{ fontWeight: 500, fontSize: "clamp(26px,3vw,34px)", lineHeight: 1.1, margin: "12px 0 0", color: "#12201A" }}>
              {c.sentTitle}
            </h2>
            <p style={{ margin: "10px 0 0", fontSize: 15, lineHeight: 1.6, color: "#3A3128" }}>{c.sentBody}</p>
            {ackTo && (
              <p style={{ margin: "10px 0 0", fontSize: 14, lineHeight: 1.6, color: "#5A5546", overflowWrap: "anywhere" }}>
                {ui.ack.split("{email}")[0]}<strong style={{ color: "#12201A" }}>{ackTo}</strong>{ui.ack.split("{email}")[1]}
              </p>
            )}
            <div style={{ display: "flex", flexWrap: "wrap", gap: 12, marginTop: 22 }}>
              <Link to="/" className="gaw-pill-gold" style={{ ...PILL, minHeight: 44 }}>
                {ui.backToSite}
              </Link>
              <button type="button" onClick={again} className="vol-ghost" style={{ ...PILL, minHeight: 44, cursor: "pointer" }}>
                {ui.addAnother}
              </button>
            </div>
          </div>
        ) : (
          <form noValidate onSubmit={submit} style={{ display: "grid", gridTemplateColumns: twoCol && step === 2 ? "minmax(0,1.15fr) minmax(0,.85fr)" : "1fr", gap: "clamp(20px,3vw,36px)", alignItems: "start", ...rise(0.25) }}>
            <div style={{ display: "flex", flexDirection: "column", gap: 28, minWidth: 0 }}>
              {/* Two short steps instead of one long form */}
              <ol aria-label="Sign-up steps" className="vol-steps">
                {[c.serveLabel || "How you'd like to help", c.aboutLabel || "About you"].map((label, i) => (
                  <li key={i} className={`vol-step${step === i + 1 ? " is-on" : ""}${step > i + 1 ? " is-done" : ""}`} aria-current={step === i + 1 ? "step" : undefined}>
                    <span aria-hidden="true" className="serif">{step > i + 1 ? "✓" : i + 1}</span>
                    {label}
                  </li>
                ))}
              </ol>

              {step === 1 ? (
                <>
                <fieldset style={{ margin: 0, padding: 0, border: 0, minWidth: 0 }}>
                  <legend className="vol-sr">
                    {c.serveLabel}
                  </legend>
                  <div style={{ fontSize: 13.5, color: "#5A5546" }}>{c.serveHint}</div>
                  <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fill,minmax(300px,1fr))", gap: 12, marginTop: 16 }}>
                    {teams.map((t) => {
                      const on = picked.includes(t.id);
                      return (
                        <button
                          key={t.id}
                          type="button"
                          onClick={() => toggle(t.id)}
                          aria-pressed={on}
                          className={`vol-team${on ? " is-on" : ""}`}
                          style={{ display: "flex", alignItems: "flex-start", gap: 14, width: "100%", minHeight: 44, padding: "16px 18px", borderRadius: 18, fontFamily: "inherit", textAlign: "left", cursor: "pointer" }}
                        >
                          <span
                            aria-hidden="true"
                            className="serif"
                            style={{ width: 36, height: 36, flexShrink: 0, borderRadius: "50%", display: "flex", alignItems: "center", justifyContent: "center", background: on ? "#14241C" : "#F3EAD3", color: on ? "#E8CF83" : "#8A6F34", fontSize: 17 }}
                          >
                            {t.glyph}
                          </span>
                          <span style={{ display: "flex", flexDirection: "column", gap: 3, minWidth: 0 }}>
                            <span className="serif" style={{ fontSize: 20, fontWeight: 600, lineHeight: 1.15, color: "#12201A" }}>
                              {teamText(t)[0]}
                            </span>
                            <span style={{ fontSize: 13.5, lineHeight: 1.55, color: "#3A3128", textWrap: "pretty" }}>{teamText(t)[1]}</span>
                          </span>
                          <span
                            aria-hidden="true"
                            style={{ flexShrink: 0, marginLeft: "auto", width: 24, height: 24, borderRadius: "50%", display: "flex", alignItems: "center", justifyContent: "center", border: on ? 0 : "1px solid rgba(138,111,52,.4)", background: on ? "linear-gradient(90deg,#E8CF83,#C9A24A)" : "transparent", color: "#14241C", fontSize: 13, fontWeight: 700 }}
                          >
                            {on ? "✓" : ""}
                          </span>
                        </button>
                      );
                    })}
                  </div>
                </fieldset>
                <fieldset style={{ margin: 0, padding: 0, border: 0, minWidth: 0 }}>
                  <legend style={{ ...FIELD_LABEL, padding: 0, marginBottom: 10 }}>{c.availLabel}</legend>
                  <div style={{ display: "flex", flexWrap: "wrap", gap: 8 }}>
                    {AVAILS.map((a, i) => {
                      const on = avail === a;
                      return (
                        <button
                          key={a}
                          type="button"
                          aria-pressed={on}
                          onClick={() => {
                            setAvail(on ? "" : a);
                            clearErr("availability");
                          }}
                          className={`vol-avail${on ? " is-on" : ""}`}
                          style={{ minHeight: 44, padding: "0 18px", borderRadius: 999, fontFamily: "inherit", fontSize: 13, fontWeight: 600, cursor: "pointer", whiteSpace: "nowrap" }}
                        >
                          {tr.avails[i]}
                        </button>
                      );
                    })}
                  </div>
                </fieldset>
                </>
              ) : (
                <>
                <fieldset style={{ margin: 0, padding: 0, border: 0, minWidth: 0 }}>
                  <legend className="vol-sr">
                    {c.aboutLabel}
                  </legend>
                  <div style={{ display: "grid", gridTemplateColumns: twoRow ? "1fr 1fr" : "1fr", gap: 14, marginTop: 16 }}>
                    {field("name", c.nameLabel, { type: "text", autoComplete: "name", placeholder: c.namePlaceholder, required: true })}
                    {field("email", c.emailLabel, { type: "email", autoComplete: "email", placeholder: "you@example.com", required: true })}
                    {field("phone", c.phoneLabel, { type: "tel", autoComplete: "tel", placeholder: c.phonePlaceholder, required: true })}
                    {field("city", c.cityLabel, { type: "text", autoComplete: "address-level2", placeholder: c.cityPlaceholder })}
                  </div>
                </fieldset>
                <label style={{ display: "flex", flexDirection: "column", gap: 7 }}>
                  <span style={FIELD_LABEL}>{c.noteLabel}</span>
                  <textarea
                    value={form.note}
                    onChange={set("note")}
                    rows={4}
                    placeholder={c.notePlaceholder}
                    aria-invalid={errs.notes ? true : undefined}
                    aria-describedby={errs.notes ? "vol-err-notes" : undefined}
                    style={{ ...inputStyle(!!errs.notes), padding: "13px 15px", borderRadius: 16, lineHeight: 1.55, resize: "vertical" }}
                  />
                  {errs.notes && (
                    <span id="vol-err-notes" role="alert" style={FIELD_ERR}>
                      {errs.notes}
                    </span>
                  )}
                </label>
                <label style={{ display: "flex", alignItems: "flex-start", gap: 12, cursor: "pointer" }}>
                  <input
                    type="checkbox"
                    checked={form.consent}
                    onChange={(e) => {
                      setForm((f) => ({ ...f, consent: e.target.checked }));
                      clearErr("consent");
                    }}
                    aria-invalid={errs.consent ? true : undefined}
                    aria-describedby={errs.consent ? "vol-err-consent" : undefined}
                    style={{ width: 22, height: 22, marginTop: 1, flexShrink: 0, accentColor: "#8A6F34", cursor: "pointer" }}
                  />
                  <span style={{ display: "flex", flexDirection: "column", gap: 5 }}>
                    <span style={{ fontSize: 14, lineHeight: 1.55, color: "#2A241C", textWrap: "pretty" }}>
                      {ui.consent} <Link to="/privacy" style={{ color: "#8A6F34", fontWeight: 600 }}>{ui.privacy}</Link>
                    </span>
                    {errs.consent && (
                      <span id="vol-err-consent" role="alert" style={FIELD_ERR}>
                        {errs.consent}
                      </span>
                    )}
                  </span>
                </label>
                </>
              )}

              <input
                value={form.honey}
                onChange={set("honey")}
                type="text"
                name="website"
                tabIndex={-1}
                autoComplete="off"
                aria-hidden="true"
                style={{ position: "absolute", left: -9999, width: 1, height: 1, opacity: 0 }}
              />

              {error && (
                <div role="alert" style={{ padding: "13px 16px", borderRadius: 16, border: "1px solid rgba(176,70,70,.45)", background: "rgba(176,70,70,.07)", fontSize: 14, fontWeight: 500, lineHeight: 1.5, color: "#8A2626" }}>
                  {error}
                </div>
              )}

              {step === 1 ? (
                <div style={{ display: "flex", flexWrap: "wrap", alignItems: "center", gap: 16 }}>
                  <button type="button" onClick={toDetails} className="gaw-pill-gold vol-submit" style={{ ...PILL, padding: "0 30px", border: 0, fontSize: 12, cursor: "pointer" }}>
                    {ui.next} →
                  </button>
                  <span aria-live="polite" style={{ fontSize: 13, lineHeight: 1.5, color: "#5A5546" }}>
                    {pickedSummary}
                  </span>
                </div>
              ) : (
                <div style={{ display: "flex", flexWrap: "wrap", alignItems: "center", gap: 12 }}>
                  <button type="button" onClick={() => { setError(""); setStep(1); }} className="vol-ghost" style={{ ...PILL, minHeight: 44, cursor: "pointer" }}>
                    ← {ui.back}
                  </button>
                  <button
                    type="submit"
                    disabled={busy}
                    className="gaw-pill-gold vol-submit"
                    style={{ ...PILL, padding: "0 34px", border: 0, fontSize: 12, cursor: busy ? "default" : "pointer", opacity: busy ? 0.6 : 1 }}
                  >
                    {busy ? ui.sending : c.submitLabel}
                  </button>
                  <span aria-live="polite" style={{ fontSize: 13, lineHeight: 1.5, color: "#5A5546" }}>
                    {pickedSummary}
                  </span>
                </div>
              )}
            </div>

            {/* Step 1 uses the full width for the teams; the side notes join on step 2. */}
            {step === 2 ? (
            <aside style={{ display: "flex", flexDirection: "column", gap: 16, position: twoCol ? "sticky" : "static", top: 130, minWidth: 0 }}>
              <div style={{ ...CARD, padding: "22px 24px" }}>
                <span style={LABEL}>{c.nextLabel}</span>
                <div style={{ display: "flex", flexDirection: "column", gap: 16, marginTop: 16 }}>
                  {steps.map((body, i) => (
                    <div key={i} style={{ display: "flex", gap: 14, alignItems: "flex-start" }}>
                      <span
                        aria-hidden="true"
                        className="serif"
                        style={{ width: 30, height: 30, flexShrink: 0, borderRadius: "50%", display: "flex", alignItems: "center", justifyContent: "center", background: "#F3EAD3", boxShadow: "0 0 0 1px rgba(138,111,52,.3)", fontSize: 16, fontWeight: 600, color: "#7A5E22" }}
                      >
                        {i + 1}
                      </span>
                      <span style={{ fontSize: 14, lineHeight: 1.55, color: "#3A3128", textWrap: "pretty" }}>{body}</span>
                    </div>
                  ))}
                </div>
              </div>

              <div style={{ padding: "22px 24px", borderRadius: 22, background: "#14241C", color: "#F6F1E6", boxShadow: "0 18px 40px -20px rgba(0,0,0,.5)" }}>
                <div className="serif" style={{ fontSize: 24, lineHeight: 1.15 }}>
                  {c.smallTitle}
                </div>
                <p style={{ margin: "8px 0 0", fontSize: 13.5, lineHeight: 1.6, color: "rgba(246,241,230,.8)", textWrap: "pretty" }}>
                  {c.smallBody}
                </p>
              </div>

              <div style={{ padding: "18px 24px", borderRadius: 22, background: "rgba(255,253,248,.45)", border: "1px solid rgba(138,111,52,.22)", fontSize: 13.5, lineHeight: 1.6, color: "#3A3128", overflowWrap: "anywhere" }}>
                {c.writeLabel}{" "}
                <a href={`mailto:${OFFICIAL_EMAIL}?subject=Volunteering`} style={{ fontWeight: 600 }}>
                  {OFFICIAL_EMAIL}
                </a>
              </div>
            </aside>
            ) : null}
          </form>
        )}
      </main>

      <CmsExtraSections slug="volunteer" />
      <SiteFooter title={c.footerTitle} sub={c.footerSub} />
    </SitePage>
  );
}
