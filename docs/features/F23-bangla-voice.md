# F23 Bangla commands and spoken job posting

Sprint 4, [issue #90](https://github.com/imoooooooon/KrishiBondhu/issues/90), Mehrab. This part of R23 covers service navigation, a market price search and one guided form for farmers. It uses the existing F11 market and F20 job workflows.

## Try it

1. Sign in on localhost or HTTPS. From any page with the app layout, tap the microphone in the bottom right. Allow the microphone when the browser asks.
2. Ask “আলুর দাম কত?” or “সরু চালের দাম”. Listening stops when you stop talking. The panel should show today's prices on the first matching page and read them aloud if a Bangla voice is available. No need to submit a search. Use **Stop**, **Hear prices** or close the panel.
3. Follow **Market prices** for the full search. Starting from the price board keeps the selected market and price type. A conflicting group is omitted. Check that the spoken unit and amount match today's column.
4. Try “চালের দাম” or “আলু আর পেঁয়াজ”: the panel asks which product you mean. Tap one to see its prices.
5. Close during recognition, and deny microphone permission. No new search should run. The manual controls should still work.

## Moving the microphone button (#139, Jarif)

The button starts in the bottom right. Drag it with the mouse or a finger; when released it slides to the nearest edge of
the screen (left, right or bottom, never over the top bar), like a phone's floating button. A short tap or click still opens the panel. It always stays fully on screen, also when the window gets smaller. Every page load (a new page, a
reload, after signing in) starts it in the bottom right corner again: a move lasts until you leave the page. The code is `public/js/voice-move.js`; `market-voice.js` is unchanged. The button uses the `mic-sprout` icon: the
microphone on a stem with two leaves. Its animations each play once (`public/css/market-voice.css`): it sprouts in on
the first page of a visit, opens its leaves and shows sound waves on hover, bends its leaves while dragged, slides to the edge and bounces when
dropped and sends out a ring after a tap. Reduced motion and low-data mode keep it still.

## Microphone and transcription (#100 and #103)

Opening a page never requests the microphone. One tap on the corner microphone asks for permission and then listens until the speaker stops, or until **Done** (recordings last 10 seconds at most). The browser owns the permission prompt. Closing the panel discards the recording, including a late grant.

Chrome uses its own speech service first, because it is fastest. If that fails, the panel asks the speaker to repeat and records for Gemini instead. iPhone browsers and Brave always record: Safari's service failed after permission was granted, and Brave does not normally provide one. In our timing Gemini usually took 1.1 to 1.3 seconds, with two of six requests at 2.3 and 5.0 seconds.

When recording for Gemini:

1. `market-voice.js` records with `MediaRecorder`. `speechEnded()` stops it after 0.9 seconds of quiet (2 seconds for the job description). It then converts the clip to 16 kHz mono WAV.
2. `hasSpeech()` rejects a silent clip. This check matters: in our test Gemini answered a silent clip with “আলুর দাম কত?”.
3. `POST /voice/transcribe` (signed in, 10 a minute per person) passes it to `VoiceTranscriptionService`, which calls `GeminiClient`. The request includes the likely words: product names and commands, or the job question being answered. Nothing is saved.
4. The returned text goes through the same command and answer matching as typed text.

If a recording fails, type “আলুর দাম কত?” in **Bangla command** and choose **Go**. The job guide uses its own editable fields.

- No prompt appears when the site was blocked or allowed before, when the operating system blocks the browser, or when there is no microphone. A website cannot override this. Set Microphone to Ask or Allow in the site's controls, check OS privacy settings and reload.
- Use HTTPS on a phone. Test Chrome and Brave on Windows and Safari on iPhone.

**Limits.** The free Gemini tier allowed 15 requests a minute in our test, shared with F15, F16 and F17. The panel then says that voice is busy. Because of the expected words, an unrelated sentence can be heard as a product question (“আজ আবহাওয়া কেমন” became “আজ আলুর দাম কেমন”), so the panel always shows what it heard.

