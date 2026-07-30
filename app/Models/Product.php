<?php

namespace App\Models;

use App\Observers\ProductObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[ObservedBy(ProductObserver::class)]
class Product extends Model
{
    /** @use HasFactory<\Database\Factories\ProductFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'category',
        'price',
        'image',
        'sponsored',
        'search_hits',
    ];

    protected function casts(): array
    {
        return [
            'search_hits' => 'integer',
            'sponsored'   => 'boolean',
            'price'       => 'decimal:2',
        ];
    }

    /**
     * The document stored in OpenSearch.
     *
     * Search results are hydrated straight back from this shape, so it has to
     * carry every field the API returns, nothing is read from the database afterwards
     *
     * @return array<string, mixed>
     */
    public function toSearchArray(): array
    {
        return [
            'id'          => (int) $this->id,
            'name'        => $this->name,
            'description' => $this->description,
            'category'    => $this->category,
            'price'       => (float) $this->price,
            'image'       => $this->image,
            'sponsored'   => (bool) $this->sponsored,
            'search_hits' => (int) $this->search_hits,
        ];
    }

    /****************************/
    /***** Accessor Methods *****/
    /****************************/
    /**
     * Accessor that can access the product image
     */
    protected function imageUrl(): Attribute
    {
        return Attribute::get(
            fn () => $this->image ? asset('storage/' . $this->image) : null
        );
    }
}
