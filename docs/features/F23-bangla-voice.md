# F23 Bangla voice search trial

Sprint 4, [issue #90](https://github.com/imoooooooon/KrishiBondhu/issues/90), Mehrab. This trial covers one R23 search. Guided forms and confirmation for actions that save data remain open.

## Try it

1. Sign in and open **Market prices** on localhost or HTTPS. Choose **Hear instructions** to check Bangla playback.
2. Choose **Say a product**, allow the microphone and ask “আলুর দাম কত?” Check that the product is potato. Try “সরু চালের দাম” too.
3. Review or correct the selection and choose **Show prices**. Market and price type remain selected. If the product belongs to another group, the page warns that submitting will clear the group.
4. Choose **Hear today’s prices on this page**. Compare the market, product, retail or wholesale price and unit with today's column. A page with no observations today should say so. Try **Stop** during playback.
5. Try “আলু আর পেঁয়াজ”, cancel a recording, and deny microphone permission. The previous choice should stay in place. Check that the manual controls still work.

## How it works

- The signed-in view renders `BanglaVoiceControls` with product labels and today's observations from F11. Laravel switches to Bangla while formatting them and restores the page language.
- `public/js/market-voice.js` requests a single utterance in `bn-BD`. It matches whole product names and possessive endings. Longer names take priority so হাঁসের ডিম selects duck eggs. It does not interpret markets, quantities or price types.
- Speech changes the dropdown only. The existing GET form and MarketPriceController handle the search. No new backend endpoint is needed for this trial. The two planned voice routes remain placeholders.
- The browser may send audio to an external provider. Krishi Bondhu does not receive recordings or transcripts. Playback prefers a Bangladesh voice, then another Bangla voice. Input and playback may be available independently.

Run `php artisan test --filter=BanglaVoiceTest` for rendering and price checks. With Node 22.7+ or 24, run `node --test tests/js/market-voice.test.mjs` for matching. No JS packages or build step are needed.

Before deciding on a speech provider, try real Bangladeshi speakers on the intended devices. Record browser, device, sample phrase, selected product and whether the spoken amount was clear. Keep recordings and personal information out of the repository.
