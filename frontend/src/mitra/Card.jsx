import { useEffect, useMemo, useRef, useState } from "react";
import { CATEGORIES, SPOKEN, T, fill, isIndic } from "./copy";

const fmt = (s) => `${Math.floor(s / 60)}:${String(Math.floor(s % 60)).padStart(2, "0")}`;
const LEAF = "M60 8C34 30 20 48 20 70c0 22 18 40 40 40s40-18 40-40C100 48 86 30 60 8Z";

/**
 * One reel card: the question, Sir's clip (YouTube, starts and ends at the passage), the captions that follow
 * the clip, the short answer, Listen / 👍 👎 / Forward, and, when it arrived through a friend, who sent it.
 */
export default function Card({ a, lang, first, via, swipeHint, speech, onClose, onShare, onVote, onListen, listening, note }) {
  const cat = CATEGORIES[a.category] || CATEGORIES.wisdom;
  const [playing, setPlaying] = useState(false);
  const [cur, setCur] = useState(-1);
  const [script, setScript] = useState("native");
  const startedAt = useRef(0);
  const clip = a.clip;
  const dur = clip ? clip.end - clip.start : 0;
  const caps = useMemo(() => a.captions || [], [a.captions]);
  const indic = isIndic(lang);
  const summary = script === "latin" && a.summary_latin ? a.summary_latin : a.summary;
  const canToggle = !!a.summary_latin && a.lang === "te";

  // Captions follow the clip: the player starts at clip.start when the poster is tapped.
  useEffect(() => {
    if (!playing || !caps.length) return undefined;
    const id = setInterval(() => {
      const t = (Date.now() - startedAt.current) / 1000 - 1.2; // the player needs a moment to load
      let i = -1;
      caps.forEach((c, k) => {
        if (t >= c.t) i = k;
      });
      setCur(i);
      if (t > dur + 2) clearInterval(id);
    }, 250);
    return () => clearInterval(id);
  }, [playing, caps, dur]);

  const play = () => {
    startedAt.current = Date.now();
    setPlaying(true);
  };

  const viaName = via?.name;
  const spoken = SPOKEN[clip?.lang]?.[lang === "te_latn" ? "en" : lang] || SPOKEN[clip?.lang]?.en || clip?.lang;

  return (
    <article className="card" data-code={a.code}>
      <div className="card-top">
        <span className="ribbon" style={{ "--c": cat.c }}>
          <i />
          {cat.name[lang] || cat.name.en}
          {dur ? ` · ${fmt(dur)}` : ""}
        </span>
        <button className="x" type="button" onClick={onClose} aria-label={T("askAgain", lang)}>
          ✕
        </button>
      </div>
      <div className="eyebrow">{T("sirExplains", lang)}</div>
      <h2 className={indic ? "q indic" : "q"}>{a.question}</h2>

      {clip && (
        <>
          {playing ? (
            <div className="clip">
              <iframe
                title={clip.title || "Clip"}
                src={`https://www.youtube-nocookie.com/embed/${clip.video}?start=${clip.start}&end=${clip.end}&autoplay=1&playsinline=1&rel=0&modestbranding=1`}
                allow="autoplay; encrypted-media; picture-in-picture"
                allowFullScreen
              />
            </div>
          ) : (
            <button type="button" className="clip" onClick={play} aria-label={T("watch", lang)}>
              <img className="poster" src={`https://i.ytimg.com/vi/${clip.video}/hqdefault.jpg`} alt="" loading="lazy" onError={(e) => { e.currentTarget.style.display = "none"; }} />
              <svg className="leafbg" viewBox="0 0 120 120" aria-hidden="true">
                <path d={LEAF} fill="#e8cf83" />
              </svg>
              <span className="src">{clip.title}</span>
              {spoken && (
                <span className="lang">
                  {T("spokenIn", lang)}: {spoken}
                </span>
              )}
              <span className="play">
                <span className="btn">▶</span>
                <span className="meta">
                  <b>
                    {T("watch", lang)} · {fmt(dur)}
                  </b>
                  <span>
                    {T("startsAt", lang)} {fmt(clip.start)} · YouTube
                  </span>
                </span>
              </span>
            </button>
          )}
          <div className="clip-links">
            <span>{playing ? `${fmt(clip.start)} → ${fmt(clip.end)}` : ""}</span>
            <a href={clip.url} target="_blank" rel="noopener noreferrer">
              {T("openYt", lang)}
            </a>
          </div>
        </>
      )}

      {caps.length > 0 && (
        <div className="caps">
          <div className="h">
            <span>{T("captions", lang)}</span>
          </div>
          <ol>
            {caps.map((c, i) => (
              <li key={i} className={i === cur ? "on" : i < cur ? "done" : ""}>
                <time>{fmt((clip?.start || 0) + c.t)}</time>
                <span>{c.text}</span>
              </li>
            ))}
          </ol>
        </div>
      )}

      <div className="short">
        <div className="lbl">
          <span>{T("inShort", lang)}</span>
          {canToggle && (
            <button type="button" onClick={() => setScript(script === "latin" ? "native" : "latin")}>
              {script === "latin" ? "తెలుగు లిపి" : "ABC"}
            </button>
          )}
        </div>
        <p className="s">{summary}</p>
        {a.flags?.health && (
          <div className="doc">
            🌿 <span>{T("doc", lang)}</span>
          </div>
        )}
        {a.flags?.personal && !a.flags?.health && (
          <div className="doc">
            🙏 <span>{T("personalNote", lang)}</span>
          </div>
        )}
      </div>

      <div className="actions">
        <button type="button" className={listening ? "on" : ""} onClick={onListen} aria-pressed={listening}>
          🔊 {listening ? T("stop", lang) : T("listen", lang)}
        </button>
        <button type="button" className={a.myVote === "up" ? "on" : ""} onClick={() => onVote("up")} aria-label="helpful">
          👍
        </button>
        <button type="button" className={a.myVote === "down" ? "on" : ""} onClick={() => onVote("down")} aria-label="not helpful">
          👎
        </button>
        <button type="button" className="primary" onClick={onShare}>
          📤 {first && via ? T("passOn", lang) : T("forward", lang)}
        </button>
      </div>
      <div className="note" aria-live="polite">
        {note || (speech === false ? "" : "")}
      </div>

      {first && via && (
        <div className="via">
          <span className="av">{(viaName || "🙏").charAt(0)}</span>
          <span>
            <b>{viaName ? fill(T("viaTitle", lang), { name: viaName }) : T("viaAnon", lang)}</b>
            {via.hops > 1 && <small>{fill(T("viaHops", lang), { n: via.hops })}</small>}
          </span>
        </div>
      )}
      <div className="badge">{a.reviewed ? <><b>✓</b> {T("reviewed", lang)}</> : <>○ {T("notReviewed", lang)}</>}</div>
      {first && swipeHint && (
        <div className="swipe">
          <span className="hand">☝️</span>
          {T("swipe", lang)}
        </div>
      )}
    </article>
  );
}

export { LEAF };
