# Dhyana Mitra — handoff (Phase 1)

"Ask about meditation. Any language." A visitor speaks or types a question in Telugu, Tamil, Kannada, Hindi or
English (Telugu typed in English letters counts as Telugu) and gets a reel-style card made **only from Sir's own
talks**: the clip from the talk, captions that follow it, a short answer in the asker's language, read-aloud, and a
pass-it-on share link that remembers who sent it. Built in code first (Nov 2026) from `design/dhyana-mitra-demo.html`
(the approved demo; open it in a browser). Site green + gold, Cormorant Garamond + Manrope, Noto Sans for Indian scripts.

## Pages
| URL | What |
|---|---|
| `/mitra` | **Ask**: brand, "Reply in" chip (Auto · language / తెలుగు / Telugu (ABC) / தமிழ் / ಕನ್ನಡ / हिंदी / English), tagline, breathing leaf = tap and speak, "or type here", "Try one" chips (the team's approved questions, else built-in samples), footer "Dhyana Mitra answers only from Sir's talks. For anything urgent about your health, see a doctor first." · **Listening** (bars, what was heard, Done / Cancel) · **Breathe** ("Breathe with me while I find Sir's answer…") · **Feed** (deep green, one card per screen, swipe up for related teachings, end card "That's all on this 🙏"). |
| `/mitra/a/:code` | One answer card (the URL the ask screen moves to). |
| `/mitra/s/:token` | A passed-on teaching: the card plus a gold banner "**Raman Kumar** sent you this teaching · It reached you through 2 friends"; its Forward button reads **Pass it on**. |
| `/ask` | New dark card at the top: "Ask Dhyana Mitra first — Sir's own answer from his talks… Speak or type." |
| `/dashboard/share` | New card **Teachings you passed on**: "N shared · opened N times · passed on through N friends". |
| Admin → CMS → **Dhyana Mitra** | **Overview** (asked, answered %, approved / waiting, gaps, pass-it-on links + opens + longest chain, 👍/👎, talks searched, tokens; 14-day chart; most asked; recent gaps) · **Answers** (search, answered/gaps, status, language; row opens a drawer: clip start/end, question shown, summaries, category; **Approve** / Save edits / Hide) · **Talks** (every video: Searched switch, type, language, length, passages). |

## The card
Ribbon (category colour: Wisdom gold · Practice green · Experiences lilac · Health mint · Personal) + clip length ·
✕ · eyebrow "In his talk, Sir explains" · the question · **clip** (poster with "Watch Sir explain · 1:30 / starts at
32:04 · YouTube"; tap = plays inline from start to end; "Open on YouTube ↗") · "What Sir says (translated)" captions
with times, highlighted as the clip plays · **In short** (Telugu answers get an ABC ↔ తెలుగు లిపి switch) · 🌿 "Also
consult your doctor 🙏" on health · 🔊 Listen · 👍 · 👎 · 📤 Forward · "✓ Reviewed by the Golden Age team" or
"○ Not yet reviewed by the team".

## Share sheet ("Forward this teaching" / "Pass it on")
Dark preview card (question, 3-line answer, "Shared with love by {name} 🙏", the link, QR) · "Your name (shows on the
card, optional)" · "🔗 It goes as a link that opens this card with Sir's clip. If the team corrects the answer, every
copy updates." · **WhatsApp** (green) · **More…** (Instagram gradient: the phone's own share menu — Instagram, WhatsApp
Status, SMS, email) · **Copy link**.

## When there is no answer
- **Not in the talks**: "This one deserves a real person 🙏 — I couldn't find this in Sir's talks yet. Shall I send it to our team?" + WhatsApp number (visitors) + **Send to our team** → "Sent. Our team will reply 🙏 Ticket T-0024".
- **Off topic**: "That's outside Sir's talks 🙏".
- **Crisis**: "You matter. Please talk to someone now 🙏" + helplines Tele-MANAS 14416 (India) and 988 (USA) as tap-to-call + Send to our team (the desk ticket is urgent).
- **Resting** (daily cap) and **Give me a moment** (model busy): both offer Send to our team.

## Rules built in
- Answers come only from passages of the talks (transcripts + the team's Q&A sheet). Nothing else is used; otherwise "not in the talks".
- Only talks marked **Searched** are used — Sir's teachings. Members' experience videos, guided practices and events are kept out (title guess + `database/mitra/videos.json` + the Talks tab).
- Same question in the same language is served from the stored answer (no new model call). Daily model cap `MITRA_DAILY_CAP`.
- Health questions get the doctor line and never advice on medicines; crisis questions are never answered from a talk.
- Sharing is counted per link, never per person. Names on cards are only what the sharer typed.
- Voice: with `GOOGLE_SPEECH_KEY` the phone records plain WAV and the server transcribes / speaks (works on iPhone); without it, the phone's own dictation and voice are used.
