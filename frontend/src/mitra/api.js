import { memberFetch, getMemberToken } from "../lib/memberAuth";

const API_URL = import.meta.env.VITE_API_URL ?? "https://goldenagewisdom.org/staging/backend/api/v1";

/**
 * Dhyana Mitra endpoints. Requests go through memberFetch so a signed-in member's token rides along
 * (their shares then count on "Share the light"); visitors need no account.
 */
export const mitraApi = {
  config: (lang) => memberFetch(`/mitra/config?lang=${encodeURIComponent(lang || "en")}`),
  ask: (question, lang, from) => memberFetch("/mitra/ask", { method: "POST", body: { question, lang, from: from || undefined } }),
  shareEvent: (token, action) => memberFetch(`/mitra/s/${encodeURIComponent(token)}/event`, { method: "POST", body: { action } }),
  answer: (code) => memberFetch(`/mitra/answers/${encodeURIComponent(code)}`),
  shared: (token) => memberFetch(`/mitra/s/${encodeURIComponent(token)}`),
  report: (code, payload) => memberFetch(`/mitra/answers/${encodeURIComponent(code)}/report`, { method: "POST", body: payload }),
  qrOpen: () => memberFetch("/mitra/qr-open", { method: "POST" }),
  feedback: (code, vote) => memberFetch(`/mitra/answers/${encodeURIComponent(code)}/feedback`, { method: "POST", body: { vote } }),
  share: (code, payload) => memberFetch(`/mitra/answers/${encodeURIComponent(code)}/share`, { method: "POST", body: payload }),
  team: (payload) => memberFetch("/mitra/team", { method: "POST", body: payload }),
  audioUrl: (code, lang) => `${API_URL}/mitra/answers/${encodeURIComponent(code)}/audio?lang=${encodeURIComponent(lang)}`,

  /** Voice in: a WAV blob → { text, lang }. */
  async transcribe(blob, lang) {
    const fd = new FormData();
    fd.append("audio", blob, "question.wav");
    if (lang) fd.append("lang", lang);
    const headers = { Accept: "application/json" };
    const token = getMemberToken();
    if (token) headers.Authorization = `Bearer ${token}`;
    const res = await fetch(`${API_URL}/mitra/transcribe`, { method: "POST", headers, body: fd });
    const data = await res.json().catch(() => null);
    if (!res.ok) {
      const err = new Error(data?.message ?? `Request failed (${res.status})`);
      err.status = res.status;
      throw err;
    }
    return data;
  },
};

/** The public link for a share token, on whatever host this build lives (production, staging, preview). */
export function shareUrl(token) {
  return `${window.location.origin}${import.meta.env.BASE_URL}mitra/s/${token}`;
}
