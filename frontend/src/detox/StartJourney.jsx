import { useEffect, useRef, useState } from "react";
import { memberAuthApi } from "../lib/memberAuth";
import { blankDay, leaf } from "./art";
import { isoDay, showDate, useLang } from "./lang";
import { Art, MealTimes, Tick } from "./ui";

const TEAM_SEES = ["Your daily ticks and your tree", "When you ask for help or feel unwell", "Notes you choose to share"];
const ONLY_YOU = ["Your other notes, photos and your letter", "How you feel each day", "The enema tick"];
/** How many days ahead day 1 may be. The server checks the same limit. */
const AHEAD = 90;
const SEED = `<svg viewBox="0 0 220 120" aria-hidden="true"><path d="M10 82Q110 52 210 82V118H10Z" fill="#6b4522"/><ellipse cx="110" cy="88" rx="13" ry="9" fill="#e8cf83" stroke="#7a5a17" stroke-width="2"/><path d="M110 80Q108 58 112 40" stroke="#4f8a3f" stroke-width="4" fill="none" stroke-linecap="round"/><g transform="translate(90 32) scale(.34) rotate(-20 50 9)">${leaf({ ...blankDay(1), colours: ["green"] })}</g></svg>`;

export default function StartJourney({ groups, onStarted }) {
  const { t, lang } = useLang();
  const [step, setStep] = useState(0);
  const [start, setStart] = useState(null); // a group's id, "today", "tomorrow" or "other": the member picks, nothing is chosen for them
  const [date, setDate] = useState("");
  const [meal, setMeal] = useState(11);
  const [consent, setConsent] = useState(false);
  const [letter, setLetter] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const top = useRef(null);
  useEffect(() => {
    top.current?.closest("main")?.scrollTo(0, 0);
  }, [step]);

  const days = [["today", t("Today"), isoDay(0)], ["tomorrow", t("Tomorrow"), isoDay(1)], ...groups.map((g) => [g.id, g.name, g.starts_on]), ["other", t("Another day"), date]];
  const startsOn = { today: isoDay(0), tomorrow: isoDay(1), other: date }[start];
  const dayOk = typeof start === "number" || (startsOn >= isoDay(0) && startsOn <= isoDay(AHEAD));
  const begin = async () => {
    setBusy(true);
    setError("");
    try {
      onStarted(await memberAuthApi.startDetox({ ...(typeof start === "number" ? { group_id: start } : { starts_on: startsOn }), consent, meal_hour: meal, lang, letter }));
    } catch (e) {
      setError(e.status === 422 || e.status === 409 ? e.message : t("Something went wrong. Please try again."));
      setBusy(false);
    }
  };
  const nav = (next) => (
    <div className="dx-row">
      <button type="button" className="dx-btn dx-line" onClick={() => setStep(step - 1)}>{t("Back")}</button>
      {next}
    </div>
  );

  return (
    <div className="dx-start" ref={top}>
      <section className="dx-card">
        {step === 0 && (
          <>
            <Art svg={SEED} className="dx-seed" />
            <h2 className="dx-h1">{t("Plant your seed")}</h2>
            <p>{t("41 days. Each day grows one leaf, in the colours of the food you ate. Your tree will be yours alone.")}</p>
            <p className="dx-msg dx-stop">
              <b>{t("Not for pregnant or breastfeeding women, or anyone under 18.")}</b> {t("If you have an illness or take medicine every day, ask your doctor first.")}
            </p>
            <h3 id="dx-when">{t("When do you want to start?")}</h3>
            <div role="group" aria-labelledby="dx-when">
              {days.map(([value, name, on]) => <Tick key={value} on={start === value} label={name} note={on && showDate(on, lang)} onClick={() => setStart(value)} />)}
            </div>
            {start === "other" && (
              <label className="dx-label">
                {t("Pick your day 1")}
                <input type="date" value={date} min={isoDay(0)} max={isoDay(AHEAD)} onChange={(e) => setDate(e.target.value)} />
              </label>
            )}
            <h3>{t("My meal times")}</h3>
            <MealTimes hour={meal} onChange={setMeal} />
            <button type="button" className="dx-btn dx-gap" disabled={!dayOk} onClick={() => setStep(1)}>{t("Next")}</button>
          </>
        )}
        {step === 1 && (
          <>
            <h2 className="dx-h1">{t("Who sees what")}</h2>
            <h3>{t("The Golden Age team sees")}</h3>
            <ul className="dx-list">{TEAM_SEES.map((x) => <li key={x}>{t(x)}</li>)}</ul>
            <h3>{t("Only you see")}</h3>
            <ul className="dx-list dx-gold">{ONLY_YOU.map((x) => <li key={x}>{t(x)}</li>)}</ul>
            <p className="dx-small">{t("Only you can see these. They are stored encrypted.")}</p>
            <Tick on={consent} label={t("I agree")} note={t("I am 18 or over, and not pregnant or breastfeeding. I can stop and delete everything at any time.")} onClick={() => setConsent(!consent)} />
            {nav(<button type="button" className="dx-btn" disabled={!consent} onClick={() => setStep(2)}>{t("Next")}</button>)}
          </>
        )}
        {step === 2 && (
          <>
            <h2 className="dx-h1">{t("A letter to yourself")}</h2>
            <p>{t("Why are you starting? It stays sealed until day 41.")}</p>
            <label className="dx-label">
              {t("My letter")}
              <textarea rows={6} maxLength={5000} value={letter} onChange={(e) => setLetter(e.target.value)} />
            </label>
            {error && <p className="dx-msg dx-stop" role="alert">{error}</p>}
            {nav(<button type="button" className="dx-btn" disabled={busy} onClick={begin}>{t("Plant my seed")}</button>)}
          </>
        )}
      </section>
    </div>
  );
}
