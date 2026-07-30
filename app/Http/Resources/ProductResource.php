<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Shapes the JSON representation of a Product for API responses, decoupling the
 * wire format from the Eloquent model.
 *
 * @mixin \App\Models\Product
 */
class ProductResource extends JsonResource
{
    /**
     * Decimal precision for search relevance scores.
     */
    private const SCORE_PRECISION = 3;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'name'            => $this->name,
            'description'     => $this->description,
            'category'        => $this->category,
            'price'           => (float) $this->price,
            'image'           => $this->image_url,
            'sponsored'       => (bool) $this->sponsored,
            'search_hits'     => (int) $this->search_hits,
            'relevance_score' => $this->when($this->_score !== null, fn () => round((float) $this->_score, self::SCORE_PRECISION)),
        ];
    }
}
