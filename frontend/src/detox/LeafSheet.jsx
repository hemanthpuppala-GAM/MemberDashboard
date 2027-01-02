import { hasAny, leaf, ruleCount } from "./art";
import { useLang } from "./lang";
import { Art, Sheet } from "./ui";

const NAMES = { kanji: "Kanji", m1: "Meal 1: salad bowl", m2: "Meal 2: salad bowl", fast: "Fasting" };

/** What one leaf holds. */
export default function LeafSheet({ day, r, notes, onClose }) {
  const { t } = useLang();
  return (
    <Sheet title={t("Day {d}", { d: day })} onClose={onClose}>
      {hasAny(r) ? (
        <>
          <Art className="dx-oneleaf" svg={`<svg viewBox="-4 -14 108 138" aria-hidden="true">${leaf(r, day)}</svg>`} />
          <ul className="dx-list">
            {Object.entries(NAMES).filter(([k]) => r[k]).map(([k, name]) => <li key={k}>{t(name)}</li>)}
            {ruleCount(r) > 0 && <li>{t("Golden rules")} {ruleCount(r)}/5</li>}
          </ul>
        </>
      ) : (
        <p>{t("This day is resting as a bud. Nothing is lost.")}</p>
      )}
      {notes.map((n) => <p key={n.id} className="dx-quote">{n.body}</p>)}
    </Sheet>
  );
}
