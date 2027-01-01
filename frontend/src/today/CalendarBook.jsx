import { useEffect, useRef, useState } from "react";
import cal from "./calendar2027.json";

/** The printed 2027 calendar, page by page: it turns like a wall calendar, and a tap opens a page large. */

const BASE = import.meta.env.BASE_URL;
const PAGES = [
  { en: "Cover", te: "ముఖచిత్రం" },
  ...cal.months.map((m) => ({ en: m.en, te: m.te })),
  { en: "Whole year", te: "సంవత్సరం మొత్తం" },
].map((p, i) => ({ ...p, src: `${BASE}site/assets/cal2027/pages/${String(i + 1).padStart(2, "0")}` }));
// Pictures are cached for a year: raise this whenever the page files change.
const V = "?v=2";
const LAST = PAGES.length - 1;
const TURN = 620;
const calm = () => window.matchMedia("(prefers-reduced-motion: reduce)").matches;

function Large({ n, go, onClose }) {
  const box = useRef(null);
  const pane = useRef(null);
  const [near, setNear] = useState(false);
  useEffect(() => {
    const d = box.current;
    d.showModal();
    document.documentElement.style.overflow = "hidden";
    return () => {
      document.documentElement.style.overflow = "";
      if (d.open) d.close();
    };
  }, []);
  const turn = (to) => {
    setNear(false);
    go(to);
  };
  // Zoom towards the spot that was tapped.
  const zoom = (e) => {
    const r = e.currentTarget.getBoundingClientRect();
    const x = e.detail ? (e.clientX - r.left) / r.width : 0.5;
    const y = e.detail ? (e.clientY - r.top) / r.height : 0.7;
    const next = !near;
    setNear(next);
    requestAnimationFrame(() => {
      const p = pane.current;
      if (next && p) p.scrollTo(x * p.scrollWidth - p.clientWidth / 2, y * p.scrollHeight - p.clientHeight / 2);
    });
  };
  const p = PAGES[n];
  return (
    <dialog ref={box} className="td-large" aria-label={`${p.en}, calendar page ${n + 1} of ${PAGES.length}`} onClose={onClose}>
      <div className="td-lbar">
        <b>{p.en}</b>
        <button type="button" onClick={() => box.current.close()}>Close</button>
      </div>
      <div className={`td-pane${near ? " near" : ""}`} ref={pane}>
        <button type="button" onClick={zoom} aria-label={near ? "Zoom out" : "Zoom in"}>
          <img src={`${p.src}.webp${V}`} alt={`${p.en} page of the Golden Age calendar 2027`} width="1500" height="2122" />
        </button>
      </div>
      <div className="td-lbar">
        <button type="button" onClick={() => turn(n - 1)} disabled={n === 0}>‹ Back</button>
        <span>{near ? "Tap to zoom out" : "Tap the page to zoom"}</span>
        <button type="button" onClick={() => turn(n + 1)} disabled={n === LAST}>Next ›</button>
      </div>
    </dialog>
  );
}

export default function CalendarBook({ start }) {
  const [n, setN] = useState(start);
  const [turning, setTurning] = useState(null); // { leaf, back }: the page lifting off, or coming back down
  const [large, setLarge] = useState(false);
  const touch = useRef(null);
  const swiped = useRef(false);

  useEffect(() => {
    if (!turning) return undefined;
    const t = setTimeout(() => setTurning(null), TURN);
    return () => clearTimeout(t);
  }, [turning]);

  const go = (to) => {
    if (to < 0 || to > LAST || to === n || turning) return;
    if (!large && !calm()) setTurning({ leaf: Math.min(n, to) === n ? n : to, back: to < n, from: n });
    setN(to);
  };
  const end = (e) => {
    const s = touch.current;
    touch.current = null;
    if (!s) return;
    const dx = e.changedTouches[0].clientX - s.x;
    const dy = e.changedTouches[0].clientY - s.y;
    if (Math.abs(dx) < 45 || Math.abs(dx) < Math.abs(dy) * 1.4) return;
    swiped.current = true;
    setTimeout(() => (swiped.current = false), 400);
    go(dx < 0 ? n + 1 : n - 1);
  };
  const under = turning?.back ? turning.from : n;
  return (
    <section className="td-book" aria-label="The full calendar">
      <h2>The full calendar</h2>
      <p className="td-te" lang="te">పూర్తి క్యాలెండర్ · {PAGES.length} పేజీలు</p>
      <div className="td-wall">
        <div className="td-wire" aria-hidden="true" />
        <button
          type="button"
          className="td-leaf"
          aria-label={`Open ${PAGES[n].en} large`}
          onClick={() => !swiped.current && !turning && setLarge(true)}
          onTouchStart={(e) => (touch.current = e.touches.length === 1 ? { x: e.touches[0].clientX, y: e.touches[0].clientY } : null)}
          onTouchEnd={end}
        >
          <img src={`${PAGES[under].src}-s.webp${V}`} srcSet={`${PAGES[under].src}-s.webp${V} 600w, ${PAGES[under].src}.webp${V} 1500w`} sizes="(max-width: 460px) 88vw, 400px" alt={`${PAGES[n].en} page of the calendar`} width="600" height="849" />
          {turning && <img className={turning.back ? "turn back" : "turn"} src={`${PAGES[turning.leaf].src}-s.webp${V}`} alt="" width="600" height="849" />}
        </button>
        {[n - 1, n + 1].filter((i) => i >= 0 && i <= LAST).map((i) => <img key={i} hidden src={`${PAGES[i].src}-s.webp${V}`} alt="" />)}
      </div>
      <div className="td-turn">
        <button type="button" onClick={() => go(n - 1)} disabled={n === 0} aria-label="Previous page">‹</button>
        <p aria-live="polite">
          <b>{PAGES[n].en}</b> <span lang="te">{PAGES[n].te}</span>
        </p>
        <button type="button" onClick={() => go(n + 1)} disabled={n === LAST} aria-label="Next page">›</button>
      </div>
      <p className="td-note">Swipe to turn. Tap a page to see it large.</p>
      <a className="td-save" href={`${BASE}cal/Golden-Age-Calendar-2027.pdf${V}`} download>Save all {PAGES.length} pages (PDF)</a>
      {large && <Large n={n} go={go} onClose={() => setLarge(false)} />}
    </section>
  );
}
