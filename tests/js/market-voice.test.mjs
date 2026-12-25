import test from 'node:test';
import assert from 'node:assert/strict';
import { matchProduct, bestGuess, voiceCommand, jobAnswer } from '../../public/js/market-voice.js';

const products = {
    potato: { name: 'আলু' },
    onion: { name: 'পেঁয়াজ' },
    rice_fine: { name: 'চাল (সরু)' },
    rice_medium: { name: 'চাল (মাঝারি)' },
    fish_hilsa: { name: 'ইলিশ (মাছ)', group: 'fish' },
    duck: { name: 'হাঁস' },
    egg_duck: { name: 'হাঁসের ডিম' },
};

test('recognizes Bangla possessives, punctuation and Unicode variants', () => {
    assert.equal(matchProduct('আজ আলুর দাম কত?', products).match, 'potato');
    assert.equal(matchProduct('  পেঁয়াজের   দাম।', products).match, 'onion');
    assert.equal(matchProduct('ইলিশ মাছের দাম', products).match, 'fish_hilsa');
    assert.equal(matchProduct('সরু চালের দাম', products).match, 'rice_fine');
});

test('distinguishes a compound name from its first word', () => {
    assert.equal(matchProduct('হাঁসের ডিমের দাম', products).match, 'egg_duck');
    assert.equal(matchProduct('হাঁসের দাম', products).match, 'duck');
    assert.deepEqual(matchProduct('হাঁস আর হাঁসের ডিম', products), { match: null, options: ['egg_duck', 'duck'] });
});

test('finds nothing in unknown or partial words', () => {
    for (const phrase of ['', 'আলুবোখারা', 'দাম কত', 'আজ আবহাওয়া কেমন']) {
        assert.deepEqual(matchProduct(phrase, products), { match: null, options: [] }, phrase);
    }
});

test('offers a choice for a general word or several products instead of guessing', () => {
    assert.deepEqual(matchProduct('চালের দাম কত?', products), { match: null, options: ['rice_fine', 'rice_medium'] });
    assert.deepEqual(matchProduct('ডিমের দাম', products), { match: null, options: ['egg_duck'] });
    assert.deepEqual(matchProduct('মাছের দাম', products).options, ['fish_hilsa']);
    assert.deepEqual(matchProduct('আলু ও পেঁয়াজ', products).options.sort(), ['onion', 'potato']);
});

test('accepts the different spellings speech services return', () => {
    const more = {
        green_chilli: { name: 'কাঁচা মরিচ' }, cucumber: { name: 'শসা' }, fish_rui: { name: 'রুই (মাছ)', group: 'fish' },
        chicken_deshi: { name: 'মুরগি (দেশি)' }, pumpkin: { name: 'মিষ্টি কুমড়া' },
        cabbage: { name: 'বাঁধাকপি', spoken: ['পাতা কপি'] },
    };
    for (const [phrase, code] of [
        ['কাঁচামরিচের দাম', 'green_chilli'], ['কাচা মরিচ', 'green_chilli'], ['শশার দাম', 'cucumber'],
        ['রুইয়ের দাম', 'fish_rui'], ['দেশী মুরগীর দাম', 'chicken_deshi'], ['মিষ্টি কুমরার দাম', 'pumpkin'],
        ['বাধাকপি', 'cabbage'], ['পাতাকপির দাম', 'cabbage'],
    ]) assert.equal(matchProduct(phrase, more).match, code, phrase);
    assert.equal(matchProduct('পেয়াজের দাম', products).match, 'onion');
});

test('prefers the first speech guess that names a product or command', () => {
    assert.equal(bestGuess(['পেয়ার দাম', 'পেঁয়াজের দাম', 'আলুর দাম'], products), 'পেঁয়াজের দাম');
    assert.equal(bestGuess(['কাছের বাজারে', 'কাছের বাজার'], products), 'কাছের বাজার');
    assert.equal(bestGuess(['আজ কেমন', 'আছ কেমন'], products), 'আজ কেমন');
});

test('matches complete commands and leaves unrecognized speech alone', () => {
    for (const [phrase, action] of [
        ['আজকের বাজারদর দেখাও।', 'prices'], ['কাছের বাজার', 'markets'],
        ['আমি কাজ খুঁজছি', 'jobs'], ['ফসল কিনতে চাই', 'crops'],
        ['পশু ডাক্তার দেখাও', 'vets'], ['শ্রমিক চাই', 'post'], ['বাতিল করো', 'cancel'],
        ['আলুর বাজারদর কত?', null], ['কাজ চাই না', null], ['https://example.com', null],
    ]) assert.equal(voiceCommand(phrase), action);
});

test('reads worker counts and wage units and refuses ambiguous amounts', () => {
    assert.equal(jobAnswer('required_workers', 'পাঁচজন'), '5');
    assert.equal(jobAnswer('required_workers', 'দশ জন'), '10');
    assert.equal(jobAnswer('required_workers', '১০০০ জন শ্রমিক'), '1000');
    assert.equal(jobAnswer('proposed_wage', 'সাতশো টাকা'), '700');
    assert.equal(jobAnswer('proposed_wage', 'পাঁচ শত টাকা'), '500');
    assert.equal(jobAnswer('proposed_wage', '৭৫০.৫০ টাকা।'), '750.5');
    for (const value of ['দুই বা তিন', '৫.৫', '০', '১০০১ জন', 'একশ টাকা']) {
        assert.equal(jobAnswer('required_workers', value), null, value);
    }
    for (const value of ['পাঁচ থেকে ছয়শ', '৭০০ অথবা ৮০০', '-৫০০', '১২.৩৪৫', '100000000']) {
        assert.equal(jobAnswer('proposed_wage', value), null, value);
    }
});

test('uses the Bangladesh form date, including year and leap-day transitions', () => {
    assert.equal(jobAnswer('work_date', 'আগামীকাল', '2026-12-31'), '2027-01-01');
    assert.equal(jobAnswer('work_date', 'পরশু', '2028-02-27'), '2028-02-29');
    assert.equal(jobAnswer('work_date', 'গতকাল', '2026-12-31'), null);
});

test('restricts choices to F20 codes and leaves dictated descriptions intact', () => {
    assert.equal(jobAnswer('work_type', 'ধান কাটা'), 'harvesting');
    assert.equal(jobAnswer('wage_basis', 'প্রতি একক'), 'unit');
    assert.equal(jobAnswer('wage_basis', 'সাপ্তাহিক'), null);
    assert.equal(jobAnswer('description', ' সকাল ৬টায় আসুন। '), 'সকাল ৬টায় আসুন।');
});
