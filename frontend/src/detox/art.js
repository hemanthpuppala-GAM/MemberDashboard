/**
 * The drawings, as SVG text: the Bodhi leaf painted by the day's food, the 41-leaf tree, the clock, jar and faces.
 * Text rather than JSX because the same tree is also drawn onto a picture to share. Every value put in here is a number
 * or a name from the lists below, never something a member typed.
 */
export const COLOURS = [
  ["green", "#5f9a48", "Green", "Spinach"],
  ["yellow", "#f2cb3c", "Yellow", "Lemon"],
  ["orange", "#ee8f34", "Orange", "Carrot"],
  ["red", "#cf3a3f", "Red", "Tomato"],
  ["purple", "#7d2f6e", "Purple", "Beetroot"],
  ["white", "#f8f1de", "White", "Radish"],
  ["brown", "#8a5a34", "Brown", "Nuts"],
];
const LENGTH = 41;
let uid = 0;

export const TICKS = ["kanji", "m1", "m2", "fast"];
export const blankDay = (day) => ({ day, kanji: 0, m1: 0, m2: 0, fast: 0, rules: [0, 0, 0, 0, 0], colours: [], grown: false, enema: false, feel: {} });
export const ruleCount = (r) => r.rules.filter(Boolean).length;
/** The five pairs of veins: four ticks, and the golden rules together. */
export const veins = (r) => [...TICKS.map((k) => (r[k] ? 1 : 0)), ruleCount(r) / 5];
/** Did the member put anything in? A meditation tick that came by itself does not count (`auto`). */
export const hasAny = (r) => TICKS.some((k) => r[k]) || r.colours.length > 0 || ruleCount(r) > (r.auto ? 1 : 0);

const mix = (a, b, k) => "#" + [1, 3, 5].map((i) => Math.round(parseInt(a.slice(i, i + 2), 16) * (1 - k) + parseInt(b.slice(i, i + 2), 16) * k).toString(16).padStart(2, "0")).join("");

const LEAF = "M50 9C38-3 8 4 6 37C5 62 31 76 43 92C47 98 49 108 50 121C51 108 53 98 57 92C69 76 95 62 94 37C92 4 62-3 50 9Z";

export function leaf(r, seed = 1, gold = false) {
  const id = `dxl${++uid}`;
  const paint = COLOURS.filter((c) => r.colours.includes(c[0])).map((c) => c[1]);
  const n = paint.length;
  const turn = ((seed * 47) % 70) - 35;
  const lit = veins(r);
  const stops = n
    ? paint.map((h, i) => `<stop offset="${(i + 0.22) / n}" stop-color="${h}"/><stop offset="${(i + 0.78) / n}" stop-color="${h}"/>`).join("")
    : '<stop stop-color="#e9e6cd"/><stop offset="1" stop-color="#d9dcb9"/>';
  const side = lit.map((k, i) => {
    const y = 27 + i * 13;
    return `<path class="dx-vein" d="M50 ${y + 6}Q34 ${y + 1} ${12 + i * 3.4} ${y - 9 + i * 2}M50 ${y + 6}Q66 ${y + 1} ${88 - i * 3.4} ${y - 9 + i * 2}" fill="none" stroke="${k ? "#ffe391" : "#5b4a24"}" stroke-width="${k ? 2.2 + 1.6 * k : 1.1}" opacity="${k ? 0.35 + 0.65 * k : 0.28}" stroke-linecap="round"/>`;
  }).join("");
  return `<defs><linearGradient id="${id}" gradientTransform="rotate(${90 + turn} .5 .5)">${stops}</linearGradient><clipPath id="${id}c"><path d="${LEAF}"/></clipPath></defs>
<path d="M50 9Q51-2 47-11" stroke="#6b4a1f" stroke-width="3.4" fill="none" stroke-linecap="round"/>
<path class="dx-edge" d="${LEAF}" fill="url(#${id})" stroke="${gold ? "#f3d774" : "#5b4a24"}" stroke-opacity="${gold ? 1 : 0.55}" stroke-width="${gold ? 4 : 1.6}"/>
<g clip-path="url(#${id}c)"><path d="M50 9C38-3 8 4 6 37C5 62 31 76 43 92L50 121Z" fill="#fff" opacity=".13"/>${side}<path d="M50 8V112" stroke="${lit.every((x) => x === 1) ? "#ffe391" : "#5b4a24"}" stroke-width="2.2" opacity=".7"/></g>`;
}

