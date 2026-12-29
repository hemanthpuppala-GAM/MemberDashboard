import QRCode from "qrcode";
import { T, TBy, fill, isIndic } from "./copy";
import LOGO from "../assets/logo-coin-tight.png";

/**
 * "Save as story": a 1080×1920 image of an answer for WhatsApp Status / Instagram Stories, drawn on the phone
 * (no server work). The QR code is the sharer's own pass-it-on link, so opens still count in Word of mouth and
 * the clip still plays on Guruji's YouTube channel.
 */
const W = 1080;
const H = 1920;
const GOLD = "#c9a24a";
const CREAM = "#fff8e6";
const SOFT = "#efe4c8";
const MUTED = "#cfc3a4";

const SCRIPT_FONT = {
  te: "Noto Sans Telugu",
  te_latn: "Manrope",
  kn: "Noto Sans Kannada",
  ta: "Noto Sans Tamil",
  hi: "Noto Sans Devanagari",
  en: "Manrope",
};

function wrap(ctx, text, maxWidth, maxLines) {
  const words = String(text || "")
    .split(/\s+/)
    .filter(Boolean);
  const lines = [];
  let line = "";
  for (const w of words) {
    const test = line ? `${line} ${w}` : w;
    if (ctx.measureText(test).width > maxWidth && line) {
      lines.push(line);
      line = w;
      if (lines.length === maxLines) break;
    } else {
      line = test;
    }
  }
  if (lines.length < maxLines && line) lines.push(line);
  if (
    lines.length === maxLines &&
    words.join(" ").length > lines.join(" ").length
  ) {
    let last = lines[maxLines - 1];
    while (last && ctx.measureText(`${last}…`).width > maxWidth)
      last = last.slice(0, -1);
    lines[maxLines - 1] = `${last.trimEnd()}…`;
  }
  return lines;
}

function roundRect(ctx, x, y, w, h, r) {
  ctx.beginPath();
  ctx.moveTo(x + r, y);
  ctx.arcTo(x + w, y, x + w, y + h, r);
  ctx.arcTo(x + w, y + h, x, y + h, r);
  ctx.arcTo(x, y + h, x, y, r);
  ctx.arcTo(x, y, x + w, y, r);
  ctx.closePath();
}

function leaf(ctx, x, y, s, color) {
  ctx.save();
  ctx.translate(x, y);
  ctx.scale(s / 120, s / 120);
  ctx.fillStyle = color;
  ctx.beginPath();
  ctx.moveTo(60, 4);
  ctx.bezierCurveTo(30, 40, 12, 66, 12, 92);
  ctx.arc(60, 92, 48, Math.PI, 0, true);
  ctx.bezierCurveTo(108, 66, 90, 40, 60, 4);
  ctx.fill();
  ctx.restore();
}

const loadImage = (src) =>
  new Promise((res, rej) => {
    const i = new Image();
    i.onload = () => res(i);
    i.onerror = rej;
    i.src = src;
  });

const mmss = (s) =>
  `${Math.floor(s / 60)}:${String(Math.round(s % 60)).padStart(2, "0")}`;

