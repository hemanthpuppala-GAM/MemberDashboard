/** Today's leaf as a 1080 × 1920 picture (WhatsApp status size), drawn on the phone itself. */

const load = (src) =>
  new Promise((ok, no) => {
    const i = new Image();
    i.onload = () => ok(i);
    i.onerror = no;
    i.src = src;
  });

export async function drawLeaf({ art, logo, date, weekday, month, telugu, special, sutra, lamp }) {
  const W = 1080;
  const [pic, coin] = await Promise.all([load(art), load(logo), ...["600 300px 'Cormorant Garamond'", "600 50px 'Manrope'"].map((f) => document.fonts.load(f)), document.fonts.load("600 50px 'Noto Sans Telugu'", "సూత్రం")]);
  const c = document.createElement("canvas");
  c.width = W;
  c.height = 1920;
  const g = c.getContext("2d");
  g.fillStyle = "#14241c";
  g.fillRect(0, 0, W, 1920);
  const h = (W * pic.naturalHeight) / pic.naturalWidth;
  g.drawImage(pic, 0, 0, W, h);
  const fade = g.createLinearGradient(0, h * 0.74, 0, h);
  fade.addColorStop(0, "rgba(20,36,28,0)");
  fade.addColorStop(1, "#14241c");
  g.fillStyle = fade;
  g.fillRect(0, h * 0.74, W, h * 0.26 + 2);

  const serif = "'Cormorant Garamond', Georgia, serif";
  const sans = "'Manrope', 'Noto Sans Telugu', sans-serif";
  const text = (s, x, y, font, color, align = "left") => {
    g.font = font;
    g.fillStyle = color;
    g.textAlign = align;
    g.fillText(s, x, y);
  };
  let y = Math.round(h) + 130;
  text(String(date), 70, y, `600 290px ${serif}`, "#f0d88f");
  const x = 70 + g.measureText(String(date)).width + 44;
  text(weekday, x, y - 112, `600 88px ${serif}`, "#f6f1e6");
  text(month, x, y - 52, `500 42px ${sans}`, "#f6f1e6");
  text(telugu, x, y + 6, `500 38px ${sans}`, "#e8cf83");
  y += 92; // the serif 3, 4, 5, 7 and 9 hang below the line
  if (special) {
    g.fillStyle = "#e0bf69";
    g.beginPath();
    g.roundRect(70, y, W - 140, 84, 26);
    g.fill();
    text(special, W / 2, y + 56, `700 38px ${sans}`, "#14241c", "center");
    y += 84;
  }
  // The sutra, centred; long lines wrap and the size drops until it fits.
  const wrap = (s, font, max) => {
    g.font = font;
    const out = [""];
    for (const w of s.split(" ")) {
      const t = out.at(-1) ? `${out.at(-1)} ${w}` : w;
      if (g.measureText(t).width > max && out.at(-1)) out.push(w);
      else out[out.length - 1] = t;
    }
    return out;
  };
  const room = 1700 - y;
  let size = 50;
  let a;
  let b;
  do {
    size -= 2;
    a = wrap(sutra[0], `500 ${size - 6}px ${sans}`, 900);
    b = wrap(sutra[1], `700 ${size}px ${sans}`, 900);
  } while ((a.length + b.length) * size * 1.6 > room - 60 && size > 26);
  const step = size * 1.6;
  let ty = y + (room - (a.length + b.length) * step) / 2 + step * 0.8;
  a.forEach((s) => (text(s, W / 2, ty, `500 ${size - 6}px ${sans}`, "#f6f1e6", "center"), (ty += step)));
  b.forEach((s) => (text(s, W / 2, ty, `700 ${size}px ${sans}`, "#f0d88f", "center"), (ty += step)));

  g.fillStyle = "rgba(232,207,131,.4)";
  g.fillRect(70, 1724, W - 140, 2);
  g.drawImage(coin, 70, 1752, 104, 104);
  text("Golden Age", 198, 1796, `600 46px ${serif}`, "#f6f1e6");
  text("goldenagewisdom.org/today", 198, 1842, `600 30px ${sans}`, "#e8cf83");
  if (lamp) text(lamp, W - 70, 1820, `600 32px ${sans}`, "#f6f1e6", "right");
  return new Promise((ok) => c.toBlob(ok, "image/jpeg", 0.92));
}