/* ---- the tree: 41 places, nearest the trunk first, each on a branch from an earlier one ---- */
const TOP = { x: 190, y: 296 };
const far = (a, b) => Math.hypot(a.x - b.x, a.y - b.y);
const PLACES = Array.from({ length: LENGTH }, (_, i) => {
  const r = Math.sqrt((i + 0.6) / LENGTH);
  const a = i * 2.39996;
  return { x: 190 + Math.cos(a) * r * 162, y: 176 + Math.sin(a) * r * 128 };
}).sort((a, b) => far(a, TOP) - far(b, TOP));
PLACES.forEach((p, i) => {
  let best = far(p, TOP);
  p.from = -1;
  for (let j = 0; j < i; j++) {
    const d = far(p, PLACES[j]) + 0.72 * PLACES[j].run;
    if (d < best && PLACES[j].y > p.y - 6) {
      best = d;
      p.from = j;
    }
  }
  p.run = p.from < 0 ? far(p, TOP) : far(p, PLACES[p.from]) + PLACES[p.from].run;
});

/**
 * `get(day)` → that day's record or undefined. Today's leaf shows once it has been added to the tree.
 * o: label, dayLabel (screen readers), pop (day whose leaf springs out), text (SVG under the tree), flat (picture).
 */
export function tree(get, day, o = {}) {
  const k = day / LENGTH;
  const size = 0.66 + 0.34 * Math.pow(k, 0.75);
  const id = `dxt${++uid}`;
  const shown = PLACES.map((_, i) => i + 1 < day || (i + 1 === day && Boolean(get(day)?.grown)));
  const weight = PLACES.map((_, i) => (shown[i] ? 1 : 0));
  for (let i = LENGTH - 1; i >= 0; i--) if (PLACES[i].from >= 0) weight[PLACES[i].from] += weight[i];

  const branches = PLACES.map((p, i) => {
    if (!weight[i]) return "";
    const q = p.from < 0 ? TOP : PLACES[p.from];
    return `<path d="M${q.x} ${q.y}Q${(q.x * 0.65 + p.x * 0.35).toFixed(1)} ${(q.y * 0.25 + p.y * 0.75 + 6).toFixed(1)} ${p.x.toFixed(1)} ${p.y.toFixed(1)}" stroke-width="${(1.3 + 1.75 * Math.sqrt(weight[i])).toFixed(1)}"/>`;
  }).join("");

  const scale = 0.43 / Math.sqrt(size);
  const done = day === LENGTH && shown[LENGTH - 1];
  const button = (d) => (o.flat ? "" : `tabindex="0" role="button" aria-label="${o.dayLabel ?? "Day"} ${d}"`);
  const leaves = PLACES.map((p, i) => {
    if (!shown[i]) return "";
    const d = i + 1;
    const r = get(d);
    const at = `translate(${p.x.toFixed(1)} ${p.y.toFixed(1)})`;
    if (!r || !hasAny(r)) return `<g class="dx-leaf" ${button(d)} data-leaf="${d}" transform="${at}"><circle r="15" fill="transparent"/><ellipse class="dx-edge" cy="5" rx="3.6" ry="6.5" fill="#c9b36a" stroke="#6b4a1f"/></g>`;
    const turn = (p.x - 190) * -0.11 + (((i * 53) % 22) - 11);
    return `<g class="dx-leaf" ${button(d)} data-leaf="${d}" transform="${at} rotate(${turn.toFixed(0)}) scale(${scale.toFixed(3)})"><g ${o.pop === d ? 'class="dx-pop"' : ""}><g transform="translate(-50 8)">${leaf(r, d, done)}</g></g></g>`;
  }).join("");

  const sky = [mix("#173229", "#3f7a78", k), mix("#54785f", "#f4d489", k), mix("#e3b56a", "#fff0bd", k)];
  const rays = k > 0.5
    ? `<g stroke="#fff3c4" stroke-width="2.5" stroke-linecap="round" opacity="${((k - 0.5) * 0.9).toFixed(2)}">${Array.from({ length: 36 }, (_, i) => {
      const a = (i * Math.PI) / 18;
      const out = i % 2 ? 196 : 208;
      return `<path d="M${190 + Math.cos(a) * 182} ${204 + Math.sin(a) * 182}L${190 + Math.cos(a) * out} ${204 + Math.sin(a) * out}"/>`;
    }).join("")}</g>`
    : "";

  return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 ${o.flat ? -10 : -66} 380 ${o.flat ? 460 : 516}" role="${o.flat ? "img" : "group"}" aria-label="${o.label ?? "Tree"}">
<defs><linearGradient id="${id}" x2="0" y2="1"><stop stop-color="${sky[0]}"/><stop offset=".62" stop-color="${sky[1]}"/><stop offset=".9" stop-color="${sky[2]}"/></linearGradient><radialGradient id="${id}s"><stop stop-color="#fffbe6"/><stop offset=".3" stop-color="#ffeeb0" stop-opacity=".85"/><stop offset="1" stop-color="#ffe08a" stop-opacity="0"/></radialGradient><linearGradient id="${id}b" x2="1"><stop stop-color="#8a6236"/><stop offset=".5" stop-color="#6b4522"/><stop offset="1" stop-color="#452b14"/></linearGradient></defs>
<rect y="-70" width="380" height="530" fill="url(#${id})"/><circle cx="190" cy="${390 - 200 * k}" r="${120 + 80 * k}" fill="url(#${id}s)"/>${rays}
<path d="M0 372Q60 340 130 358T270 350T380 362V460H0Z" fill="${mix("#2c5142", "#9db06a", k)}"/><path d="M0 406Q95 372 190 384T380 400V460H0Z" fill="${mix("#1c3a2c", "#5f8646", k)}"/>
<g transform="translate(190 398) scale(${size.toFixed(3)}) translate(-190 -398)"><path d="M178 ${TOP.y - 4}C181 330 180 362 168 384C158 396 140 400 122 404C148 408 166 405 178 401C184 410 190 410 197 402C212 407 236 408 260 403C238 400 222 396 212 383C201 362 200 330 203 ${TOP.y - 4}Z" fill="url(#${id}b)"/><path d="M187 310C188 340 186 366 181 388M195 318C195 346 199 368 205 386" stroke="#3b2410" stroke-width="1.4" fill="none" opacity=".5"/>
<g fill="none" stroke="#5f3d1e" stroke-linecap="round">${branches}</g>${leaves}</g>${o.text ?? ""}</svg>`;
}

/** 24 hours round: gold = between the meals, green = the fast, the hand = now. */
export function clockFace(meal, hour) {
  const pt = (x, r) => {
    const g = (((x / 24) * 360 + 90) * Math.PI) / 180;
    return [(70 + Math.cos(g) * r).toFixed(1), (70 + Math.sin(g) * r).toFixed(1)];
  };
  const arc = (x, y) => `M${pt(x, 54)}A54 54 0 ${(y - x + 24) % 24 > 12 ? 1 : 0} 1 ${pt(y, 54)}`;
  return `<svg viewBox="0 0 140 140" aria-hidden="true"><path d="${arc(meal + 8, meal + 23.99)}" stroke="#24453a" stroke-width="13" fill="none"/><path d="${arc(meal, meal + 8)}" stroke="#d9b152" stroke-width="13" fill="none" stroke-linecap="round"/><path d="M70 70L${pt(hour, 43)}" stroke="#14241c" stroke-width="4" stroke-linecap="round"/><circle cx="70" cy="70" r="6" fill="#14241c"/></svg>`;
}

/** 1 (low) to 5 (good). */
export function face(n, on) {
  const fill = ["#e0b7a2", "#ecd0a6", "#f1e2b0", "#cfdfae", "#a9cf9f"][n - 1];
  const low = n < 3;
  return `<svg viewBox="0 0 48 48" aria-hidden="true"><circle cx="24" cy="24" r="21" fill="${on ? fill : "#f4ecda"}" stroke="${on ? "#14241c" : "#b9aa8a"}" stroke-width="${on ? 3.4 : 1.6}"/><circle cx="17" cy="20" r="2.4" fill="#14241c"/><circle cx="31" cy="20" r="2.4" fill="#14241c"/><path d="M15 ${low ? 33 : 30}Q24 ${low ? 33 - (3 - n) * 5 : 30 + (n - 3) * 5} 33 ${low ? 33 : 30}" stroke="#14241c" stroke-width="2.4" fill="none" stroke-linecap="round"/></svg>`;
}

