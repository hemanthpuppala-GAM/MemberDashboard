/**
 * Dhyana Mitra copy — six variants: en, te (Telugu script), te_latn (Telugu in English letters), ta, kn, hi.
 * From design_handoff_dhyana_mitra (dhyana-mitra-demo.html). `{name}` / `{n}` / `{lang}` / `{ref}` are filled in.
 */
export const LANG_KEYS = ["auto", "te", "te_latn", "ta", "kn", "hi", "en"];

export const LANG_NAME = { en: "English", te: "తెలుగు", te_latn: "Telugu (ABC)", ta: "தமிழ்", kn: "ಕನ್ನಡ", hi: "हिंदी" };

/** Language names, each in the UI language it's shown in (for "Sir speaks in …"). */
export const SPOKEN = {
  te: { en: "Telugu", te: "తెలుగు", ta: "தெலுங்கு", kn: "ತೆಲುಗು", hi: "तेलुगु" },
  kn: { en: "Kannada", te: "కన్నడ", ta: "கன்னடம்", kn: "ಕನ್ನಡ", hi: "कन्नड़" },
  ta: { en: "Tamil", te: "తమిళం", ta: "தமிழ்", kn: "ತಮಿಳು", hi: "तमिल" },
  hi: { en: "Hindi", te: "హిందీ", ta: "இந்தி", kn: "ಹಿಂದಿ", hi: "हिंदी" },
  en: { en: "English", te: "ఇంగ్లీష్", ta: "ஆங்கிலம்", kn: "ಇಂಗ್ಲಿಷ್", hi: "अंग्रेज़ी" },
};

export const BCP = { te: "te-IN", te_latn: "te-IN", ta: "ta-IN", kn: "kn-IN", hi: "hi-IN", en: "en-IN" };

/** UI language key → the API's lang + script. */
export const toApiLang = (key) => (key === "te_latn" ? { lang: "te", script: "latin" } : { lang: key, script: "native" });
/** API lang + script → UI language key. */
export const fromApiLang = (lang, script) => (lang === "te" && script === "latin" ? "te_latn" : lang || "en");

export const CATEGORIES = {
  wisdom: { c: "var(--c-wisdom)", name: { en: "Wisdom", te: "జ్ఞానం", te_latn: "Jnanam", ta: "ஞானம்", kn: "ಜ್ಞಾನ", hi: "ज्ञान" } },
  practice: { c: "var(--c-practice)", name: { en: "Practice", te: "సాధన", te_latn: "Sadhana", ta: "பயிற்சி", kn: "ಸಾಧನೆ", hi: "साधना" } },
  experience: { c: "var(--c-exp)", name: { en: "Experiences", te: "అనుభవాలు", te_latn: "Anubhavalu", ta: "அனுபவங்கள்", kn: "ಅನುಭವಗಳು", hi: "अनुभव" } },
  health: { c: "var(--c-health)", name: { en: "Health", te: "ఆరోగ్యం", te_latn: "Arogyam", ta: "ஆரோக்கியம்", kn: "ಆರೋಗ್ಯ", hi: "स्वास्थ्य" } },
  personal: { c: "var(--c-wisdom)", name: { en: "Personal", te: "వ్యక్తిగతం", te_latn: "Vyaktigatam", ta: "தனிப்பட்டது", kn: "ವೈಯಕ್ತಿಕ", hi: "व्यक्तिगत" } },
};

