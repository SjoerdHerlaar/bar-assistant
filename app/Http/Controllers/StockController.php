<?php

declare(strict_types=1);

namespace Kami\Cocktail\Http\Controllers;

use Illuminate\Http\Request;
use Kami\Cocktail\Models\Bar;
use OpenApi\Attributes as OAT;
use Kami\Cocktail\OpenAPI as BAO;
use BarAssistant\Application\Stock\StockService;
use Illuminate\Http\Resources\Json\JsonResource;
use Kami\Cocktail\Http\Resources\IngredientStockResource;
use BarAssistant\Application\Exception\EntityNotFoundException;

class StockController extends Controller
{
    #[OAT\Get(path: '/bars/{id}/stock', tags: ['Bar inventory'], operationId: 'listBarStock', summary: 'List bar stock', description: 'How much is left of each ingredient in the bar inventory, with one item per bottle size. Ingredients without a known stock are left out. Returns 404 when the bar does not track stock.', parameters: [
        new BAO\Parameters\DatabaseIdParameter(),
    ])]
    #[BAO\SuccessfulResponse(content: [
        new BAO\WrapItemsWithData(IngredientStockResource::class),
    ])]
    #[BAO\NotAuthorizedResponse]
    #[BAO\NotFoundResponse]
    public function index(Request $request, StockService $stockService, int $id): JsonResource
    {
        $bar = Bar::findOrFail($id);
        if ($request->user()->cannot('show', $bar)) {
            abort(403);
        }

        try {
            return IngredientStockResource::collection($stockService->getBarStock($bar->id));
        } catch (EntityNotFoundException) {
            abort(404);
        }
    }
}
