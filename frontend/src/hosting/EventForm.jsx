import { useEffect, useRef, useState } from "react";
import { MODES, TYPES, ZONES, flatErrors, viewerZone } from "./eventUtil";
import "./hosting.css";

const KEYS = ["title", "type", "mode", "description", "starts_local", "ends_local", "repeat_until", "timezone", "language", "venue", "city_id", "address", "map_url", "join_url", "bring", "capacity", "host_name", "contact_phone", "whatsapp_url", "note"];

// The host's name and number start empty: the person filling this in is often not the host.
const blank = () => ({
  ...Object.fromEntries(KEYS.map((k) => [k, ""])),
  type: "meditation",
  mode: "in_person",
  timezone: viewerZone(),
});

/** One hour later on the same wall clock. */
const plusHour = (local) => {
  const d = new Date(`${local}:00Z`);
  return Number.isNaN(d.getTime()) ? "" : new Date(d.getTime() + 3600e3).toISOString().slice(0, 16);
};

function F({ label, hint, err, full, children }) {
  return (
    <label className={`hf-field ${full ? "full" : ""}`}>
      <span>{label}</span>
      {children}
      {hint && !err && <small>{hint}</small>}
      {err && <small className="hf-err" role="alert">{err}</small>}
    </label>
  );
}