/** The jar deepens from pink to beetroot red over four days. */
export function jar(day) {
  const sticks = Array.from({ length: 13 }, (_, i) => `<rect x="${30 + ((i * 29) % 66)}" y="${82 + ((i * 37) % 60)}" width="7" height="27" rx="3" fill="${i % 2 ? "#e98232" : "#7d1038"}" transform="rotate(${((i * 61) % 90) - 45} ${33 + ((i * 29) % 66)} ${95 + ((i * 37) % 60)})"/>`).join("");
  const bubbles = day >= 2 ? Array.from({ length: 7 }, (_, i) => `<circle cx="${32 + i * 11}" cy="${67 + (i % 3) * 4}" r="${2 + (i % 2)}" fill="#fff" opacity=".7"/>`).join("") : "";
  return `<svg viewBox="0 0 130 170" aria-hidden="true"><path d="M28 34Q18 46 18 62V146Q18 162 34 162H96Q112 162 112 146V62Q112 46 102 34Z" fill="#fff" stroke="#7d8f86" stroke-width="3"/><path d="M21 62H109V146Q109 159 96 159H34Q21 159 21 146Z" fill="${mix("#f0b9a4", "#a3174a", Math.min(1, day / 4))}" opacity=".9"/><g opacity=".85">${sticks}</g>${bubbles}<path d="M24 34Q65 20 106 34L112 46Q65 36 18 46Z" fill="#e8d9b4" stroke="#8a7244" stroke-width="2"/><path d="M24 36Q65 27 106 36" stroke="#8a5a34" stroke-width="3" fill="none"/><path d="M28 70V140" stroke="#fff" stroke-width="5" opacity=".35" stroke-linecap="round"/></svg>`;
}
