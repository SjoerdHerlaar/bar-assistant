<?php

declare(strict_types=1);

namespace Kami\Cocktail\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Kami\Cocktail\Models\Bar;
use OpenApi\Attributes as OAT;
use Kami\Cocktail\OpenAPI as BAO;
use Illuminate\Http\Resources\Json\JsonResource;
use Kami\Cocktail\Http\Resources\ScaleUnitResource;
use BarAssistant\Application\Stock\ScaleUnitService;
use Kami\Cocktail\Http\Requests\ScaleReadingRequest;
use BarAssistant\Application\Exception\EntityNotFoundException;

class ScaleUnitController extends Controller
{
    #[OAT\Get(path: '/bars/{id}/scale-unit', tags: ['Scale unit'], operationId: 'showScaleUnit', summary: 'Show scale unit', description: 'When the scale unit of the bar was last heard from, and its last reading. Only available to the bar owner and admins. Returns 404 when the bar does not track stock.', parameters: [
        new BAO\Parameters\DatabaseIdParameter(),
    ])]
    #[BAO\SuccessfulResponse(content: [
        new BAO\WrapObjectWithData(ScaleUnitResource::class),
    ])]
    #[BAO\NotAuthorizedResponse]
    #[BAO\NotFoundResponse]
    public function show(Request $request, ScaleUnitService $scaleUnitService, int $id): JsonResource
    {
        $bar = $this->getManagedBar($request, $id);

        try {
            return new ScaleUnitResource($scaleUnitService->getStatus($bar->id, now()->toImmutable()));
        } catch (EntityNotFoundException) {
            abort(404);
        }
    }

    #[OAT\Post(path: '/bars/{id}/scale-unit/heartbeat', tags: ['Scale unit'], operationId: 'sendScaleUnitHeartbeat', summary: 'Send heartbeat', description: 'Sent by the scale unit every 30 seconds, to show that it is online. Needs a token with the `stock.write` ability of the bar owner or an admin.', parameters: [
        new BAO\Parameters\DatabaseIdParameter(),
    ])]
    #[OAT\Response(response: 204, description: 'Successful response')]
    #[BAO\NotAuthorizedResponse]
    #[BAO\NotFoundResponse]
    public function heartbeat(Request $request, ScaleUnitService $scaleUnitService, int $id): Response
    {
        $bar = $this->getManagedBar($request, $id);

        try {
            $scaleUnitService->receiveHeartbeat($bar->id, now()->toImmutable());
        } catch (EntityNotFoundException) {
            abort(404);
        }

        return new Response(status: 204);
    }

    #[OAT\Post(path: '/bars/{id}/scale-unit/readings', tags: ['Scale unit'], operationId: 'sendScaleUnitReading', summary: 'Send reading', description: 'Sent by the scale unit after a bottle was scanned and weighed. Does not change the stock yet. Needs a token with the `stock.write` ability of the bar owner or an admin.', parameters: [
        new BAO\Parameters\DatabaseIdParameter(),
    ], requestBody: new OAT\RequestBody(
        required: true,
        content: [
            new OAT\JsonContent(type: 'object', required: ['barcode', 'weight_g'], properties: [
                new OAT\Property(property: 'barcode', type: 'string', example: '4006381333931', description: 'EAN-8, EAN-13 or UPC-A code'),
                new OAT\Property(property: 'weight_g', type: 'number', format: 'float', example: 1165.5, description: 'Weight of the bottle with its contents'),
            ]),
        ]
    ))]
    #[OAT\Response(response: 204, description: 'Successful response')]
    #[BAO\NotAuthorizedResponse]
    #[BAO\NotFoundResponse]
    #[BAO\ValidationFailedResponse]
    public function reading(ScaleReadingRequest $request, ScaleUnitService $scaleUnitService, int $id): Response
    {
        $bar = $this->getManagedBar($request, $id);

        try {
            $scaleUnitService->receiveReading($bar->id, $request->string('barcode')->toString(), $request->float('weight_g'), now()->toImmutable());
        } catch (EntityNotFoundException) {
            abort(404);
        }

        return new Response(status: 204);
    }

    private function getManagedBar(Request $request, int $id): Bar
    {
        $bar = Bar::findOrFail($id);
        if ($request->user()->cannot('manageShelf', $bar)) {
            abort(403);
        }

        return $bar;
    }
}
