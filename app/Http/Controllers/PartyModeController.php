<?php

declare(strict_types=1);

namespace Kami\Cocktail\Http\Controllers;

use Illuminate\Http\Response;
use Kami\Cocktail\Models\Bar;
use OpenApi\Attributes as OAT;
use Kami\Cocktail\OpenAPI as BAO;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Kami\Cocktail\Http\Requests\PartyModePinRequest;
use Kami\Cocktail\Http\Requests\PartyModeSettingsRequest;
use BarAssistant\Application\PartyMode\PartyModePinService;
use BarAssistant\Application\PartyMode\PartyModeSettingsService;

class PartyModeController extends Controller
{
    #[OAT\Put(path: '/bars/{id}/party-mode/settings', tags: ['Bars'], operationId: 'updatePartyModeSettings', description: 'Update party mode settings of a bar. Only available to the bar owner and admins.', summary: 'Update party mode settings', parameters: [
        new BAO\Parameters\DatabaseIdParameter(),
    ], requestBody: new OAT\RequestBody(
        required: true,
        content: [
            new OAT\JsonContent(type: 'object', required: ['guests_see_only_available_cocktails', 'members_can_add_bottles'], properties: [
                new OAT\Property(property: 'guests_see_only_available_cocktails', type: 'boolean', example: true, description: 'Leave cocktails that can not be made with the current stock out of the public list'),
                new OAT\Property(property: 'members_can_add_bottles', type: 'boolean', example: true, description: 'Let general members add bottles and undo that, so the touchscreen does not need an admin account'),
            ]),
        ]
    ))]
    #[OAT\Response(response: 204, description: 'Successful response')]
    #[BAO\NotAuthorizedResponse]
    #[BAO\NotFoundResponse]
    #[BAO\ValidationFailedResponse]
    public function updateSettings(PartyModeSettingsRequest $request, PartyModeSettingsService $partyModeSettingsService, int $id): Response
    {
        $bar = Bar::findOrFail($id);
        if ($request->user()->cannot('edit', $bar)) {
            abort(403);
        }

        $partyModeSettingsService->updateSettings(
            barId: $bar->id,
            guestsSeeOnlyAvailableCocktails: $request->boolean('guests_see_only_available_cocktails'),
            membersCanAddBottles: $request->boolean('members_can_add_bottles'),
        );

        Cache::forget('ba:bar:' . $bar->id);

        return new Response(status: 204);
    }

    #[OAT\Put(path: '/bars/{id}/party-mode/pin', tags: ['Bars'], operationId: 'updatePartyModePin', description: 'Set or change the PIN that is needed to leave party mode. Only available to the bar owner and admins.', summary: 'Update party mode PIN', parameters: [
        new BAO\Parameters\DatabaseIdParameter(),
    ], requestBody: new OAT\RequestBody(
        required: true,
        content: [
            new OAT\JsonContent(type: 'object', required: ['pin'], properties: [
                new OAT\Property(property: 'pin', type: 'string', example: '1234', pattern: '^[0-9]{4,8}$', description: '4 to 8 digits'),
            ]),
        ]
    ))]
    #[OAT\Response(response: 204, description: 'Successful response')]
    #[BAO\NotAuthorizedResponse]
    #[BAO\NotFoundResponse]
    #[BAO\ValidationFailedResponse]
    public function updatePin(PartyModePinRequest $request, PartyModePinService $partyModePinService, int $id): Response
    {
        $bar = Bar::findOrFail($id);
        if ($request->user()->cannot('edit', $bar)) {
            abort(403);
        }

        $partyModePinService->changePin($bar->id, $request->validated('pin'));

        Cache::forget('ba:bar:' . $bar->id);

        return new Response(status: 204);
    }

    #[OAT\Post(path: '/bars/{id}/party-mode/check-pin', tags: ['Bars'], operationId: 'checkPartyModePin', description: 'Check the PIN before leaving party mode. A wrong PIN is a validation error. Limited to 5 tries per minute. Not available to guests.', summary: 'Check party mode PIN', parameters: [
        new BAO\Parameters\DatabaseIdParameter(),
    ], requestBody: new OAT\RequestBody(
        required: true,
        content: [
            new OAT\JsonContent(type: 'object', required: ['pin'], properties: [
                new OAT\Property(property: 'pin', type: 'string', example: '1234', pattern: '^[0-9]{4,8}$', description: '4 to 8 digits'),
            ]),
        ]
    ))]
    #[OAT\Response(response: 204, description: 'The PIN is correct')]
    #[BAO\NotAuthorizedResponse]
    #[BAO\NotFoundResponse]
    #[BAO\ValidationFailedResponse]
    #[BAO\RateLimitResponse]
    public function checkPin(PartyModePinRequest $request, PartyModePinService $partyModePinService, int $id): Response
    {
        $bar = Bar::findOrFail($id);
        if ($request->user()->cannot('show', $bar) || $request->user()->isBarGuest($bar->id)) {
            abort(403);
        }

        if (!$partyModePinService->isCorrectPin($bar->id, $request->validated('pin'))) {
            throw ValidationException::withMessages(['pin' => 'The PIN is not correct.']);
        }

        return new Response(status: 204);
    }
}
