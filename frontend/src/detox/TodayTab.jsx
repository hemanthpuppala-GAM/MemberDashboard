import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import content from "./content.json";
import { recipes } from "../site/content/wellness.json"; // the same three bowls as the website
import { COLOURS, clockFace, face, hasAny, leaf, ruleCount, veins } from "./art";
import { clockTime, isoDay, showDate, useLang } from "./lang";
import { Art, AutoTick, Card, MealTimes, Sheet, Tick } from "./ui";

const PIC = `${import.meta.env.BASE_URL}site/assets/detox/`;
const TALK = "https://www.youtube.com/watch?v=Qkh2lwbFlhU";
const RULES = ["Meditation", "Morning sunlight", "Earthing", "Unprocessed food", "Alkaline water"];
const FEELINGS = [["energy", "Energy"], ["sleep", "Sleep"], ["gut", "Digestion"], ["mood", "Mood"]];
const SALADS = ["Rainbow: peppers, carrot, berries", "Spinach and beetroot", "Beetroot and carrot"];
/** Clear soups are not part of the day: only for someone who is very hungry. Thick ones go with a meal. */
const CLEAR = content.soups.filter((s) => s.clear);
const THICK = content.soups.filter((s) => !s.clear);
const phase = (d) =>
  d < 8
    ? ["Days 1 to 7: begin with ease", "Hunger, tiredness or a mild headache are common now. Drink water, rest, and eat enough at both meals."]
    : d < 15
      ? ["Days 8 to 14: your body is adapting", "Keep the same meal times each day. A missed day is fine. Just carry on."]
      : ["Days 15 to 41: steady and light", "Awareness matters more than perfection. Notice what feels different from week 1."];

