import { useEffect, useMemo, useRef, useState } from "react";
import { CATEGORIES, SPOKEN, T, TBy, fill, isIndic, speakerName } from "./copy";

/** A YouTube title without its emojis and "| Dr Hari Krishna | Golden Age…" tail: "Human Evolution". */
const shortTitle = (t) =>
  String(t || "")
    .split("|")[0]
    .replace(/\p{Extended_Pictographic}/gu, "")
    .replace(/\u200d|\ufe0f/g, "")
    .replace(/\s+/g, " ")
    .trim() || t;

const fmt = (s) => `${Math.floor(s / 60)}:${String(Math.floor(s % 60)).padStart(2, "0")}`;
const LEAF = "M60 8C34 30 20 48 20 70c0 22 18 40 40 40s40-18 40-40C100 48 86 30 60 8Z";

/**
 * One reel card: the question, Sir's clip (YouTube, starts and ends at the passage), the captions that follow
 * the clip, the short answer, Listen / 👍 👎 / Forward, and, when it arrived through a friend, who sent it.
 */
const YT_ORIGIN = "https://www.youtube-nocookie.com";

export default function Card({ a, lang, first, via, swipeHint, channel, onClose, onShare, onVote, onReport, onImpact, note }) {
  const [why, setWhy] = useState({ open: false, reason: "", note: "", sent: false, busy: false });
  const played = useRef(false); // the clip really played once (counted for the link that brought this person)
  const impact = useRef(onImpact);
  useEffect(() => {
    impact.current = onImpact;
  });
  const cat = CATEGORIES[a.category] || CATEGORIES.wisdom;
  const [playing, setPlaying] = useState(false); // the YouTube player is on the card
  const [cur, setCur] = useState(-1);
  const [script, setScript] = useState("native");
  const iframeRef = useRef(null);
  const clip = a.clip;
  const by = clip?.speaker; // who speaks in the clip: "sir" | "sreedhar"
  const dur = clip ? clip.end - clip.start : 0;
  const caps = useMemo(() => a.captions || [], [a.captions]);
  const indic = isIndic(lang);
  const summary = script === "latin" && a.summary_latin ? a.summary_latin : a.summary;
  const canToggle = !!a.summary_latin && a.lang === "te";

  // The player is YouTube's own, without autoplay, so every play counts as a view for Sir's channel.
  // Captions follow real playback: the embed reports its time once asked (the IFrame API handshake,
  // done by hand here because the page's security policy allows no script from youtube.com).
  useEffect(() => {
    if (!playing || !clip) return undefined;
    let heard = false;
    const onMessage = (e) => {
      if (e.origin !== YT_ORIGIN || e.source !== iframeRef.current?.contentWindow) return;
      let data;
      try {
        data = typeof e.data === "string" ? JSON.parse(e.data) : e.data;
      } catch {
        return;
      }
      if (data?.event !== "infoDelivery" || typeof data.info?.currentTime !== "number") return;
      heard = true;
      const t = data.info.currentTime - clip.start;
      // The clip really played (not just opened): counts for the share link that brought this person.
      if (t > 2 && !played.current) {
        played.current = true;
        impact.current?.("play");
      }
      let i = -1;
      caps.forEach((c, k) => {
        if (t >= c.t) i = k;
      });
      setCur(i);
    };
    const hello = () => {
      if (heard) return;
      try {
        iframeRef.current?.contentWindow?.postMessage(JSON.stringify({ event: "listening", id: `dm-${a.code}`, channel: "widget" }), YT_ORIGIN);
      } catch {
        /* the player is not there yet */
      }
    };
    window.addEventListener("message", onMessage);
    const id = setInterval(hello, 1000);
    return () => {
      clearInterval(id);
      window.removeEventListener("message", onMessage);
    };
  }, [playing, caps, clip, a.code]);

  const play = () => setPlaying(true);
  const pageOrigin = typeof window !== "undefined" ? window.location.origin : "";
  const subscribeUrl = channel ? `${channel.replace(/\/+$/, "")}?sub_confirmation=1` : null;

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
      <div className="eyebrow">{TBy("sirExplains", lang, by)}</div>
      <h2 className={indic ? "q indic" : "q"}>{a.question}</h2>

      {clip && (
        <>
          {playing ? (
            <div className="clip">
              <iframe
                ref={iframeRef}
                title={clip.title || "Clip"}
                src={`${YT_ORIGIN}/embed/${clip.video}?start=${clip.start}&end=${clip.end}&enablejsapi=1&playsinline=1&rel=0&modestbranding=1&origin=${encodeURIComponent(pageOrigin)}`}
                allow="encrypted-media; picture-in-picture"
                allowFullScreen
              />
            </div>
          ) : (
            <button type="button" className="clip" onClick={play} aria-label={TBy("watch", lang, by)}>
              <img className="poster" src={`https://i.ytimg.com/vi/${clip.video}/hqdefault.jpg`} alt="" loading="lazy" onError={(e) => { e.currentTarget.style.display = "none"; }} />
              <svg className="leafbg" viewBox="0 0 120 120" aria-hidden="true">
                <path d={LEAF} fill="#e8cf83" />
              </svg>
              <span className="src">
                <b className="who">{speakerName(lang, by)}</b>
                {clip.title}
              </span>
              {spoken && (
                <span className="lang">
                  {TBy("spokenIn", lang, by)}: {spoken}
                </span>
              )}
              <span className="play">
                <span className="btn">▶</span>
                <span className="meta">
                  <b>
                    {TBy("watch", lang, by)} · {fmt(dur)}
                  </b>
                  <span>
                    {T("startsAt", lang)} {fmt(clip.start)} · YouTube
                  </span>
                </span>
              </span>
            </button>
          )}
          {playing && <p className="press-play">{TBy("pressPlay", lang, by)}</p>}
          {a.also && (
            <a className="also" href={a.also.url} target="_blank" rel="noopener noreferrer">
              <span>{TBy("alsoIn", lang, a.also.speaker)}</span> <b>{shortTitle(a.also.title)}</b> · {fmt(a.also.start)} ↗
            </a>
          )}
          <div className="clip-links">
            <a href={clip.url} target="_blank" rel="noopener noreferrer">
              {T("fullTalk", lang)}
            </a>
            {subscribeUrl && (
              <a className="sub" href={subscribeUrl} target="_blank" rel="noopener noreferrer" onClick={() => onImpact?.("subscribe")}>
                ▶ {T("subscribeShort", lang)}
              </a>
            )}
          </div>
        </>
      )}

      {caps.length > 0 && (
        <div className="caps">
          <div className="h">
            <span>{TBy("captions", lang, by)}</span>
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
        {a.flags?.partial && (
          <div className="doc">
            💡 <span>{TBy("partialNote", lang, by)}</span>
          </div>
        )}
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
        <button type="button" className={a.myVote === "up" ? "on" : ""} onClick={() => onVote("up")} aria-label="helpful">
          👍
        </button>
        <button
          type="button"
          className={a.myVote === "down" ? "on" : ""}
          onClick={() => {
            onVote("down");
            setWhy((w) => ({ ...w, open: !w.sent }));
          }}
          aria-label="not helpful"
        >
          👎
        </button>
        <button type="button" className="primary" onClick={onShare}>
          📤 {first && via ? T("passOn", lang) : T("forward", lang)}
        </button>
      </div>
      {why.open && !why.sent && onReport && (
        <div className="why">
          <p className="why-title">{T("whatsWrong", lang)}</p>
          <div className="why-chips">
            {[
              ["wrong", "rWrong"],
              ["missed_point", "rMissed"],
              ["clip_time", "rClip"],
              ["other", "rOther"],
            ].map(([k, label]) => (
              <button key={k} type="button" className={why.reason === k ? "on" : ""} onClick={() => setWhy((w) => ({ ...w, reason: k }))}>
                {T(label, lang)}
              </button>
            ))}
          </div>
          {why.reason && (
            <>
              <textarea rows={2} maxLength={500} placeholder={T("reportNote", lang)} value={why.note} onChange={(e) => setWhy((w) => ({ ...w, note: e.target.value }))} />
              <button
                type="button"
                className="why-send"
                disabled={why.busy}
                onClick={async () => {
                  setWhy((w) => ({ ...w, busy: true }));
                  try {
                    await onReport(why.reason, why.note.trim());
                    setWhy((w) => ({ ...w, sent: true, open: false, busy: false }));
                  } catch {
                    setWhy((w) => ({ ...w, busy: false }));
                  }
                }}
              >
                {why.busy ? "…" : T("reportSend", lang)}
              </button>
            </>
          )}
        </div>
      )}
      <div className="note" aria-live="polite">
        {why.sent ? T("reported", lang) : note || ""}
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
