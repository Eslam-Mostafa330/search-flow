<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\ProductService;
use App\Services\SearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Handles product browsing, searching, and viewing
 *
 * Search results come from the search index, while product details are
 * retrieved from the database
 */
class ProductController extends Controller
{
    public function __construct(
        private readonly SearchService $search,
        private readonly ProductService $products,
    ) {}

    /**
     * Return a paginated list of products
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $products = $this->search->search(
            query: (string) $request->query('search', ''),
            perPage: $this->perPage($request),
        );

        return ProductResource::collection($products);
    }

    /**
     * Display a product and record its view
     */
    public function show(Request $request, Product $product): JsonResponse
    {
        $this->products->recordView($product->id, $this->viewerKey($request));

        return $this->apiResponse(new ProductResource($product));
    }

    /**
     * Resolve the current viewer identifier
     */
    private function viewerKey(Request $request): string
    {
        return (string) ($request->user()?->getAuthIdentifier() ?? $request->fingerprint());
    }
}