export default function TodayTab({ j, day, setDay, rec, editDay, onGrow, saveMeal, onUnwell, onResume, busy, goTo }) {
  const { t, lang } = useLang();
  const meal = j.meal_hour;

  if (j.state === "paused") {
    return (
      <>
        <Card title={t("Your journey is resting")}>
          <p>{t("Your tree waits at day {d}. Start again only when you feel well.", { d: Math.max(1, j.day) })}</p>
          <p className="dx-msg dx-doctor">{t("If you fainted, had chest pain or kept vomiting, ask your doctor before you start again.")}</p>
          <button type="button" className="dx-btn" disabled={busy} onClick={onResume}>{t("I feel well. Start again")}</button>
        </Card>
        <Together whatsapp={j.whatsapp} />
      </>
    );
  }

  const open = j.can_edit.includes(day);
  const r = rec(day);
  const lit = veins(r).filter((x) => x === 1).length;
  const rules = ruleCount(r);
  const ph = phase(day);
  const soon = j.starts_on <= isoDay(4); // a jar made weeks ahead would spoil
  const flip = (k) => editDay(day, { [k]: r[k] ? 0 : 1 });
  const ticks = [
    ["kanji", "Kanji", t("100–200 ml a day")],
    ["m1", "Meal 1: salad bowl", `${clockTime(meal, lang)}, ${t("to open the fast")}`],
    ["m2", "Meal 2: salad bowl", `${clockTime(meal + 8, lang)}, ${t("8 hours after meal 1")}`],
    ["fast", "Fasting", t("16 hours, no solid food")],
  ];

  return (
    <>
      {j.state === "waiting" && (
        <Card title={t("Your seed is planted")}>
          <p>{t("Day 1 is {date}.", { date: showDate(j.starts_on, lang) })}</p>
          {!j.jar && (
            <>
              <p className="dx-gap">{t(soon ? "Kanji takes 2 to 4 days to get ready. Make your first jar now." : "Kanji takes 2 to 4 days to get ready. Make your first jar 4 days before day 1.")}</p>
              {soon && <button type="button" className="dx-btn dx-gap" onClick={() => goTo("jar")}>{t("Make kanji")}</button>}
            </>
          )}
        </Card>
      )}

      {open && (
        <>
          <section className="dx-card dx-paint">
            {j.can_edit.length > 1 && (
              <div className="dx-seg" role="group">
                {j.can_edit.map((d, i) => (
                  <button key={d} type="button" aria-pressed={d === day} onClick={() => setDay(d)}>{t(i ? "Today" : "Yesterday")}</button>
                ))}
              </div>
            )}
            <h2 className="dx-h1">{t("Paint leaf {d}", { d: day })}</h2>
            <p className="dx-small">{t("Tap the colours you ate today.")}</p>
            <Art svg={`<svg viewBox="-4 -14 108 138" aria-hidden="true">${leaf(r, day, day === 41 && r.grown)}</svg>`} className="dx-bigleaf" />
            <div className="dx-cols">
              {COLOURS.map(([key, hex, name, eg]) => (
                <button key={key} type="button" aria-pressed={r.colours.includes(key)} onClick={() => editDay(day, { colours: r.colours.includes(key) ? r.colours.filter((c) => c !== key) : [...r.colours, key] })}>
                  <i style={{ background: hex }} aria-hidden="true" />
                  {t(name)}
                  <small>{t(eg)}</small>
                </button>
              ))}
            </div>
          </section>

          <Card title={t("Light its golden veins")}>
            <p className="dx-small">{t("{n} of 5 lit. Each tick lights one pair.", { n: lit })}</p>
            {ticks.map(([k, label, note]) => <Tick key={k} on={r[k]} label={t(label)} note={note} onClick={() => flip(k)} />)}
            <AutoTick on={rules === 5} label={t("5 golden rules")} note={t("{n} of 5. Meditation ticks itself after your sit.", { n: rules })} />
            <div className="dx-chips">
              {RULES.map((name, i) => (
                <button key={name} type="button" className="dx-chip" aria-pressed={Boolean(r.rules[i])} onClick={() => editDay(day, { rules: r.rules.map((v, x) => (x === i ? (v ? 0 : 1) : v)) })}>{t(name)}</button>
              ))}
            </div>
            <div className="dx-private">
              <Tick
                on={r.enema}
                label={t("Enema (recommended)")}
                note={t("Not daily unless your doctor advises it. Stop if you feel pain or dizziness, or see bleeding. With piles, or a bowel, heart or kidney illness, ask your doctor first. Only you see this tick.")}
                onClick={() => editDay(day, { enema: !r.enema })}
              />
            </div>
            <button type="button" className="dx-btn dx-gap" disabled={!hasAny(r)} onClick={() => onGrow(day)}>{t(r.grown ? "See it on my tree" : "Add this leaf to my tree")}</button>
          </Card>
        </>
      )}

      {j.state !== "done" && (
        <Card title={t("Fasting clock")}>
          {j.state === "active" && <Clock meal={meal} />}
          <p className="dx-small">{t("Between the meals: drink water, no solid food. Very hungry? You can have a clear soup, but it is not a must. An hour early or late is okay, and you can change your time any day.")}</p>
          <MealTimes hour={meal} onChange={saveMeal} />
        </Card>
      )}

      <Salads />
      <Soups />

      {open && (
        <>
          <Card title={t("How do you feel?")}>
            <div className="dx-feel">
              {FEELINGS.map(([key, name]) => (
                <div key={key}>
                  <b>{t(name)}</b>
                  {[1, 2, 3, 4, 5].map((n) => (
                    <button key={n} type="button" aria-label={`${t(name)} ${n}/5`} aria-pressed={r.feel[key] === n} onClick={() => editDay(day, { feel: { ...r.feel, [key]: n } })} dangerouslySetInnerHTML={{ __html: face(n, r.feel[key] === n) }} />
                  ))}
                </div>
              ))}
            </div>
            <button type="button" className="dx-btn dx-warn" onClick={onUnwell}>{t("I don’t feel well")}</button>
          </Card>
          <Card title={t(ph[0])}>
            <p>{t(ph[1])}</p>
            <div className="dx-idea">
              <img alt="" src={`${PIC}salad-${((day - 1) % 3) + 1}.webp`} width="84" height="84" />
              <p>
                <b>{t("Today’s idea")}</b>
                <br />
                {t("Salad")}: {t(SALADS[(day - 1) % 3])}
                <br />
                {t("Soup")}: {t(THICK[(day - 1) % THICK.length].name)}
              </p>
            </div>
          </Card>
        </>
      )}

      <Card title={t("Common questions")}>
        <p className="dx-small">
          {t("From His talk on detox, with safety notes added.")} <a href={TALK} target="_blank" rel="noopener noreferrer">{t("Watch the talk")}</a>
        </p>
        <div className="dx-faq">
          {content.faq.map(([q, a]) => (
            <details key={q}>
              <summary>{t(q)}</summary>
              <p>{t(a)}</p>
            </details>
          ))}
        </div>
      </Card>
      <Together whatsapp={j.whatsapp} />
    </>
  );
}

