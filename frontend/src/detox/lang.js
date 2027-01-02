import { createContext, useContext } from "react";
import kn from "./kn.json";
import te from "./te.json";
import saladsKn from "../recipes/kn.json";
import saladsTe from "../recipes/te.json";

/** Text is written in English where it is used; te.json and kn.json hold the Telugu and Kannada for each line ({x} is filled in). */
const BOOKS = { te: { ...saladsTe, ...te }, kn: { ...saladsKn, ...kn } };
export const LANGS = [["en", "English"], ["te", "తెలుగు"], ["kn", "ಕನ್ನಡ"]];
/** Parts of the day: night, morning, afternoon, evening. */
const PARTS = { te: ["రాత్రి", "ఉదయం", "మధ్యాహ్నం", "సాయంత్రం"], kn: ["ರಾತ್ರಿ", "ಬೆಳಿಗ್ಗೆ", "ಮಧ್ಯಾಹ್ನ", "ಸಂಜೆ"] };

export function translator(lang) {
  const book = BOOKS[lang] ?? {};
  return (text, values) => (book[text] ?? text).replace(/\{(\w+)\}/g, (all, k) => values?.[k] ?? all);
}

/** 9.5 → "9:30 AM" / "ఉదయం 9:30" / "ಬೆಳಿಗ್ಗೆ 9:30". */
export function clockTime(hour, lang) {
  const x = (hour + 24) % 24;
  const h = Math.floor(x);
  const label = `${h % 12 || 12}${x % 1 ? ":30" : ""}`;
  const parts = PARTS[lang];
  if (!parts) return `${label} ${h < 12 ? "AM" : "PM"}`;
  return `${parts[h < 4 || h >= (lang === "kn" ? 20 : 19) ? 0 : h < 12 ? 1 : h < 16 ? 2 : 3]} ${label}`;
}

/** So many days from today on the member's own calendar, as 2027-01-02. */
export const isoDay = (add) => {
  const d = new Date();
  d.setDate(d.getDate() + add);
  return [d.getFullYear(), d.getMonth() + 1, d.getDate()].map((n) => String(n).padStart(2, "0")).join("-");
};

export const showDate = (iso, lang) => new Date(`${iso}T12:00:00`).toLocaleDateString({ te: "te-IN", kn: "kn-IN" }[lang] ?? "en-GB", { weekday: "long", day: "numeric", month: "long" });

export const LangContext = createContext({ lang: "en", t: translator("en") });
export const useLang = () => useContext(LangContext);
