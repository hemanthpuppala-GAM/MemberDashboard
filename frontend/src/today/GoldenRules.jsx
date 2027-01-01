import { useEffect, useRef, useState } from "react";

/** Guruji's five golden rules for health as one living picture: before dawn until a rule is lit, whole when all five are.
    `te` lines are his spoken words, each checked twice against the recording at `at`; do not reword them.
    `en` is our translation. New day, new dawn: what was lit is kept on this phone for that day only. */
const ART = `${import.meta.env.BASE_URL}site/assets/cal2027/rules/`;
const LIST = "X5F_EaHjYds";
const RULES = [
  {
    id: "meditation", spot: [50, 64], name: "Meditation", teName: "ధ్యానం", v: LIST, at: 134,
    te: "మెడిటేషన్, ఇది ఎప్పుడూ చేస్తూనే ఉంటాం. సో ఇది మన లైఫ్ స్టైల్ అయిపోయింది.",
    en: "Meditation, this we are always doing. So it has become our lifestyle.",
  },
  {
    id: "sun", spot: [50, 22], name: "Sun gazing", teName: "సూర్యోపాసన", v: "-nC5vImygJ0", at: 498,
    te: "సన్ రైజ్ టైంలో వన్ అవర్, సన్ సెట్ బిఫోర్ వన్ అవర్. ఈ టైమింగ్ గుర్తుపెట్టుకోండి.",
    en: "The one hour at sunrise, and the one hour before sunset. Remember this timing.",
    care: ["This is the time of day, not how long to look. Looking at the sun can harm the eyes, so never when it is bright, and ask an eye doctor first.",
      "ఇది రోజులో ఏ సమయం అనేది మాత్రమే, ఎంతసేపు చూడాలి అని కాదు. సూర్యుడిని చూడటం కళ్లకు హాని చేయవచ్చు. ఎండ ఎక్కువగా ఉన్నప్పుడు అస్సలు చూడకండి, ముందు కంటి డాక్టర్‌ను అడగండి."],
  },
  {
    id: "earth", spot: [50, 80], name: "Earthing", teName: "ఎర్తింగ్", v: LIST, at: 366,
    te: "ఎంతమంది భూమిని తాకుతారు, చెప్పులు లేకుండా?",
    en: "How many people touch the earth, without footwear?",
  },
  {
    id: "food", spot: [84, 65], name: "Detox + unprocessed food", teName: "డిటాక్స్ + అన్‌ప్రాసెస్డ్ ఫుడ్", v: LIST, at: 417,
    te: "మనం ఫుడ్‌ని ఎంజాయ్ చేయకుండా, యోగి లాగా, సన్యాసి లాగా… ఉండమని చెప్పట్లా. దానికి ఒక ఈజీ టెక్నిక్ ఉంది.",
    en: "I am not telling you to live like a yogi or a sannyasi, without enjoying food. There is an easy technique for it.",
    care: ["If you have a health condition, keep your medicines and ask your doctor before a detox.",
      "ఆరోగ్య సమస్య ఉంటే మందులు ఆపకండి, డిటాక్స్‌కు ముందు మీ డాక్టర్‌ను అడగండి."],
  },
  {
    id: "water", spot: [17, 79], name: "Alkaline water", teName: "ఆల్కలైన్ వాటర్", v: "QX_Pl0T_yEE", at: 4355,
    te: "ఆల్కలైన్ వాటర్ తాగలేని వాళ్ళు టెంకాయ నీళ్లు. ప్యూర్ ఆల్కలైన్.",
    en: "Those who cannot drink alkaline water: coconut water. Pure alkaline.",
  },
];
const KEY = "ga-rules";
const talk = (v, at) => `https://youtu.be/${v}?t=${at}`;

const read = (day) => {
  try {
    const s = JSON.parse(localStorage.getItem(KEY));
    return s?.day === day && Array.isArray(s.lit) ? s.lit.filter((id) => RULES.some((r) => r.id === id)) : [];
  } catch {
    return [];
  }
};

