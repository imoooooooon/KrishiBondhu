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
                $this->products[$code] = ['name' => $names[$code], 'group' => $group];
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
