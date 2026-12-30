<?php

declare(strict_types=1);

namespace Kami\Cocktail\Http\Controllers;

use Illuminate\Http\Request;
use Kami\Cocktail\Models\Bar;
use OpenApi\Attributes as OAT;
use Kami\Cocktail\OpenAPI as BAO;
use Kami\Cocktail\Models\Ingredient;
use Kami\Cocktail\Rules\ValidBarcode;
use Illuminate\Support\Facades\Validator;
use BarAssistant\Application\Stock\StockService;
use Illuminate\Http\Resources\Json\JsonResource;
use Kami\Cocktail\Http\Resources\BarcodeProductResource;
use BarAssistant\Application\Exception\EntityNotFoundException;

class BarcodeProductController extends Controller
{
    #[OAT\Get(path: '/bars/{id}/barcodes/{barcode}', tags: ['Bar inventory'], operationId: 'showBarcodeProduct', summary: 'Look up a barcode', description: 'Find the ingredient and bottle size that belong to a barcode. Returns 404 when the bar does not know the barcode or does not track stock.', parameters: [
        new BAO\Parameters\DatabaseIdParameter(),
        new OAT\Parameter(name: 'barcode', in: 'path', required: true, description: 'EAN-8, EAN-13 or UPC-A code', schema: new OAT\Schema(type: 'string')),
    ])]
    #[BAO\SuccessfulResponse(content: [
        new BAO\WrapObjectWithData(BarcodeProductResource::class),
    ])]
    #[BAO\NotAuthorizedResponse]
    #[BAO\NotFoundResponse]
    #[BAO\ValidationFailedResponse]
    public function show(Request $request, StockService $stockService, int $id, string $barcode): JsonResource
    {
        $bar = Bar::findOrFail($id);
        if ($request->user()->cannot('show', $bar)) {
            abort(403);
        }

        Validator::make(['barcode' => $barcode], ['barcode' => [new ValidBarcode()]])->validate();

        try {
            $product = $stockService->findBarcodeProduct($bar->id, $barcode);
        } catch (EntityNotFoundException) {
            abort(404);
        }

        return new BarcodeProductResource($product, Ingredient::findOrFail($product->ingredientId));
    }
}
