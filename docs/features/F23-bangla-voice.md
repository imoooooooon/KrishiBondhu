# F23 Bangla voice search trial

Sprint 4, [issue #90](https://github.com/imoooooooon/KrishiBondhu/issues/90), Mehrab. This trial covers one R23 search. Guided forms and confirmation for actions that save data remain open.

## Try it

1. Sign in on localhost or HTTPS. From any page with the app layout, tap the microphone in the bottom right. Allow the microphone when the browser asks.
2. Ask “আলুর দাম কত?” or “সরু চালের দাম”. The panel should show today's prices on the first matching page and read them aloud if a Bangla voice is available. No need to submit a search. Use **Stop**, **Hear prices** or close the panel.
3. Follow **Market prices** for the full search. Starting from the price board keeps the selected market and price type. A conflicting group is omitted. Check that the spoken unit and amount match today's column.
4. Try “আলু আর পেঁয়াজ”, close during recognition, and deny microphone permission. No new search should run. The manual controls should still work.

## How it works

- The signed-in view renders `BanglaVoiceControls` with product labels. The market page also supplies today’s observations from F11. Laravel switches to Bangla while formatting them and restores the page language.
- `public/js/market-voice.js` requests a single utterance in `bn-BD`. It matches whole product names and possessive endings. Longer names take priority so হাঁসের ডিম selects duck eggs. It does not interpret markets, quantities or price types.
- A single match triggers a read-only GET to the existing MarketPriceController. The browser reads the results from the returned page without executing its scripts or navigating away. On the market page it also selects the product. No new backend endpoint is needed for this trial. The two planned voice routes remain placeholders.
- The browser may send audio to an external provider. Krishi Bondhu does not receive recordings or transcripts. Playback prefers a Bangladesh voice, then another Bangla voice. Input and playback may be available independently.

Run `php artisan test --filter=BanglaVoiceTest` for rendering and price checks. With Node 22.7+ or 24, run `node --test tests/js/market-voice.test.mjs` for matching. No JS packages or build step are needed.

Before deciding on a speech provider, try real Bangladeshi speakers on the intended devices. Record browser, device, sample phrase, selected product and whether the spoken amount was clear. Keep recordings and personal information out of the repository.
