import { useEffect, useRef, useState } from "react";
import { memberAuthApi } from "../lib/memberAuth";
import { useLang } from "./lang";
import { Card, Sheet, Tick } from "./ui";

/** Phone photos are 3–10 MB; 1280 px is plenty for a bowl. */
async function shrink(file) {
  const bitmap = await createImageBitmap(file, { imageOrientation: "from-image" });
  const k = Math.min(1, 1280 / Math.max(bitmap.width, bitmap.height));
  const c = document.createElement("canvas");
  c.width = Math.round(bitmap.width * k);
  c.height = Math.round(bitmap.height * k);
  c.getContext("2d").drawImage(bitmap, 0, 0, c.width, c.height);
  return new Promise((ok) => c.toBlob(ok, "image/jpeg", 0.82));
}

const Envelope = ({ open }) => (
  <svg viewBox="0 0 120 84" aria-hidden="true">
    <rect x="5" y="10" width="110" height="68" rx="6" fill="#f3e6c4" />
    <path d={open ? "M5 14L60 2L115 14V16L60 50L5 16Z" : "M5 14L60 52L115 14"} fill={open ? "#fffaf0" : "none"} stroke="#b08a3c" strokeWidth="2.5" />
    {!open && (
      <>
        <circle cx="60" cy="50" r="12" fill="#a5401f" />
        <path d="M60 43c-3-2-6 0-5 3s4 4 5 8c1-4 4-5 5-8s-2-5-5-3z" fill="#ffe391" />
      </>
    )}
  </svg>
);

export default function NotesTab({ j, onNotes, say, onDeleted }) {
  const { t } = useLang();
  const [body, setBody] = useState("");
  const [shared, setShared] = useState(false);
  const [busy, setBusy] = useState(false);
  const [ask, setAsk] = useState(null); // a note id, or "all"
  const file = useRef(null);

  const save = async () => {
    const pic = file.current.files[0];
    if (!body.trim() && !pic) return say(t("Write a line first"));
    setBusy(true);
    try {
      const form = new FormData();
      if (body.trim()) form.append("body", body.trim());
      form.append("shared", shared ? "1" : "0");
      if (pic) {
        let small;
        try {
          small = await shrink(pic);
        } catch {
          return say(t("That photo could not be opened. Try another one."));
        }
        form.append("photo", small, "bowl.jpg");
      }
      const note = await memberAuthApi.addDetoxNote(form);
      onNotes([note, ...j.notes]);
      setBody("");
      setShared(false);
      file.current.value = "";
      say(t("Note saved"));
    } catch {
      say(t("Something went wrong. Please try again."));
    } finally {
      setBusy(false);
    }
  };

  const remove = async () => {
    setBusy(true);
    try {
      if (ask === "all") {
        await memberAuthApi.deleteDetox();
        onDeleted();
        return;
      }
      await memberAuthApi.deleteDetoxNote(ask);
      onNotes(j.notes.filter((n) => n.id !== ask));
      setAsk(null);
    } catch {
      say(t("Something went wrong. Please try again."));
    } finally {
      setBusy(false);
    }
  };

  return (
    <>
      <Card title={t("Today’s note")}>
        <label className="dx-label">
          {t("What did you notice today?")}
          <textarea rows={4} maxLength={5000} value={body} onChange={(e) => setBody(e.target.value)} />
        </label>
        <label className="dx-label">
          {t("Photo of your bowl (if you like)")}
          <input ref={file} type="file" accept="image/*" />
        </label>
        <Tick on={shared} label={t("Share this note with the team")} note={`${t("If not ticked, only you can read it.")} ${t("The photo always stays private.")}`} onClick={() => setShared(!shared)} />
        <button type="button" className="dx-btn" disabled={busy} onClick={save}>{t("Save note")}</button>
      </Card>

      <section className="dx-card dx-letter">
        <Envelope open={j.letter_open} />
        <h2>{t("My letter to myself")}</h2>
        <p>{j.letter_open && j.letter ? j.letter : t(j.has_letter ? "Written on day 1. It opens on day 41." : "You did not write a letter.")}</p>
      </section>

      <Card title={t("My notes")}>
        {!j.notes.length && <p>{t("Your notes will appear here.")}</p>}
        {j.notes.map((n) => (
          <article key={n.id} className="dx-note">
            <small><b>{t("Day {d}", { d: n.day })}</b><span>{t(n.shared ? "Shared with the team" : "Only me")}</span></small>
            {n.body && <p>{n.body}</p>}
            {n.has_photo && <Photo id={n.id} />}
            <button type="button" className="dx-text" onClick={() => setAsk(n.id)}>{t("Delete")}</button>
          </article>
        ))}
      </Card>

      <button type="button" className="dx-text dx-end" onClick={() => setAsk("all")}>{t("Stop and delete everything")}</button>

      {ask && (
        <Sheet title={t(ask === "all" ? "Delete my journey?" : "Delete this note?")} onClose={() => setAsk(null)}>
          {ask === "all" && <p>{t("Your tree, notes, photos and letter will be deleted for good. A help request already sent stays with our support team.")}</p>}
          <div className="dx-row dx-gap">
            <button type="button" className="dx-btn dx-line" onClick={() => setAsk(null)}>{t("Keep")}</button>
            <button type="button" className="dx-btn dx-warn" disabled={busy} onClick={remove}>{t(ask === "all" ? "Yes, delete everything" : "Delete")}</button>
          </div>
        </Sheet>
      )}
    </>
  );
}

function Photo({ id }) {
  const [url, setUrl] = useState("");
  useEffect(() => {
    let on = true;
    let link = "";
    memberAuthApi.detoxPhoto(id).then((u) => {
      link = u;
      if (on) setUrl(u);
      else URL.revokeObjectURL(u);
    }).catch(() => {});
    return () => {
      on = false;
      URL.revokeObjectURL(link);
    };
  }, [id]);
  return url ? <img alt="" src={url} /> : null;
}
