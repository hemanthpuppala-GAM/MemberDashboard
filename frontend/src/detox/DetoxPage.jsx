import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { Leaf, NotebookPen, Sprout, TreeDeciduous } from "lucide-react";
import { memberAuthApi } from "../lib/memberAuth";
import { useSupportNumbers } from "../ask/support";
import { blankDay, tree } from "./art";
import { LANGS, LangContext, translator, useLang } from "./lang";
import { Sheet } from "./ui";
import LeafSheet from "./LeafSheet";
import StartJourney from "./StartJourney";
import TodayTab from "./TodayTab";
import TreeTab from "./TreeTab";
import JarTab from "./JarTab";
import NotesTab from "./NotesTab";
import "./detox.css";

const TABS = [["today", "Today", Leaf], ["tree", "My tree", TreeDeciduous], ["jar", "Kanji", Sprout], ["notes", "Notes", NotebookPen]];
const savedLang = () => {
  try {
    const l = localStorage.getItem("gaw_detox_lang");
    return LANGS.some(([code]) => code === l) ? l : "en";
  } catch {
    return "en";
  }
};

/** The 41-day detox journey: one Bodhi leaf a day, painted by the food eaten, its veins lit by the practices. */
export default function DetoxPage() {
  const [lang, setLang] = useState(savedLang);
  const [data, setData] = useState(null); // { groups, journey }
  const [failed, setFailed] = useState(false);
  const [days, setDays] = useState({});
  const [saving, setSaving] = useState(""); // "" | busy | saved | error
  const [tab, setTab] = useState("today");
  const [picked, setPicked] = useState(null); // yesterday or today
  const [pop, setPop] = useState(0);
  const [leafDay, setLeafDay] = useState(0);
  const [unwell, setUnwell] = useState(false);
  const [busy, setBusy] = useState(false);
  const [toast, setToast] = useState("");
  const root = useRef(null);
  const store = useRef({ days: {}, dirty: new Set(), timer: 0, running: null });
  const ctx = useMemo(() => ({ lang, t: translator(lang) }), [lang]);
  const { t } = ctx;
  const j = data?.journey;

  const take = useCallback((d) => {
    setData(d);
    // Leaves still waiting to be saved win over the server's copy.
    const fresh = Object.fromEntries((d.journey?.days ?? []).map((r) => [r.day, r]));
    for (const day of store.current.dirty) fresh[day] = store.current.days[day];
    store.current.days = fresh;
    setDays(fresh);
  }, []);
  const load = useCallback(() => memberAuthApi.detox().then((d) => { take(d); setFailed(false); }).catch(() => setFailed(true)), [take]);

  useEffect(() => {
    load();
  }, [load]);
  useEffect(() => {
    if (!toast) return undefined;
    const id = setTimeout(() => setToast(""), 3400);
    return () => clearTimeout(id);
  }, [toast]);

  /** One save at a time, so an older tap can never land on top of a newer one. */
  const flush = useCallback(() => {
    const s = store.current;
    clearTimeout(s.timer);
    if (s.running) return s.running; // its loop picks up anything new
    if (!s.dirty.size) return Promise.resolve();
    setSaving("busy");
    s.running = (async () => {
      while (s.dirty.size) {
        const [day] = s.dirty;
        s.dirty.delete(day);
        try {
          const { letter, letter_open } = await memberAuthApi.saveDetoxDay(day, s.days[day]);
          setData((d) => (d?.journey ? { ...d, journey: { ...d.journey, letter, letter_open } } : d));
        } catch (e) {
          if (e.status === 422 || e.status === 404) {
            load(); // the day has closed meanwhile (midnight, or a pause on another phone)
          } else {
            s.dirty.add(day);
            setSaving("error");
            return;
          }
        }
      }
      setSaving("saved");
    })().finally(() => {
      s.running = null;
    });
    return s.running;
  }, [load]);

  useEffect(() => {
    const s = store.current;
    const change = () => {
      if (document.visibilityState === "hidden") flush();
      else if (!s.dirty.size && !s.running) load(); // a new day may have begun
    };
    document.addEventListener("visibilitychange", change);
    window.addEventListener("online", flush);
    return () => {
      document.removeEventListener("visibilitychange", change);
      window.removeEventListener("online", flush);
      flush();
    };
  }, [flush, load]);

  const sat = useMemo(() => new Set(j?.sat), [j?.sat]);
  const rec = useCallback((day) => {
    const r = days[day] ?? blankDay(day);
    return sat.has(day) && !r.rules[0] ? { ...r, rules: [1, ...r.rules.slice(1)], auto: true } : r;
  }, [days, sat]);

  const editDay = (day, patch) => {
    const s = store.current;
    const old = s.days[day] ?? blankDay(day);
    const next = { ...old, ...patch };
    if (patch.rules && sat.has(day)) next.rules = [old.rules[0], ...patch.rules.slice(1)]; // the sit itself keeps that tick on
    s.days = { ...s.days, [day]: next };
    s.dirty.add(day);
    setDays(s.days);
    clearTimeout(s.timer);
    s.timer = setTimeout(flush, 600);
  };

  const goTo = (next) => {
    setTab(next);
    if (next === "today") setPicked(null); // always back to today, never left on yesterday
    root.current?.closest("main")?.scrollTo(0, 0);
  };
  const grow = (day) => {
    if (!rec(day).grown) {
      editDay(day, { grown: true });
      flush();
      setPop(day);
      setToast(t("Leaf {d} is on your tree", { d: day }));
    }
    goTo("tree");
  };
  const act = async (call, message) => {
    setBusy(true);
    try {
      await flush();
      take(await call());
      if (message) setToast(message);
      return true;
    } catch {
      setToast(t("Something went wrong. Please try again."));
      return false;
    } finally {
      setBusy(false);
    }
  };
  const chooseLang = (l) => {
    setLang(l);
    try {
      localStorage.setItem("gaw_detox_lang", l);
    } catch {
      /* storage blocked: this visit only */
    }
    if (j) memberAuthApi.updateDetox({ lang: l }).catch(() => {});
  };

  const openLeaf = (e) => {
    const g = e.target.closest?.("[data-leaf]");
    if (!g || (e.type === "keydown" && e.key !== "Enter" && e.key !== " ")) return;
    e.preventDefault();
    setLeafDay(Number(g.dataset.leaf));
  };
  const art = useMemo(
    () => (j ? tree(rec, Math.max(j.day, 0), { pop, dayLabel: t("Day"), label: t("My tree") }) : ""),
    [j, rec, pop, t],
  );

  return (
    <LangContext.Provider value={ctx}>
      <div className="dx" lang={lang} ref={root}>
        <div className="dx-top">
          <p aria-live="polite" className="dx-save">{saving === "busy" ? t("Saving…") : saving === "saved" ? t("Saved") : ""}</p>
          <div className="dx-seg" role="group" aria-label="Language">
            {LANGS.map(([code, name]) => <button key={code} type="button" lang={code} aria-pressed={lang === code} onClick={() => chooseLang(code)}>{name}</button>)}
          </div>
        </div>

        {saving === "error" && (
          <div className="dx-msg dx-stop dx-alert" role="alert">
            <b>{t("Not saved. Check your internet.")}</b>
            <button type="button" className="dx-chip" onClick={flush}>{t("Try again")}</button>
          </div>
        )}

        {!data && (
          <div className="dx-card">
            <p>{t(failed ? "Something went wrong. Please try again." : "Loading…")}</p>
            {failed && <button type="button" className="dx-btn dx-gap" onClick={load}>{t("Try again")}</button>}
          </div>
        )}

        {data && !j && <StartJourney groups={data.groups} onStarted={(d) => { take(d); goTo("today"); }} />}

        {j && (
          <div className="dx-member">
            <div className={`dx-scene ${tab === "tree" ? "" : "dx-wide-only"}`}>
              <h2 className="dx-h1">{j.day ? t("Day {d} of 41", { d: j.day }) : t("My 41-day detox journey")}</h2>
              <div onClick={openLeaf} onKeyDown={openLeaf} dangerouslySetInnerHTML={{ __html: art }} />
            </div>
            <div>
              <nav className="dx-nav" aria-label={t("My 41-day detox journey")}>
                {TABS.map(([key, name, Icon]) => (
                  <button key={key} type="button" aria-current={tab === key ? "page" : undefined} onClick={() => goTo(key)}>
                    <Icon size={22} strokeWidth={1.7} aria-hidden="true" />
                    {t(name)}
                  </button>
                ))}
              </nav>
              {tab === "today" && (
                <TodayTab
                  j={j}
                  day={j.can_edit.includes(picked) ? picked : j.day}
                  setDay={setPicked}
                  rec={rec}
                  editDay={editDay}
                  onGrow={grow}
                  saveMeal={(meal_hour) => act(() => memberAuthApi.updateDetox({ meal_hour }))}
                  onUnwell={() => setUnwell(true)}
                  onResume={() => act(memberAuthApi.resumeDetox)}
                  busy={busy}
                  goTo={goTo}
                />
              )}
              {tab === "tree" && <TreeTab j={j} rec={rec} />}
              {tab === "jar" && <JarTab jar={j.jar} busy={busy} onJar={(jar) => act(() => memberAuthApi.updateDetox({ jar }), jar === "new" ? t("New jar started. Stir it once a day.") : "")} />}
              {tab === "notes" && (
                <NotesTab
                  j={j}
                  say={setToast}
                  onNotes={(notes) => setData((d) => ({ ...d, journey: { ...d.journey, notes } }))}
                  onDeleted={() => {
                    store.current.dirty.clear();
                    setSaving("");
                    setTab("today");
                    load();
                  }}
                />
              )}
            </div>
          </div>
        )}

        {leafDay > 0 && j && <LeafSheet day={leafDay} r={rec(leafDay)} notes={j.notes.filter((n) => n.day === leafDay && n.body)} onClose={() => setLeafDay(0)} />}
        {unwell && (
          <UnwellSheet
            busy={busy}
            onClose={() => setUnwell(false)}
            onTell={async () => (await act(memberAuthApi.detoxUnwell, t("The team has been told. Your tree waits for you."))) && setUnwell(false)}
          />
        )}
        <div className="dx-toast" role="status" data-on={toast ? true : undefined}>{toast}</div>
      </div>
    </LangContext.Provider>
  );
}

function UnwellSheet({ busy, onTell, onClose }) {
  const { t } = useLang();
  const { primary, primaryDisplay } = useSupportNumbers();
  return (
    <Sheet title={t("Stop fasting now")} onClose={onClose}>
      <p>{t("Sit or lie down. Drink water and eat something light.")}</p>
      <p className="dx-msg dx-stop">
        <b>{t("Call emergency services if you")}</b> {t("faint, have chest pain, can’t breathe well, feel confused or keep vomiting.")}
        <br />
        <b>India 112, USA 911, UK 999, UAE 998</b>
      </p>
      <p>{t("If you have diabetes, check your sugar and call your doctor.")}</p>
      <button type="button" className="dx-btn dx-gap" disabled={busy} onClick={onTell}>{t("Tell the team and pause my journey")}</button>
      <a className="dx-btn dx-line dx-gap" href={`tel:+${primary}`}>{t("Call our support line")}: <span className="dx-number">{primaryDisplay}</span></a>
    </Sheet>
  );
}
