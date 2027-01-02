import { useState } from "react";
import { jar as drawJar } from "./art";
import { useLang } from "./lang";
import { Art, Card, Sheet } from "./ui";

const PIC = `${import.meta.env.BASE_URL}site/assets/detox/`;
const STEPS = [
  "Put the beetroot, carrot and ginger in a clean glass jar.",
  "Pour in 1 litre of water. Stir in the mustard powder and salt.",
  "Cover with a cloth. Leave in a warm spot for 2 to 4 days.",
  "When it is tangy, refrigerate. Sip 100–200 ml a day.",
];

export default function JarTab({ jar, onJar, busy }) {
  const { t } = useLang();
  const [card, setCard] = useState(false);
  const ready = jar && jar.day >= 2;
  const stages = jar && [["Made", true], ["Stir daily", jar.day > 0], ["Ready, day 2–4", ready], ["Drink", jar.in_use]];
  return (
    <>
      <Card title={t("My kanji jar")}>
        {!jar && <p>{t("You have not started a jar yet.")}</p>}
        {jar && (
          <>
            <div className="dx-jar">
              <Art svg={drawJar(jar.day)} />
              <div>
                <strong>{jar.day === 0 ? t("Made today") : t("Day {d}", { d: jar.day })}</strong>
                <p>{t(jar.in_use ? "In use. Keep it in the fridge and finish it within 4 to 5 days." : ready ? "Taste it. If it is tangy, it is ready. Move it to the fridge." : "Cover with a cloth and keep it in a warm spot.")}</p>
              </div>
            </div>
            <div className="dx-steps">{stages.map(([name, on]) => <span key={name} data-on={on || undefined}>{t(name)}</span>)}</div>
          </>
        )}
        <div className="dx-row">
          {jar && !jar.in_use && <button type="button" className="dx-btn" disabled={busy || jar.stirred} onClick={() => onJar("stir")}>{t(jar.stirred ? "Stirred today" : "I stirred it today")}</button>}
          {ready && !jar.in_use && <button type="button" className="dx-btn dx-line" disabled={busy} onClick={() => onJar("use")}>{t("Start drinking")}</button>}
          <button type="button" className={`dx-btn ${jar ? "dx-line" : ""}`} disabled={busy} onClick={() => onJar("new")}>{t("I made a new jar")}</button>
        </div>
      </Card>
      <Card title={t("Beetroot carrot ginger kanji")}>
        <img className="dx-round" src={`${PIC}kanji.webp`} alt={t("A jar and a glass of red kanji")} />
        <p className="dx-small">{t("Beetroot and carrot in thin sticks, fresh ginger, coarsely ground mustard seeds, salt and 1 litre of clean water.")}</p>
        <ol className="dx-how">{STEPS.map((x) => <li key={x}>{t(x)}</li>)}</ol>
        <button type="button" className="dx-btn dx-line" onClick={() => setCard(true)}>{t("See the recipe card")}</button>
      </Card>
      <Card title={t("Good to know")}>
        <ul className="dx-list">
          <li>{t("Feeling bloated? Pause for a while.")}</li>
          <li>{t("Mould or a rotten smell: throw the whole jar away.")}</li>
        </ul>
      </Card>
      {card && (
        <Sheet title={t("Recipe card")} onClose={() => setCard(false)}>
          <img className="dx-picture" src={`${PIC}kanji-card.webp`} alt={t("Beetroot carrot ginger kanji recipe")} />
        </Sheet>
      )}
    </>
  );
}
