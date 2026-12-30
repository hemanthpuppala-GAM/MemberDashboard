<?php

/*
 * Dhyana Mitra — "ask Sir's talks" in your own language (/mitra).
 * Answers come only from passages of Dr. HariKrishna's talks (YouTube transcripts + the team's Q&A sheet),
 * never from the model's own knowledge. Phase 1: text/voice in, reel-style answer card out, pass-it-on sharing.
 */
return [
    'enabled' => (bool) env('MITRA_ENABLED', true),

    // Where the talks are stored for `php artisan mitra:ingest` (transcripts/*.json + qa.csv + videos.json overrides).
    'library_path' => env('MITRA_LIBRARY_PATH', database_path('mitra')),

    // claude = the Anthropic API (needs ANTHROPIC_API_KEY); fake = offline driver for tests and local previews.
    'llm' => env('MITRA_LLM', 'claude'),
    'model' => env('MITRA_MODEL', 'claude-opus-5-5'),            // composes the answer from the passages
    'understand_model' => env('MITRA_UNDERSTAND_MODEL', 'claude-haiku-5-5'), // language + search words
    'effort' => env('MITRA_EFFORT', 'medium'),
    // Automatic checker (mitra:check, every minute in the background): reads each new answer against its passages;
    // passes become "checked", misses are answered once more with more passages, wrong ones are hidden.
    'auto_check' => (bool) env('MITRA_AUTO_CHECK', true),
    // A one-to-three-word question the first step called off topic is still answered when it is nearly as close in
    // meaning as a full question and one of its words is in at least this many of Guruji's passages (Mitra::closeToTalks).
    'short_topic_passages' => (int) env('MITRA_SHORT_TOPIC_PASSAGES', 3),
    'check_model' => env('MITRA_CHECK_MODEL', 'claude-opus-5-5'),
    'check_effort' => env('MITRA_CHECK_EFFORT', 'low'),
    'check_batch' => (int) env('MITRA_CHECK_BATCH', 4),        // answers checked per run
    'retry_passages' => (int) env('MITRA_RETRY_PASSAGES', 12),  // passages for the second try

    // List prices (US$ per million tokens) for the spend line in Admin → Dhyana Mitra (Spend::summary), and the rupee
    // rate it is shown at. Update when Anthropic's prices or the exchange rate change.
    'prices' => [
        'answer' => ['in' => (float) env('MITRA_PRICE_ANSWER_IN', 4), 'out' => (float) env('MITRA_PRICE_ANSWER_OUT', 20)],             // Claude Opus 5.5
        'understand' => ['in' => (float) env('MITRA_PRICE_UNDERSTAND_IN', 0.10), 'out' => (float) env('MITRA_PRICE_UNDERSTAND_OUT', 0.50)], // Claude Haiku 5.5
    ],
    'usd_inr' => (float) env('MITRA_USD_INR', 88),
    'spend_timezone' => env('MITRA_SPEND_TIMEZONE', 'Asia/Kolkata'),

    // Spend guard: at most this many model-answered questions per day (cached repeats are free).
    'daily_cap' => (int) env('MITRA_DAILY_CAP', 400),
    // Passages shown to the model per question.
    'passages' => (int) env('MITRA_PASSAGES', 8),
    // Ranking preference (a nudge, not a wall: a clearly better passage elsewhere still wins). Guruji teaches mostly
    // in Telugu; edited videos before past live streams, which are rawer. Keys: "{language}.{format}" or "{language}".
    'preference' => [
        'te.video' => 1.5, 'te.short' => 1.5, 'te.stream' => 1.35, 'te' => 1.35,
        'kn.video' => 1.1, 'en.video' => 1.1,
    ],
    // Guided meditations rank lower than talks and Q&A, unless the asker wants one.
    'guided_weight' => 0.5,
    // The same as 'preference' for someone asking in Kannada: Kannada talks first, then Telugu.
    'preference_kn' => [
        'kn.video' => 1.5, 'kn.short' => 1.5, 'kn.stream' => 1.35, 'kn' => 1.35,
        'te.video' => 1.1, 'te.short' => 1.1,
    ],
    // Guruji's talks come before Master Sreedhar's, except on the mind and emotions (anxiety, stress, inner child…),
    // where Master Sreedhar leads: see Retriever::lead.
    'speaker_preference' => ['sir' => 1.0, 'sreedhar' => 0.85],
    // The second teacher's name, as answers write it. (Same names in frontend/src/mitra/copy.js.)
    'sreedhar' => ['en' => 'Master Sreedhar', 'te' => 'మాస్టర్ శ్రీధర్', 'ta' => 'மாஸ்டர் ஸ்ரீதர்', 'kn' => 'ಮಾಸ್ಟರ್ ಶ್ರೀಧರ್', 'hi' => 'मास्टर श्रीधर'],
    'index_dir' => env('MITRA_INDEX_DIR'),                        // meaning-search index (default storage/app/mitra)

    'languages' => ['en', 'te', 'ta', 'kn', 'hi'],
    'teacher' => env('MITRA_TEACHER', 'Dr. HariKrishna'),
    'channel' => env('MITRA_CHANNEL', 'https://www.youtube.com/@GoldenAgeGurus'),

    // Optional: Google Cloud Speech-to-Text + Text-to-Speech (one API key with both APIs enabled).
    // Without the key, voice in uses the phone's own dictation and reading aloud uses the phone's voice.
    'speech' => [
        'key' => env('GOOGLE_SPEECH_KEY'),
        'voices' => [
            'te' => env('MITRA_VOICE_TE', 'te-IN-Standard-A'),
            'ta' => env('MITRA_VOICE_TA', 'ta-IN-Standard-A'),
            'kn' => env('MITRA_VOICE_KN', 'kn-IN-Standard-A'),
            'hi' => env('MITRA_VOICE_HI', 'hi-IN-Standard-A'),
            'en' => env('MITRA_VOICE_EN', 'en-IN-Standard-A'),
        ],
    ],
];
