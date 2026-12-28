# Mobile app API: quick start

The phone app uses the same API and database as the website. Anything saved in the app shows on the website, and the other way round. No database copy or sync is needed.

**Base URL:** `https://goldenagewisdom.org/staging/backend/api/v1`

Keep this in one config value in the app. We will give you a permanent address before launch.

Send `Accept: application/json` on every request, and `Content-Type: application/json` when you send a body.

## 1. Sign in

1. In the app, sign in with Google's own SDK (Flutter `google_sign_in`, React Native Google Sign-In, Android Credential Manager, or Google Sign-In for iOS).
2. Set the **server client ID** (also called `serverClientId` or `webClientId`) to our website's client ID:
   `927688395054-3b3praeptn0muruff5v90hr5t6n121lk.apps.googleusercontent.com`
3. Google gives the app an **ID token**. Send it to us straight away:

```
POST /auth/google/app
{ "id_token": "<Google ID token>", "device": "Pixel 9" }
```

`device` is optional. The reply:

```json
{ "token": "12|abc...", "user": { "id": 1, "member_id": "...", "name": "...", "email": "...", "phone": null, "avatar_url": "..." } }
```

4. Keep `token` in secure storage (Keychain / Keystore), never in plain storage. Send it on every member request:
   `Authorization: Bearer <token>`

Someone who already uses the website gets the same account. A new person gets a new member account.

Before this works, the Android and iOS client IDs must exist in **our** Google Cloud project. Send us the Android package name with its SHA-1 fingerprints (debug, release and Play signing), and the iOS bundle ID.

## 2. Member data

All of these need the `Authorization` header. Also send `X-Timezone` (for example `America/Chicago`), so days and streaks are counted in the member's own time zone. Without it we use India time.

| What | Request | Body |
|---|---|---|
| Who is signed in | `GET /auth/me` | |
| Sign out | `POST /auth/logout` | |
| Home: streak, minutes, 41-day challenge | `GET /member/overview` | |
| Practice history (last 50) | `GET /member/practice-sessions` | |
| Save a practice | `POST /member/practice-sessions` | `duration_minutes` 1–180; optional `via` (`zoom`, `youtube`, `own`), `completed_on` (`YYYY-MM-DD`, up to 2 days back) |
| Journal list | `GET /member/journal` | |
| Add / edit a journal entry | `POST /member/journal`, `PUT /member/journal/{id}` | `content`, up to 5000 characters |
| Delete a journal entry | `DELETE /member/journal/{id}` | |
| Update profile | `PUT /member/profile` | `name`, `email`, optional `phone` |
| Scheduled live sessions | `GET /member/live-sessions` | |
| Referral | `GET /member/referral` | |
| Support tickets | `GET /member/tickets`, `GET /member/tickets/{id}` | |

No sign-in needed: `GET /events` (gatherings) and `GET /site-content/events` (daily sitting times).

## 3. Errors

| Code | Meaning | What the app should do |
|---|---|---|
| 401 | Token missing, expired or not accepted | Go to the sign-in screen |
| 403 | Not allowed | Show a message |
| 409 | Sign-in could not be completed for this account | Ask them to contact support |
| 422 | A field is wrong; see `errors` in the reply | Show it next to the field |
| 429 | Too many requests | Wait, then retry |
| 503 | Google or sign-in is not available | Offer "Try again" |

## 4. Please follow

- Use test accounts while building, not real members' data.
- Do not copy or store member data on another server.
- Never put a Google client **secret** or any database password in the app.
