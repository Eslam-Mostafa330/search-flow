<?php

namespace App\Http\Controllers\Api\Admin;

use App\Events\ProductCreated;
use App\Events\ProductDeleted;
use App\Events\ProductUpdated;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\ProductService;
use App\Support\MediaHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductController extends Controller
{
    public function __construct(private readonly ProductService $products) {}

    /**
     * List products newest first, straight from the source of truth
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $products = Product::query()
            ->latest('id')
            ->paginate(
                perPage: $this->perPage($request),
                total: $this->products->cachedCount(),
            );

        return ProductResource::collection($products);
    }

    /**
     * Create a product and announce it for indexing
     */
    public function store(StoreProductRequest $request): JsonResponse
    {
        $data = $request->validated();

        $data['image'] = $request->hasFile('image')
            ? MediaHandler::upload($request->file('image'), 'product/images')
            : null;

        $product = Product::create($data);

        ProductCreated::dispatch($product->id);

        return $this->apiResponseStored(new ProductResource($product));
    }

    /**
     * Update a product and announce it for re-indexing
     */
    public function update(UpdateProductRequest $request, Product $product): JsonResponse
    {
        $data = $request->validated();

        $data['image'] = $request->hasFile('image')
            ? MediaHandler::updateMedia($request->file('image'), 'product/images', $product->image)
            : $product->image;

        $product->update($data);

        ProductUpdated::dispatch($product->id);

        return $this->apiResponseUpdated(new ProductResource($product->refresh()));
    }

    /**
     * Delete a product and announce its removal from the index
     */
    public function destroy(Product $product): JsonResponse
    {
        $product->delete();

        MediaHandler::deleteMedia($product->image);

        ProductDeleted::dispatch($product->id);

        return $this->apiResponseDeleted();
    }
}
