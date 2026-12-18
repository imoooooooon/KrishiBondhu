import test from 'node:test';
import assert from 'node:assert/strict';
import { matchProduct } from '../../public/js/market-voice.js';

const products = {
    potato: { name: 'আলু' },
    onion: { name: 'পেঁয়াজ' },
    rice_fine: { name: 'চাল (সরু)' },
    rice_medium: { name: 'চাল (মাঝারি)' },
    fish_hilsa: { name: 'ইলিশ (মাছ)' },
    duck: { name: 'হাঁস' },
    egg_duck: { name: 'হাঁসের ডিম' },
};

test('recognizes Bangla possessives, punctuation and Unicode variants', () => {
    assert.equal(matchProduct('আজ আলুর দাম কত?', products), 'potato');
    assert.equal(matchProduct('  পেঁয়াজের   দাম।', products), 'onion');
    assert.equal(matchProduct('ইলিশ মাছের দাম', products), 'fish_hilsa');
    assert.equal(matchProduct('সরু চালের দাম', products), 'rice_fine');
});

test('distinguishes a compound name from its first word', () => {
    assert.equal(matchProduct('হাঁসের ডিমের দাম', products), 'egg_duck');
    assert.equal(matchProduct('হাঁসের দাম', products), 'duck');
    assert.equal(matchProduct('হাঁস আর হাঁসের ডিম', products), null);
});

test('rejects unknown, partial and ambiguous products', () => {
    for (const phrase of ['', 'আলুবোখারা', 'চাল', 'আলু ও পেঁয়াজ', 'দাম কত']) {
        assert.equal(matchProduct(phrase, products), null);
    }
});
