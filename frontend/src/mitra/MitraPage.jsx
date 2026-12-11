import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { Link, useNavigate, useParams } from "react-router-dom";
import { QRCodeCanvas } from "qrcode.react";
import { useMemberAuth } from "../auth/MemberAuthContext";
import { useVoiceInput } from "../ask/useVoiceInput";
import { useSupportNumbers } from "../ask/support";
import Card, { LEAF } from "./Card";
import { mitraApi, shareUrl } from "./api";
import { useRecorder } from "./useRecorder";
import { makeStoryCard } from "./storyCard";
import LOGO from "../assets/logo-coin-tight.png";
import { BCP, LANG_NAME, T, UI, browserLang, fill, fromApiLang, isIndic } from "./copy";
import "./mitra.css";

const KEYS = { lang: "dm_lang", name: "dm_name", swipe: "dm_swipe", from: "dm_from" };
const FROM_DAYS = 30;
/** The share link that first brought this phone to Mitra (kept 30 days): later questions and shares credit it. */
const readFrom = () => {
  try {
    const v = JSON.parse(read(KEYS.from, "") || "null");
    return v && v.t && Date.now() - v.at < FROM_DAYS * 864e5 ? v.t : null;
  } catch {
    return null;
  }
};
const read = (k, d) => {
  try {
    return localStorage.getItem(k) ?? d;
  } catch {
    return d;
  }
};
const write = (k, v) => {
  try {
    localStorage.setItem(k, v);
  } catch {
    /* storage blocked */
  }
};
const MIN_BREATHE_MS = 1400;

function Leaf({ className, size }) {
  return (
    <svg className={className} viewBox="0 0 120 120" aria-hidden="true" width={size} height={size}>
      <defs>
        <linearGradient id="dm-lg" x1="0" x2="1" y1="0" y2="1">
          <stop offset="0" stopColor="#e8cf83" />
          <stop offset="1" stopColor="#a8853a" />
        </linearGradient>
      </defs>
      <path d={LEAF} fill="url(#dm-lg)" />
      <path d="M60 24v80M60 52c-10-6-18-6-26-2M60 66c10-6 18-6 26-2M60 82c-9-5-16-5-23-1" stroke="#14241c" strokeWidth="2" fill="none" strokeLinecap="round" opacity=".55" />
    </svg>
  );
}

function Brand({ lang }) {
  return (
    <Link className="brand" to="/">
      <img className="mark" src={LOGO} alt="Golden Age" width="40" height="40" />
      <span>
        <span className="name">{isIndic(lang) && lang !== "en" ? { te: "ధ్యాన మిత్ర", ta: "தியான மித்ரா", kn: "ಧ್ಯಾನ ಮಿತ್ರ", hi: "ध्यान मित्र" }[lang] || "Dhyana Mitra" : "Dhyana Mitra"}</span>
        <small>Golden Age Wisdom</small>
      </span>
    </Link>
  );
}

/**
 * /mitra — Dhyana Mitra. Ask in any of five languages (speak or type); the answer is a reel-style card from
 * Sir's own talk: clip, captions, short summary, read-aloud, and a pass-it-on share link that remembers who
 * sent it. /mitra/s/:token opens a shared teaching; /mitra/a/:code opens one answer.
 */
