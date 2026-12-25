<?php

namespace App\View\Components\Ui;

use App\Models\FarmJob;
use App\Models\MarketPrice;
use Illuminate\Support\Traits\Localizable;
use Illuminate\View\Component;
use Illuminate\View\View;

class BanglaVoiceControls extends Component
{
    use Localizable;

    /**
     * Other Bangla names people say for a product. market-voice.js already accepts small spelling differences
     * (পেয়াজ, শশা, মুরগী) and names written as one word, so only list really different words here.
     */
    private const SPOKEN_NAMES = [
        'rice_fine' => ['চিকন চাল'],
        'lentil' => ['মসুরের ডাল', 'মসুরি ডাল', 'মসুর', 'মুসুর ডাল', 'মুসুরির ডাল'],
        'onion' => ['পিয়াজ'],
        'green_chilli' => ['কাঁচা লঙ্কা'],
        'tomato' => ['টম্যাটো', 'টমাটো'],
        'pumpkin' => ['মিষ্টি কুমড়ো', 'মিষ্টি লাউ'],
        'cauliflower' => ['ফুল কপি'],
        'cabbage' => ['বাঁধা কপি', 'পাতা কপি'],
        'fish_katla' => ['কাতল', 'কাতল মাছ'],
        'fish_tilapia' => ['টিলাপিয়া', 'টিলাপিয়া মাছ'],
        'fish_prawn' => ['চিংড়ি', 'চিংড়ি মাছ', 'গলদা', 'গলদা চিংড়ি মাছ'],
        'beef' => ['গরু মাংস', 'গরুর গোশত', 'গোমাংস'],
        'mutton' => ['ছাগলের মাংস', 'খাসির গোশত', 'মাটন'],
        'chicken_broiler' => ['ব্রয়লার', 'বয়লার মুরগি', 'বয়লার', 'ফার্মের মুরগি'],
        'chicken_sonali' => ['সোনালি', 'সোনালিকা মুরগি'],
        'egg_chicken' => ['মুরগি ডিম', 'ফার্মের ডিম', 'ফার্মের মুরগির ডিম'],
        'egg_duck' => ['হাঁস ডিম'],
        'milk_cow' => ['দুধ', 'গাভীর দুধ'],
        'oil_mustard' => ['সরিষা তেল', 'সর্ষের তেল', 'সরষের তেল'],
        'oil_soybean' => ['সয়াবিন', 'সয়াবিনের তেল'],
    ];

    public bool $canPost;

    public array $products = [];

    public array $readings = [];

    public function __construct(iterable $board)
    {
        // Reuse any loaded roles, but keep the policy's lazy load local to the assistant.
        $viewer = clone auth()->user();
        $this->canPost = $viewer->can('create', FarmJob::class);

        // The spoken language stays Bangla even when the surrounding page is English.
        $this->withLocale('bn', function () use ($board) {
            $names = MarketPrice::itemNames();
            foreach (MarketPrice::ITEMS as $code => [$group]) {
                $this->products[$code] = [
                    'name' => $names[$code], 'group' => $group, 'spoken' => self::SPOKEN_NAMES[$code] ?? [],
                ];
            }

            foreach ($board as $row) {
                // F11 already separates today's observations from old prices and forecasts.
                $price = $row['today'];
                if (! $price) {
                    continue;
                }

                [$taka, $poisha] = explode('.', $price->unit_price);
                $amount = $taka.' টাকা'.($poisha === '00' ? '' : ' '.(int) $poisha.' পয়সা');
                $this->readings[] = "{$price->market->displayName()}। {$names[$price->item_code]}। "
                    ."{$price->typeLabel()} দাম প্রতি {$price->unitLabel()} {$amount}।";
            }
        });
    }

    public function render(): View
    {
        return view('components.ui.bangla-voice-controls');
    }
}
