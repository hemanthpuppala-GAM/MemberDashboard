import { useEffect, useState } from "react";
import { Link, useLocation } from "react-router-dom";
import { UI } from "../mitra/copy";
import LOGO from "../assets/logo-coin-tight.png";

/**
 * A small breathing Golden Age coin in the bottom-right corner of every public page.
 * A few seconds after arrival a bubble rises from it and "types" real seeker questions in
 * turn — Telugu, English, Kannada, Tamil, Hindi — each one a tap away from Dhyana Mitra.
 * It floats above the page, so no existing content moves. × hides the bubble for a week.
 */
const S = UI.samples;
const QUESTIONS = [S.te[0], S.en[0], S.kn[1], S.ta[2], S.hi[0], S.en[1], S.te[2], S.en[2]].filter(Boolean);
const HIDE_KEY = "gaw.mitraOrb.hiddenUntil";
const WEEK = 7 * 24 * 3600 * 1000;
const FIRST_DELAY = 5000;
const ROUNDS = 3; // questions shown before the bubble folds itself away (once per visit)
const SEEN_KEY = "gaw.mitraOrb.seen";

function bubbleHidden() {
  try {
    return Number(localStorage.getItem(HIDE_KEY) || 0) > Date.now();
  } catch {
    return false;
  }
}

function seenThisVisit() {
  try {
    return sessionStorage.getItem(SEEN_KEY) === "1";
  } catch {
    return false;
  }
}

function reducedMotion() {
  return typeof window !== "undefined" && !!window.matchMedia?.("(prefers-reduced-motion: reduce)").matches;
}

export default function MitraOrb() {
  const { pathname } = useLocation();
  const [open, setOpen] = useState(false);
  const [qi, setQi] = useState(0);
  const [typed, setTyped] = useState(0);
  const [lift, setLift] = useState(0);
  const [cardInView, setCardInView] = useState(false);
  const off = pathname.startsWith("/mitra");
  const onForm = pathname.startsWith("/volunteer"); // the bubble would cover the consent tick and Send button; the orb stays

  useEffect(() => {
    // The home page's own Mitra card says the same thing: wait until it has scrolled away.
    if (off || onForm || cardInView || bubbleHidden() || seenThisVisit()) return undefined;
    const t = setTimeout(() => {
      setOpen(true);
      try {
        sessionStorage.setItem(SEEN_KEY, "1");
      } catch {
        /* ignore */
      }
    }, FIRST_DELAY);
    return () => clearTimeout(t);
  }, [off, onForm, cardInView]);

  // After a few questions the bubble folds back into the orb, leaving the page as it was.
  useEffect(() => {
    if (open && (qi >= ROUNDS || cardInView)) {
      const t = setTimeout(() => setOpen(false), 0);
      return () => clearTimeout(t);
    }
    return undefined;
  }, [open, qi, cardInView]);

  // Sit just above any bar a page marks with data-orb-avoid (e.g. the home "sits around the world" strip).
  useEffect(() => {
    if (off) return undefined;
    let raf = 0;
    const measure = () => {
      raf = 0;
      let need = 0;
      document.querySelectorAll("[data-orb-avoid]").forEach((el) => {
        const r = el.getBoundingClientRect();
        if (r.height && r.top < window.innerHeight && r.bottom > window.innerHeight - 90 && r.right > window.innerWidth - 100) {
          need = Math.max(need, window.innerHeight - r.top + 4);
        }
      });
      setLift(need);
      const card = [...document.querySelectorAll(".home-mitra")].some((el) => {
        const r = el.getBoundingClientRect();
        return el.offsetParent && r.height && r.bottom > 40 && r.top < window.innerHeight - 40;
      });
      setCardInView(card);
    };
    const kick = () => {
      if (!raf) raf = requestAnimationFrame(measure);
    };
    kick();
    const t = setTimeout(kick, 1500);
    window.addEventListener("scroll", kick, { passive: true });
    window.addEventListener("resize", kick);
    return () => {
      clearTimeout(t);
      if (raf) cancelAnimationFrame(raf);
      window.removeEventListener("scroll", kick);
      window.removeEventListener("resize", kick);
    };
  }, [off, pathname]);

  // Typewriter: type the question, hold it, then move to the next language.
  const q = QUESTIONS[qi % QUESTIONS.length];
  const chars = Array.from(q);
  useEffect(() => {
    if (!open) return undefined;
    if (reducedMotion()) {
      const t = setTimeout(() => setQi((i) => i + 1), 4200);
      return () => clearTimeout(t);
    }
    if (typed < chars.length) {
      const t = setTimeout(() => setTyped((n) => n + 1), 55);
      return () => clearTimeout(t);
    }
    const t = setTimeout(() => {
      setTyped(0);
      setQi((i) => i + 1);
    }, 2600);
    return () => clearTimeout(t);
  }, [open, typed, chars.length]);

  if (off) return null;

  const dismiss = () => {
    setOpen(false);
    try {
      localStorage.setItem(HIDE_KEY, String(Date.now() + WEEK));
    } catch {
      /* private mode: hides for this visit only */
    }
  };
  const shown = reducedMotion() ? q : chars.slice(0, typed).join("");

  return (
    <div className={`mitra-orb-wrap${cardInView ? " is-quiet" : ""}`} inert={cardInView} data-open={open ? "1" : "0"} style={lift ? { bottom: lift } : undefined}>
      {open && !onForm && (
        <div className="mitra-orb-bubble" role="complementary" aria-label="Dhyana Mitra">
          <button type="button" className="mitra-orb-x" onClick={dismiss} aria-label="Hide for now">
            ×
          </button>
          <div className="mitra-orb-kicker">✦ Someone could ask…</div>
          <Link to={`/mitra?q=${encodeURIComponent(q)}`} className="mitra-orb-q" title={q}>
            <span className="mitra-orb-ghost" aria-hidden="true">
              {q}
            </span>
            <span className="mitra-orb-typed">
              {shown}
              <i className="mitra-orb-caret" aria-hidden="true" />
            </span>
          </Link>
          <div className="mitra-orb-foot">
            Answered from Guruji’s own talks ·{" "}
            <Link to={`/mitra?q=${encodeURIComponent(q)}`} className="mitra-orb-go">
              Ask this →
            </Link>
          </div>
        </div>
      )}
      <Link to="/mitra" className="mitra-orb" aria-label="Ask Dhyana Mitra — meditation questions in your language" onClick={() => setOpen(false)}>
        <span className="mitra-orb-ring" aria-hidden="true" />
        <span className="mitra-orb-ring r2" aria-hidden="true" />
        <img src={LOGO} alt="" width="40" height="40" />
        <span className="mitra-orb-tag">Ask</span>
      </Link>
    </div>
  );
}
