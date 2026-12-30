<?php

declare(strict_types=1);

namespace Kami\Cocktail\Http\Controllers;

use Illuminate\Http\Response;
use Kami\Cocktail\Models\Bar;
use OpenApi\Attributes as OAT;
use Kami\Cocktail\OpenAPI as BAO;
use Illuminate\Support\Facades\Cache;
use Kami\Cocktail\Http\Requests\StockSettingsRequest;
use BarAssistant\Application\Stock\StockSettingsService;
use BarAssistant\Application\Stock\DTO\UpdateStockSettingsRequest;

class StockSettingsController extends Controller
{
    #[OAT\Put(path: '/bars/{id}/stock-settings', tags: ['Bars'], operationId: 'updateBarStockSettings', description: 'Update stock settings of a bar. Only available to the bar owner and admins.', summary: 'Update stock settings', parameters: [
        new BAO\Parameters\DatabaseIdParameter(),
    ], requestBody: new OAT\RequestBody(
        required: true,
        content: [
            new OAT\JsonContent(type: 'object', required: ['stock_tracking_enabled'], properties: [
                new OAT\Property(property: 'stock_tracking_enabled', type: 'boolean', example: true, description: 'Track how much is left of each ingredient in the bar inventory'),
                new OAT\Property(property: 'keep_full_stock_history', type: 'boolean', example: false, description: 'Keep all stock changes instead of the last 50. Leave out to keep the current value.'),
                new OAT\Property(property: 'low_stock_threshold_ml', type: 'number', format: 'float', nullable: true, minimum: 0, example: 100, description: 'Put an alcoholic ingredient on the shopping list of the bar owner when its stock drops below this. 0 or null turns it off, leave out to keep the current value.'),
            ]),
        ]
    ))]
    #[OAT\Response(response: 204, description: 'Successful response')]
    #[BAO\NotAuthorizedResponse]
    #[BAO\NotFoundResponse]
    #[BAO\ValidationFailedResponse]
    public function update(StockSettingsRequest $request, StockSettingsService $stockSettingsService, int $id): Response
    {
        $bar = Bar::findOrFail($id);

        if ($request->user()->cannot('edit', $bar)) {
            abort(403);
        }

        $stockSettingsService->updateSettings(new UpdateStockSettingsRequest(
            barId: $bar->id,
            isTrackingEnabled: $request->boolean('stock_tracking_enabled'),
            keepsFullHistory: $request->has('keep_full_stock_history') ? $request->boolean('keep_full_stock_history') : null,
            lowStockThresholdMl: $request->has('low_stock_threshold_ml') ? $request->float('low_stock_threshold_ml') : null,
        ));

        Cache::forget('ba:bar:' . $bar->id);

        return new Response(status: 204);
    }
}