**Accuracy check, 2026-12-19.** Computer-generated clips (macOS voice “Piya”, Indian Bangla), not real speakers. Without expected words 10 of 15 spoken clips gave the right result. With them 16 of 17 scored answers were right, some clips being sent twice; four more requests failed because Gemini was overloaded. Still to do: real Bangladeshi speakers on real phones.

## Service commands

Say a phrase or tap its shortcut. A spoken navigation command on a page with unsaved edits asks you to use the link before leaving.

| Say | Destination |
| --- | --- |
| বাজারদর | Market prices |
| কাছের বাজার | Nearby markets |
| কাজ খুঁজছি | Available farm jobs |
| পশু ডাক্তার | Vet directory |
| ফসল কিনতে চাই | Crop marketplace |
| শ্রমিক চাই | Guided job draft, farmer accounts only |
| বাতিল করো | Close the assistant during recognition |

## Try a job draft without publishing

1. Sign in as a farmer and say “শ্রমিক চাই”. This opens the existing Post a job page with the voice guide. Its URL fragment opens the guide without turning on the microphone automatically.
2. Listen to each prompt, then tap **Speak** to answer. You can also type or choose the value and press **পরবর্তী**. Try the answers below in order.
3. Tap a row during review to change it. Change the wage to “আটশ টাকা”. The guide reads back the details if a Bangla voice is available. Closing the dialog discards the draft and keeps any previous form values.
4. **নিশ্চিত করে ফর্মে বসান** copies the required fields into the existing form. Verify the visible values and stop here for a dry run. Optional meals and transport are manual. Only **Publish job** sends the normal F20 form for authorization and validation.

| Field | Example answer |
| --- | --- |
| Title | আমন ধান কাটা |
| Work type | ফসল কাটা |
| Description | সকাল আটটা থেকে দুপুর পর্যন্ত ধান কাটতে হবে |
| Location | সাভার |
| Date | আগামীকাল |
| Workers | পাঁচ জন |
| Wage basis | দৈনিক |
| Wage per worker | সাতশ টাকা |

For “প্রতি একক” there is one extra question before the amount. Give a unit such as “বস্তা”. Dates accept today, tomorrow and the day after in Bangla, based on the form’s Bangladesh date. Use the calendar for other days. Counts and wages support Bangla and Latin digits, some small number words and simple hundreds and thousands. Use digits for complex amounts. The guide asks again when it cannot interpret an answer.

## How it works

- The signed-in view renders `BanglaVoiceControls` with product labels. The market page also supplies today’s observations from F11. Laravel switches to Bangla while formatting them and restores the page language.
- `public/js/market-voice.js` matches whole product names and possessive endings. Longer names take priority so হাঁসের ডিম selects duck eggs. Both sides are first reduced to one simple spelling, so পেয়াজ, শশা, মুরগী and কাঁচামরিচ also match. Really different names (ব্রয়লার, পাতা কপি) are listed in `SPOKEN_NAMES` in `BanglaVoiceControls`. A general word (চাল, মুরগি, ডিম, মাছ) or several products shows a choice. Chrome returns up to five guesses and the first one that names a product or command is used. It does not interpret markets, quantities or price types.
- A single match or a tapped choice triggers a read-only GET to the existing MarketPriceController. The browser reads the results from the returned page without executing its scripts or navigating away. On the market page it also selects the product. The planned `voice.speak` route remains a placeholder.
- Chrome sends speech to its own service. Other recordings go to Google Gemini through Laravel. Krishi Bondhu does not store it. On the free tier Google may use the content to improve its products, so the panel asks people not to say private details. Dictated form details reach the application when the farmer publishes the job. Playback prefers a Bangladesh voice, then another Bangla voice. Input and playback may be available independently.

Run `php artisan test --filter=BanglaVoiceTest` for rendering and price checks and `--filter=TranscribeVoiceTest` for transcription (Gemini is faked). With Node 22.7+ or 24, run `node --test tests/js/*.test.mjs` for matching, commands, dates, amounts, the silence check and the WAV format. No JS packages or build step are needed.

Before deciding on a speech provider, try real Bangladeshi speakers on the intended devices. Record browser, device, sample phrase, selected product and whether the spoken amount was clear. Keep recordings and personal information out of the repository.
