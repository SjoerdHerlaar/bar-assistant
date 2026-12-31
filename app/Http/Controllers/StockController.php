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
use BarAssistant\Application\Stock\DTO\UsedBottle;
use Kami\Cocktail\Http\Requests\AddBottlesRequest;
use Kami\Cocktail\Http\Requests\MakeCocktailRequest;
use Kami\Cocktail\Http\Resources\StockChangeResource;
use Kami\Cocktail\Http\Resources\IngredientStockResource;
use BarAssistant\Application\Exception\EntityNotFoundException;
use BarAssistant\Application\Stock\Exception\NotEnoughStockException;
use BarAssistant\Application\Stock\DTO\AddBottlesRequest as AddBottlesDTO;
use BarAssistant\Application\Stock\DTO\MakeCocktailRequest as MakeCocktailDTO;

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

    #[OAT\Post(path: '/bars/{id}/stock/bottles', tags: ['Bar inventory'], operationId: 'addBottles', summary: 'Add bottles', description: 'Add bottles of one size to the bar stock. Also puts the ingredient on the bar inventory and links the barcode to it. Only available to the bar owner and admins, and to general members when the bar allows it in the party mode settings.', parameters: [
        new BAO\Parameters\DatabaseIdParameter(),
    ], requestBody: new OAT\RequestBody(
        required: true,
        content: [
            new OAT\JsonContent(type: 'object', required: ['ingredient_id', 'bottle_size_ml', 'count'], properties: [
                new OAT\Property(property: 'ingredient_id', type: 'integer', example: 1),
                new OAT\Property(property: 'bottle_size_ml', type: 'number', format: 'float', example: 700, description: 'Volume of one full bottle'),
                new OAT\Property(property: 'count', type: 'integer', example: 1, minimum: 1, description: 'Number of bottles, including the open one if `open_volume_ml` is given'),
                new OAT\Property(property: 'open_volume_ml', type: 'number', format: 'float', nullable: true, example: 250, description: 'What is left in the open bottle. Replaces the current level. Leave out when all bottles are full.'),
                new OAT\Property(property: 'keep_open_bottle', type: 'boolean', default: false, example: true, description: 'Add `open_volume_ml` to the open bottle that is already there, instead of replacing its level'),
                new OAT\Property(property: 'barcode', type: 'string', nullable: true, example: '4006381333931', description: 'EAN-8, EAN-13 or UPC-A code'),
            ]),
        ]
    ))]
    #[BAO\SuccessfulResponse(content: [
        new BAO\WrapObjectWithData(StockChangeResource::class),
    ])]
    #[BAO\NotAuthorizedResponse]
    #[BAO\NotFoundResponse]
    #[BAO\ValidationFailedResponse]
    public function addBottles(AddBottlesRequest $request, StockService $stockService, int $id): JsonResource
    {
        $bar = Bar::findOrFail($id);
        if ($request->user()->cannot('addBottles', $bar)) {
            abort(403);
        }

        Validator::make($request->only('ingredient_id'), [
            'ingredient_id' => [new ResourceBelongsToBar($bar->id, 'ingredients')],
        ])->validate();

        try {
            $change = $stockService->addBottles(new AddBottlesDTO(
                barId: $bar->id,
                ingredientId: $request->integer('ingredient_id'),
                bottleSizeMl: $request->float('bottle_size_ml'),
                count: $request->integer('count'),
                openVolumeMl: $request->filled('open_volume_ml') ? $request->float('open_volume_ml') : null,
                barcode: $request->input('barcode'),
                keepsOpenBottle: $request->boolean('keep_open_bottle'),
            ));
        } catch (EntityNotFoundException) {
            abort(404);
        }

        return new StockChangeResource($change);
    }

    #[OAT\Post(path: '/bars/{id}/stock/cocktails', tags: ['Bar inventory'], operationId: 'makeCocktail', summary: 'Make a cocktail', description: 'Take the ingredients of a cocktail from the bar stock. Amounts come from the recipe, and a sealed bottle is opened when the open one runs out. When the given bottle size is not enough, the rest comes from other sizes of the same ingredient. Ingredients that are left out are not changed, and neither are amounts without a volume, like leaves. Not available to guests.', parameters: [
        new BAO\Parameters\DatabaseIdParameter(),
    ], requestBody: new OAT\RequestBody(
        required: true,
        content: [
            new OAT\JsonContent(type: 'object', required: ['cocktail_id', 'ingredients'], properties: [
                new OAT\Property(property: 'cocktail_id', type: 'integer', example: 1),
                new OAT\Property(property: 'scale', type: 'number', format: 'float', example: 1, default: 1, description: 'Multiplies all amounts of the recipe'),
                new OAT\Property(property: 'require_enough_stock', type: 'boolean', default: false, example: true, description: 'Change nothing and return 409 when there is too little, instead of leaving the stock empty'),
                new OAT\Property(property: 'ingredients', type: 'array', description: 'The bottle used for each ingredient of the recipe', items: new OAT\Items(type: 'object', required: ['recipe_ingredient_id', 'ingredient_id', 'bottle_size_ml'], properties: [
                    new OAT\Property(property: 'recipe_ingredient_id', type: 'integer', example: 1, description: 'The ingredient as written in the recipe'),
                    new OAT\Property(property: 'ingredient_id', type: 'integer', example: 2, description: 'The ingredient that was used for it: the same one, a variant or a substitute'),
                    new OAT\Property(property: 'bottle_size_ml', type: 'number', format: 'float', example: 700),
                ])),
            ]),
        ]
    ))]
    #[BAO\SuccessfulResponse(content: [
        new BAO\WrapObjectWithData(StockChangeResource::class),
    ])]
    #[BAO\NotAuthorizedResponse]
    #[BAO\NotFoundResponse]
    #[OAT\Response(response: 409, description: 'Not enough stock, only with `require_enough_stock`')]
    #[BAO\ValidationFailedResponse]
    public function makeCocktail(MakeCocktailRequest $request, StockService $stockService, int $id): JsonResource
    {
        $bar = Bar::findOrFail($id);
        if ($request->user()->cannot('show', $bar) || $request->user()->isBarGuest($bar->id)) {
            abort(403);
        }

        try {
            $change = $stockService->makeCocktail(new MakeCocktailDTO(
                barId: $bar->id,
                cocktailId: $request->integer('cocktail_id'),
                usedBottles: array_map(static fn (array $used): UsedBottle => new UsedBottle(
                    recipeIngredientId: (int) $used['recipe_ingredient_id'],
                    ingredientId: (int) $used['ingredient_id'],
                    bottleSizeMl: (float) $used['bottle_size_ml'],
                ), array_values($request->validated('ingredients'))),
                scale: $request->float('scale', 1.0),
                requiresEnoughStock: $request->boolean('require_enough_stock'),
            ));
        } catch (NotEnoughStockException) {
            abort(409, 'There is not enough stock for this cocktail.');
        } catch (EntityNotFoundException $e) {
            abort(404, $e->getMessage());
        }

        return new StockChangeResource($change);
    }

    #[OAT\Post(path: '/bars/{id}/stock/changes/{changeId}/undo', tags: ['Bar inventory'], operationId: 'undoStockChange', summary: 'Undo stock change', description: 'Put the stock back to what it was before the last change. Only the last change can be undone. Members can undo a cocktail. Added bottles can be undone by everyone who can add them, other changes only by the bar owner and admins. Not available to guests.', parameters: [
        new BAO\Parameters\DatabaseIdParameter(),
        new OAT\Parameter(name: 'changeId', in: 'path', required: true, description: 'Id of the last stock change', schema: new OAT\Schema(type: 'string')),
    ])]
    #[OAT\Response(response: 204, description: 'Successful response')]
    #[BAO\NotAuthorizedResponse]
    #[BAO\NotFoundResponse]
    #[OAT\Response(response: 409, description: 'This is not the last change')]
    public function undo(Request $request, StockService $stockService, int $id, string $changeId): Response
    {
        $bar = Bar::findOrFail($id);
        if ($request->user()->cannot('show', $bar) || $request->user()->isBarGuest($bar->id)) {
            abort(403);
        }

        try {
            $lastChange = $stockService->findLastChange($bar->id);
            $ability = match ($lastChange?->source) {
                'cocktail' => 'show',
                'add_bottle' => 'addBottles',
                default => 'manageShelf',
            };
            if ($lastChange?->id === $changeId && $request->user()->cannot($ability, $bar)) {
                abort(403);
            }

            if (!$stockService->undoChange($bar->id, $changeId)) {
                abort(409, 'Only the last stock change can be undone.');
            }
        } catch (EntityNotFoundException) {
            abort(404);
        }

        return new Response(status: 204);
    }
}
