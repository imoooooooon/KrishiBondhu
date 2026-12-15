<?php

namespace App\Exceptions;

use App\Models\SpecialProduct;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RuntimeException;

/**
 * A special product changed after the contributor opened its page (another tab, another phone), so their correction
 * or withdrawal was NOT applied. Thrown by SpecialProductService; Laravel calls render(): a 409 page.
 */
class SpecialProductConflictException extends RuntimeException
{
    /** @param  array<string, mixed>  $submitted  the text fields the contributor sent */
    public function __construct(public readonly SpecialProduct $latest, public readonly array $submitted = [])
    {
        parent::__construct('The special product was changed by another request.');
    }

    public function render(Request $request): Response
    {
        return response()->view('contributor.special-products.conflict', [
            'special' => $this->latest->load('market'),
            'submitted' => $this->submitted,
        ], 409);
    }
}