/** @returns {Promise<Blob>} PNG */
export async function makeStoryCard({ a, lang, link, sharer }) {
  const face = SCRIPT_FONT[lang] || "Manrope";
  const indic = isIndic(lang);
  // Fonts are usually loaded already; never wait more than 3 s for them (a slow phone must not hang here).
  await Promise.race([
    Promise.all(
      [
        `600 84px "Cormorant Garamond"`,
        `500 40px "Manrope"`,
        `700 40px "Manrope"`,
        `600 60px "${face}"`,
        `400 38px "${face}"`,
      ].map((f) => document.fonts?.load(f).catch(() => null)),
    ),
    new Promise((r) => setTimeout(r, 3000)),
  ]);

  const c = document.createElement("canvas");
  c.width = W;
  c.height = H;
  const ctx = c.getContext("2d");

  // Background: deep green with a soft glow, and a large faint leaf.
  const bg = ctx.createLinearGradient(0, 0, 0, H);
  bg.addColorStop(0, "#16281f");
  bg.addColorStop(1, "#0b1510");
  ctx.fillStyle = bg;
  ctx.fillRect(0, 0, W, H);
  const glow = ctx.createRadialGradient(
    W * 0.8,
    H * 0.08,
    40,
    W * 0.8,
    H * 0.08,
    900,
  );
  glow.addColorStop(0, "rgba(42,74,55,0.9)");
  glow.addColorStop(1, "rgba(42,74,55,0)");
  ctx.fillStyle = glow;
  ctx.fillRect(0, 0, W, H);
  ctx.globalAlpha = 0.07;
  leaf(ctx, 600, 520, 760, "#e8cf83");
  ctx.globalAlpha = 1;

  const X = 84;
  const maxW = W - X * 2;
  let y = 230;

  // Brand: the Golden Age logo
  try {
    const logo = await loadImage(LOGO);
    ctx.save();
    ctx.beginPath();
    ctx.arc(X + 40, y + 38, 44, 0, Math.PI * 2);
    ctx.clip();
    ctx.drawImage(logo, X - 4, y - 6, 88, 88);
    ctx.restore();
  } catch {
    leaf(ctx, X + 20, y + 14, 36, GOLD);
  }
  ctx.fillStyle = "#f3ead2";
  ctx.font = `600 46px "Cormorant Garamond", Georgia, serif`;
  ctx.textBaseline = "alphabetic";
  ctx.fillText("Dhyana Mitra", X + 98, y + 40);
  ctx.fillStyle = GOLD;
  ctx.font = `600 21px "Manrope", sans-serif`;
  ctx.fillText("G O L D E N   A G E   W I S D O M", X + 98, y + 72);
  y += 150;

  // Label
  ctx.fillStyle = GOLD;
  ctx.font = indic
    ? `600 30px "${face}", sans-serif`
    : `700 24px "Manrope", sans-serif`;
  ctx.fillText(
    indic
      ? TBy("storyLabel", lang, a.clip?.speaker)
      : TBy("storyLabel", lang, a.clip?.speaker).toUpperCase().split("").join(" "),
    X,
    y,
  );
  y += 70;

  // Question
  ctx.fillStyle = CREAM;
  ctx.font = indic
    ? `600 62px "${face}", sans-serif`
    : `600 84px "Cormorant Garamond", Georgia, serif`;
  const qLines = wrap(ctx, a.question, maxW, 3);
  const qLh = indic ? 84 : 92;
  for (const l of qLines) {
    ctx.fillText(l, X, y);
    y += qLh;
  }
  y += 24;

  // Answer, with a gold bar and the credit
  const ansTop = y - 40;
  ctx.fillStyle = SOFT;
  ctx.font = `400 ${indic ? 37 : 40}px "${face}", sans-serif`;
  const aLines = wrap(ctx, a.summary, maxW - 40, 8);
  const aLh = indic ? 60 : 60;
  for (const l of aLines) {
    ctx.fillText(l, X + 40, y);
    y += aLh;
  }
  ctx.fillStyle = GOLD;
  ctx.font = `600 26px "${face}", sans-serif`;
  ctx.fillText(TBy("storyCredit", lang, a.clip?.speaker), X + 40, y + 6);
  y += 36;
  ctx.fillRect(X, ansTop, 6, y - ansTop);
  y += 50;

  // Clip box
  if (a.clip) {
    const bh = 280;
    const g = ctx.createLinearGradient(X, y, X + maxW, y + bh);
    g.addColorStop(0, "#28463a");
    g.addColorStop(1, "#101c16");
    ctx.fillStyle = g;
    roundRect(ctx, X, y, maxW, bh, 36);
    ctx.fill();
    ctx.strokeStyle = "rgba(201,162,74,0.4)";
    ctx.lineWidth = 2;
    ctx.stroke();
    ctx.fillStyle = GOLD;
    ctx.font = `600 22px "Manrope", "${face}", sans-serif`;
    ctx.fillText(
      wrap(ctx, (a.clip.title || "").toUpperCase(), maxW - 80, 1)[0] || "",
      X + 40,
      y + 56,
    );
    const cx = X + 100;
    const cy = y + bh - 100;
    const pg = ctx.createLinearGradient(cx - 60, cy - 60, cx + 60, cy + 60);
    pg.addColorStop(0, "#e8cf83");
    pg.addColorStop(1, GOLD);
    ctx.fillStyle = pg;
    ctx.beginPath();
    ctx.arc(cx, cy, 60, 0, Math.PI * 2);
    ctx.fill();
    ctx.fillStyle = "#14241c";
    ctx.beginPath();
    ctx.moveTo(cx - 16, cy - 24);
    ctx.lineTo(cx + 26, cy);
    ctx.lineTo(cx - 16, cy + 24);
    ctx.closePath();
    ctx.fill();
    ctx.fillStyle = "#ffffff";
    ctx.font = `700 38px "${face}", "Manrope", sans-serif`;
    ctx.fillText(
      `${TBy("watch", lang, a.clip?.speaker)} · ${mmss((a.clip.end || 0) - (a.clip.start || 0))}`,
      cx + 90,
      cy - 4,
    );
    ctx.fillStyle = MUTED;
    ctx.font = `400 25px "${face}", "Manrope", sans-serif`;
    ctx.fillText(TBy("storyPlays", lang, a.clip?.speaker), cx + 90, cy + 40);
  }

  // Footer: QR (the sharer's own link) and how to ask
  const qy = H - 220 - 220;
  const qr = await QRCode.toDataURL(link, {
    margin: 1,
    width: 188,
    color: { dark: "#14241c", light: "#fff8e6" },
  });
  const img = await loadImage(qr);
  ctx.fillStyle = CREAM;
  roundRect(ctx, X, qy, 220, 220, 24);
  ctx.fill();
  ctx.drawImage(img, X + 16, qy + 16, 188, 188);
  const tx = X + 256;
  ctx.fillStyle = CREAM;
  ctx.font = `700 36px "${face}", "Manrope", sans-serif`;
  ctx.fillText(TBy("storyScan", lang, a.clip?.speaker), tx, qy + 70);
  ctx.fillStyle = MUTED;
  ctx.font = `400 25px "${face}", "Manrope", sans-serif`;
  const host = new URL(link).host;
  ctx.fillText(
    fill(T("storyAsk", lang), { site: `${host}/mitra` }),
    tx,
    qy + 120,
  );
  if (sharer) {
    ctx.fillStyle = GOLD;
    ctx.font = `600 25px "${face}", "Manrope", sans-serif`;
    ctx.fillText(fill(T("sharedBy", lang), { name: sharer }), tx, qy + 168);
  }

  return new Promise((res) => c.toBlob(res, "image/png"));
}