export const UI = {
  replyIn: { en: "Reply in", te: "సమాధాన భాష", ta: "பதில் மொழி", kn: "ಉತ್ತರದ ಭಾಷೆ", hi: "उत्तर की भाषा" },
  auto: { en: "Auto", te: "ఆటో", ta: "தானாக", kn: "ಸ್ವಯಂ", hi: "स्वतः" },
  tagline: { en: "Ask about meditation. Any language.", te: "ధ్యానం గురించి అడగండి. ఏ భాషలోనైనా.", te_latn: "Dhyanam gurinchi adagandi. Ye bhashalonaina.", ta: "தியானம் பற்றிக் கேளுங்கள். எந்த மொழியிலும்.", kn: "ಧ್ಯಾನದ ಬಗ್ಗೆ ಕೇಳಿ. ಯಾವ ಭಾಷೆಯಲ್ಲಾದರೂ.", hi: "ध्यान के बारे में पूछिए। किसी भी भाषा में।" },
  sub: { en: "Answers come only from the talks of Sir and Master Sreedhar.", te: "సమాధానాలు సర్, మాస్టర్ శ్రీధర్ ప్రసంగాల నుంచే వస్తాయి.", te_latn: "Samadhanalu Sir, Master Sreedhar prasangala nunche vastayi.", ta: "பதில்கள் சார், மாஸ்டர் ஸ்ரீதர் உரைகளிலிருந்தே வருகின்றன.", kn: "ಉತ್ತರಗಳು ಸರ್, ಮಾಸ್ಟರ್ ಶ್ರೀಧರ್ ಪ್ರವಚನಗಳಿಂದಲೇ ಬರುತ್ತವೆ.", hi: "उत्तर केवल सर और मास्टर श्रीधर के प्रवचनों से आते हैं।" },
  tap: { en: "Tap and ask", te: "నొక్కి అడగండి", te_latn: "Nokki adagandi", ta: "தொட்டுக் கேளுங்கள்", kn: "ಒತ್ತಿ ಕೇಳಿ", hi: "दबाएँ और पूछें" },
  tapStop: { en: "Tap when done", te: "పూర్తయ్యాక నొక్కండి", te_latn: "Purtayyaka nokkandi", ta: "முடிந்ததும் தொடுங்கள்", kn: "ಮುಗಿದ ಮೇಲೆ ಒತ್ತಿ", hi: "हो जाए तो दबाएँ" },
  type: { en: "or type here", te: "లేదా ఇక్కడ టైప్ చేయండి", te_latn: "leda ikkada type cheyandi", ta: "அல்லது இங்கே எழுதுங்கள்", kn: "ಅಥವಾ ಇಲ್ಲಿ ಟೈಪ್ ಮಾಡಿ", hi: "या यहाँ लिखें" },
  ask: { en: "Ask", te: "అడగండి", te_latn: "Adagandi", ta: "கேட்க", kn: "ಕೇಳಿ", hi: "पूछें" },
  try: { en: "Try one:", te: "ఒకటి ప్రయత్నించండి:", te_latn: "Okati prayatninchandi:", ta: "ஒன்றை முயற்சிக்கவும்:", kn: "ಒಂದನ್ನು ಪ್ರಯತ್ನಿಸಿ:", hi: "एक आज़माएँ:" },
  listening: { en: "Listening…", te: "వింటున్నాను…", te_latn: "Vintunnanu…", ta: "கேட்கிறேன்…", kn: "ಕೇಳುತ್ತಿದ್ದೇನೆ…", hi: "सुन रहा हूँ…" },
  speakNow: { en: "Speak now. Tap Done when you finish.", te: "ఇప్పుడు మాట్లాడండి. అయ్యాక 'అయింది' నొక్కండి.", te_latn: "Ippudu matladandi. Ayyaka 'Ayindi' nokkandi.", ta: "இப்போது பேசுங்கள். முடிந்ததும் 'முடிந்தது' தொடுங்கள்.", kn: "ಈಗ ಮಾತನಾಡಿ. ಮುಗಿದ ಮೇಲೆ 'ಆಯಿತು' ಒತ್ತಿ.", hi: "अब बोलिए। हो जाए तो 'हो गया' दबाएँ।" },
  done: { en: "Done", te: "అయింది", te_latn: "Ayindi", ta: "முடிந்தது", kn: "ಆಯಿತು", hi: "हो गया" },
  cancel: { en: "Cancel", te: "రద్దు", te_latn: "Raddu", ta: "ரத்து", kn: "ರದ್ದು", hi: "रद्द" },
  youAsked: { en: "You asked", te: "మీరు అడిగింది", te_latn: "Meeru adigindi", ta: "நீங்கள் கேட்டது", kn: "ನೀವು ಕೇಳಿದ್ದು", hi: "आपने पूछा" },
  breathe: { en: "Breathe with me while I find Sir's answer…", te: "సర్ సమాధానం వెతుకుతున్నాను… నాతో పాటు శ్వాస తీసుకోండి", te_latn: "Sir samadhanam vetukutunnanu… nato patu shvasa teesukondi", ta: "சார் பதிலைத் தேடுகிறேன்… என்னுடன் சேர்ந்து சுவாசியுங்கள்", kn: "ಸರ್ ಉತ್ತರ ಹುಡುಕುತ್ತಿದ್ದೇನೆ… ನನ್ನೊಂದಿಗೆ ಉಸಿರಾಡಿ", hi: "सर का उत्तर ढूँढ रहा हूँ… मेरे साथ साँस लीजिए" },
  sirExplains: { en: "In his talk, Sir explains", te: "తన ప్రసంగంలో సర్ చెప్పినది", te_latn: "Tana prasanganlo Sir cheppinadi", ta: "தன் உரையில் சார் விளக்குவது", kn: "ತಮ್ಮ ಪ್ರವಚನದಲ್ಲಿ ಸರ್ ವಿವರಿಸಿದ್ದು", hi: "अपने प्रवचन में सर बताते हैं" },
  watch: { en: "Watch Sir explain", te: "సర్ వివరణ చూడండి", te_latn: "Sir vivarana chudandi", ta: "சார் விளக்கத்தைப் பாருங்கள்", kn: "ಸರ್ ವಿವರಣೆ ನೋಡಿ", hi: "सर की व्याख्या देखें" },
  startsAt: { en: "starts at", te: "ప్రారంభం", te_latn: "prarambham", ta: "தொடக்கம்", kn: "ಆರಂಭ", hi: "शुरू" },
  speakerSir: { en: "Guruji Dr. HariKrishna", te: "గురూజీ డా. హరికృష్ణ", te_latn: "Guruji Dr. HariKrishna", ta: "குருஜி டாக்டர் ஹரிகிருஷ்ணா", kn: "ಗುರೂಜಿ ಡಾ. ಹರಿಕೃಷ್ಣ", hi: "गुरुजी डॉ. हरिकृष्ण" },
  alsoIn: { en: "Also in Guruji’s talks:", te: "గురూజీ ఇంకో ప్రసంగంలో కూడా:", te_latn: "Guruji inko prasangam lo kuda:", ta: "குருஜியின் மற்றொரு உரையிலும்:", kn: "ಗುರೂಜಿಯವರ ಇನ್ನೊಂದು ಪ್ರವಚನದಲ್ಲೂ:", hi: "गुरुजी के एक और प्रवचन में भी:" },
  fullTalk: { en: "Watch the full talk on YouTube ↗", te: "పూర్తి ప్రసంగం యూట్యూబ్‌లో చూడండి ↗", te_latn: "Purti prasangam YouTube lo chudandi ↗", ta: "முழு உரையை யூடியூபில் பாருங்கள் ↗", kn: "ಪೂರ್ಣ ಪ್ರವಚನ ಯೂಟ್ಯೂಬ್‌ನಲ್ಲಿ ನೋಡಿ ↗", hi: "पूरा प्रवचन यूट्यूब पर देखें ↗" },
  subscribe: { en: "Subscribe to Sir's channel", te: "సర్ ఛానల్‌ను సబ్‌స్క్రైబ్ చేయండి", te_latn: "Sir channel nu subscribe cheyandi", ta: "சார் சேனலை சப்ஸ்கிரைப் செய்யுங்கள்", kn: "ಸರ್ ಚಾನೆಲ್ ಸಬ್‌ಸ್ಕ್ರೈಬ್ ಮಾಡಿ", hi: "सर का चैनल सब्सक्राइब करें" },
  subscribeShort: { en: "Subscribe", te: "సబ్‌స్క్రైబ్", te_latn: "Subscribe", ta: "சப்ஸ்கிரைப்", kn: "ಸಬ್‌ಸ್ಕ್ರೈಬ್", hi: "सब्सक्राइब" },
  subscribeSub: { en: "New talks reach you first.", te: "కొత్త ప్రసంగాలు మీకు ముందుగా చేరుతాయి.", te_latn: "Kotta prasangalu meeku munduga cherutayi.", ta: "புதிய உரைகள் முதலில் உங்களை அடையும்.", kn: "ಹೊಸ ಪ್ರವಚನಗಳು ಮೊದಲು ನಿಮಗೆ ತಲುಪುತ್ತವೆ.", hi: "नए प्रवचन सबसे पहले आप तक पहुँचें।" },
  pressPlay: { en: "Press ▶ on the video to play Sir's clip. Every play counts as a view for Sir's channel.", te: "సర్ క్లిప్ చూడటానికి వీడియోపై ▶ నొక్కండి. ప్రతి ప్లే సర్ ఛానల్‌కు ఒక వ్యూ.", te_latn: "Sir clip chudataniki video pai ▶ nokkandi. Prati play Sir channel ku oka view.", ta: "சார் கிளிப்பைப் பார்க்க வீடியோவில் ▶ அழுத்துங்கள். ஒவ்வொரு பிளேயும் சார் சேனலுக்கு ஒரு வியூ.", kn: "ಸರ್ ಕ್ಲಿಪ್ ನೋಡಲು ವೀಡಿಯೊದಲ್ಲಿ ▶ ಒತ್ತಿ. ಪ್ರತಿ ಪ್ಲೇ ಸರ್ ಚಾನೆಲ್‌ಗೆ ಒಂದು ವ್ಯೂ.", hi: "सर की क्लिप देखने के लिए वीडियो पर ▶ दबाएँ। हर प्ले सर के चैनल के लिए एक व्यू है।" },
  openYt: { en: "Open on YouTube ↗", te: "యూట్యూబ్‌లో తెరవండి ↗", te_latn: "YouTube lo teravandi ↗", ta: "யூடியூபில் திற ↗", kn: "ಯೂಟ್ಯೂಬ್‌ನಲ್ಲಿ ತೆರೆಯಿರಿ ↗", hi: "यूट्यूब पर खोलें ↗" },
  spokenIn: { en: "Sir speaks in", te: "సర్ మాట్లాడే భాష", te_latn: "Sir matlade bhasha", ta: "சார் பேசும் மொழி", kn: "ಸರ್ ಮಾತನಾಡುವ ಭಾಷೆ", hi: "सर की भाषा" },
  captions: { en: "What Sir says (translated)", te: "సర్ మాటలు (అనువాదం)", te_latn: "Sir matalu (anuvadam)", ta: "சார் சொல்வது (மொழிபெயர்ப்பு)", kn: "ಸರ್ ಮಾತುಗಳು (ಅನುವಾದ)", hi: "सर के शब्द (अनुवाद)" },
  inShort: { en: "In short", te: "సారాంశం", te_latn: "Saramsham", ta: "சுருக்கமாக", kn: "ಸಾರಾಂಶ", hi: "सार" },
  forward: { en: "Forward", te: "ఫార్వర్డ్", te_latn: "Forward", ta: "பகிர்", kn: "ಫಾರ್ವರ್ಡ್", hi: "फ़ॉरवर्ड" },
  askAgain: { en: "Ask again", te: "మళ్ళీ అడగండి", te_latn: "Malli adagandi", ta: "மீண்டும் கேளுங்கள்", kn: "ಮತ್ತೆ ಕೇಳಿ", hi: "फिर पूछें" },
  swipe: { en: "Swipe up for a related teaching", te: "సంబంధిత బోధన కోసం పైకి స్వైప్ చేయండి", te_latn: "Sambandhita bodhana kosam paiki swipe cheyandi", ta: "தொடர்புடைய போதனைக்கு மேலே ஸ்வைப் செய்யுங்கள்", kn: "ಸಂಬಂಧಿತ ಬೋಧನೆಗೆ ಮೇಲಕ್ಕೆ ಸ್ವೈಪ್ ಮಾಡಿ", hi: "संबंधित शिक्षा के लिए ऊपर स्वाइप करें" },
  endTitle: { en: "That's all on this 🙏", te: "ఈ విషయంపై ఇంతే 🙏", te_latn: "Ee vishayampai inthe 🙏", ta: "இதைப் பற்றி இவ்வளவே 🙏", kn: "ಈ ವಿಷಯದ ಬಗ್ಗೆ ಇಷ್ಟೇ 🙏", hi: "इस विषय पर बस इतना ही 🙏" },
  endSub: { en: "Ask another question?", te: "ఇంకో ప్రశ్న అడగాలా?", te_latn: "Inko prashna adagala?", ta: "இன்னொரு கேள்வி கேட்கலாமா?", kn: "ಇನ್ನೊಂದು ಪ್ರಶ್ನೆ ಕೇಳುತ್ತೀರಾ?", hi: "एक और प्रश्न पूछें?" },
  noMatchTitle: { en: "This one deserves a real person 🙏", te: "దీనికి మన టీమ్ సమాధానం ఇస్తే మంచిది 🙏", te_latn: "Deeniki mana team samadhanam iste manchidi 🙏", ta: "இதற்கு நம் குழு பதிலளிப்பது நல்லது 🙏", kn: "ಇದಕ್ಕೆ ನಮ್ಮ ತಂಡ ಉತ್ತರಿಸುವುದು ಒಳ್ಳೆಯದು 🙏", hi: "इसका उत्तर हमारी टीम दे तो बेहतर होगा 🙏" },
  noMatchSub: { en: "I couldn't find this in Sir's talks yet. Shall I send it to our team?", te: "ఇది సర్ ప్రసంగాల్లో ఇంకా దొరకలేదు. మన టీమ్‌కు పంపనా?", te_latn: "Idi Sir prasangallo inka dorakaledu. Mana team ku pampana?", ta: "இது சார் உரைகளில் இன்னும் கிடைக்கவில்லை. நம் குழுவிற்கு அனுப்பட்டுமா?", kn: "ಇದು ಸರ್ ಪ್ರವಚನಗಳಲ್ಲಿ ಇನ್ನೂ ಸಿಗಲಿಲ್ಲ. ನಮ್ಮ ತಂಡಕ್ಕೆ ಕಳುಹಿಸಲೇ?", hi: "यह अभी सर के प्रवचनों में नहीं मिला। क्या हमारी टीम को भेज दूँ?" },
  offTitle: { en: "That's outside Sir's talks 🙏", te: "ఇది సర్ ప్రసంగాల పరిధిలో లేదు 🙏", te_latn: "Idi Sir prasangala paridhilo ledu 🙏", ta: "இது சார் உரைகளுக்கு வெளியே 🙏", kn: "ಇದು ಸರ್ ಪ್ರವಚನಗಳ ಹೊರಗಿದೆ 🙏", hi: "यह सर के प्रवचनों से बाहर है 🙏" },
  offSub: { en: "Dhyana Mitra answers only about meditation, wisdom and the life questions Sir has spoken on. Ask another question, or send this one to our team.", te: "ధ్యాన మిత్ర ధ్యానం, జ్ఞానం, సర్ మాట్లాడిన జీవిత ప్రశ్నల గురించే సమాధానం ఇస్తుంది. ఇంకో ప్రశ్న అడగండి, లేదా దీన్ని మన టీమ్‌కు పంపండి.", te_latn: "Dhyana Mitra dhyanam, jnanam, Sir matladina jeevita prashnala gurinche samadhanam istundi. Inko prashna adagandi, leda deenni mana team ku pampandi.", ta: "தியான மித்ரா தியானம், ஞானம், சார் பேசிய வாழ்க்கைக் கேள்விகள் பற்றியே பதிலளிக்கும். வேறு கேள்வி கேளுங்கள், அல்லது இதை நம் குழுவிற்கு அனுப்புங்கள்.", kn: "ಧ್ಯಾನ ಮಿತ್ರ ಧ್ಯಾನ, ಜ್ಞಾನ ಮತ್ತು ಸರ್ ಮಾತನಾಡಿದ ಜೀವನ ಪ್ರಶ್ನೆಗಳ ಬಗ್ಗೆ ಮಾತ್ರ ಉತ್ತರಿಸುತ್ತದೆ. ಬೇರೆ ಪ್ರಶ್ನೆ ಕೇಳಿ, ಅಥವಾ ಇದನ್ನು ನಮ್ಮ ತಂಡಕ್ಕೆ ಕಳುಹಿಸಿ.", hi: "ध्यान मित्र केवल ध्यान, ज्ञान और जीवन के उन प्रश्नों पर उत्तर देता है जिन पर सर बोले हैं। दूसरा प्रश्न पूछें, या इसे हमारी टीम को भेजें।" },
  crisisTitle: { en: "You matter. Please talk to someone now 🙏", te: "మీరు మాకు ముఖ్యం. దయచేసి ఇప్పుడే ఎవరితోనైనా మాట్లాడండి 🙏", te_latn: "Meeru maaku mukhyam. Dayachesi ippude evaritonaina matladandi 🙏", ta: "நீங்கள் எங்களுக்கு முக்கியம். தயவுசெய்து இப்போதே யாரிடமாவது பேசுங்கள் 🙏", kn: "ನೀವು ನಮಗೆ ಮುಖ್ಯ. ದಯವಿಟ್ಟು ಈಗಲೇ ಯಾರೊಂದಿಗಾದರೂ ಮಾತನಾಡಿ 🙏", hi: "आप हमारे लिए महत्वपूर्ण हैं। कृपया अभी किसी से बात करें 🙏" },
  crisisSub: { en: "A talk can't hold this. Send this to our team and someone will call you back soon.", te: "దీనికి ప్రసంగం ఒక్కటే సరిపోదు. దీన్ని మన టీమ్‌కు పంపండి, త్వరలోనే ఎవరైనా మీకు కాల్ చేస్తారు.", te_latn: "Deeniki prasangam okkate saripodu. Deenni mana team ku pampandi, tvaralone evaraina meeku call chestaru.", ta: "இதற்கு ஒரு உரை மட்டும் போதாது. இதை நம் குழுவிற்கு அனுப்புங்கள், விரைவில் ஒருவர் உங்களை அழைப்பார்.", kn: "ಇದಕ್ಕೆ ಪ್ರವಚನ ಮಾತ್ರ ಸಾಲದು. ಇದನ್ನು ನಮ್ಮ ತಂಡಕ್ಕೆ ಕಳುಹಿಸಿ, ಬೇಗನೆ ಯಾರಾದರೂ ನಿಮಗೆ ಕರೆ ಮಾಡುತ್ತಾರೆ.", hi: "इसके लिए केवल प्रवचन काफ़ी नहीं है। इसे हमारी टीम को भेजिए, जल्द ही कोई आपको फ़ोन करेगा।" },
  restTitle: { en: "Dhyana Mitra is resting for now 🙏", te: "ధ్యాన మిత్ర ప్రస్తుతం విశ్రాంతి తీసుకుంటోంది 🙏", te_latn: "Dhyana Mitra prastutam vishranti teesukuntondi 🙏", ta: "தியான மித்ரா இப்போது ஓய்வில் இருக்கிறது 🙏", kn: "ಧ್ಯಾನ ಮಿತ್ರ ಸದ್ಯ ವಿಶ್ರಾಂತಿಯಲ್ಲಿದೆ 🙏", hi: "ध्यान मित्र अभी विश्राम कर रहा है 🙏" },
  restSub: { en: "I can't write new answers right now. Please try again later, or send your question to our team.", te: "ఇప్పుడు కొత్త సమాధానాలు రాయలేను. కొంతసేపటి తర్వాత మళ్ళీ ప్రయత్నించండి, లేదా మీ ప్రశ్నను మన టీమ్‌కు పంపండి.", te_latn: "Ippudu kotta samadhanalu rayalenu. Kontasepati tarvata malli prayatninchandi, leda mee prashnanu mana team ku pampandi.", ta: "இப்போது புதிய பதில்கள் எழுத முடியாது. சிறிது நேரம் கழித்து மீண்டும் முயற்சிக்கவும், அல்லது கேள்வியை நம் குழுவிற்கு அனுப்புங்கள்.", kn: "ಈಗ ಹೊಸ ಉತ್ತರಗಳನ್ನು ಬರೆಯಲಾಗುವುದಿಲ್ಲ. ಸ್ವಲ್ಪ ಸಮಯದ ನಂತರ ಮತ್ತೆ ಪ್ರಯತ್ನಿಸಿ, ಅಥವಾ ಪ್ರಶ್ನೆಯನ್ನು ನಮ್ಮ ತಂಡಕ್ಕೆ ಕಳುಹಿಸಿ.", hi: "अभी नए उत्तर नहीं लिख सकता। थोड़ी देर बाद फिर कोशिश करें, या प्रश्न हमारी टीम को भेजें।" },
  mayHelp: { en: "Meanwhile, this part of Sir's talk may help", te: "ఈలోగా, సర్ ప్రసంగంలోని ఈ భాగం సహాయపడవచ్చు", te_latn: "Eeloga, Sir prasangamloni ee bhagam sahayapadavachu", ta: "இதற்கிடையில், சாரின் உரையின் இந்தப் பகுதி உதவலாம்", kn: "ಅಷ್ಟರಲ್ಲಿ, ಸರ್ ಪ್ರವಚನದ ಈ ಭಾಗ ಸಹಾಯ ಮಾಡಬಹುದು", hi: "तब तक, सर के प्रवचन का यह भाग मदद कर सकता है" },
  mayHelpNote: { en: "Found by meaning, not checked by a person. Sir's own words are in the clip.", te: "అర్థం ఆధారంగా కనుగొన్నది, ఎవరూ తనిఖీ చేయలేదు. సర్ మాటలు ఈ క్లిప్‌లో ఉన్నాయి.", te_latn: "Artham adharanga kanugonnadi, evaru tanikhi cheyaledu. Sir matalu ee clip lo unnayi.", ta: "பொருளின் அடிப்படையில் கண்டது, யாரும் சரிபார்க்கவில்லை. சாரின் சொற்கள் இந்தக் கிளிப்பில் உள்ளன.", kn: "ಅರ್ಥದ ಆಧಾರದಲ್ಲಿ ಕಂಡುಕೊಂಡದ್ದು, ಯಾರೂ ಪರಿಶೀಲಿಸಿಲ್ಲ. ಸರ್ ಅವರ ಮಾತುಗಳು ಈ ಕ್ಲಿಪ್‌ನಲ್ಲಿವೆ.", hi: "अर्थ के आधार पर मिला, किसी व्यक्ति ने जाँचा नहीं। सर के अपने शब्द इस क्लिप में हैं।" },
  capTitle: { en: "Dhyana Mitra is resting today 🙏", te: "ధ్యాన మిత్ర ఈరోజు విశ్రాంతి తీసుకుంటోంది 🙏", te_latn: "Dhyana Mitra eeroju vishranti teesukuntondi 🙏", ta: "தியான மித்ரா இன்று ஓய்வில் 🙏", kn: "ಧ್ಯಾನ ಮಿತ್ರ ಇಂದು ವಿಶ್ರಾಂತಿಯಲ್ಲಿದೆ 🙏", hi: "ध्यान मित्र आज विश्राम में है 🙏" },
  capSub: { en: "It answered a lot today. Please try tomorrow, or send your question to our team now.", te: "ఈరోజు చాలా సమాధానాలు ఇచ్చింది. రేపు ప్రయత్నించండి, లేదా ఇప్పుడే మీ ప్రశ్నను మన టీమ్‌కు పంపండి.", te_latn: "Eeroju chala samadhanalu ichchindi. Repu prayatninchandi, leda ippude mee prashnanu mana team ku pampandi.", ta: "இன்று நிறைய பதில்கள் சொல்லிவிட்டது. நாளை முயற்சிக்கவும், அல்லது இப்போதே கேள்வியை நம் குழுவிற்கு அனுப்புங்கள்.", kn: "ಇಂದು ಬಹಳ ಉತ್ತರಗಳನ್ನು ನೀಡಿದೆ. ನಾಳೆ ಪ್ರಯತ್ನಿಸಿ, ಅಥವಾ ಈಗಲೇ ಪ್ರಶ್ನೆಯನ್ನು ನಮ್ಮ ತಂಡಕ್ಕೆ ಕಳುಹಿಸಿ.", hi: "आज बहुत से उत्तर दे दिए हैं। कल कोशिश करें, या अभी अपना प्रश्न हमारी टीम को भेजें।" },
  busyTitle: { en: "Give me a moment 🙏", te: "ఒక్క క్షణం 🙏", te_latn: "Okka kshanam 🙏", ta: "ஒரு நிமிடம் 🙏", kn: "ಒಂದು ಕ್ಷಣ 🙏", hi: "एक क्षण 🙏" },
  busySub: { en: "I couldn't think just now. Please try again in a minute, or send your question to our team.", te: "ఇప్పుడు సమాధానం ఇవ్వలేకపోయాను. ఒక నిమిషం తర్వాత మళ్ళీ ప్రయత్నించండి, లేదా మీ ప్రశ్నను మన టీమ్‌కు పంపండి.", te_latn: "Ippudu samadhanam ivvalekapoyanu. Oka nimisham tarvata malli prayatninchandi, leda mee prashnanu mana team ku pampandi.", ta: "இப்போது பதிலளிக்க முடியவில்லை. ஒரு நிமிடம் கழித்து மீண்டும் முயற்சிக்கவும், அல்லது கேள்வியை நம் குழுவிற்கு அனுப்புங்கள்.", kn: "ಈಗ ಉತ್ತರಿಸಲು ಆಗಲಿಲ್ಲ. ಒಂದು ನಿಮಿಷದ ನಂತರ ಮತ್ತೆ ಪ್ರಯತ್ನಿಸಿ, ಅಥವಾ ಪ್ರಶ್ನೆಯನ್ನು ನಮ್ಮ ತಂಡಕ್ಕೆ ಕಳುಹಿಸಿ.", hi: "अभी उत्तर नहीं दे पाया। एक मिनट बाद फिर कोशिश करें, या प्रश्न हमारी टीम को भेजें।" },
  sendTeam: { en: "Send to our team", te: "టీమ్‌కు పంపండి", te_latn: "Team ku pampandi", ta: "குழுவிற்கு அனுப்பு", kn: "ತಂಡಕ್ಕೆ ಕಳುಹಿಸಿ", hi: "टीम को भेजें" },
  yourPhone: { en: "Your WhatsApp number, so we can reply", te: "మీ వాట్సాప్ నంబర్, సమాధానం ఇవ్వడానికి", te_latn: "Mee WhatsApp number, samadhanam ivvadaniki", ta: "உங்கள் வாட்ஸ்அப் எண், பதில் சொல்ல", kn: "ನಿಮ್ಮ ವಾಟ್ಸಾಪ್ ನಂಬರ್, ಉತ್ತರಿಸಲು", hi: "आपका व्हाट्सऐप नंबर, ताकि हम उत्तर दे सकें" },
  phoneMissing: { en: "Please add your WhatsApp number so our team can reply.", te: "మన టీమ్ సమాధానం ఇవ్వడానికి మీ వాట్సాప్ నంబర్ ఇవ్వండి.", te_latn: "Mana team samadhanam ivvadaniki mee WhatsApp number ivvandi.", ta: "நம் குழு பதில் சொல்ல உங்கள் வாட்ஸ்அப் எண்ணைக் கொடுங்கள்.", kn: "ನಮ್ಮ ತಂಡ ಉತ್ತರಿಸಲು ನಿಮ್ಮ ವಾಟ್ಸಾಪ್ ನಂಬರ್ ಕೊಡಿ.", hi: "हमारी टीम उत्तर दे सके, इसलिए अपना व्हाट्सऐप नंबर दें।" },
  sent: { en: "Sent. Our team will reply 🙏 Ticket {ref}", te: "పంపాం. మన టీమ్ సమాధానం ఇస్తుంది 🙏 టికెట్ {ref}", te_latn: "Pampam. Mana team samadhanam istundi 🙏 Ticket {ref}", ta: "அனுப்பப்பட்டது. நம் குழு பதிலளிக்கும் 🙏 டிக்கெட் {ref}", kn: "ಕಳುಹಿಸಲಾಗಿದೆ. ನಮ್ಮ ತಂಡ ಉತ್ತರಿಸುತ್ತದೆ 🙏 ಟಿಕೆಟ್ {ref}", hi: "भेज दिया। हमारी टीम उत्तर देगी 🙏 टिकट {ref}" },
  sendFailed: { en: "Could not send. Please try again, or message us on WhatsApp.", te: "పంపలేకపోయాం. మళ్ళీ ప్రయత్నించండి, లేదా వాట్సాప్‌లో మెసేజ్ చేయండి.", te_latn: "Pampalekapoyam. Malli prayatninchandi, leda WhatsApp lo message cheyandi.", ta: "அனுப்ப முடியவில்லை. மீண்டும் முயற்சிக்கவும், அல்லது வாட்ஸ்அப்பில் எழுதுங்கள்.", kn: "ಕಳುಹಿಸಲಾಗಲಿಲ್ಲ. ಮತ್ತೆ ಪ್ರಯತ್ನಿಸಿ, ಅಥವಾ ವಾಟ್ಸಾಪ್‌ನಲ್ಲಿ ಸಂದೇಶ ಕಳುಹಿಸಿ.", hi: "भेज नहीं पाए। फिर कोशिश करें, या व्हाट्सऐप पर संदेश भेजें।" },
  thanks: { en: "Thank you 🙏 This helps Dhyana Mitra learn.", te: "ధన్యవాదాలు 🙏 ఇది ధ్యాన మిత్ర నేర్చుకోవడానికి సహాయపడుతుంది.", te_latn: "Dhanyavadalu 🙏 Idi Dhyana Mitra nerchukovadaniki sahayapadutundi.", ta: "நன்றி 🙏 இது தியான மித்ரா கற்க உதவும்.", kn: "ಧನ್ಯವಾದಗಳು 🙏 ಇದು ಧ್ಯಾನ ಮಿತ್ರ ಕಲಿಯಲು ಸಹಾಯ ಮಾಡುತ್ತದೆ.", hi: "धन्यवाद 🙏 इससे ध्यान मित्र सीखता है।" },
  reviewed: { en: "Reviewed by the Golden Age team", te: "గోల్డెన్ ఏజ్ టీమ్ సమీక్షించింది", te_latn: "Golden Age team sameekshinchindi", ta: "கோல்டன் ஏஜ் குழு சரிபார்த்தது", kn: "ಗೋಲ್ಡನ್ ಏಜ್ ತಂಡ ಪರಿಶೀಲಿಸಿದೆ", hi: "गोल्डन एज टीम द्वारा जाँचा गया" },
  notReviewed: { en: "Not yet reviewed by the team", te: "టీమ్ ఇంకా సమీక్షించలేదు", te_latn: "Team inka sameekshinchaledu", ta: "குழு இன்னும் சரிபார்க்கவில்லை", kn: "ತಂಡ ಇನ್ನೂ ಪರಿಶೀಲಿಸಿಲ್ಲ", hi: "टीम ने अभी जाँचा नहीं" },
  doc: { en: "Also consult your doctor 🙏", te: "డాక్టర్‌ను కూడా సంప్రదించండి 🙏", te_latn: "Doctor nu kuda sampradinchandi 🙏", ta: "மருத்துவரையும் அணுகுங்கள் 🙏", kn: "ವೈದ್ಯರನ್ನೂ ಸಂಪರ್ಕಿಸಿ 🙏", hi: "डॉक्टर से भी सलाह लें 🙏" },
  partialNote: { en: "Guruji speaks about this in general, not about exactly what you asked.", te: "గురూజీ దీని గురించి సాధారణంగా చెప్పారు, మీరు అడిగిన విషయం గురించి ప్రత్యేకంగా కాదు.", te_latn: "Guruji deeni gurinchi saadharanamga cheppaaru, meeru adigina vishayam gurinchi pratyekamga kaadu.", ta: "குருஜி இதைப் பற்றி பொதுவாகச் சொல்கிறார், நீங்கள் கேட்ட குறிப்பிட்ட விஷயம் பற்றி அல்ல.", kn: "ಗುರೂಜಿ ಇದರ ಬಗ್ಗೆ ಸಾಮಾನ್ಯವಾಗಿ ಹೇಳುತ್ತಾರೆ, ನೀವು ಕೇಳಿದ ನಿರ್ದಿಷ್ಟ ವಿಷಯದ ಬಗ್ಗೆ ಅಲ್ಲ.", hi: "गुरुजी इसके बारे में सामान्य रूप से बताते हैं, आपने जो खास बात पूछी, उसके बारे में नहीं।" },
  personalNote: { en: "For your own situation, our team is happy to talk 🙏", te: "మీ స్వంత పరిస్థితి గురించి మన టీమ్ సంతోషంగా మాట్లాడుతుంది 🙏", te_latn: "Mee swanta paristhiti gurinchi mana team santoshanga matladutundi 🙏", ta: "உங்கள் சொந்த நிலை பற்றி நம் குழு மகிழ்ச்சியுடன் பேசும் 🙏", kn: "ನಿಮ್ಮ ಸ್ವಂತ ಪರಿಸ್ಥಿತಿಯ ಬಗ್ಗೆ ಮಾತನಾಡಲು ನಮ್ಮ ತಂಡ ಸಿದ್ಧವಿದೆ 🙏", hi: "आपकी अपनी स्थिति के लिए हमारी टीम बात करने को तैयार है 🙏" },
  shareTitle: { en: "Forward this teaching", te: "ఈ బోధనను పంపండి", te_latn: "Ee bodhananu pampandi", ta: "இந்தப் போதனையைப் பகிருங்கள்", kn: "ಈ ಬೋಧನೆಯನ್ನು ಹಂಚಿ", hi: "यह शिक्षा आगे भेजें" },
  copyLink: { en: "Copy link", te: "లింక్ కాపీ", te_latn: "Link copy", ta: "இணைப்பை நகலெடு", kn: "ಲಿಂಕ್ ಕಾಪಿ", hi: "लिंक कॉपी करें" },
  copied: { en: "Copied ✓", te: "కాపీ అయింది ✓", te_latn: "Copy ayindi ✓", ta: "நகலெடுக்கப்பட்டது ✓", kn: "ಕಾಪಿ ಆಯಿತು ✓", hi: "कॉपी हो गया ✓" },
  storyBtn: { en: "Story image", te: "స్టోరీ చిత్రం", te_latn: "Story chitram", ta: "ஸ்டோரி படம்", kn: "ಸ್ಟೋರಿ ಚಿತ್ರ", hi: "स्टोरी चित्र" },
  storyMaking: { en: "Making the image…", te: "చిత్రం తయారవుతోంది…", te_latn: "Chitram tayaravutondi…", ta: "படம் தயாராகிறது…", kn: "ಚಿತ್ರ ತಯಾರಾಗುತ್ತಿದೆ…", hi: "चित्र बन रहा है…" },
  storySaved: { en: "Image saved. Post it on your WhatsApp Status or Instagram Story 🙏", te: "చిత్రం సేవ్ అయింది. మీ వాట్సాప్ స్టేటస్ లేదా ఇన్‌స్టాగ్రామ్ స్టోరీలో పెట్టండి 🙏", te_latn: "Chitram save ayindi. Mee WhatsApp Status leda Instagram Story lo pettandi 🙏", ta: "படம் சேமிக்கப்பட்டது. உங்கள் வாட்ஸ்அப் ஸ்டேட்டஸ் அல்லது இன்ஸ்டாகிராம் ஸ்டோரியில் பகிருங்கள் 🙏", kn: "ಚಿತ್ರ ಉಳಿಸಲಾಗಿದೆ. ನಿಮ್ಮ ವಾಟ್ಸಾಪ್ ಸ್ಟೇಟಸ್ ಅಥವಾ ಇನ್‌ಸ್ಟಾಗ್ರಾಮ್ ಸ್ಟೋರಿಯಲ್ಲಿ ಹಾಕಿ 🙏", hi: "चित्र सेव हो गया। इसे अपने व्हाट्सऐप स्टेटस या इंस्टाग्राम स्टोरी पर लगाएँ 🙏" },
  storyLabel: { en: "Guruji answers", te: "గురూజీ సమాధానం", te_latn: "Guruji samadhanam", ta: "குருஜியின் பதில்", kn: "ಗುರೂಜಿ ಉತ್ತರ", hi: "गुरुजी का उत्तर" },
  storyCredit: { en: "— Guruji Dr. HariKrishna, in his talk", te: "— గురూజీ డా. హరికృష్ణ, ప్రసంగంలో", te_latn: "— Guruji Dr. HariKrishna, prasangamlo", ta: "— குருஜி டாக்டர் ஹரிகிருஷ்ணா, உரையில்", kn: "— ಗುರೂಜಿ ಡಾ. ಹರಿಕೃಷ್ಣ, ಪ್ರವಚನದಲ್ಲಿ", hi: "— गुरुजी डॉ. हरिकृष्ण, प्रवचन में" },
  storyPlays: { en: "Plays on Guruji's YouTube channel", te: "గురూజీ యూట్యూబ్ ఛానల్‌లో ప్లే అవుతుంది", te_latn: "Guruji YouTube channel lo play avutundi", ta: "குருஜியின் யூடியூப் சேனலில் ஓடும்", kn: "ಗುರೂಜಿ ಯೂಟ್ಯೂಬ್ ಚಾನಲ್‌ನಲ್ಲಿ ಪ್ಲೇ ಆಗುತ್ತದೆ", hi: "गुरुजी के यूट्यूब चैनल पर चलेगा" },
  storyScan: { en: "Scan to watch Guruji", te: "స్కాన్ చేసి గురూజీని చూడండి", te_latn: "Scan chesi Guruji ni chudandi", ta: "ஸ்கேன் செய்து குருஜியைப் பாருங்கள்", kn: "ಸ್ಕ್ಯಾನ್ ಮಾಡಿ ಗುರೂಜಿಯನ್ನು ನೋಡಿ", hi: "स्कैन करके गुरुजी को देखें" },
  storyAsk: { en: "Ask your own question: {site}", te: "మీ ప్రశ్న అడగండి: {site}", te_latn: "Mee prashna adagandi: {site}", ta: "உங்கள் கேள்வியைக் கேளுங்கள்: {site}", kn: "ನಿಮ್ಮ ಪ್ರಶ್ನೆ ಕೇಳಿ: {site}", hi: "अपना प्रश्न पूछें: {site}" },
  storyShare: { en: "Share image", te: "చిత్రాన్ని పంపండి", te_latn: "Chitranni pampandi", ta: "படத்தைப் பகிருங்கள்", kn: "ಚಿತ್ರ ಹಂಚಿ", hi: "चित्र भेजें" },
  storySave: { en: "Save image", te: "చిత్రాన్ని సేవ్ చేయండి", te_latn: "Chitranni save cheyandi", ta: "படத்தைச் சேமிக்கவும்", kn: "ಚಿತ್ರ ಉಳಿಸಿ", hi: "चित्र सेव करें" },
  storyHold: { en: "Or press and hold the picture to save it to your photos.", te: "లేదా చిత్రాన్ని నొక్కి పట్టుకుని మీ ఫోటోల్లో సేవ్ చేయండి.", te_latn: "Leda chitranni nokki pattukuni mee photos lo save cheyandi.", ta: "அல்லது படத்தை அழுத்திப் பிடித்து உங்கள் புகைப்படங்களில் சேமிக்கவும்.", kn: "ಅಥವಾ ಚಿತ್ರವನ್ನು ಒತ್ತಿ ಹಿಡಿದು ನಿಮ್ಮ ಫೋಟೋಗಳಲ್ಲಿ ಉಳಿಸಿ.", hi: "या चित्र को दबाकर रखें और अपनी फ़ोटो में सेव करें।" },
  storyFailed: { en: "The image could not be made on this phone. Please use WhatsApp or Copy link.", te: "ఈ ఫోన్‌లో చిత్రం తయారు కాలేదు. దయచేసి వాట్సాప్ లేదా లింక్ కాపీ వాడండి.", te_latn: "Ee phone lo chitram tayaru kaledu. Dayachesi WhatsApp leda Copy link vadandi.", ta: "இந்த போனில் படம் உருவாகவில்லை. வாட்ஸ்அப் அல்லது லிங்க் நகல் பயன்படுத்துங்கள்.", kn: "ಈ ಫೋನ್‌ನಲ್ಲಿ ಚಿತ್ರ ತಯಾರಾಗಲಿಲ್ಲ. ದಯವಿಟ್ಟು ವಾಟ್ಸಾಪ್ ಅಥವಾ ಲಿಂಕ್ ಕಾಪಿ ಬಳಸಿ.", hi: "इस फ़ोन पर चित्र नहीं बन सका। कृपया व्हाट्सऐप या लिंक कॉपी का उपयोग करें।" },
  storyTip: { en: "Your link is copied: add it as the caption, or as a Link sticker on Instagram, so people can tap it.", te: "మీ లింక్ కాపీ అయింది: దాన్ని క్యాప్షన్‌గా లేదా ఇన్‌స్టాగ్రామ్‌లో లింక్ స్టిక్కర్‌గా పెట్టండి, అప్పుడు ఎవరైనా ట్యాప్ చేయవచ్చు.", te_latn: "Mee link copy ayindi: daanni caption ga leda Instagram lo Link sticker ga pettandi, appudu evaraina tap cheyavachu.", ta: "உங்கள் லிங்க் நகலெடுக்கப்பட்டது: அதை கேப்ஷனாக அல்லது இன்ஸ்டாகிராமில் லிங்க் ஸ்டிக்கராக சேர்க்கவும், அப்போது மற்றவர்கள் தட்டலாம்.", kn: "ನಿಮ್ಮ ಲಿಂಕ್ ಕಾಪಿ ಆಗಿದೆ: ಅದನ್ನು ಕ್ಯಾಪ್ಷನ್ ಆಗಿ ಅಥವಾ ಇನ್‌ಸ್ಟಾಗ್ರಾಮ್‌ನಲ್ಲಿ ಲಿಂಕ್ ಸ್ಟಿಕ್ಕರ್ ಆಗಿ ಹಾಕಿ, ಆಗ ಇತರರು ಟ್ಯಾಪ್ ಮಾಡಬಹುದು.", hi: "आपका लिंक कॉपी हो गया: इसे कैप्शन में या इंस्टाग्राम पर लिंक स्टिकर के रूप में जोड़ें, ताकि लोग टैप कर सकें।" },
  qrBtn: { en: "QR to ask", te: "అడగడానికి QR", te_latn: "Adagadaniki QR", ta: "கேட்க QR", kn: "ಕೇಳಲು QR", hi: "पूछने का QR" },
  qrTitle: { en: "Scan to ask Dhyana Mitra", te: "ధ్యాన మిత్రను అడగడానికి స్కాన్ చేయండి", te_latn: "Dhyana Mitra nu adagadaniki scan cheyandi", ta: "தியான மித்ராவிடம் கேட்க ஸ்கேன் செய்யுங்கள்", kn: "ಧ್ಯಾನ ಮಿತ್ರನನ್ನು ಕೇಳಲು ಸ್ಕ್ಯಾನ್ ಮಾಡಿ", hi: "ध्यान मित्र से पूछने के लिए स्कैन करें" },
  qrSub: { en: "Show this to anyone: they scan it with their phone camera and ask in their own language.", te: "దీన్ని ఎవరికైనా చూపించండి: వారు ఫోన్ కెమెరాతో స్కాన్ చేసి తమ భాషలో అడగవచ్చు.", te_latn: "Deenni evarikaina chupinchandi: varu phone camera tho scan chesi tama bhasha lo adagavachu.", ta: "இதை யாருக்கு வேண்டுமானாலும் காட்டுங்கள்: அவர்கள் போன் கேமராவால் ஸ்கேன் செய்து தங்கள் மொழியில் கேட்கலாம்.", kn: "ಇದನ್ನು ಯಾರಿಗಾದರೂ ತೋರಿಸಿ: ಅವರು ಫೋನ್ ಕ್ಯಾಮೆರಾದಿಂದ ಸ್ಕ್ಯಾನ್ ಮಾಡಿ ತಮ್ಮ ಭಾಷೆಯಲ್ಲಿ ಕೇಳಬಹುದು.", hi: "इसे किसी को भी दिखाएँ: वे फ़ोन कैमरे से स्कैन करके अपनी भाषा में पूछ सकते हैं।" },
  shareMore: { en: "More…", te: "మరిన్ని…", te_latn: "Marinni…", ta: "மேலும்…", kn: "ಇನ್ನಷ್ಟು…", hi: "और…" },
  shareMoreHint: { en: "Instagram, WhatsApp Status, SMS, email: your phone's own share menu.", te: "Instagram, WhatsApp Status, SMS, ఇమెయిల్: మీ ఫోన్ షేర్ మెనూ.", te_latn: "Instagram, WhatsApp Status, SMS, email: mee phone share menu.", ta: "Instagram, WhatsApp Status, SMS, மின்னஞ்சல்: உங்கள் ஃபோனின் பகிர்வு மெனு.", kn: "Instagram, WhatsApp Status, SMS, ಇಮೇಲ್: ನಿಮ್ಮ ಫೋನಿನ ಶೇರ್ ಮೆನು.", hi: "Instagram, WhatsApp Status, SMS, ईमेल: आपके फ़ोन का शेयर मेनू।" },
  igNote: { en: "Link copied. Open Instagram, start a Story or a DM, and paste it.", te: "లింక్ కాపీ అయింది. Instagram తెరిచి, Story లేదా DM లో పేస్ట్ చేయండి.", te_latn: "Link copy ayindi. Instagram terichi, Story leda DM lo paste cheyandi.", ta: "இணைப்பு நகலெடுக்கப்பட்டது. Instagram திறந்து Story அல்லது DM-இல் ஒட்டுங்கள்.", kn: "ಲಿಂಕ್ ಕಾಪಿ ಆಯಿತು. Instagram ತೆರೆದು Story ಅಥವಾ DM ನಲ್ಲಿ ಪೇಸ್ಟ್ ಮಾಡಿ.", hi: "लिंक कॉपी हो गया। Instagram खोलकर Story या DM में पेस्ट करें।" },
  modeLink: { en: "It goes as a link that opens this card with Sir's clip. If the team corrects the answer, every copy updates.", te: "ఇది లింక్‌గా వెళ్తుంది; సర్ క్లిప్‌తో ఈ కార్డు తెరుచుకుంటుంది. టీమ్ సరిదిద్దితే, ప్రతి కాపీ అప్‌డేట్ అవుతుంది.", te_latn: "Idi link ga veltundi; Sir clip to ee card teruchukuntundi. Team sarididdite, prati copy update avutundi.", ta: "இது இணைப்பாகச் செல்லும்; சார் கிளிப்புடன் இந்த அட்டை திறக்கும். குழு திருத்தினால், ஒவ்வொரு பிரதியும் புதுப்பிக்கப்படும்.", kn: "ಇದು ಲಿಂಕ್ ಆಗಿ ಹೋಗುತ್ತದೆ; ಸರ್ ಕ್ಲಿಪ್‌ನೊಂದಿಗೆ ಈ ಕಾರ್ಡ್ ತೆರೆಯುತ್ತದೆ. ತಂಡ ಸರಿಪಡಿಸಿದರೆ, ಪ್ರತಿ ಪ್ರತಿಯೂ ಅಪ್‌ಡೇಟ್ ಆಗುತ್ತದೆ.", hi: "यह लिंक के रूप में जाता है; सर की क्लिप के साथ यह कार्ड खुलता है। टीम सुधारे तो हर कॉपी अपडेट हो जाती है।" },
  close: { en: "Close", te: "మూసివేయండి", te_latn: "Musiveyandi", ta: "மூடு", kn: "ಮುಚ್ಚಿ", hi: "बंद करें" },
  script: { en: "తెలుగు లిపి", te: "ABC", te_latn: "తెలుగు లిపి" },
  creditHint: { en: "Sign in once to see how far your shares travel. Optional: sharing works without it.", te: "మీ షేర్లు ఎంత దూరం వెళ్ళాయో చూడాలంటే ఒక్కసారి సైన్ ఇన్ చేయండి. ఐచ్ఛికం: సైన్ ఇన్ లేకుండానే షేర్ చేయవచ్చు.", te_latn: "Mee sharelu entha dooram vellayo choodalante okkasari sign in cheyandi. Optional: sign in lekundaane share cheyavachu.", ta: "உங்கள் பகிர்வுகள் எவ்வளவு தூரம் செல்கின்றன என்று பார்க்க ஒருமுறை உள்நுழையுங்கள். விருப்பம்: உள்நுழையாமலும் பகிரலாம்.", kn: "ನಿಮ್ಮ ಶೇರ್‌ಗಳು ಎಷ್ಟು ದೂರ ಹೋಗಿವೆ ಎಂದು ನೋಡಲು ಒಮ್ಮೆ ಸೈನ್ ಇನ್ ಮಾಡಿ. ಐಚ್ಛಿಕ: ಸೈನ್ ಇನ್ ಇಲ್ಲದೆಯೂ ಶೇರ್ ಮಾಡಬಹುದು.", hi: "आपके शेयर कितनी दूर पहुँचे, यह देखने के लिए एक बार साइन इन करें। वैकल्पिक: बिना साइन इन के भी शेयर कर सकते हैं।" },
  creditLink: { en: "Sign in", te: "సైన్ ఇన్", te_latn: "Sign in", ta: "உள்நுழை", kn: "ಸೈನ್ ಇನ್", hi: "साइन इन" },
  yourName: { en: "Your name (shows on the card, optional)", te: "మీ పేరు (కార్డుపై కనిపిస్తుంది, ఐచ్ఛికం)", te_latn: "Mee peru (card pai kanipistundi, optional)", ta: "உங்கள் பெயர் (அட்டையில் தெரியும், விருப்பம்)", kn: "ನಿಮ್ಮ ಹೆಸರು (ಕಾರ್ಡ್‌ನಲ್ಲಿ ಕಾಣುತ್ತದೆ, ಐಚ್ಛಿಕ)", hi: "आपका नाम (कार्ड पर दिखेगा, वैकल्पिक)" },
  // The WhatsApp message (MitraPage shareText): bold question, Guruji's words as a quote, one link, the daily sits.
  waHear: { en: "Hear it in Guruji’s own words", te: "గురూజీ మాటల్లోనే వినండి", te_latn: "Guruji matallone vinandi", ta: "குருஜியின் சொந்த வார்த்தைகளில் கேளுங்கள்", kn: "ಗುರೂಜಿಯವರ ಮಾತಲ್ಲೇ ಕೇಳಿ", hi: "गुरुजी के अपने शब्दों में सुनें" },
  waMin: { en: "{n} min", te: "{n} ని.", te_latn: "{n} ni.", ta: "{n} நிமி.", kn: "{n} ನಿ.", hi: "{n} मिनट" },
  waDaily: { en: "Free daily meditation on Zoom, at your own time:", te: "రోజూ Zoom లో ఉచిత ధ్యానం, మీకు వీలైన సమయంలో:", te_latn: "Roju Zoom lo uchita dhyanam, meeku veelaina samayamlo:", ta: "தினமும் Zoom-இல் இலவச தியானம், உங்களுக்கு வசதியான நேரத்தில்:", kn: "ಪ್ರತಿದಿನ Zoom ನಲ್ಲಿ ಉಚಿತ ಧ್ಯಾನ, ನಿಮಗೆ ಅನುಕೂಲವಾದ ಸಮಯದಲ್ಲಿ:", hi: "रोज़ Zoom पर निःशुल्क ध्यान, आपके सुविधाजनक समय पर:" },
  waOrg: { en: "Golden Age Wisdom · a free, non-profit meditation service", te: "Golden Age Wisdom · ఉచిత ధ్యాన సేవా సంస్థ", te_latn: "Golden Age Wisdom · Uchita dhyana seva samstha", ta: "Golden Age Wisdom · இலவச தியான சேவை அமைப்பு", kn: "Golden Age Wisdom · ಉಚಿತ ಧ್ಯಾನ ಸೇವಾ ಸಂಸ್ಥೆ", hi: "Golden Age Wisdom · निःशुल्क ध्यान सेवा संस्था" },
  waSignoff: { en: "🙏 Sharing in case it helps you too — {name}", te: "🙏 మీకూ ఉపయోగపడుతుందని పంపుతున్నాను — {name}", te_latn: "🙏 Meeku upayogapadutundani pamputunnanu — {name}", ta: "🙏 உங்களுக்கும் உதவும் என்று பகிர்கிறேன் — {name}", kn: "🙏 ನಿಮಗೂ ಉಪಯೋಗವಾಗಲಿ ಎಂದು ಕಳುಹಿಸುತ್ತಿದ್ದೇನೆ — {name}", hi: "🙏 शायद आपके भी काम आए, इसलिए भेजा है — {name}" },
  sharedBy: { en: "Shared with love by {name} 🙏", te: "{name} ప్రేమతో పంపారు 🙏", te_latn: "{name} prematho pamparu 🙏", ta: "{name} அன்புடன் பகிர்ந்தார் 🙏", kn: "{name} ಪ್ರೀತಿಯಿಂದ ಹಂಚಿದರು 🙏", hi: "{name} ने प्रेम से भेजा 🙏" },
  viaTitle: { en: "{name} sent you this teaching", te: "{name} మీకు ఈ బోధన పంపారు", te_latn: "{name} meeku ee bodhana pamparu", ta: "{name} இந்தப் போதனையை உங்களுக்கு அனுப்பினார்", kn: "{name} ಈ ಬೋಧನೆಯನ್ನು ನಿಮಗೆ ಕಳುಹಿಸಿದರು", hi: "{name} ने आपको यह शिक्षा भेजी" },
  viaAnon: { en: "A friend sent you this teaching", te: "ఒక మిత్రుడు మీకు ఈ బోధన పంపారు", te_latn: "Oka mitrudu meeku ee bodhana pamparu", ta: "ஒரு நண்பர் இந்தப் போதனையை அனுப்பினார்", kn: "ಒಬ್ಬ ಸ್ನೇಹಿತರು ಈ ಬೋಧನೆಯನ್ನು ಕಳುಹಿಸಿದರು", hi: "एक मित्र ने आपको यह शिक्षा भेजी" },
  viaHops: { en: "It reached you through {n} friends", te: "ఇది {n} మంది మిత్రుల ద్వారా మీకు చేరింది", te_latn: "Idi {n} mandi mitrula dwara meeku cherindi", ta: "இது {n} நண்பர்கள் வழியாக உங்களை அடைந்தது", kn: "ಇದು {n} ಸ್ನೇಹಿತರ ಮೂಲಕ ನಿಮಗೆ ತಲುಪಿತು", hi: "यह {n} दोस्तों से होकर आप तक पहुँची" },
  whatsWrong: { en: "What's wrong?", te: "ఏమి సరిగా లేదు?", te_latn: "Emi sariga ledu?", ta: "என்ன தவறு?", kn: "ಏನು ಸರಿಯಿಲ್ಲ?", hi: "क्या ठीक नहीं है?" },
  rWrong: { en: "❌ Wrong answer", te: "❌ తప్పు సమాధానం", te_latn: "❌ Tappu samadhanam", ta: "❌ தவறான பதில்", kn: "❌ ತಪ್ಪು ಉತ್ತರ", hi: "❌ गलत उत्तर" },
  rMissed: { en: "🎯 Missed Sir's point", te: "🎯 సర్ చెప్పిన ముఖ్య విషయం రాలేదు", te_latn: "🎯 Sir cheppina mukhya vishayam raledu", ta: "🎯 சாரின் முக்கியக் கருத்து இல்லை", kn: "🎯 ಸರ್ ಅವರ ಮುಖ್ಯ ಮಾತು ಬಂದಿಲ್ಲ", hi: "🎯 सर की मुख्य बात छूट गई" },
  rClip: { en: "⏱️ Clip starts in the wrong place", te: "⏱️ క్లిప్ తప్పు చోట మొదలవుతోంది", te_latn: "⏱️ Clip tappu chota modalavutondi", ta: "⏱️ கிளிப் தவறான இடத்தில் தொடங்குகிறது", kn: "⏱️ ಕ್ಲಿಪ್ ತಪ್ಪು ಜಾಗದಲ್ಲಿ ಶುರುವಾಗುತ್ತದೆ", hi: "⏱️ क्लिप गलत जगह से शुरू होती है" },
  rOther: { en: "✏️ Something else", te: "✏️ ఇంకేదైనా", te_latn: "✏️ Inkedaina", ta: "✏️ வேறு ஏதாவது", kn: "✏️ ಬೇರೆ ಏನಾದರೂ", hi: "✏️ कुछ और" },
  reportNote: { en: "Tell us more (optional)", te: "ఇంకా చెప్పండి (ఐచ్ఛికం)", te_latn: "Inka cheppandi (optional)", ta: "மேலும் சொல்லுங்கள் (விருப்பம்)", kn: "ಇನ್ನಷ್ಟು ತಿಳಿಸಿ (ಐಚ್ಛಿಕ)", hi: "और बताइए (वैकल्पिक)" },
  reportSend: { en: "Send to our team", te: "మన టీమ్‌కు పంపండి", te_latn: "Mana team ku pampandi", ta: "நம் குழுவிற்கு அனுப்புங்கள்", kn: "ನಮ್ಮ ತಂಡಕ್ಕೆ ಕಳುಹಿಸಿ", hi: "हमारी टीम को भेजें" },
  reported: { en: "Thank you 🙏 Our team will look at this answer.", te: "ధన్యవాదాలు 🙏 మన టీమ్ ఈ సమాధానాన్ని చూస్తుంది.", te_latn: "Dhanyavadalu 🙏 Mana team ee samadhananni chustundi.", ta: "நன்றி 🙏 நம் குழு இந்தப் பதிலைப் பார்க்கும்.", kn: "ಧನ್ಯವಾದಗಳು 🙏 ನಮ್ಮ ತಂಡ ಈ ಉತ್ತರವನ್ನು ನೋಡುತ್ತದೆ.", hi: "धन्यवाद 🙏 हमारी टीम यह उत्तर देखेगी।" },
  passOn: { en: "Pass it on", te: "ముందుకు పంపండి", te_latn: "Munduku pampandi", ta: "மேலும் பகிருங்கள்", kn: "ಮುಂದಕ್ಕೆ ಹಂಚಿ", hi: "आगे भेजें" },
  micHint: { en: "New here? Tap the leaf and speak. I'll type it for you.", te: "కొత్తవారా? ఆకును నొక్కి మాట్లాడండి. నేను టైప్ చేస్తాను.", te_latn: "Kottavara? Akunu nokki matladandi. Nenu type chestanu.", ta: "புதியவரா? இலையைத் தொட்டுப் பேசுங்கள். நான் தட்டச்சு செய்கிறேன்.", kn: "ಹೊಸವರೇ? ಎಲೆ ಒತ್ತಿ ಮಾತನಾಡಿ. ನಾನು ಟೈಪ್ ಮಾಡುತ್ತೇನೆ.", hi: "नए हैं? पत्ते को दबाकर बोलिए। मैं लिख दूँगा।" },
  noMic: { en: "Voice isn't available here. Please type your question, or use the 🎤 on your keyboard.", te: "ఇక్కడ వాయిస్ అందుబాటులో లేదు. మీ ప్రశ్న టైప్ చేయండి, లేదా కీబోర్డ్‌లోని 🎤 వాడండి.", te_latn: "Ikkada voice andubatulo ledu. Mee prashna type cheyandi, leda keyboard loni 🎤 vadandi.", ta: "இங்கே குரல் வசதி இல்லை. கேள்வியைத் தட்டச்சு செய்யுங்கள், அல்லது விசைப்பலகையின் 🎤 பயன்படுத்துங்கள்.", kn: "ಇಲ್ಲಿ ಧ್ವನಿ ಸೌಲಭ್ಯ ಇಲ್ಲ. ಪ್ರಶ್ನೆಯನ್ನು ಟೈಪ್ ಮಾಡಿ, ಅಥವಾ ಕೀಬೋರ್ಡ್‌ನ 🎤 ಬಳಸಿ.", hi: "यहाँ बोलकर पूछने की सुविधा नहीं है। अपना प्रश्न लिखें, या कीबोर्ड का 🎤 इस्तेमाल करें।" },
  micDenied: { en: "The microphone is blocked. Allow it next to the web address, or type your question.", te: "మైక్రోఫోన్ బ్లాక్ అయింది. వెబ్ అడ్రస్ పక్కన అనుమతించండి, లేదా టైప్ చేయండి.", te_latn: "Microphone block ayindi. Web address pakkana anumatinchandi, leda type cheyandi.", ta: "மைக்ரோஃபோன் தடுக்கப்பட்டது. முகவரிப் பட்டையில் அனுமதிக்கவும், அல்லது தட்டச்சு செய்யுங்கள்.", kn: "ಮೈಕ್ರೊಫೋನ್ ಬ್ಲಾಕ್ ಆಗಿದೆ. ವೆಬ್ ವಿಳಾಸದ ಪಕ್ಕ ಅನುಮತಿಸಿ, ಅಥವಾ ಟೈಪ್ ಮಾಡಿ.", hi: "माइक्रोफ़ोन ब्लॉक है। वेब पते के पास अनुमति दें, या लिखें।" },
  heardNothing: { en: "I didn't hear any words. Tap the leaf and try again, or type.", te: "మీ మాటలు వినిపించలేదు. ఆకును నొక్కి మళ్ళీ ప్రయత్నించండి, లేదా టైప్ చేయండి.", te_latn: "Mee matalu vinipinchaledu. Akunu nokki malli prayatninchandi, leda type cheyandi.", ta: "உங்கள் பேச்சு கேட்கவில்லை. இலையைத் தொட்டு மீண்டும் முயற்சிக்கவும், அல்லது தட்டச்சு செய்யுங்கள்.", kn: "ನಿಮ್ಮ ಮಾತು ಕೇಳಿಸಲಿಲ್ಲ. ಎಲೆ ಒತ್ತಿ ಮತ್ತೆ ಪ್ರಯತ್ನಿಸಿ, ಅಥವಾ ಟೈಪ್ ಮಾಡಿ.", hi: "आपकी आवाज़ सुनाई नहीं दी। पत्ता दबाकर फिर कोशिश करें, या लिखें।" },
  footer: { en: "Dhyana Mitra answers only from the talks of Sir and Master Sreedhar. For anything urgent about your health, see a doctor first.", te: "ధ్యాన మిత్ర సర్, మాస్టర్ శ్రీధర్ ప్రసంగాల నుంచే సమాధానం ఇస్తుంది. ఆరోగ్యం గురించి అత్యవసరమైతే ముందుగా డాక్టర్‌ను కలవండి.", te_latn: "Dhyana Mitra Sir, Master Sreedhar prasangala nunche samadhanam istundi. Arogyam gurinchi atyavasaramaite munduga doctor nu kalavandi.", ta: "தியான மித்ரா சார், மாஸ்டர் ஸ்ரீதர் உரைகளிலிருந்தே பதிலளிக்கும். உடல்நலம் பற்றி அவசரம் என்றால் முதலில் மருத்துவரைப் பாருங்கள்.", kn: "ಧ್ಯಾನ ಮಿತ್ರ ಸರ್, ಮಾಸ್ಟರ್ ಶ್ರೀಧರ್ ಪ್ರವಚನಗಳಿಂದಲೇ ಉತ್ತರಿಸುತ್ತದೆ. ಆರೋಗ್ಯದ ತುರ್ತು ಇದ್ದರೆ ಮೊದಲು ವೈದ್ಯರನ್ನು ಕಾಣಿರಿ.", hi: "ध्यान मित्र केवल सर और मास्टर श्रीधर के प्रवचनों से उत्तर देता है। स्वास्थ्य की कोई आपात स्थिति हो तो पहले डॉक्टर से मिलें।" },
  loading: { en: "Opening the teaching…", te: "బోధనను తెరుస్తున్నాను…", te_latn: "Bodhananu terustunnanu…", ta: "போதனையைத் திறக்கிறேன்…", kn: "ಬೋಧನೆ ತೆರೆಯುತ್ತಿದ್ದೇನೆ…", hi: "शिक्षा खोल रहा हूँ…" },
  gone: { en: "This link has expired or does not exist.", te: "ఈ లింక్ గడువు ముగిసింది, లేదా లింక్ సరైనది కాదు.", te_latn: "Ee link gaduvu mugisindi, leda link sarainadi kadu.", ta: "இந்த இணைப்பு இப்போது செயல்படவில்லை.", kn: "ಈ ಲಿಂಕ್‌ನ ಅವಧಿ ಮುಗಿದಿದೆ, ಅಥವಾ ಲಿಂಕ್ ಸರಿಯಿಲ್ಲ.", hi: "इस लिंक की अवधि समाप्त हो गई है, या यह लिंक सही नहीं है।" },
  samples: {
    en: ["Why do I fall asleep during meditation?", "When does fear leave?", "Why does my body feel hot and sweaty in meditation?"],
    te: ["ధ్యానంలో నిద్ర ఎందుకు వస్తుంది?", "భయం ఎప్పుడు పోతుంది?", "ధ్యానంలో శరీరం వేడెక్కడం, చెమట సాధారణమా?"],
    te_latn: ["Dhyanam lo nidra enduku vastundi?", "Bhayam eppudu potundi?", "Dhyanam lo chemata pattadam sadharanamena?"],
    ta: ["தியானத்தில் தூக்கம் ஏன் வருகிறது?", "பயம் எப்போது போகும்?", "தியானத்தில் உடல் சூடாவது சாதாரணமா?"],
    kn: ["ಧ್ಯಾನದಲ್ಲಿ ನಿದ್ರೆ ಯಾಕೆ ಬರುತ್ತದೆ?", "ಭಯ ಯಾವಾಗ ಹೋಗುತ್ತದೆ?", "ಧ್ಯಾನದಲ್ಲಿ ಬೆವರುವುದು ಸಾಮಾನ್ಯವೇ?"],
    hi: ["ध्यान में नींद क्यों आती है?", "डर कब जाता है?", "क्या ध्यान में पसीना आना सामान्य है?"],
  },
};