function Clock({ meal }) {
  const { t, lang } = useLang();
  const [now, setNow] = useState(() => new Date());
  useEffect(() => {
    const id = setInterval(() => setNow(new Date()), 30000);
    return () => clearInterval(id);
  }, []);
  const hour = now.getHours() + now.getMinutes() / 60;
  const since = (hour - meal + 24) % 24;
  const minutes = Math.round(((since < 8 ? 8 : 24) - since) * 60);
  return (
    <div className="dx-clock">
      <Art svg={clockFace(meal, hour)} />
      <div>
        <small>{t(since < 8 ? "Meal 2 in" : "Fasting. Meal 1 in")}</small>
        <strong>{Math.floor(minutes / 60)} {t("h")} {minutes % 60} {t("min")}</strong>
        <small>{t("Meals at {a} and {b}, then a 16-hour fast", { a: clockTime(meal, lang), b: clockTime(meal + 8, lang) })}</small>
      </div>
    </div>
  );
}

function Salads() {
  const { t } = useLang();
  const [n, setN] = useState(-1);
  const r = recipes[n];
  return (
    <Card title={t("Salads")}>
      <p className="dx-small">{t("One bowl at each meal. Tap one for the recipe.")}</p>
      <div className="dx-soups">
        {SALADS.map((name, i) => (
          <button key={name} type="button" onClick={() => setN(i)}>
            <img alt="" src={`${PIC}salad-${i + 1}.webp`} width="112" height="112" loading="lazy" />
            {t(name)}
          </button>
        ))}
      </div>
      {r && (
        <Sheet title={t(r.title)} onClose={() => setN(-1)}>
          <img className="dx-round" alt="" src={`${PIC}salad-${n + 1}.webp`} />
          <h3>{t("In the bowl")}</h3>
          <ul className="dx-list">
            {r.ingredients.map((x) => {
              const [name, note] = t(x).split(" — ");
              return <li key={x}><b>{name}</b>{note && <small><br />{note}</small>}</li>;
            })}
          </ul>
          <h3>{t("Preparation")}</h3>
          <ol className="dx-how">{r.steps.map((x) => <li key={x}>{t(x)}</li>)}</ol>
          <details className="dx-cardpic">
            <summary>{t("See the recipe card")}</summary>
            <img alt={t(r.title)} src={`${import.meta.env.BASE_URL}site/${r.card}`} loading="lazy" />
          </details>
        </Sheet>
      )}
    </Card>
  );
}

function Soups() {
  const { t } = useLang();
  const [soup, setSoup] = useState(null);
  const row = (list) => (
    <div className="dx-soups">
      {list.map((s) => (
        <button key={s.id} type="button" onClick={() => setSoup(s)}>
          <img alt="" src={`${PIC}soup-${s.id}.webp`} width="112" height="112" loading="lazy" />
          {t(s.name)}
        </button>
      ))}
    </div>
  );
  return (
    <Card title={t("Soups")}>
      <h3>{t("With a meal: thick, filling")}</h3>
      {row(THICK)}
      <h3>{t("Clear soups: only if very hungry")}</h3>
      {row(CLEAR)}
      {soup && (
        <Sheet title={t(soup.name)} onClose={() => setSoup(null)}>
          <img className="dx-round" alt="" src={`${PIC}soup-${soup.id}.webp`} />
          <p><b>{t(soup.clear ? "Only if you are very hungry between meals. It is not a must." : "Have it with a meal, not in between")}</b></p>
          <p className="dx-small">{t(soup.needs)}</p>
          <ol className="dx-how">{soup.steps.map((x) => <li key={x}>{t(x)}</li>)}</ol>
          <details className="dx-cardpic">
            <summary>{t("See the recipe card")}</summary>
            <img alt={t(soup.name)} src={`${PIC}soup-${soup.id}-card.webp`} loading="lazy" />
          </details>
        </Sheet>
      )}
    </Card>
  );
}

function Together({ whatsapp }) {
  const { t } = useLang();
  return (
    <Card title={t("Walk together")}>
      {whatsapp && (
        <>
          <p>{t("Ask questions and encourage each other in the detox WhatsApp group.")}</p>
          <a className="dx-btn dx-gap" href={whatsapp} target="_blank" rel="noopener noreferrer">{t("Join the WhatsApp group")}</a>
          <p className="dx-small dx-gap">{t("Everyone in the group can see your phone number. Please don’t post health details there.")}</p>
        </>
      )}
      <Link className="dx-btn dx-line dx-gap" to="/dashboard/ask">{t("Ask the team a question")}</Link>
    </Card>
  );
}