/** Every detail of a volunteer event. `onSave(payload)` talks to the server; its field errors show here. */
export default function EventForm({ event, cities = [], onNewCity, onSave, onCancel, saveLabel, forAdmin = false }) {
  const [v, setV] = useState(() => (event ? Object.fromEntries(KEYS.map((k) => [k, event[k] ?? ""])) : blank()));
  const [weeklyOn, setWeeklyOn] = useState(Boolean(event?.repeat_until));
  const [errs, setErrs] = useState({});
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);
  const form = useRef(null);
  // After a failed save, go to the first box that needs attention.
  useEffect(() => {
    if (error) form.current?.querySelector(".hf-input.bad")?.focus();
  }, [error]);
  const atPlace = v.mode !== "online";
  const online = v.mode !== "in_person";
  const zones = ZONES.some(([z]) => z === v.timezone) ? ZONES : [...ZONES, [v.timezone, v.timezone.replace(/_/g, " ")]];

  const set = (k) => (e) => {
    const value = e.target.value;
    setErrs((x) => ({ ...x, [k]: undefined }));
    setError("");
    setV((o) => ({ ...o, [k]: value, ...(k === "starts_local" && (!o.ends_local || o.ends_local <= value) ? { ends_local: plusHour(value) } : {}) }));
  };
  const input = (k, props = {}) => <input className={`hf-input ${errs[k] ? "bad" : ""}`} value={v[k]} onChange={set(k)} {...props} />;
  const choice = (k, options) => (
    <div className="hf-choice" role="radiogroup">
      {options.map(([key, label]) => (
        <label key={key} className={v[k] === key ? "on" : ""}>
          <input type="radio" name={k} checked={v[k] === key} onChange={() => setV((o) => ({ ...o, [k]: key }))} />
          {label}
        </label>
      ))}
    </div>
  );

  const submit = async (e) => {
    e.preventDefault();
    if (weeklyOn && !v.repeat_until) {
      setErrs({ repeat_until: "Please choose the last date." });
      setError("Please check the marked boxes.");
      return;
    }
    setBusy(true);
    setError("");
    try {
      await onSave(Object.fromEntries(KEYS.map((k) => [k, String(v[k]).trim() === "" ? null : v[k]])));
    } catch (err) {
      const flat = flatErrors(err);
      setErrs(flat);
      setError(Object.keys(flat).length ? "Please check the marked boxes." : err.message || "Could not save. Please try again.");
      setBusy(false);
    }
  };

  return (
    <form ref={form} onSubmit={submit} className="hf" noValidate>
      <div className="hf-group">
        <span className="hf-legend">What kind of event is it?</span>
        {choice("type", TYPES)}
        <span className="hf-legend">Where will people join?</span>
        {choice("mode", MODES)}
      </div>

      <div className="hf-grid">
        <F label="Event name *" err={errs.title} full>{input("title", { maxLength: 140, placeholder: "Morning meditation in the park" })}</F>
        <F label="What will happen? *" err={errs.description} hint="What people will do, who it is for, and what they need to know." full>
          <textarea className={`hf-input ${errs.description ? "bad" : ""}`} rows={4} maxLength={3000} value={v.description} onChange={set("description")} />
        </F>
        <F label="Starts *" err={errs.starts_local}>{input("starts_local", { type: "datetime-local" })}</F>
        <F label="Ends *" err={errs.ends_local}>{input("ends_local", { type: "datetime-local" })}</F>
        <div className="hf-field full">
          <label className="hf-check">
            <input type="checkbox" checked={weeklyOn} onChange={(e) => { setWeeklyOn(e.target.checked); if (!e.target.checked) setV((o) => ({ ...o, repeat_until: "" })); }} />
            Repeat every week, same day and time
          </label>
        </div>
        {weeklyOn && <F label="Last date *" err={errs.repeat_until} hint="People register once for all the weeks.">{input("repeat_until", { type: "date", min: v.starts_local.slice(0, 10) })}</F>}
        <F label="These times are in *" err={errs.timezone}>
          <select className="hf-input" value={v.timezone} onChange={set("timezone")}>
            {zones.map(([z, label]) => <option key={z} value={z}>{label}</option>)}
          </select>
        </F>
        <F label="Language" err={errs.language}>{input("language", { maxLength: 80, placeholder: "Telugu, English" })}</F>

        {atPlace && (
          <>
            <F label="Place *" err={errs.venue}>{input("venue", { maxLength: 160, placeholder: "Park, hall or school name" })}</F>
            <F label="City *" err={errs.city_id}>
              <select className={`hf-input ${errs.city_id ? "bad" : ""}`} value={v.city_id} onChange={set("city_id")}>
                <option value="">Choose the city</option>
                {cities.map((c) => <option key={c.id} value={c.id}>{c.name}, {c.country}</option>)}
              </select>
              {onNewCity && <button type="button" className="hf-link" onClick={onNewCity}>My city is not in the list</button>}
            </F>
            <F label="Full address *" err={errs.address} hint="Shown only to people who register." full>{input("address", { maxLength: 300 })}</F>
            <F label="Google Maps link" err={errs.map_url} full>{input("map_url", { type: "url", placeholder: "https://maps.app.goo.gl/…" })}</F>
          </>
        )}
        {online && (
          <F label="Zoom or Google Meet link" err={errs.join_url} hint="Shown only to people who register." full>{input("join_url", { type: "url", placeholder: "https://" })}</F>
        )}

        <F label="What should people bring?" err={errs.bring}>{input("bring", { maxLength: 300, placeholder: "A mat and water" })}</F>
        <F label="How many people can come?" err={errs.capacity} hint="Leave empty for no limit.">{input("capacity", { type: "number", min: 1, inputMode: "numeric" })}</F>
        <F label="Hosted by *" err={errs.host_name} hint="The host's name, shown on the event page. If it is someone else, ask them first.">{input("host_name", { maxLength: 120, autoComplete: "off" })}</F>
        <F label="Host's phone number *" err={errs.contact_phone} hint="Shown only to people who register.">{input("contact_phone", { type: "tel", autoComplete: "off" })}</F>
        <F label="WhatsApp group link" err={errs.whatsapp_url} hint="People get it after they register. If you leave it empty, they get the city's group. You can change it any time.">{input("whatsapp_url", { type: "url", placeholder: "https://chat.whatsapp.com/…" })}</F>
        {!forAdmin && (
          <F label="Message to the team" err={errs.note} hint="Only the team sees this." full>
            <textarea className="hf-input" rows={2} maxLength={1000} value={v.note} onChange={set("note")} />
          </F>
        )}
      </div>

      {error && <p className="hf-err" role="alert">{error}</p>}
      <div className="hf-actions">
        <button type="submit" className="hf-btn gold" disabled={busy}>{busy ? "Saving…" : saveLabel}</button>
        {onCancel && <button type="button" className="hf-btn" onClick={onCancel}>Back</button>}
      </div>
    </form>
  );
}
