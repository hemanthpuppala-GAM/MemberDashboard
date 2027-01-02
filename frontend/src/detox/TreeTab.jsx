import { useEffect, useState } from "react";
import logo from "../assets/logo-coin-tight.png";
import { hasAny, tree } from "./art";
import { useLang } from "./lang";
import { Card, Sheet } from "./ui";

const FEELINGS = [["energy", "Energy"], ["sleep", "Sleep"], ["gut", "Digestion"], ["mood", "Mood"]];

export default function TreeTab({ j, rec }) {
  const { t } = useLang();
  const [picture, setPicture] = useState(false);
  const leaves = Array.from({ length: j.day }, (_, i) => i + 1).filter((d) => hasAny(rec(d)) && (d < j.day || rec(d).grown)).length;
  const done = j.letter_open;
  return (
    <>
      <Card title={done ? t("41 days complete") : leaves === 1 ? t("1 leaf so far") : t("{n} leaves so far", { n: leaves })}>
        <p>{t(done ? "No other tree looks like yours. Your letter to yourself is open in Notes." : "Tap any leaf to see that day. A missed day stays a small bud, and your tree keeps growing.")}</p>
        {leaves > 0 && <button type="button" className="dx-btn dx-line dx-gap" onClick={() => setPicture(true)}>{t("Make a picture to share")}</button>}
      </Card>
      <Compare day={j.day} rec={rec} />
      {picture && <Picture j={j} rec={rec} onClose={() => setPicture(false)} />}
    </>
  );
}

function average(rec, from, to, key) {
  const v = [];
  for (let d = from; d <= to; d++) if (rec(d).feel[key]) v.push(rec(d).feel[key]);
  return v.length ? v.reduce((a, b) => a + b, 0) / v.length : null;
}

function Compare({ day, rec }) {
  const { t } = useLang();
  const rows = FEELINGS.map(([k, name]) => [name, average(rec, 1, 7, k), average(rec, Math.max(8, day - 6), day, k)]).filter(([, a, b]) => a && b);
  const at = (v) => `${6 + ((v - 1) / 4) * 88}%`;
  return (
    <Card title={t("Then and now")}>
      {day < 10 || !rows.length ? (
        <p>{t("From day 10 you can compare how you felt in week 1 with this week.")}</p>
      ) : (
        <>
          <p className="dx-key">
            <span><i className="dx-then" />{t("Week 1")}</span>
            <span><i className="dx-now" />{t("Last 7 days")}</span>
          </p>
          <div className="dx-compare">
            {rows.map(([name, a, b]) => (
              <div key={name}>
                <b>{t(name)}</b>
                <svg role="img" aria-label={`${t("Week 1")} ${a.toFixed(1)}, ${t("Last 7 days")} ${b.toFixed(1)}`}>
                  <line x1="4%" x2="96%" y1="15" y2="15" stroke="#e2d6bb" strokeWidth="2" />
                  <line x1={at(a)} x2={at(b)} y1="15" y2="15" stroke="#b9aa8a" strokeWidth="4" />
                  <circle cx={at(a)} cy="15" r="6" fill="#fffaf0" stroke="#7a5a17" strokeWidth="3" />
                  <circle cx={at(b)} cy="15" r="8" fill="#2f6b4c" />
                </svg>
              </div>
            ))}
          </div>
          <p className="dx-small">{t("Further right means you felt better.")}</p>
        </>
      )}
    </Card>
  );
}

const load = (src) =>
  new Promise((ok, fail) => {
    const im = new Image();
    im.onload = () => ok(im);
    im.onerror = fail;
    im.src = src;
  });

async function draw(j, rec) {
  const line = j.letter_open ? "41 days complete" : `Day ${j.day} of 41`;
  const text = `<text x="190" y="440" text-anchor="middle" font-family="Georgia,serif" font-size="20" font-weight="700" fill="#fff8e0">${line} · Golden Age Wisdom</text>`;
  const svg = tree(rec, j.day, { flat: true, text }).replace("<svg ", '<svg width="1080" height="1307" ');
  const [art, coin] = await Promise.all([load(`data:image/svg+xml;charset=utf-8,${encodeURIComponent(svg)}`), load(logo)]);
  const c = document.createElement("canvas");
  c.width = 1080;
  c.height = 1307;
  const x = c.getContext("2d");
  x.drawImage(art, 0, 0, 1080, 1307);
  x.beginPath();
  x.arc(970, 110, 64, 0, Math.PI * 2); // the coin picture has black corners
  x.clip();
  x.drawImage(coin, 904, 44, 132, 132);
  return new Promise((ok) => c.toBlob(ok, "image/jpeg", 0.9));
}

function Picture({ j, rec, onClose }) {
  const { t } = useLang();
  const [blob, setBlob] = useState(null);
  const [url, setUrl] = useState("");
  const [failed, setFailed] = useState(false);
  useEffect(() => {
    let link = "";
    let on = true;
    draw(j, rec).then((b) => {
      if (!on) return;
      link = URL.createObjectURL(b);
      setBlob(b);
      setUrl(link);
    }).catch(() => on && setFailed(true));
    return () => {
      on = false;
      URL.revokeObjectURL(link);
    };
    // Drawn once, as the tree stands when the sheet opens.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  const share = async () => {
    const file = new File([blob], `detox-day-${j.day}.jpg`, { type: "image/jpeg" });
    if (navigator.canShare?.({ files: [file] })) {
      await navigator.share({ files: [file] }).catch(() => {});
      return;
    }
    const a = document.createElement("a");
    a.href = url;
    a.download = file.name;
    a.click();
  };
  return (
    <Sheet title={t("My picture")} onClose={onClose}>
      {failed && <p>{t("Something went wrong. Please try again.")}</p>}
      {url && <img alt={t("My tree")} src={url} className="dx-picture" />}
      <p className="dx-small">{t("This picture shows no health details.")}</p>
      <button type="button" className="dx-btn dx-gap" disabled={!blob} onClick={share}>{t("Share or save")}</button>
    </Sheet>
  );
}