export default function GoldenRules({ today }) {
  const [lit, setLit] = useState(() => read(today));
  const [open, setOpen] = useState(null);
  const pic = useRef(null);
  useEffect(() => {
    if (!lit.length) return;
    try {
      localStorage.setItem(KEY, JSON.stringify({ day: today, lit }));
    } catch {
      /* private mode: the picture still works, it only forgets */
    }
  }, [lit, today]);

  const all = lit.length === RULES.length;
  const next = RULES.find((r) => !lit.includes(r.id));
  const rule = RULES.find((r) => r.id === open);
  const tap = (id) => {
    setOpen(id);
    setLit((l) => (l.includes(id) ? l : [...l, id]));
  };
  const fromList = (id) => {
    tap(id);
    const still = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    pic.current?.scrollIntoView({ behavior: still ? "auto" : "smooth", block: "start" });
  };
  const spot = (r, i, cls) => (
    <button
      key={r.id} type="button" onClick={() => tap(r.id)} aria-label={`${i + 1}. ${r.name}`} aria-pressed={lit.includes(r.id)}
      className={`${cls}${lit.includes(r.id) ? " on" : ""}${next?.id === r.id ? " next" : ""}${open === r.id ? " open" : ""}`}
      style={{ left: `${r.spot[0]}%`, top: `${r.spot[1]}%` }}
    >
      {i + 1}
    </button>
  );

  return (
    <section className={`gr${all ? " all" : ""}`} aria-labelledby="gr-title">
      <header>
        <h2 id="gr-title">5 golden rules for perfect health</h2>
        <p lang="te">సంపూర్ణ ఆరోగ్యానికి గురూజీ 5 గోల్డెన్ రూల్స్</p>
      </header>

      <div className="gr-pic" ref={pic}>
        <img src={`${ART}dawn.webp`} alt="A person meditating outdoors before dawn, with a path, a stream and a basket of fruit" width="1080" height="1341" loading="lazy" />
        {RULES.map((r) => (
          <img key={r.id} className={`gr-lit ${r.id}${lit.includes(r.id) ? " on" : ""}`} src={`${ART}gold.webp`} alt="" width="1080" height="1341" loading="lazy" />
        ))}
        <img className={`gr-lit whole${all ? " on" : ""}`} src={`${ART}gold.webp`} alt="" width="1080" height="1341" loading="lazy" />
        {RULES.map((r, i) => spot(r, i, "gr-spot"))}
      </div>

      <div className="gr-say" aria-live="polite">
        {rule ? (
          <div key={rule.id} className="gr-words">
            <h3>
              {rule.name} <span lang="te">{rule.teName}</span>
            </h3>
            <blockquote lang="te">“{rule.te}”</blockquote>
            <p>{rule.en}</p>
            <a href={talk(rule.v, rule.at)} target="_blank" rel="noopener noreferrer">▶ Hear Him say it</a>
            {rule.care && (
              <small>
                {rule.care[0]} <span lang="te">{rule.care[1]}</span>
              </small>
            )}
          </div>
        ) : (
          <p className="gr-hint">
            {all ? "All five are lit today." : "Touch a number. Each rule brings its own light."}
            <span lang="te">{all ? "ఈ రోజు ఐదూ వెలిగాయి." : "ఒక నంబర్‌ను తాకండి. ఒక్కో రూల్ ఒక్కో వెలుగు."}</span>
          </p>
        )}
        {all && (
          <div className="gr-one">
            <blockquote>“It is a natural living. Connect to the nature.”</blockquote>
            <a href={talk(LIST, 609)} target="_blank" rel="noopener noreferrer">▶ Guruji, on all five together</a>
          </div>
        )}
      </div>

      <ol className="gr-list">
        {RULES.map((r, i) => (
          <li key={r.id}>
            <button type="button" className={lit.includes(r.id) ? "on" : ""} onClick={() => fromList(r.id)} aria-current={open === r.id || undefined}>
              <i>{i + 1}</i>
              <span>
                {r.name} <em lang="te">{r.teName}</em>
              </span>
            </button>
          </li>
        ))}
      </ol>
      <p className="gr-foot">
        Every morning the picture starts again before dawn. <span lang="te">ప్రతి ఉదయం ఈ చిత్రం మళ్ళీ మొదలవుతుంది.</span>
      </p>
    </section>
  );
}
