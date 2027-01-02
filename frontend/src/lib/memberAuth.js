/** Member (public join) auth helpers — separate from admin Sanctum token. */
const API_URL = import.meta.env.VITE_API_URL ?? "https://goldenagewisdom.org/staging/backend/api/v1";
const API_ORIGIN = API_URL.replace(/\/api\/v1\/?$/, "");
const MEMBER_TOKEN_KEY = "gaw_member_token";
const LAST_MEMBER_KEY = "gaw_last_member";

export function getMemberToken() {
  return localStorage.getItem(MEMBER_TOKEN_KEY);
}

export function setMemberToken(token) {
  if (token) localStorage.setItem(MEMBER_TOKEN_KEY, token);
  else localStorage.removeItem(MEMBER_TOKEN_KEY);
}

export function getLastMember() {
  try {
    return JSON.parse(localStorage.getItem(LAST_MEMBER_KEY) || "null");
  } catch {
    return null;
  }
}

export function setLastMember(user) {
  if (user) {
    localStorage.setItem(
      LAST_MEMBER_KEY,
      JSON.stringify({
        name: user.name,
        email: user.email,
        avatar_url: user.avatar_url,
        oauth_provider: user.oauth_provider,
      }),
    );
  } else localStorage.removeItem(LAST_MEMBER_KEY);
}

export function oauthRedirectUrl(provider) {
  return `${API_URL}/auth/${provider}/redirect`;
}

/** Google sign-in (also the free sign-up), then back to this page (AuthCallbackPage). */
export function signInAndReturn(path) {
  try {
    sessionStorage.setItem("gaw_after_signin", path);
  } catch {
    /* storage blocked: they land on the dashboard */
  }
  window.location.href = oauthRedirectUrl("google");
}

/** The member's own time zone, so the server counts streak and challenge days on their calendar. */
function timeZone() {
  try {
    return Intl.DateTimeFormat().resolvedOptions().timeZone || "";
  } catch {
    return "";
  }
}

export async function memberFetch(path, { method = "GET", body, auth = true } = {}) {
  const headers = { Accept: "application/json" };
  const zone = timeZone();
  if (zone) headers["X-Timezone"] = zone;
  const isForm = body instanceof FormData; // photo uploads: the browser sets the content type itself
  if (body !== undefined && !isForm) headers["Content-Type"] = "application/json";
  if (auth) {
    const token = getMemberToken();
    if (token) headers.Authorization = `Bearer ${token}`;
  }

  const res = await fetch(`${API_URL}${path}`, {
    method,
    headers,
    body: body === undefined ? undefined : isForm ? body : JSON.stringify(body),
  });

  const isJson = res.headers.get("content-type")?.includes("application/json");
  const data = isJson ? await res.json().catch(() => null) : null;
  if (!res.ok) {
    const err = new Error(data?.message ?? `Request failed (${res.status})`);
    err.status = res.status;
    err.errors = data?.errors; // Laravel 422 field errors
    err.data = data; // the full error body (e.g. Dhyana Mitra's suggested clip when it cannot answer)
    throw err;
  }
  return data;
}

/** A private picture as an object URL (an <img> cannot send the sign-in token). The caller revokes it. */
async function memberImage(path) {
  const res = await fetch(`${API_URL}${path}`, { headers: { Authorization: `Bearer ${getMemberToken()}` } });
  if (!res.ok) throw new Error(`Request failed (${res.status})`);
  return URL.createObjectURL(await res.blob());
}

