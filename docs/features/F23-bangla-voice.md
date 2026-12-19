# F23 Bangla commands and spoken job posting

Sprint 4, [issue #90](https://github.com/imoooooooon/KrishiBondhu/issues/90), Mehrab. This part of R23 covers service navigation, a market price search and one guided form for farmers. It uses the existing F11 market and F20 job workflows.

## Try it

1. Sign in on localhost or HTTPS. From any page with the app layout, tap the microphone in the bottom right. Allow the microphone when the browser asks, then tap **Speak**.
2. Ask “আলুর দাম কত?” or “সরু চালের দাম”. The panel should show today's prices on the first matching page and read them aloud if a Bangla voice is available. No need to submit a search. Use **Stop**, **Hear prices** or close the panel.
3. Follow **Market prices** for the full search. Starting from the price board keeps the selected market and price type. A conflicting group is omitted. Check that the spoken unit and amount match today's column.
4. Try “আলু আর পেঁয়াজ”, close during recognition, and deny microphone permission. No new search should run. The manual controls should still work.

## Microphone access (#100 and #103)

Opening a page never requests the microphone. Tapping the corner microphone checks audio access in a secure browser even if its speech service is missing. The browser owns the permission prompt. The assistant immediately releases the temporary stream. It waits for a separate **Speak** tap to start recognition directly from that gesture. Stop or Close discards late grants.

If the microphone works but the browser cannot transcribe Bangla, enter “আলুর দাম কত?” in **Bangla command** and choose **Go** or press Enter. Keyboard dictation is optional and language support depends on the device. The same command parser and permission checks apply. The job guide uses its own editable fields. No new speech provider receives audio from the app.

- With the site permission set to Ask, tap the mic. Choose Allow and check that the panel says the microphone is ready. Only tapping Speak should start listening. A saved Allow can skip the prompt.
- With the site permission blocked, check the recovery message. A website cannot override a previous denial. Set Microphone to Ask or Allow in the site's controls, check OS privacy settings, reload and tap the mic again.
- Test denial separately from an unsupported speech service. Buttons and manual fields should remain available. Use HTTPS on the phone. Test Chrome on Windows and Mac and Safari on iPhone and Mac.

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
- `public/js/market-voice.js` requests a single utterance in `bn-BD`. It matches whole product names and possessive endings. Longer names take priority so হাঁসের ডিম selects duck eggs. It does not interpret markets, quantities or price types.
- A single match triggers a read-only GET to the existing MarketPriceController. The browser reads the results from the returned page without executing its scripts or navigating away. On the market page it also selects the product. No new backend endpoint is needed for this trial. The two planned voice routes remain placeholders.
- The browser may send audio to an external provider. Krishi Bondhu does not store raw audio. Dictated form details reach the application when the farmer publishes the job. Playback prefers a Bangladesh voice, then another Bangla voice. Input and playback may be available independently.

Run `php artisan test --filter=BanglaVoiceTest` for rendering and price checks. With Node 22.7+ or 24, run `node --test tests/js/*.test.mjs` for matching, commands, dates and amounts. No JS packages or build step are needed.

Before deciding on a speech provider, try real Bangladeshi speakers on the intended devices. Record browser, device, sample phrase, selected product and whether the spoken amount was clear. Keep recordings and personal information out of the repository.
