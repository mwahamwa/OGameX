<?php

namespace OGame\Http\Controllers;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;

class PlanetAbandonController extends OGameController
{
    /**
     * Resolve the explicitly requested planet if owned by the player, falling back to current planet.
     */
    private function resolveTargetPlanet(PlayerService $player): PlanetService
    {
        $planetId = (int) request('planet_id', 0);
        if ($planetId > 0 && $player->planets->planetExistsAndOwnedByPlayer($planetId)) {
            return $player->planets->getById($planetId);
        }

        return $player->planets->current();
    }

    /**
     * Returns the planet abandon/rename overlay popup.
     *
     * @param PlayerService $player
     * @return View
     */
    public function overlay(PlayerService $player): View
    {
        return view('ingame.planetabandon.overlay')->with([
            'currentPlanet' => $player->planets->current(),
            'isMoon' => $player->planets->current()->isMoon(),
            'isCurrentPlanetHomePlanet' => $player->planets->current()->getPlanetId() === $player->planets->first()?->getPlanetId(),
        ]);
    }

    /**
     * Rename the current planet.
     *
     * @param PlayerService $player
     * @return JsonResponse
     */
    public function rename(PlayerService $player): JsonResponse
    {
        // Get form data
        $planetName = request('newPlanetName');
        $targetPlanet = $this->resolveTargetPlanet($player);

        // Validate planet name
        if ($targetPlanet->isValidPlanetName($planetName) === false) {
            $errorText = $targetPlanet->isMoon() ? __('t_ingame.planet_abandon.msg_invalid_moon_name') : __('t_ingame.planet_abandon.msg_invalid_planet_name');

            return response()->json([
                'status' => 'error',
                'errorbox' => [
                    'type' => 'fadeBox',
                    'text' => $errorText,
                    'failed' => true,
                ],
            ]);
        }

        // Update planet name
        $targetPlanet->setPlanetName($planetName);

        $successText = $targetPlanet->isMoon() ? __('t_ingame.planet_abandon.msg_moon_renamed') : __('t_ingame.planet_abandon.msg_planet_renamed');

        // Return JSON response
        return response()->json([
            'status' => 'success',
            'errorbox' => [
                'type' => 'fadeBox',
                'text' => $successText,
                'failed' => false,
            ],
        ]);
    }

    /**
     * Shows confirm popup for abandoning the current planet.
     *
     * @param PlayerService $player
     * @return JsonResponse
     */
    public function abandonConfirm(PlayerService $player): JsonResponse
    {
        // Get form data
        $password = request('password');

        // Validate password
        if (!$player->isPasswordValid($password)) {
            return response()->json([
                'status' => 'error',
                'errorbox' => [
                    'type' => 'fadeBox',
                    'text' => __('t_ingame.planet_abandon.msg_wrong_password'),
                    'failed' => true,
                ],
                'newAjaxToken' => csrf_token(),
            ]);
        }

        $planetToDelete = $this->resolveTargetPlanet($player);
        $isMoon = $planetToDelete->isMoon();

        // Return JSON response to ask user to confirm.
        return response()->json([
            'errorbox' => [
                'type' => 'decision',
                'title' => __('t_ingame.planet_abandon.msg_confirm_title'),
                'text' => __('t_ingame.planet_abandon.msg_confirm_deletion', [
                    'type' => $isMoon ? __('t_ingame.planet_abandon.type_moon') : __('t_ingame.planet_abandon.type_planet'),
                    'coordinates' => $planetToDelete->getPlanetCoordinates()->asString(),
                    'name' => $planetToDelete->getPlanetName()
                ]),
                'buttonOk' => __('t_ingame.planet_abandon.msg_yes'),
                'buttonNOk' => __('t_ingame.planet_abandon.msg_no'),
                'okFunction' => 'submit_planet_delete_form',
                'nokFunction' => 'reload',
            ],
            'password_checked' => true,
            'intent' => route('planetabandon.abandon'),
            'newAjaxToken' => csrf_token(),
        ]);
    }

    /**
     * Actually abandon the current planet.
     *
     * @param PlayerService $player
     * @return JsonResponse
     * @throws Exception
     */
    public function abandon(PlayerService $player): JsonResponse
    {
        // Get form data
        $password = request('password');

        $planetToDelete = $this->resolveTargetPlanet($player);
        $isMoon = $planetToDelete->isMoon();

        // Validate password
        if (!$player->isPasswordValid($password)) {
            return response()->json([
                'status' => 'error',
                'errorbox' => [
                    'type' => 'fadeBox',
                    'text' => __('t_ingame.planet_abandon.msg_wrong_password'),
                    'failed' => true,
                ],
                'newAjaxToken' => csrf_token(),
            ]);
        }

        try {
            // Abandon the planet.
            $planetToDelete->abandonPlanet();
        } catch (Exception $e) {
            // Exception occured, return error.
            return response()->json([
                'status' => 'error',
                'errorbox' => [
                    'type' => 'fadeBox',
                    'text' => $e->getMessage(),
                    'failed' => true,
                ],
                'newAjaxToken' => csrf_token(),
            ]);
        }

        // Return success message.
        return response()->json([
            'status' => 'success',
            'errorbox' => [
                'type' => 'notify',
                'title' => __('t_ingame.planet_abandon.msg_reference'),
                'text' => __('t_ingame.planet_abandon.msg_abandoned', [
                    'type' => $isMoon ? __('t_ingame.planet_abandon.msg_type_moon') : __('t_ingame.planet_abandon.msg_type_planet')
                ]),
                'buttonOk' => __('t_ingame.planet_abandon.msg_ok'),
                'okFunction' => 'reloadPage',
            ],
            'newAjaxToken' => csrf_token(),
        ]);
    }
}
