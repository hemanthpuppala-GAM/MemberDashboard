import { useState } from "react";
import { flatErrors } from "./eventUtil";
import "./hosting.css";

/** A new city page (volunteer: goes to the team for approval; admin: opens at once) or a change to one. */
export default function CityForm({ city, onSave, onCancel, saveLabel, forAdmin = false }) {
  const [v, setV] = useState({ name: city?.name ?? "", country: city?.country ?? "India", about: city?.about ?? "", whatsapp_url: city?.whatsapp_url ?? "", note: city?.note ?? "" });
  const [errs, setErrs] = useState({});
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);

  const set = (k) => (e) => {
    setV((o) => ({ ...o, [k]: e.target.value }));
    setErrs((x) => ({ ...x, [k]: undefined }));
    setError("");
  };
  const submit = async (e) => {
    e.preventDefault();
    setBusy(true);
    try {
      await onSave(Object.fromEntries(Object.entries(v).map(([k, x]) => [k, x.trim() || null])));
    } catch (err) {
      const flat = flatErrors(err);
      setErrs(flat);
      setError(Object.keys(flat).length ? "Please check the marked boxes." : err.message || "Could not save. Please try again.");
      setBusy(false);
    }
  };
  const field = (k, label, props = {}, hint = "", full = false) => {
    const Tag = props.rows ? "textarea" : "input";
    return (
      <label className={`hf-field ${full ? "full" : ""}`}>
        <span>{label}</span>
        <Tag className={`hf-input ${errs[k] ? "bad" : ""}`} value={v[k]} onChange={set(k)} {...props} />
        {hint && !errs[k] && <small>{hint}</small>}
        {errs[k] && <small className="hf-err" role="alert">{errs[k]}</small>}
      </label>
    );
  };

  return (
    <form onSubmit={submit} className="hf" noValidate>
      <div className="hf-grid">
        {field("name", "City *", { maxLength: 80 })}
        {field("country", "Country *", { maxLength: 80 })}
        {field("about", "About the meditations in this city", { rows: 3, maxLength: 1000 }, "", true)}
        {field("whatsapp_url", "WhatsApp group link for this city", { type: "url", placeholder: "https://chat.whatsapp.com/…" }, "People see it on the city page after they sign in. You can change it any time.", true)}
        {!forAdmin && field("note", "Message to the team", { rows: 2, maxLength: 1000 }, "Only the team sees this.", true)}
      </div>
      {error && <p className="hf-err" role="alert">{error}</p>}
      <div className="hf-actions">
        <button type="submit" className="hf-btn gold" disabled={busy}>{busy ? "Saving…" : saveLabel}</button>
        <button type="button" className="hf-btn" onClick={onCancel}>Back</button>
      </div>
    </form>
  );
}
