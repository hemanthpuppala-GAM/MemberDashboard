import { useEffect, useRef, useState } from "react";
import { Link, useSearchParams } from "react-router-dom";
import logo from "../assets/logo-coin-tight.png";
import { useMemberAuth } from "../auth/MemberAuthContext";
import BrandedQr from "../ask/BrandedQr";
import { ASK_PAGE_T, PAGE_LANGS, VOICE_LANGS } from "../ask/copy";
import { submitQuestion } from "../ask/submitQuestion";
import { useSupportNumbers, whatsappUrl } from "../ask/support";
import { fill, primaryButtonClass, textareaClass } from "../ask/styles";
import { Chip, KeyboardMicPicture, SentStatus, StepLabel } from "../ask/ui";
import { useVoiceInput } from "../ask/useVoiceInput";

const LANG_KEY = "gaw_ask_lang";

function voiceErrorText(t, kind, voiceLang) {
  const label = VOICE_LANGS.find((l) => l.code === voiceLang)?.label || voiceLang;
  const map = { denied: t.errDenied, blocked: t.errBlocked, nomic: t.errNoMic, nospeech: t.errNoSpeech, network: t.errNetwork, lang: fill(t.errLang, { lang: label }), ios: t.errIos, iosdict: t.errIosDict };
  return map[kind] || t.voiceErr;
}

function MicIcon() {
  return (
    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <rect x="9" y="3" width="6" height="11" rx="3" />
      <path d="M5 11a7 7 0 0 0 14 0M12 18v3" />
    </svg>
  );
}

function initialLang(param) {
  if (PAGE_LANGS.some((l) => l.code === param)) return param;
  try {
    const saved = localStorage.getItem(LANG_KEY);
    if (PAGE_LANGS.some((l) => l.code === saved)) return saved;
  } catch {
    /* storage blocked — default below */
  }
  return "en";
}