/**
 * Master Sreedhar, the second teacher (mind, emotions, anxiety). His name, once per language, and the labels that name
 * the speaker when the clip is his. Guruji's name never appears on his clips. (Same names: backend config/mitra.php.)
 */
export const SREEDHAR = { en: "Master Sreedhar", te: "మాస్టర్ శ్రీధర్", te_latn: "Master Sreedhar", ta: "மாஸ்டர் ஸ்ரீதர்", kn: "ಮಾಸ್ಟರ್ ಶ್ರೀಧರ್", hi: "मास्टर श्रीधर" };
const BY_SREEDHAR = {
  sirExplains: { en: "In his talk, {t} explains", te: "తన ప్రసంగంలో {t} చెప్పినది", te_latn: "Tana prasanganlo {t} cheppinadi", ta: "தன் உரையில் {t} விளக்குவது", kn: "ತಮ್ಮ ಪ್ರವಚನದಲ್ಲಿ {t} ವಿವರಿಸಿದ್ದು", hi: "अपने प्रवचन में {t} बताते हैं" },
  watch: { en: "Watch {t} explain", te: "{t} వివరణ చూడండి", te_latn: "{t} vivarana chudandi", ta: "{t} விளக்கத்தைப் பாருங்கள்", kn: "{t} ಅವರ ವಿವರಣೆ ನೋಡಿ", hi: "{t} की व्याख्या देखें" },
  spokenIn: { en: "{t} speaks in", te: "{t} మాట్లాడే భాష", te_latn: "{t} matlade bhasha", ta: "{t} பேசும் மொழி", kn: "{t} ಮಾತನಾಡುವ ಭಾಷೆ", hi: "{t} की भाषा" },
  captions: { en: "What {t} says (translated)", te: "{t} మాటలు (అనువాదం)", te_latn: "{t} matalu (anuvadam)", ta: "{t} சொல்வது (மொழிபெயர்ப்பு)", kn: "{t} ಮಾತುಗಳು (ಅನುವಾದ)", hi: "{t} के शब्द (अनुवाद)" },
  pressPlay: { en: "Press ▶ on the video to play the clip.", te: "క్లిప్ చూడటానికి వీడియోపై ▶ నొక్కండి.", te_latn: "Clip chudataniki video pai ▶ nokkandi.", ta: "கிளிப்பைப் பார்க்க வீடியோவில் ▶ அழுத்துங்கள்.", kn: "ಕ್ಲಿಪ್ ನೋಡಲು ವೀಡಿಯೊದಲ್ಲಿ ▶ ಒತ್ತಿ.", hi: "क्लिप देखने के लिए वीडियो पर ▶ दबाएँ।" },
  speakerSir: { en: "Guruji Dr. HariKrishna", te: "గురూజీ డా. హరికృష్ణ", te_latn: "Guruji Dr. HariKrishna", ta: "குருஜி டாக்டர் ஹரிகிருஷ்ணா", kn: "ಗುರೂಜಿ ಡಾ. ಹರಿಕೃಷ್ಣ", hi: "गुरुजी डॉ. हरिकृष्ण" },
  alsoIn: { en: "Also, {t} says:", te: "{t} ప్రసంగంలో కూడా:", te_latn: "{t} prasangam lo kuda:", ta: "{t} உரையிலும்:", kn: "{t} ಅವರ ಪ್ರವಚನದಲ್ಲೂ:", hi: "{t} के प्रवचन में भी:" },
  partialNote: { en: "{t} speaks about this in general, not about exactly what you asked.", te: "{t} దీని గురించి సాధారణంగా చెప్పారు, మీరు అడిగిన విషయం గురించి ప్రత్యేకంగా కాదు.", te_latn: "{t} deeni gurinchi saadharanamga cheppaaru, meeru adigina vishayam gurinchi pratyekamga kaadu.", ta: "{t} இதைப் பற்றி பொதுவாகச் சொல்கிறார், நீங்கள் கேட்ட குறிப்பிட்ட விஷயம் பற்றி அல்ல.", kn: "{t} ಇದರ ಬಗ್ಗೆ ಸಾಮಾನ್ಯವಾಗಿ ಹೇಳುತ್ತಾರೆ, ನೀವು ಕೇಳಿದ ನಿರ್ದಿಷ್ಟ ವಿಷಯದ ಬಗ್ಗೆ ಅಲ್ಲ.", hi: "{t} इसके बारे में सामान्य रूप से बताते हैं, आपने जो खास बात पूछी, उसके बारे में नहीं।" },
  storyLabel: { en: "{t} answers", te: "{t} సమాధానం", te_latn: "{t} samadhanam", ta: "{t} பதில்", kn: "{t} ಉತ್ತರ", hi: "{t} का उत्तर" },
  storyCredit: { en: "— {t}, in his talk", te: "— {t}, ప్రసంగంలో", te_latn: "— {t}, prasangamlo", ta: "— {t}, உரையில்", kn: "— {t}, ಪ್ರವಚನದಲ್ಲಿ", hi: "— {t}, प्रवचन में" },
  storyPlays: { en: "Plays on the Golden Age YouTube channel", te: "గోల్డెన్ ఏజ్ యూట్యూబ్ ఛానల్‌లో ప్లే అవుతుంది", te_latn: "Golden Age YouTube channel lo play avutundi", ta: "கோல்டன் ஏஜ் யூடியூப் சேனலில் ஓடும்", kn: "ಗೋಲ್ಡನ್ ಏಜ್ ಯೂಟ್ಯೂಬ್ ಚಾನಲ್‌ನಲ್ಲಿ ಪ್ಲೇ ಆಗುತ್ತದೆ", hi: "गोल्डन एज यूट्यूब चैनल पर चलेगा" },
  storyScan: { en: "Scan to watch {t}", te: "స్కాన్ చేసి {t} వీడియో చూడండి", te_latn: "Scan chesi {t} video chudandi", ta: "ஸ்கேன் செய்து {t} வீடியோவைப் பாருங்கள்", kn: "ಸ್ಕ್ಯಾನ್ ಮಾಡಿ {t} ವೀಡಿಯೊ ನೋಡಿ", hi: "स्कैन करके {t} का वीडियो देखें" },
  waHear: { en: "Hear it in {t}’s own words", te: "{t} మాటల్లోనే వినండి", te_latn: "{t} matallone vinandi", ta: "{t} சொந்த வார்த்தைகளில் கேளுங்கள்", kn: "{t} ಅವರ ಮಾತಲ್ಲೇ ಕೇಳಿ", hi: "{t} के अपने शब्दों में सुनें" },
};

