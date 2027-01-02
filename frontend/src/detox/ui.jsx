import { useEffect, useRef, useState } from "react";
import { X } from "lucide-react";
import { clockTime, useLang } from "./lang";

/** One of the drawings in art.js. */
export function Art({ svg, className, ...rest }) {
  return <div className={className} dangerouslySetInnerHTML={{ __html: svg }} {...rest} />;
}

export function Card({ title, children, className = "" }) {
  return (
    <section className={`dx-card ${className}`}>
      {title && <h2>{title}</h2>}
      {children}
    </section>
  );
}

const Mark = () => (
  <i aria-hidden="true">
    <svg viewBox="0 0 24 24"><path d="M5 12.5l4.5 4.5L19 7.5" /></svg>
  </i>
);

export function Tick({ on, label, note, ...rest }) {
  return (
    <button type="button" className="dx-tick" aria-pressed={Boolean(on)} {...rest}>
      <Mark />
      <span>
        <b>{label}</b>
        {note && <small>{note}</small>}
      </span>
    </button>
  );
}

/** A tick nobody presses: it fills when its parts are done. */
export function AutoTick({ on, label, note }) {
  return (
    <div className="dx-tick dx-still" data-on={on || undefined}>
      <Mark />
      <span>
        <b>{label}</b>
        <small>{note}</small>
      </span>
    </div>
  );
}

export function Sheet({ title, onClose, children }) {
  const { t } = useLang();
  const ref = useRef(null);
  useEffect(() => {
    const d = ref.current;
    d.showModal();
    return () => d.close();
  }, []);
  return (
    <dialog ref={ref} className="dx-sheet" aria-label={title} onCancel={(e) => { e.preventDefault(); onClose(); }} onClick={(e) => e.target === ref.current && onClose()}>
      <div>
        <button type="button" className="dx-x" onClick={onClose} aria-label={t("Close")}><X size={22} /></button>
        <h2>{title}</h2>
        {children}
      </div>
    </dialog>
  );
}

const HOURS = Array.from({ length: 48 }, (_, i) => (i / 2 + 4) % 24);

/** 11 and 7 is the recommendation; any other time works, with meal 2 always 8 hours later. */
export function MealTimes({ hour, onChange }) {
  const { t, lang } = useLang();
  const [own, setOwn] = useState(hour !== 11);
  return (
    <>
      <div className="dx-chips dx-meals">
        <button type="button" className="dx-chip" aria-pressed={!own} onClick={() => { setOwn(false); if (hour !== 11) onChange(11); }}>{t("11 AM and 7 PM (recommended)")}</button>
        <button type="button" className="dx-chip" aria-pressed={own} onClick={() => setOwn(true)}>{t("Set my own time")}</button>
      </div>
      {own && (
        <>
          <label className="dx-label">
            {t("My meal 1 is at")}
            <select value={hour} onChange={(e) => onChange(Number(e.target.value))}>
              {HOURS.map((h) => <option key={h} value={h}>{clockTime(h, lang)}</option>)}
            </select>
          </label>
          <p className="dx-msg">
            <b>{t("Meal 2")}: {clockTime(hour + 8, lang)}</b>
            <br />
            {t("8 hours later. Then fast for 16 hours, until {a}.", { a: clockTime(hour, lang) })}
          </p>
        </>
      )}
    </>
  );
}