export const memberAuthApi = {
  demo: () => memberFetch("/auth/demo", { method: "POST", auth: false }),
  register: (payload) => memberFetch("/auth/register", { method: "POST", body: payload, auth: false }),
  login: (payload) => memberFetch("/auth/login", { method: "POST", body: payload, auth: false }),
  me: () => memberFetch("/auth/me"),
  logout: () => memberFetch("/auth/logout", { method: "POST" }),

  overview: () => memberFetch("/member/overview"),
  practiceSessions: () => memberFetch("/member/practice-sessions"),
  /** `completedOn` (YYYY-MM-DD, member's calendar): "Add a missed sit" for today or the two days before. */
  logPracticeSession: (duration_minutes, sit_preset_id, via, completedOn) =>
    memberFetch("/member/practice-sessions", {
      method: "POST",
      body: { duration_minutes, sit_preset_id, ...(via ? { via } : {}), ...(completedOn ? { completed_on: completedOn } : {}) },
    }),
  journal: () => memberFetch("/member/journal"),
  addJournalEntry: (content) => memberFetch("/member/journal", { method: "POST", body: { content } }),
  updateJournalEntry: (id, content) => memberFetch(`/member/journal/${id}`, { method: "PUT", body: { content } }),
  deleteJournalEntry: (id) => memberFetch(`/member/journal/${id}`, { method: "DELETE" }),
  liveSessions: () => memberFetch("/member/live-sessions"),
  referral: () => memberFetch("/member/referral"),
  updateProfile: (payload) => memberFetch("/member/profile", { method: "PUT", body: payload }),
  updatePassword: (payload) => memberFetch("/member/password", { method: "PUT", body: payload }),
  contact: (payload) => memberFetch("/contact", { method: "POST", body: payload }),

  // An approved event: anyone sees it, members register
  event: (slug, token) => memberFetch(`/volunteer-events/${encodeURIComponent(slug)}${token ? `?r=${encodeURIComponent(token)}` : ""}`),
  registerForEvent: (slug, payload) => memberFetch(`/volunteer-events/${encodeURIComponent(slug)}/register`, { method: "POST", body: payload }),

  // Events this volunteer holds
  events: () => memberFetch("/member/events"),
  proposeEvent: (payload) => memberFetch("/member/events", { method: "POST", body: payload }),
  updateEvent: (id, payload) => memberFetch(`/member/events/${id}`, { method: "PUT", body: payload }),
  eventWhatsapp: (id, whatsapp_url, tell_everyone) => memberFetch(`/member/events/${id}/whatsapp`, { method: "PUT", body: { whatsapp_url, tell_everyone } }),
  cancelEvent: (id) => memberFetch(`/member/events/${id}/cancel`, { method: "POST" }),
  proposeCity: (payload) => memberFetch("/member/cities", { method: "POST", body: payload }),
  updateCity: (id, payload) => memberFetch(`/member/cities/${id}`, { method: "PUT", body: payload }),
  cityWhatsapp: (id, whatsapp_url) => memberFetch(`/member/cities/${id}/whatsapp`, { method: "PUT", body: { whatsapp_url } }),
  eventPeople: (id) => memberFetch(`/member/events/${id}/registrations`),

  // The 41-day detox journey
  detox: () => memberFetch("/member/detox"),
  startDetox: (payload) => memberFetch("/member/detox", { method: "POST", body: payload }),
  updateDetox: (payload) => memberFetch("/member/detox", { method: "PUT", body: payload }),
  saveDetoxDay: (day, payload) => memberFetch(`/member/detox/days/${day}`, { method: "PUT", body: payload }),
  detoxUnwell: () => memberFetch("/member/detox/unwell", { method: "POST" }),
  resumeDetox: () => memberFetch("/member/detox/resume", { method: "POST" }),
  addDetoxNote: (form) => memberFetch("/member/detox/notes", { method: "POST", body: form }),
  deleteDetoxNote: (id) => memberFetch(`/member/detox/notes/${id}`, { method: "DELETE" }),
  detoxPhoto: (id) => memberImage(`/member/detox/notes/${id}/photo`),
  deleteDetox: () => memberFetch("/member/detox", { method: "DELETE" }),

  // Kids Meditation Circle — the parent's own household
  kids: () => memberFetch("/member/kids"),
  saveKids: (payload) => memberFetch("/member/kids", { method: "POST", body: payload }),
  kidMedia: (kidId, media_consent) => memberFetch(`/member/kids/${kidId}/media`, { method: "PUT", body: { media_consent } }),
  withdrawKid: (kidId) => memberFetch(`/member/kids/${kidId}/withdraw`, { method: "POST" }),
  kidsConsent: (id) => memberFetch(`/member/kids/consents/${id}`),
};

export { API_ORIGIN };