/** A label about the clip, naming whoever speaks in it ("sir" or "sreedhar"). */
export function TBy(key, lang, speaker) {
  const o = speaker === "sreedhar" ? BY_SREEDHAR[key] : null;
  return o ? (o[lang] ?? o.en).replace("{t}", SREEDHAR[lang] ?? SREEDHAR.en) : T(key, lang);
}

/** The speaker's name shown on every clip. */
export const speakerName = (lang, speaker) => (speaker === "sreedhar" ? (SREEDHAR[lang] ?? SREEDHAR.en) : T("speakerSir", lang));

/** One string in the UI language, falling back to English letters for te_latn, then English. */
export function T(key, lang) {
  const o = UI[key];
  if (!o) return key;
  if (Array.isArray(o[lang])) return o[lang].map((x) => publicize(x));
  return publicize(o[lang] ?? (lang === "te_latn" ? (o.en ?? o.te) : o.en));
}

/**
 * How Mitra names Dr. HariKrishna, the same for everyone: "Guruji Dr. HariKrishna" the first time in an answer,
 * "Guruji" after that and on every button and label. The wording above says "Sir"; this turns it into the common
 * name. One honorific only (no "garu"/"ji" on top). Mirrors App\Services\Mitra\Naming on the server.
 */
const FORMS = [
  [/\bSir\b/gu, "Guruji Dr. HariKrishna", "Guruji"],
  [/సర్(?=[\s\p{P}\u200C]|$)/gu, "గురూజీ డా. హరికృష్ణ", "గురూజీ"],
  [/ಸರ್(?=[\s\p{P}\u200C]|$)/gu, "ಗುರೂಜಿ ಡಾ. ಹರಿಕೃಷ್ಣ", "ಗುರೂಜಿ"],
  [/सर(?=[\s\p{P}\u200C]|$)/gu, "गुरुजी डॉ. हरिकृष्ण", "गुरुजी"],
  [/சாரின்|சாருடைய/gu, "குருஜி டாக்டர் ஹரிகிருஷ்ணாவின்", "குருஜியின்"],
  [/சார்(?=[\s\p{P}\u200C]|$)/gu, "குருஜி டாக்டர் ஹரிகிருஷ்ணா", "குருஜி"],
];

export function publicize(text, full = false) {
  if (typeof text !== "string" || !text) return text;
  let named = !full;
  let out = text;
  for (const [re, long, short] of FORMS) {
    out = out.replace(re, () => {
      if (!named) {
        named = true;
        return long;
      }
      return short;
    });
  }
  return out;
}

export const fill = (s, values) => String(s).replace(/\{(\w+)\}/g, (_, k) => (values[k] ?? ""));

export const isIndic = (lang) => ["te", "ta", "kn", "hi"].includes(lang);

/** The visitor's phone language, when it is one of ours. */