/** Public "Ask a question" page — the QR target. No login; members get an acknowledgement email. */
export default function AskPage() {
  const [params] = useSearchParams();
  const { user } = useMemberAuth();
  const support = useSupportNumbers();

  const [lang, setLang] = useState(() => initialLang(params.get("lang")));
  const [voiceLang, setVoiceLang] = useState(() => PAGE_LANGS.find((l) => l.code === lang).voice);
  const [text, setText] = useState("");
  const [phone, setPhone] = useState("");
  const [phoneTouched, setPhoneTouched] = useState(false);
  const [note, setNote] = useState("");
  const [sent, setSent] = useState(false);
  const [ack, setAck] = useState(null);
  const t = ASK_PAGE_T[lang];

  const voice = useVoiceInput({ lang: voiceLang, text, onText: setText });
  const boxRef = useRef(null);
  // Every iPhone browser tries real voice typing first. Only if it has no speech service (or
  // refuses it) does the same button open the keyboard, whose own 🎤 dictates in any app.
  const keyboardMode = voice.error === "ios" || (voice.ios && !voice.supported);
  const [kbOpen, setKbOpen] = useState(false);
  const micTap = () => {
    if (keyboardMode) {
      boxRef.current?.focus();
      setKbOpen(true);
      return;
    }
    voice.toggle();
  };

  useEffect(() => {
    document.title = `${ASK_PAGE_T[lang].title} · Golden Age Wisdom`;
    document.documentElement.lang = lang;
    try {
      localStorage.setItem(LANG_KEY, lang);
    } catch {
      /* not critical */
    }
  }, [lang]);

  const pickPageLang = (l) => {
    voice.switchLang(l.voice);
    setLang(l.code);
    setVoiceLang(l.voice);
  };

  const pickVoiceLang = (code) => {
    voice.clearError();
    voice.switchLang(code);
    setVoiceLang(code);
  };

  const phoneValue = phoneTouched ? phone : phone || user?.phone || "";

  const send = () => {
    const question = text.trim();
    if (!question) {
      setNote(t.empty);
      setSent(false);
      return;
    }
    // Everyone leaves a number (members: pre-filled from their profile), so the team can reach them even if
    // WhatsApp never sends.
    if (phoneValue.replace(/\D/g, "").length < 10) {
      setNote(t.phoneMissing);
      setSent(false);
      return;
    }
    voice.stop();
    window.open(
      whatsappUrl(support.web, {
        question,
        via: user ? "member" : "QR/web",
        name: user?.name,
        memberId: user?.id,
        email: user?.email,
      }),
      "_blank",
      "noopener",
    );
    setNote(t.opening);
    setSent(true);
    setAck(user?.email ? { state: "sending", email: user.email } : null);

    submitQuestion({ member: user, question, lang, phone: phoneValue.trim() })
      .then((res) => user?.email && setAck({ state: res?.ack_sent ? "sent" : "failed", email: user.email }))
      .catch(() => user?.email && setAck({ state: "failed", email: user.email }));
  };

  const pageUrl = `${window.location.origin}${import.meta.env.BASE_URL}ask`;
  const memberInitial = (user?.name?.trim()[0] || "M").toUpperCase();

  return (
    <div className="min-h-dvh bg-[#F3EAD3] ask-font font-medium text-[#1B3328] antialiased">
      <div className="mx-auto flex w-full max-w-[560px] flex-col gap-4 px-[18px] pt-4 pb-12 lg:max-w-[1040px] lg:gap-5 lg:pt-6">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <Link to="/" className="flex items-center gap-2.5">
            <img src={logo} alt="" className="h-10 w-10 rounded-full" />
            <span className="hidden font-headline text-[18px] font-bold text-[#14241C] min-[420px]:inline">Golden Age Wisdom</span>
          </Link>
          <div className="flex items-center gap-1.5">
            {PAGE_LANGS.map((l) => (
              <Chip key={l.code} selected={lang === l.code} onClick={() => pickPageLang(l)} className="px-3.5">
                {l.label}
              </Chip>
            ))}
            {/* Close: back to the website (this page also opens straight from the QR / WhatsApp). */}
            <Link
              to="/"
              aria-label={t.close}
              title={t.close}
              className="ml-1 flex h-11 w-11 shrink-0 items-center justify-center rounded-full border border-[rgba(20,36,28,0.18)] bg-white text-[20px] leading-none text-[#14241C] hover:bg-[#FFFDF8]"
            >
              ✕
            </Link>
          </div>
        </div>

        {user && (
          <div className="flex items-center gap-2.5 rounded-[14px] border border-[rgba(201,162,74,0.3)] bg-[rgba(201,162,74,0.12)] px-3.5 py-2.5 text-[13px] text-[#2E3A33]">
            <span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[#14241C] font-headline text-[14px] font-bold text-[#E8CF83]">
              {memberInitial}
            </span>
            <span>
              {t.signedInAs} <strong>{user.name}</strong> · {t.ackPromise}
            </span>
          </div>
        )}

        <div>
          <h1 className="m-0 font-headline text-[32px] leading-[1.05] font-bold text-[#14241C] lg:text-[40px]">{t.title}</h1>
          <p className="mt-1.5 mb-0 text-[14px] leading-[1.5] text-[#2E3A33] lg:text-[15px] [@media(max-height:700px)]:text-[13px]">{t.introShort}</p>
        </div>

        {/* Everything needed to ask fits on one screen: voice + question side by side on wide screens, stacked and compact on phones. */}
        <div className="flex flex-col gap-4 lg:grid lg:grid-cols-2 lg:items-stretch lg:gap-5">
        {/* Voice first: the big mic, with a nudge for first-timers. */}
        {voice.supported || keyboardMode ? (
          <div className="flex flex-col gap-2 rounded-[22px] border border-[rgba(201,162,74,0.45)] bg-[#FFFDF8] p-3.5 shadow-[0_10px_28px_-16px_rgba(60,42,16,0.45)]">
            {!voice.listening && !voice.error && !text && !keyboardMode && (
              <span className="inline-flex items-center gap-2 self-start rounded-full bg-[rgba(201,162,74,0.18)] px-3 py-1 text-[12.5px] font-semibold text-[#7A5E22]">
                <span aria-hidden="true">✨</span>
                {t.micHint}
              </span>
            )}
            <button
              type="button"
              onClick={micTap}
              aria-pressed={voice.listening}
              className={`inline-flex min-h-[52px] w-full cursor-pointer items-center justify-center gap-3 rounded-full px-5 text-[17px] font-bold transition-colors ${
                voice.listening
                  ? "animate-[micPulse_1.2s_ease-out_infinite] bg-[#A8403F] text-white"
                  : `bg-[#14241C] text-[#F6F1E6] hover:bg-[#1B3328] ${!text && !voice.error ? "animate-[micPulse_2.4s_ease-out_infinite]" : ""}`
              }`}
            >
              {voice.listening ? (
                <span aria-hidden="true" className="h-3.5 w-3.5 rounded-[3px] bg-white" />
              ) : (
                <MicIcon />
              )}
              {voice.listening ? t.micStop : t.mic}
            </button>
            <p aria-live="polite" className={`m-0 min-h-[1.2em] text-[13px] leading-[1.45] ${voice.error && !keyboardMode ? "font-semibold text-[#A8403F]" : keyboardMode ? "font-semibold text-[#14241C]" : "text-[#5A5546]"}`}>
              {keyboardMode
                ? kbOpen
                  ? t.kbHint
                  : t.kbHintBefore
                : voice.error
                ? voiceErrorText(t, voice.error, voiceLang)
                : voice.listening
                  ? t.listeningHint
                  : voice.notice === "relang"
                    ? fill(t.relangHint, { lang: VOICE_LANGS.find((l) => l.code === voiceLang)?.label || voiceLang })
                    : ""}
            </p>
            {keyboardMode && (
              <div className="flex flex-col items-start gap-1.5">
                <KeyboardMicPicture label={t.kbHint} />
                {t.kbLangTip && <span className="text-[12.5px] text-[#5A5546]">{t.kbLangTip}</span>}
              </div>
            )}
            <div className={`flex flex-col gap-1.5 ${keyboardMode ? "hidden" : ""}`}>
              <span className="text-[12px] text-[#5A5546]">{t.speakIn}</span>
              <div className="-mx-1 flex gap-1.5 overflow-x-auto px-1 pb-1 [scrollbar-width:none]">
                {VOICE_LANGS.map((l) => (
                  <Chip key={l.code} selected={voiceLang === l.code} onClick={() => pickVoiceLang(l.code)} className="shrink-0 whitespace-nowrap">
                    {l.label}
                  </Chip>
                ))}
              </div>
            </div>
          </div>
        ) : (
          <p className="m-0 rounded-[14px] bg-[rgba(201,162,74,0.12)] px-3.5 py-2.5 text-[13px] text-[#5A5546]">{t.noVoice}</p>
        )}

        <div className="flex flex-col gap-3 lg:min-h-0">
        <div className="flex flex-col gap-1.5 lg:flex-1">
          <StepLabel>{t.step1}</StepLabel>
          <textarea
            ref={boxRef}
            value={text}
            onChange={(e) => {
              setText(e.target.value);
              setNote("");
            }}
            placeholder={t.hint}
            rows={3}
            aria-label={t.step1}
            className={`${textareaClass} text-[16px] lg:min-h-0 lg:flex-1 [@media(max-height:700px)]:h-[76px]`}
          />
        </div>

        <div className="flex flex-col gap-1.5">
          <StepLabel>{t.stepPhone}</StepLabel>
          <input
            type="tel"
            inputMode="tel"
            autoComplete="tel"
            value={phoneValue}
            onChange={(e) => {
              setPhone(e.target.value);
              setPhoneTouched(true);
              setNote("");
            }}
            placeholder="+91 98765 43210"
            aria-label={t.stepPhone}
            className={`${textareaClass} text-[16px]`}
          />
          <span className="text-[12.5px] text-[#5A5546]">{t.phoneHint}</span>
        </div>

        <div className="flex flex-col gap-1.5">
          <StepLabel>{t.step2}</StepLabel>
          <button type="button" onClick={send} className={`${primaryButtonClass} w-full px-4 py-3.5 text-[16px]`}>
            {t.sendBtn}
          </button>
          <span className="text-center text-[12.5px] text-[#2E3A33]">{fill(t.number, { primary: support.primaryDisplay })}</span>
          {note && !sent && <span className="text-center text-[13px] font-semibold text-[#A8403F]">{note}</span>}
          {note && sent && <SentStatus note={note} ack={ack} t={t} className="items-center text-center" />}
          {sent && user && (
            <Link to="/support/my" className="inline-flex min-h-[44px] items-center justify-center text-[14px] font-semibold text-[#7A5E22] underline underline-offset-[3px] hover:text-[#14241C]">
              Track your question →
            </Link>
          )}
        </div>
        </div>
        </div>

        {/* Dhyana Mitra: Sir's own answers from his talks, in the asker's language — try it before asking the team. */}
        <Link
          to="/mitra"
          className="flex items-center gap-4 rounded-[20px] border border-[rgba(201,162,74,0.35)] bg-[linear-gradient(135deg,#14241C,#1B3328)] p-[18px] text-[#F6F1E6] no-underline hover:border-[rgba(232,207,131,0.7)]"
        >
          <span className="grid h-12 w-12 shrink-0 place-items-center rounded-full bg-[linear-gradient(135deg,#E8CF83,#C9A24A)] text-[22px]">🌿</span>
          <span className="flex min-w-0 flex-1 flex-col gap-0.5">
            <span className="text-[15px] font-bold">Ask Dhyana Mitra first</span>
            <span className="text-[13px] text-[rgba(246,241,230,0.8)]">Sir's own answer from his talks, in Telugu, Tamil, Kannada, Hindi or English. Speak or type.</span>
          </span>
          <span className="shrink-0 text-[14px] font-semibold text-[#E8CF83]">Open →</span>
        </Link>

        <Link
          to="/grievance"
          className="flex items-center gap-3 rounded-[20px] border border-[rgba(184,146,62,0.45)] bg-[linear-gradient(100deg,#FFFDF8,#FBF3DC)] p-4 no-underline"
        >
          <span aria-hidden className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-[#14241C] text-[17px] shadow-[0_0_0_2px_#C9A24A]">🔒</span>
          <span className="flex min-w-0 flex-1 flex-col">
            <span className="text-[15px] font-bold text-[#14241C]">Not a question, but a complaint?</span>
            <span className="text-[13px] text-[#5A5546]">Grievance cell: only our grievance chief reads it. You can stay anonymous.</span>
          </span>
          <span className="shrink-0 text-[14px] font-semibold text-[#7A5E22]">Open →</span>
        </Link>

        <div className="flex flex-wrap items-center gap-4 rounded-[20px] border border-[rgba(201,162,74,0.3)] bg-[#FFFDF8] p-[18px]">
          <a
            href={pageUrl}
            title="Open the Ask page"
            className="block shrink-0 rounded-[18px] border-2 border-[rgba(184,146,62,0.55)] bg-[#FFFDF8] p-1.5 shadow-[0_6px_18px_rgba(20,36,28,0.08)]"
          >
            <BrandedQr value={pageUrl} alt="Scan or tap to ask Golden Age Wisdom" className="block h-32 w-32 rounded-xl" />
          </a>
          <div className="flex min-w-[180px] flex-1 flex-col gap-1.5">
            <span className="font-headline text-[20px] font-bold text-[#14241C]">{t.qrTitle}</span>
            <span className="text-[13px] leading-[1.55] text-[#2E3A33]">{t.qrBody}</span>
            <div className="flex flex-wrap gap-3.5">
              <Link to="/ask/poster" className="text-[12.5px] font-semibold text-[#7A5E22] underline underline-offset-[3px] hover:text-[#14241C]">
                {t.qrPoster}
              </Link>
              <Link to="/ask/zoom" className="text-[12.5px] font-semibold text-[#7A5E22] underline underline-offset-[3px] hover:text-[#14241C]">
                {t.qrZoom}
              </Link>
            </div>
          </div>
        </div>

        <p className="m-0 text-[12px] leading-[1.6] font-normal text-[#5A5546]">{t.footnote}</p>
      </div>
    </div>
  );
}
