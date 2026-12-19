import { Link } from "react-router-dom";
import LOGO from "../../assets/logo-coin-tight.png";

const LANGS = "తెలుగు · ಕನ್ನಡ · தமிழ் · हिंदी · English";
const KICK = { fontSize: 11, fontWeight: 700, letterSpacing: ".22em", textTransform: "uppercase", color: "#E8CF83" };
const TITLE = { fontFamily: "'Cormorant Garamond',serif", fontWeight: 500, lineHeight: 1.08, color: "#F6F1E6", textWrap: "balance" };
const CTA = { display: "inline-flex", alignItems: "center", gap: 8, alignSelf: "flex-start", height: 36, padding: "0 16px", borderRadius: 999, background: "linear-gradient(90deg,#E8CF83,#C9A24A)", color: "#14241C", fontSize: 11, fontWeight: 800, letterSpacing: ".16em", textTransform: "uppercase", whiteSpace: "nowrap" };

/**
 * Dhyana Mitra on the home page.
 * tile: desktop grid card over Guruji's photo. banner: full-width card for phones and iPad portrait.
 */
export default function MitraHomeCard({ c, variant, image, compact, wide }) {
  if (variant === "tile") {
    return (
      <Link
        to="/mitra"
        className="home-mitra"
        aria-label={`${c.mitraTitle}. ${c.mitraSub}`}
        style={{ position: "relative", display: "flex", flexDirection: "column", justifyContent: "flex-end", gap: compact ? 6 : 8, minHeight: 160, overflow: "hidden", padding: "clamp(12px,1.2vw,20px) clamp(14px,1.4vw,24px)", borderRadius: 22, background: "#14241C", boxShadow: "0 1px 0 rgba(255,255,255,.6) inset,0 24px 50px -22px rgba(60,42,16,.5)", animation: "gaw-rise .9s .4s both" }}
      >
        <img src={image} alt="" style={{ position: "absolute", inset: 0, width: "100%", height: "100%", objectFit: "cover", objectPosition: "72% 30%" }} />
        <span aria-hidden="true" style={{ position: "absolute", inset: 0, background: "linear-gradient(90deg,rgba(20,36,28,.94) 0%,rgba(20,36,28,.78) 48%,rgba(20,36,28,.15) 100%),linear-gradient(180deg,rgba(20,36,28,0) 40%,rgba(20,36,28,.6) 100%)" }} />
        <img src={LOGO} alt="" aria-hidden="true" width="40" height="40" style={{ position: "absolute", top: 12, left: 14, width: compact ? 30 : 40, height: compact ? 30 : 40, borderRadius: "50%", boxShadow: "0 0 0 3px rgba(232,207,131,.25),0 0 22px rgba(232,207,131,.45)" }} />
        <span style={{ position: "relative", display: "flex", flexDirection: "column", gap: compact ? 5 : 7, maxWidth: wide ? "70%" : "78%" }}>
          <span style={KICK}>{c.mitraKicker}</span>
          <span style={{ ...TITLE, fontSize: compact ? "clamp(16px,1.3vw,22px)" : "clamp(18px,1.5vw,26px)" }}>{c.mitraTitle}</span>
          {!compact && <span style={{ fontSize: "clamp(12px,.95vw,14px)", lineHeight: 1.4, color: "rgba(246,241,230,.82)" }}>{c.mitraSub}</span>}
          <span style={{ fontSize: 12, color: "rgba(232,207,131,.9)", whiteSpace: "nowrap", overflow: "hidden", textOverflow: "ellipsis" }}>{LANGS}</span>
          <span style={{ ...CTA, marginTop: 2 }}>
            {c.mitraCta} <span aria-hidden="true">→</span>
          </span>
        </span>
      </Link>
    );
  }
  return (
    <Link
      to="/mitra"
      className="home-mitra"
      style={{ position: "relative", display: "flex", alignItems: "center", gap: 16, overflow: "hidden", padding: "18px 18px 18px 16px", borderRadius: 22, background: "linear-gradient(150deg,#1C2F24 0%,#14241C 100%)", boxShadow: "0 1px 0 rgba(255,255,255,.1) inset,0 24px 50px -22px rgba(60,42,16,.5)", animation: "gaw-rise .9s .35s both" }}
    >
      <span aria-hidden="true" style={{ position: "absolute", right: "-20%", top: "-40%", width: "70%", aspectRatio: "1", borderRadius: "50%", background: "radial-gradient(circle,rgba(232,207,131,.22),rgba(232,207,131,0) 70%)" }} />
      <img src={LOGO} alt="" aria-hidden="true" width="58" height="58" style={{ position: "relative", flex: "none", width: 58, height: 58, borderRadius: "50%", boxShadow: "0 0 0 3px rgba(232,207,131,.25),0 0 26px rgba(232,207,131,.45)" }} />
      <span style={{ position: "relative", display: "flex", flexDirection: "column", gap: 6, minWidth: 0 }}>
        <span style={KICK}>{c.mitraKicker}</span>
        <span style={{ ...TITLE, fontSize: 23 }}>{c.mitraTitle}</span>
        <span style={{ fontSize: 14, lineHeight: 1.45, color: "rgba(246,241,230,.82)" }}>{c.mitraSub}</span>
        <span style={{ fontSize: 13, color: "rgba(232,207,131,.92)" }}>{LANGS}</span>
        <span style={{ ...CTA, marginTop: 4, height: 40 }}>
          {c.mitraCta} <span aria-hidden="true">→</span>
        </span>
      </span>
    </Link>
  );
}
