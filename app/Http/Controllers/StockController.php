<?php

declare(strict_types=1);

namespace Kami\Cocktail\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Kami\Cocktail\Models\Bar;
use OpenApi\Attributes as OAT;
use Kami\Cocktail\OpenAPI as BAO;
use Illuminate\Support\Facades\Validator;
use Kami\Cocktail\Rules\ResourceBelongsToBar;
use BarAssistant\Application\Stock\StockService;
use Illuminate\Http\Resources\Json\JsonResource;
use Kami\Cocktail\Http\Requests\AddBottlesRequest;
use Kami\Cocktail\Http\Resources\IngredientStockResource;
use BarAssistant\Application\Exception\EntityNotFoundException;
use BarAssistant\Application\Stock\DTO\AddBottlesRequest as AddBottlesDTO;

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

    #[OAT\Post(path: '/bars/{id}/stock/bottles', tags: ['Bar inventory'], operationId: 'addBottles', summary: 'Add bottles', description: 'Add bottles of one size to the bar stock. Also puts the ingredient on the bar inventory and links the barcode to it. Only available to the bar owner and admins.', parameters: [
        new BAO\Parameters\DatabaseIdParameter(),
    ], requestBody: new OAT\RequestBody(
        required: true,
        content: [
            new OAT\JsonContent(type: 'object', required: ['ingredient_id', 'bottle_size_ml', 'count'], properties: [
                new OAT\Property(property: 'ingredient_id', type: 'integer', example: 1),
                new OAT\Property(property: 'bottle_size_ml', type: 'number', format: 'float', example: 700, description: 'Volume of one full bottle'),
                new OAT\Property(property: 'count', type: 'integer', example: 1, minimum: 1, description: 'Number of bottles, including the open one if `open_volume_ml` is given'),
                new OAT\Property(property: 'open_volume_ml', type: 'number', format: 'float', nullable: true, example: 250, description: 'What is left in the open bottle. Replaces the current level. Leave out when all bottles are full.'),
                new OAT\Property(property: 'barcode', type: 'string', nullable: true, example: '4006381333931', description: 'EAN-8, EAN-13 or UPC-A code'),
            ]),
        ]
    ))]
    #[OAT\Response(response: 204, description: 'Successful response')]
    #[BAO\NotAuthorizedResponse]
    #[BAO\NotFoundResponse]
    #[BAO\ValidationFailedResponse]
    public function addBottles(AddBottlesRequest $request, StockService $stockService, int $id): Response
    {
        $bar = Bar::findOrFail($id);
        if ($request->user()->cannot('manageShelf', $bar)) {
            abort(403);
        }

        Validator::make($request->only('ingredient_id'), [
            'ingredient_id' => [new ResourceBelongsToBar($bar->id, 'ingredients')],
        ])->validate();

        try {
            $stockService->addBottles(new AddBottlesDTO(
                barId: $bar->id,
                ingredientId: $request->integer('ingredient_id'),
                bottleSizeMl: $request->float('bottle_size_ml'),
                count: $request->integer('count'),
                openVolumeMl: $request->filled('open_volume_ml') ? $request->float('open_volume_ml') : null,
                barcode: $request->input('barcode'),
            ));
        } catch (EntityNotFoundException) {
            abort(404);
        }

        return new Response(status: 204);
    }
}
