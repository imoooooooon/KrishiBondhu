<?php

namespace Tests\Feature;

use App\Models\Market;
use App\Models\MarketPrice;
use App\Services\Districts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

/**
 * Long dropdowns get a search box (issue #93). The server decides which selects are long and which words find each
 * option; public/js/select-search.js does the rest. Without JavaScript every select stays a normal one.
 */
class SearchableSelectTest extends TestCase
{
    use RefreshDatabase;

    private function select(array $options, array $keywords = []): string
    {
        return (string) $this->withViewErrors([])->blade(
            '<x-ui.select name="thing" label="Thing" :options="$options" :keywords="$keywords" placeholder="Choose one" value="2" />',
            ['options' => $options, 'keywords' => $keywords, 'errors' => new ViewErrorBag],
        );
    }

    /** @return array<int, string> 1 => "Choice 1", ... */
    private function choices(int $count): array
    {
        return collect(range(1, $count))->mapWithKeys(fn (int $n) => [$n => "Choice $n"])->all();
    }

    public function test_only_a_select_with_more_than_five_choices_is_searchable(): void
    {
        $this->assertStringNotContainsString('data-select-search', $this->select($this->choices(5)));
        $this->assertStringContainsString('data-select-search', $this->select($this->choices(6)));
    }

    public function test_an_all_option_is_not_counted_as_a_choice(): void
    {
        $this->assertStringNotContainsString('data-select-search', $this->select(['' => 'All'] + $this->choices(5)));
    }

    public function test_a_searchable_select_is_still_a_normal_select_with_every_option(): void
    {
        $html = $this->select($this->choices(6), [2 => 'second "two"']);

        $this->assertSame(7, substr_count($html, '<option '), 'six choices and the placeholder');
        $this->assertMatchesRegularExpression('/<option value="2" selected\s+data-keywords="second &quot;two&quot;">Choice 2</', $html);
        $this->assertStringContainsString('name="thing"', $html);
        $this->assertSame(1, substr_count($html, 'data-keywords'), 'options without search words are searched by their label');
    }

    public function test_every_product_is_found_by_its_bangla_and_english_name_and_by_bangla_in_english_letters(): void
    {
        $this->assertSame(MarketPrice::itemCodes(), array_keys(MarketPrice::itemSearchWords()), 'a new product needs its spellings too');

        foreach (['en', 'bn'] as $locale) {
            app()->setLocale($locale);
            $words = MarketPrice::itemSearchWords();

            $this->assertSame('Potato আলু alu aloo', $words['potato']);
            $this->assertStringContainsString('পেঁয়াজ', $words['onion']);
            $this->assertStringContainsString('peyaj', $words['onion']);
            // The unit is left out: typing "ke" for কেজি would otherwise match every product.
            $this->assertStringNotContainsString('কেজি', implode(' ', $words));
        }
    }

    public function test_a_market_is_found_by_both_of_its_names_and_its_place(): void
    {
        $market = Market::where('name', 'Kawran Bazar')->sole();
        $districts = Market::distinct()->pluck('district')->all();

        $this->assertSame([], array_diff($districts, array_keys(Districts::NAMES_BN)), 'every district has its Bangla name');
        $this->assertSame("Kawran Bazar {$market->name_bn} Tejgaon Dhaka ঢাকা", Market::searchWords()[$market->id]);
    }

    public function test_the_price_pages_make_product_and_market_searchable_but_not_the_short_lists(): void
    {
        foreach (['market-prices.index', 'market-prices.trends'] as $route) {
            $html = $this->get(route($route))->assertOk()->assertSee('js/select-search.js')->getContent();

            foreach (['item' => true, 'market' => true, 'type' => false] as $name => $searchable) {
                preg_match('/<select [^>]*name="'.$name.'"[^>]*>/', $html, $tag);
                $this->assertSame($searchable, str_contains($tag[0], 'data-select-search'), "$route: $name");
            }
            $this->assertStringContainsString('data-keywords="Potato আলু alu aloo"', $html);
        }

        $this->get(route('market-prices.compare'))->assertOk()->assertSee('data-keywords="Potato আলু alu aloo"', false);
    }
}