export default function MitraPage() {
  const { token, code } = useParams();
  const navigate = useNavigate();
  const { user } = useMemberAuth();
  const support = useSupportNumbers();

  const [pref, setPref] = useState(() => read(KEYS.lang, "auto"));
  const [lang, setLang] = useState(() => (pref === "auto" ? browserLang() : pref));
  const [config, setConfig] = useState(null);
  const [screen, setScreen] = useState(token || code ? "loading" : "ask");
  const [input, setInput] = useState("");
  const [asked, setAsked] = useState("");
  const [answer, setAnswer] = useState(null);
  const [related, setRelated] = useState([]);
  const [via, setVia] = useState(null);
  const [fail, setFail] = useState(null); // { kind: nomatch | offtopic | crisis | cap | resting | busy, answer?, suggest? }
  const [hint, setHint] = useState({ text: "", err: false });
  const [heard, setHeard] = useState("");
  const [mode, setMode] = useState(null); // rec (server speech) | sr (browser dictation)
  const [notes, setNotes] = useState({});
  const [reading, setReading] = useState(null); // answer code being read aloud
  const [swipeHint, setSwipeHint] = useState(() => read(KEYS.swipe, "") !== "1");
  const [myName, setMyName] = useState(() => read(KEYS.name, ""));
  const [sheet, setSheet] = useState(null); // { a, share, igNote, copied }
  const [team, setTeam] = useState({ phone: "", sending: false, sent: null, err: "" });

  const inputRef = useRef(null);
  const feedRef = useRef(null);
  const audioRef = useRef(null);
  const utterRef = useRef(null);
  const recorder = useRecorder();
  const voice = useVoiceInput({ lang: BCP[lang] || "en-IN", text: "", onText: setHeard });
  const serverVoice = !!config?.speech && recorder.supported;
  const keyboardMode = voice.error === "ios" || (voice.ios && !voice.supported);
  const t = useCallback((k) => T(k, lang), [lang]);

  useEffect(() => {
    document.title = "Dhyana Mitra · Golden Age Wisdom";
  }, []);
  // Opened by scanning the "Scan to ask" QR: count it once, then tidy the address.
  useEffect(() => {
    const qs = new URLSearchParams(window.location.search);
    if (qs.get("src") === "qr") {
      mitraApi.qrOpen().catch(() => {});
      qs.delete("src");
      window.history.replaceState(null, "", window.location.pathname + (qs.toString() ? `?${qs}` : ""));
    }
  }, []);
  const askUrl = `${window.location.origin}${import.meta.env.BASE_URL}mitra?src=qr`;
  const [showQr, setShowQr] = useState(false);

  useEffect(() => {
    mitraApi.config(lang === "te_latn" ? "te" : lang).then(setConfig).catch(() => setConfig({ enabled: true, speech: false, samples: [] }));
  }, [lang]);
  // A signed-in member's first name is the default sharer name until they type their own.
  const sharerName = myName || (user?.name ? user.name.split(" ")[0] : "");

  const stopAll = useCallback(() => {
    audioRef.current?.pause();
    audioRef.current = null;
    if ("speechSynthesis" in window) window.speechSynthesis.cancel();
    utterRef.current = null;
    setReading(null);
  }, []);

  const openFeed = useCallback(
    (a, rel, v) => {
      stopAll();
      setAnswer({ ...a });
      setRelated(rel || []);
      setVia(v || null);
      if (v?.token && !readFrom()) write(KEYS.from, JSON.stringify({ t: v.token, at: Date.now() }));
      setNotes({});
      setScreen("feed");
      if (pref === "auto") setLang(fromApiLang(a.lang, a.script));
      if (!v) navigate(`/mitra/a/${a.code}`, { replace: true });
      requestAnimationFrame(() => {
        if (feedRef.current) feedRef.current.scrollTop = 0;
      });
    },
    [navigate, pref, stopAll],
  );

  // Deep links: a pass-it-on link, or one answer.
  useEffect(() => {
    if (!token && !code) return;
    const p = token ? mitraApi.shared(token) : mitraApi.answer(code);
    p.then((res) => {
      if (res.found) openFeed(res, res.related, res.via);
      else {
        setAsked(res.question);
        setFail({ kind: res.reason === "crisis" ? "crisis" : res.reason === "offtopic" ? "offtopic" : "nomatch", answer: res });
        setScreen("nomatch");
      }
    }).catch(() => {
      setHint({ text: T("gone", lang), err: true });
      setScreen("ask");
      navigate("/mitra", { replace: true });
    });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [token, code]);

  const closeFeed = () => {
    stopAll();
    setVia(null);
    setFail(null);
    setTeam({ phone: "", sending: false, sent: null, err: "" });
    setScreen("ask");
    navigate("/mitra", { replace: true });
  };

  const askText = useCallback(
    async (text) => {
      const q = text.trim();
      if (!q) return;
      setAsked(q);
      setInput("");
      setHint({ text: "", err: false });
      setScreen("breathe");
      const t0 = Date.now();
      const wait = () => new Promise((r) => setTimeout(r, Math.max(0, MIN_BREATHE_MS - (Date.now() - t0))));
      try {
        const res = await mitraApi.ask(q, pref, readFrom());
        await wait();
        if (res.found) openFeed(res, res.related, null);
        else {
          if (pref === "auto") setLang(fromApiLang(res.lang, res.script));
          setFail({ kind: res.reason === "crisis" ? "crisis" : res.reason === "offtopic" ? "offtopic" : "nomatch", answer: res });
          setTeam({ phone: "", sending: false, sent: null, err: "" });
          setScreen("nomatch");
        }
      } catch (e) {
        await wait();
        if (e.status === 422) {
          setHint({ text: e.message, err: true });
          setScreen("ask");
          return;
        }
        setFail({ kind: e.data?.code === "resting" ? "resting" : e.status === 429 ? "cap" : "busy", answer: null, suggest: e.data?.suggest || null });
        setTeam({ phone: "", sending: false, sent: null, err: "" });
        setScreen("nomatch");
      }
    },
    [openFeed, pref],
  );

  // ── voice in ──
  const finishListening = useCallback(async () => {
    if (mode === "rec") {
      const blob = await recorder.stop();
      setMode(null);
      if (!blob || blob.size < 2000) {
        setHint({ text: t("heardNothing"), err: true });
        setScreen("ask");
        return;
      }
      setScreen("breathe");
      try {
        const res = await mitraApi.transcribe(blob, pref);
        setHeard(res.text);
        askText(res.text);
      } catch {
        setHint({ text: t("heardNothing"), err: true });
        setScreen("ask");
      }
      return;
    }
    if (mode === "sr") {
      voice.stop();
      setMode(null);
      const text = heard.trim();
      if (text) askText(text);
      else {
        setHint({ text: t("heardNothing"), err: true });
        setScreen("ask");
      }
    }
  }, [askText, heard, mode, pref, recorder, t, voice]);

  const cancelListening = () => {
    if (mode === "rec") recorder.stop();
    if (mode === "sr") voice.stop();
    setMode(null);
    setHeard("");
    setScreen("ask");
  };

  const tapLeaf = async () => {
    if (screen === "listen") return finishListening();
    setHint({ text: "", err: false });
    setHeard("");
    if (serverVoice) {
      const ok = await recorder.start();
      if (ok) {
        setMode("rec");
        setScreen("listen");
      } else setHint({ text: t(recorder.error === "denied" ? "micDenied" : "noMic"), err: true });
      return;
    }
    if (voice.supported && !keyboardMode) {
      setMode("sr");
      setScreen("listen");
      voice.start();
      return;
    }
    inputRef.current?.focus();
    setHint({ text: t("noMic"), err: false });
  };

  // Phones end a dictation after a pause: use what was heard. Errors come back to the ask screen with a hint.
  // (The speech service is an external system; its end/error is handled in a callback, not inline.)
  useEffect(() => {
    if (mode !== "sr" || screen !== "listen") return undefined;
    if (!voice.error && (voice.listening || voice.ios)) return undefined;
    const id = setTimeout(() => {
      setMode(null);
      if (voice.error) {
        setScreen("ask");
        setHint({ text: t(voice.error === "denied" || voice.error === "blocked" ? "micDenied" : voice.error === "nospeech" ? "heardNothing" : "noMic"), err: true });
        return;
      }
      const text = heard.trim();
      if (text) askText(text);
      else {
        setScreen("ask");
        setHint({ text: t("heardNothing"), err: true });
      }
    }, 0);
    return () => clearTimeout(id);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [voice.listening, voice.error]);

  // ── voice out ──
  const listen = (a) => {
    if (reading === a.code) return stopAll();
    stopAll();
    const note = (txt) => setNotes((n) => ({ ...n, [a.code]: txt }));
    const apiLang = lang === "te_latn" ? "te" : lang;
    const speak = () => {
      if (!("speechSynthesis" in window) || !("SpeechSynthesisUtterance" in window)) return note(t("noSpeech"));
      const synth = window.speechSynthesis;
      const voicesReady = () =>
        new Promise((res) => {
          const v = synth.getVoices();
          if (v.length) return res(v);
          let done = false;
          const fin = () => {
            if (!done) {
              done = true;
              res(synth.getVoices());
            }
          };
          synth.onvoiceschanged = fin;
          setTimeout(fin, 1200);
        });
      note(t("reading"));
      setReading(a.code);
      voicesReady().then((voices) => {
        const want = (BCP[lang] || "en").slice(0, 2);
        let v = voices.find((x) => x.lang.toLowerCase().startsWith(want)) || null;
        let text = a.summary;
        let l = BCP[lang] || "en-IN";
        if (!v && want !== "en") {
          v = voices.find((x) => /^en/i.test(x.lang)) || null;
          text = a.summary_en || a.summary;
          l = "en-IN";
          note(fill(t("noVoiceEn"), { lang: LANG_NAME[lang === "te_latn" ? "te" : lang] }));
        }
        const u = new SpeechSynthesisUtterance(text);
        if (v) u.voice = v;
        u.lang = l;
        u.rate = 0.92;
        let started = false;
        u.onstart = () => {
          started = true;
        };
        u.onend = () => {
          setReading(null);
          setNotes((n) => (n[a.code] === t("reading") ? { ...n, [a.code]: "" } : n));
        };
        u.onerror = () => {
          setReading(null);
          note(t("noSpeech"));
        };
        utterRef.current = u;
        synth.cancel();
        synth.speak(u);
        setTimeout(() => {
          if (!started && utterRef.current === u) {
            synth.cancel();
            setReading(null);
            note(t("noSpeech"));
          }
        }, 2500);
      });
    };
    if (config?.speech) {
      const el = new Audio(mitraApi.audioUrl(a.code, apiLang));
      audioRef.current = el;
      setReading(a.code);
      note(a.voice === "sir" ? t("sirVoice") : t("reading"));
      el.onended = () => {
        setReading(null);
        note("");
      };
      el.onerror = () => {
        audioRef.current = null;
        speak();
      };
      el.play().catch(() => {
        audioRef.current = null;
        speak();
      });
      return;
    }
    speak();
  };

  const vote = (a, v) => {
    const apply = (x) => (x.code === a.code ? { ...x, myVote: v } : x);
    setAnswer((x) => (x ? apply(x) : x));
    setRelated((r) => r.map(apply));
    setNotes((n) => ({ ...n, [a.code]: t("thanks") }));
    mitraApi.feedback(a.code, v).catch(() => {});
  };

  // ── share ──
  const makeShare = useCallback(
    (a, name) =>
      mitraApi.share(a.code, {
        name: name || undefined,
        parent: via && answer?.code === a.code ? via.token : undefined,
        from: via && answer?.code === a.code ? undefined : readFrom() || undefined, // chain without the button
        channel: "link",
        lang: lang === "te_latn" ? "te" : lang,
      }),
    [answer, lang, via],
  );
  const openShare = (a) => {
    setSheet({ a, share: null, igNote: false, copied: false, forName: sharerName.trim() });
    makeShare(a, sharerName.trim())
      .then((share) => setSheet((s) => (s && s.a.code === a.code ? { ...s, share, forName: sharerName.trim() } : s)))
      .catch(() => {});
  };
  const ensureShare = async () => {
    if (!sheet) return null;
    const name = sharerName.trim();
    if (sheet.share && sheet.forName === name) return sheet.share;
    try {
      const share = await makeShare(sheet.a, name);
      setSheet((s) => (s ? { ...s, share, forName: name } : s));
      return share;
    } catch {
      return sheet.share;
    }
  };
  // The WhatsApp message, simple on purpose: Guruji's words in full (the card above it shows the question), ONE link (the share link: its
  // preview is this answer's own card, it plays the clip and counts for Word of mouth), one line inviting to the free
  // daily sits, and a personal sign-off. The card already carries the Dhyana Mitra name.
  const shareText = (a, link) => {
    const one = (s) => String(s || "").replace(/\s+/g, " ").replace(/\*/g, "").trim();
    const mins = a.clip ? Math.max(1, Math.round(((a.clip.end || 0) - (a.clip.start || 0)) / 60)) : 0;
    const home = `${window.location.origin}${import.meta.env.BASE_URL}`; // the front page shows every daily sit and the Zoom link
    const name = sharerName.trim();
    return [
      // The card above the message already shows the question as its bold title, so the message opens with his words,
      // as plain text: WhatsApp draws a "> " quote in dim grey, and his words are the point of the message.
      `🪷 ${one(a.summary)}`,
      `▶️ *${t("waHear")}*${mins ? ` · ${fill(t("waMin"), { n: mins })}` : ""}\n${link}`,
      `🕉️ ${t("waDaily")}\n${home}`,
      `🌿 *${t("waOrg")}*${name ? `\n${fill(t("waSignoff"), { name })}` : ""}`,
    ].join("\n\n");
  };
  const link = sheet?.share ? shareUrl(sheet.share.token) : "";
  const copy = async (text) => {
    try {
      await navigator.clipboard.writeText(text);
    } catch {
      const ta = document.createElement("textarea");
      ta.value = text;
      ta.style.position = "fixed";
      ta.style.opacity = "0";
      document.body.appendChild(ta);
      ta.select();
      try {
        document.execCommand("copy");
      } catch {
        /* nothing more to try */
      }
      ta.remove();
    }
  };
  const copyLink = async () => {
    const share = await ensureShare();
    if (!share) return;
    await copy(shareUrl(share.token));
    setSheet((s) => (s ? { ...s, copied: true } : s));
    setTimeout(() => setSheet((s) => (s ? { ...s, copied: false } : s)), 1800);
  };
  // "Story image", in two steps so it works on iPhones: make the picture and show it in the sheet, then the
  // person's own tap opens the share menu (iOS only allows that right after a tap). Long-press saves it too.
  const shareStory = async () => {
    const share = await ensureShare();
    if (!share) return;
    const url = shareUrl(share.token);
    setSheet((s) => (s ? { ...s, story: "making" } : s));
    try {
      const blob = await Promise.race([
        makeStoryCard({ a: sheet.a, lang, link: url, sharer: sharerName.trim() }),
        new Promise((_, rej) => setTimeout(() => rej(new Error("slow")), 20000)),
      ]);
      const file = new File([blob], "dhyana-mitra.png", { type: "image/png" });
      const preview = URL.createObjectURL(blob);
      setSheet((s) => (s ? { ...s, story: "ready", storyFile: file, storyUrl: preview, storyLink: url } : s));
    } catch {
      setSheet((s) => (s ? { ...s, story: "failed" } : s));
    }
  };
  const canShareFile = (f) => {
    try {
      return !!(f && navigator.canShare && navigator.canShare({ files: [f] }));
    } catch {
      return false;
    }
  };
  // Runs straight from the tap: nothing slow before navigator.share.
  const sendStory = () => {
    const { storyFile: file, storyLink: url } = sheet;
    copy(url).catch(() => {});
    navigator
      .share({ files: [file], title: "Dhyana Mitra", text: url })
      .then(() => setSheet((s) => (s ? { ...s, story: "shared" } : s)))
      .catch(() => {});
  };

  const shareMore = async () => {
    const share = await ensureShare();
    if (!share) return;
    const url = shareUrl(share.token);
    if (navigator.share) {
      try {
        await navigator.share({ title: "Dhyana Mitra · Golden Age Wisdom", text: shareText(sheet.a, url), url });
        return;
      } catch {
        /* dismissed or unsupported: fall through to the copy note */
      }
    }
    await copy(url);
    setSheet((s) => (s ? { ...s, igNote: true } : s));
  };

  // ── send to team ──
  const sendTeam = async () => {
    const guest = !user;
    if (guest && team.phone.replace(/\D/g, "").length < 8) return setTeam((x) => ({ ...x, err: t("phoneMissing") }));
    setTeam((x) => ({ ...x, sending: true, err: "" }));
    try {
      const res = await mitraApi.team({ question: asked, answer: fail?.answer?.code, phone: guest ? team.phone : undefined, name: guest && sharerName.trim() ? sharerName.trim() : undefined, lang: pref });
      setTeam((x) => ({ ...x, sending: false, sent: res.ref }));
    } catch {
      setTeam((x) => ({ ...x, sending: false, err: t("sendFailed") }));
    }
  };

  const changeLang = (e) => {
    const v = e.target.value;
    setPref(v);
    write(KEYS.lang, v);
    setLang(v === "auto" ? browserLang() : v);
  };
  const onFeedScroll = (e) => {
    if (swipeHint && e.currentTarget.scrollTop > 40) {
      setSwipeHint(false);
      write(KEYS.swipe, "1");
    }
  };

  const samples = useMemo(() => {
    const fromApi = (config?.samples || []).filter((s) => fromApiLang(s.lang) === (lang === "te_latn" ? "te" : lang)).map((s) => s.question);
    const list = fromApi.length ? fromApi : UI.samples[lang] || UI.samples.en;
    return list.slice(0, 6);
  }, [config, lang]);

  const cards = answer ? [answer, ...related.filter((r) => r.code !== answer.code)] : [];
  const rootClass = `dm${isIndic(lang) ? " indic" : ""}`;

  return (
    <div className={rootClass} lang={BCP[lang] || "en"}>
      <div className="dm-app">
        {/* ASK */}
        {screen === "ask" && (
          <section className="screen">
            <div className="top">
              <Brand lang={lang} />
              <label className="chip">
                <span>{t("replyIn")}</span>
                <select value={pref} onChange={changeLang} aria-label={t("replyIn")}>
                  <option value="auto">{t("auto")}{pref === "auto" ? ` · ${LANG_NAME[lang]}` : ""}</option>
                  {["te", "te_latn", "ta", "kn", "hi", "en"].map((k) => (
                    <option key={k} value={k}>
                      {LANG_NAME[k]}
                    </option>
                  ))}
                </select>
              </label>
            </div>
            <div className="ask-body">
              <h1 className="tagline">{t("tagline")}</h1>
              <p className="subline">{t("sub")}</p>
              <button className="leaf-btn" type="button" onClick={tapLeaf} aria-label={t("tap")}>
                <Leaf />
                <span className="lbl">{t("tap")}</span>
              </button>
              <form
                className="ask-form"
                autoComplete="off"
                onSubmit={(e) => {
                  e.preventDefault();
                  askText(input);
                }}
              >
                <input ref={inputRef} value={input} onChange={(e) => setInput(e.target.value)} type="text" placeholder={t("type")} aria-label={t("type")} maxLength={500} />
                <button type="submit">{t("ask")}</button>
              </form>
              <p className={`hint${hint.err ? " err" : ""}`}>{hint.text || (!serverVoice && !voice.supported ? "" : t("micHint"))}</p>
              <div className="try">
                <span className="lbl">{t("try")}</span>
                <div className="row">
                  {samples.map((q) => (
                    <button key={q} type="button" onClick={() => askText(q)}>
                      {q}
                    </button>
                  ))}
                </div>
              </div>
              <button className="qr-link" type="button" onClick={() => setShowQr(true)}>
                ▦ {t("qrBtn")}
              </button>
            </div>
            <div className="foot">{t("footer")}</div>
            {showQr && (
              <div className="qr-wrap" role="dialog" aria-modal="true" onClick={() => setShowQr(false)}>
                <div className="qr-card" onClick={(e) => e.stopPropagation()}>
                  <img className="qr-logo" src={LOGO} alt="Golden Age" width="64" height="64" />
                  <h3>{t("qrTitle")}</h3>
                  <div className="qr-big">
                    <QRCodeCanvas value={askUrl} size={232} level="M" includeMargin={false} bgColor="#fff8e6" fgColor="#14241c" />
                  </div>
                  <p>{t("qrSub")}</p>
                  <button className="lite-btn" type="button" onClick={() => setShowQr(false)}>
                    {t("close")}
                  </button>
                </div>
              </div>
            )}
          </section>
        )}

        {/* LISTENING */}
        {screen === "listen" && (
          <section className="screen">
            <div className="center">
              <div className="bars" aria-hidden="true">
                <i /><i /><i /><i /><i /><i /><i />
              </div>
              <p className="heard">
                <small>{t("listening")}</small>
                <span className="live-txt">{heard || t("speakNow")}</span>
              </p>
              <div className="row-btns">
                <button className="ok-btn" type="button" onClick={finishListening}>
                  {t("done")}
                </button>
                <button className="lite-btn" type="button" onClick={cancelListening}>
                  {t("cancel")}
                </button>
              </div>
            </div>
          </section>
        )}

        {/* BREATHE / LOADING */}
        {(screen === "breathe" || screen === "loading") && (
          <section className="screen">
            <div className="center">
              <Leaf className="breathe-leaf" />
              <p className="breathe-txt">{screen === "loading" ? t("loading") : t("breathe")}</p>
              {asked && screen === "breathe" && <p className="hint">“{asked}”</p>}
            </div>
          </section>
        )}

        {/* FEED */}
        {screen === "feed" && answer && (
          <section className="screen feed-screen">
            <div className="feed" ref={feedRef} onScroll={onFeedScroll}>
              {cards.map((a, i) => (
                <Card
                  key={a.code}
                  a={a}
                  lang={i === 0 ? fromApiLang(a.lang, a.script) : fromApiLang(a.lang, a.script)}
                  first={i === 0}
                  via={via}
                  swipeHint={swipeHint && cards.length > 1}
                  channel={config?.channel}
                  onClose={closeFeed}
                  onShare={() => openShare(a)}
                  onVote={(v) => vote(a, v)}
                  onImpact={(action) => {
                    const from = via?.token || readFrom();
                    if (from) mitraApi.shareEvent(from, action).catch(() => {});
                  }}
                  onReport={(reason, note) => mitraApi.report(a.code, { reason, note: note || undefined, lang: lang === "te_latn" ? "te" : lang })}
                  onListen={() => listen(a)}
                  listening={reading === a.code}
                  note={notes[a.code]}
                />
              ))}
              <article className="card endcard">
                <Leaf size={90} />
                <h2>{t("endTitle")}</h2>
                <p>{t("endSub")}</p>
                <button className="gold-btn" type="button" onClick={closeFeed}>
                  {t("askAgain")}
                </button>
                {config?.channel && (
                  <a className="ghost-btn sub-btn" href={`${config.channel.replace(/\/+$/, "")}?sub_confirmation=1`} target="_blank" rel="noopener noreferrer">
                    ▶ {t("subscribe")}
                    <small>{t("subscribeSub")}</small>
                  </a>
                )}
              </article>
            </div>
          </section>
        )}

        {/* NO MATCH / OFF TOPIC / CRISIS / CAP / BUSY */}
        {screen === "nomatch" && (
          <section className="screen">
            <div className="top">
              <Brand lang={lang} />
            </div>
            <div className="nomatch">
              {asked && <p className="asked">“{asked}”</p>}
              <h2>{t({ nomatch: "noMatchTitle", offtopic: "offTitle", crisis: "crisisTitle", cap: "capTitle", resting: "restTitle", busy: "busyTitle" }[fail?.kind] || "noMatchTitle")}</h2>
              <p>{t({ nomatch: "noMatchSub", offtopic: "offSub", crisis: "crisisSub", cap: "capSub", resting: "restSub", busy: "busySub" }[fail?.kind] || "noMatchSub")}</p>
              {fail?.suggest && (
                <div className="suggest">
                  <p className="suggest-title">{t("mayHelp")}</p>
                  <div className="suggest-frame">
                    <iframe
                      title={fail.suggest.title}
                      src={`https://www.youtube-nocookie.com/embed/${fail.suggest.video}?start=${fail.suggest.start}&end=${fail.suggest.end}&playsinline=1&rel=0&modestbranding=1`}
                      allow="encrypted-media; picture-in-picture"
                      allowFullScreen
                      loading="lazy"
                    />
                  </div>
                  <a className="suggest-link" href={fail.suggest.url} target="_blank" rel="noreferrer">
                    {fail.suggest.title} ↗
                  </a>
                  <p className="suggest-note">{t("mayHelpNote")}</p>
                </div>
              )}
              {fail?.kind === "crisis" && (
                <div className="helplines">
                  {(fail.answer?.helplines || config?.helplines || []).map((h) => (
                    <a key={h.number} href={`tel:${h.number}`}>
                      <span>{h.name}</span>
                      <b>📞 {h.number}</b>
                    </a>
                  ))}
                </div>
              )}
              {team.sent ? (
                <p className="sentMsg">{fill(t("sent"), { ref: team.sent })}</p>
              ) : (
                <>
                  {!user && (
                    <label className="phone">
                      <span>{t("yourPhone")}</span>
                      <input type="tel" inputMode="tel" value={team.phone} onChange={(e) => setTeam((x) => ({ ...x, phone: e.target.value, err: "" }))} placeholder="+91 …" autoComplete="tel" />
                    </label>
                  )}
                  {team.err && <p className="hint err">{team.err}</p>}
                  <button className="ok-btn" type="button" onClick={sendTeam} disabled={team.sending}>
                    {team.sending ? "…" : t("sendTeam")}
                  </button>
                </>
              )}
              <div className="row-btns">
                <button className="lite-btn" type="button" onClick={closeFeed}>
                  {t("askAgain")}
                </button>
                {support?.primary && fail?.kind !== "crisis" && (
                  <a className="lite-btn" style={{ display: "inline-flex", alignItems: "center", textDecoration: "none" }} href={`https://wa.me/${support.web}?text=${encodeURIComponent(`Dhyana Mitra question: ${asked}`)}`} target="_blank" rel="noopener noreferrer">
                    💬 WhatsApp
                  </a>
                )}
              </div>
            </div>
          </section>
        )}

        {/* SHARE SHEET */}
        {sheet && (
          <div
            className="sheet-wrap"
            onClick={(e) => {
              if (e.target === e.currentTarget) setSheet(null);
            }}
          >
            <div className="sheet" role="dialog" aria-modal="true" aria-labelledby="dm-sh-title">
              <div className="grab" />
              <h3 id="dm-sh-title">{via && sheet.a.code === answer?.code ? t("passOn") : t("shareTitle")}</h3>
              <div className="share-card">
                <div>
                  <div className="k">Dhyana Mitra · Golden Age Wisdom</div>
                  <div className={isIndic(fromApiLang(sheet.a.lang, sheet.a.script)) ? "qq indic" : "qq"}>{sheet.a.question}</div>
                  <p className="ss">{sheet.a.summary}</p>
                  {sharerName.trim() && <div className="by">{fill(t("sharedBy"), { name: sharerName.trim() })}</div>}
                  <div className="url">{link ? link.replace(/^https?:\/\//, "") : "…"}</div>
                </div>
                <div className="qr" aria-hidden="true">
                  {link ? <QRCodeCanvas value={link} size={76} level="M" includeMargin={false} /> : <span style={{ fontSize: 11, color: "#888" }}>QR</span>}
                </div>
              </div>
              <label className="name">
                <span>{t("yourName")}</span>
                <input
                  type="text"
                  maxLength={40}
                  autoComplete="given-name"
                  placeholder="Raman"
                  value={myName || sharerName}
                  onChange={(e) => {
                    setMyName(e.target.value);
                    write(KEYS.name, e.target.value);
                  }}
                  onBlur={ensureShare}
                />
              </label>
              <p className="mode">🔗 {t("modeLink")}</p>
              <div className="btns">
                <a className="wa" href={link ? `https://wa.me/?text=${encodeURIComponent(shareText(sheet.a, link))}` : "#"} target="_blank" rel="noopener noreferrer" onClick={(e) => !link && e.preventDefault()}>
                  💬 WhatsApp
                </a>
                <button type="button" className="ig" onClick={shareMore}>
                  📸 {t("shareMore")}
                </button>
                <button type="button" onClick={shareStory} disabled={sheet.story === "making"}>
                  🖼️ {sheet.story === "making" ? t("storyMaking") : t("storyBtn")}
                </button>
                <button type="button" onClick={copyLink}>
                  🔗 {sheet.copied ? t("copied") : t("copyLink")}
                </button>
              </div>
              {(sheet.story === "ready" || sheet.story === "shared") && sheet.storyUrl && (
                <div className="story-ready">
                  <img src={sheet.storyUrl} alt={t("storyBtn")} />
                  <div className="story-actions">
                    {canShareFile(sheet.storyFile) ? (
                      <button type="button" className="ok-btn" onClick={sendStory}>
                        📤 {t("storyShare")}
                      </button>
                    ) : (
                      <a
                        className="ok-btn"
                        href={sheet.storyUrl}
                        download="dhyana-mitra.png"
                        onClick={() => {
                          copy(sheet.storyLink).catch(() => {});
                          setSheet((x) => (x ? { ...x, story: "shared" } : x));
                        }}
                      >
                        ⬇️ {t("storySave")}
                      </a>
                    )}
                    <p className="igNote">{sheet.story === "shared" ? t("storyTip") : t("storyHold")}</p>
                  </div>
                </div>
              )}
              {sheet.story === "failed" && <p className="igNote">{t("storyFailed")}</p>}
              {sheet.igNote ? <p className="igNote">{t("igNote")}</p> : <p className="igNote">{t("shareMoreHint")}</p>}
              <button className="close" type="button" onClick={() => setSheet(null)}>
                {t("close")}
              </button>
            </div>
          </div>
        )}
      </div>
    </div>
  );
}
