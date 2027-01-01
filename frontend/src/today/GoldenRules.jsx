import { Droplets, Flower2, Footprints, Salad, Sun } from "lucide-react";

/** Guruji's five golden rules for health, in the order he lists them in the talk below (2:14 to 3:40). */
const CLIP = "https://youtu.be/X5F_EaHjYds?t=134";
const RULES = [
  { Icon: Flower2, en: "Meditation", te: "ధ్యానం", line: "Every day, as a way of life" },
  { Icon: Sun, en: "Sun gazing", te: "సూర్యోపాసన", line: "Only the soft light at sunrise" },
  { Icon: Footprints, en: "Earthing", te: "భూమిని తాకడం", line: "Barefoot on the earth" },
  { Icon: Salad, en: "Detox and unprocessed food", te: "డిటాక్స్, సహజ ఆహారం", line: "Simple, natural food" },
  { Icon: Droplets, en: "Alkaline water", te: "ఆల్కలైన్ వాటర్", line: "Or tender coconut water" },
];

export default function GoldenRules() {
  return (
    <section className="td-card td-rules">
      <h2>5 golden rules for perfect health</h2>
      <p className="td-te" lang="te">సంపూర్ణ ఆరోగ్యానికి గురూజీ 5 గోల్డెన్ రూల్స్</p>
      <ol>
        {RULES.map(({ Icon, en, te, line }) => (
          <li key={en}>
            <i aria-hidden="true"><Icon size={22} strokeWidth={1.8} /></i>
            <span>
              <b>{en}</b> <em lang="te">{te}</em>
              <small>{line}</small>
            </span>
          </li>
        ))}
      </ol>
      <a className="td-btn" href={CLIP} target="_blank" rel="noopener noreferrer">▶ Hear Guruji (Telugu)</a>
      <p className="td-note">Never look at a bright sun; it can harm your eyes. If you have a health condition, keep your medicines and ask your doctor before a detox.</p>
      <p className="td-note" lang="te">ప్రకాశవంతమైన సూర్యుడిని నేరుగా చూడకండి, కళ్లకు హాని కలగవచ్చు. ఆరోగ్య సమస్య ఉంటే మందులు ఆపకండి, డిటాక్స్‌కు ముందు మీ డాక్టర్‌ను అడగండి.</p>
    </section>
  );
}
