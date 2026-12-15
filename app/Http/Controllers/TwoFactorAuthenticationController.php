<?php

namespace OGame\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use OGame\Services\PlayerService;

class TwoFactorAuthenticationController extends OGameController
{
    /**
     * Enable two factor authentication for the current player.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param EnableTwoFactorAuthentication $enable
     * @return JsonResponse
     */
    public function enable(
        Request $request,
        PlayerService $player,
        EnableTwoFactorAuthentication $enable
    ): JsonResponse {
        $user = $player->getUser();
        $enable($user);

        return response()->json([
            'success' => true,
            'svg' => $user->twoFactorQrCodeSvg(),
            'secret' => !empty($user->two_factor_secret) ? (string) decrypt($user->two_factor_secret) : '',
            'url' => $user->twoFactorQrCodeUrl(),
        ]);
    }

    /**
     * Confirm two factor authentication using a 6-digit TOTP code.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param ConfirmTwoFactorAuthentication $confirm
     * @return JsonResponse
     */
    public function confirm(
        Request $request,
        PlayerService $player,
        ConfirmTwoFactorAuthentication $confirm
    ): JsonResponse {
        $request->validate([
            'code' => 'required|string',
        ]);

        $user = $player->getUser();

        try {
            $confirm($user, (string) $request->input('code'));
        } catch (ValidationException) {
            return response()->json([
                'success' => false,
                'message' => __('t_ingame.options.msg_two_factor_invalid_code'),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => __('t_ingame.options.msg_two_factor_enabled'),
            'recovery_codes' => $user->recoveryCodes(),
        ]);
    }

    /**
     * Disable two factor authentication for the current player.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param DisableTwoFactorAuthentication $disable
     * @return JsonResponse
     */
    public function disable(
        Request $request,
        PlayerService $player,
        DisableTwoFactorAuthentication $disable
    ): JsonResponse {
        $user = $player->getUser();
        if (!Hash::check((string) $request->input('password', ''), (string) $user->password)) {
            return response()->json([
                'success' => false,
                'message' => __('t_ingame.options.msg_password_incorrect'),
            ], 422);
        }

        $disable($user);

        return response()->json([
            'success' => true,
            'message' => __('t_ingame.options.msg_two_factor_disabled'),
        ]);
    }

    /**
     * Get recovery codes for the current player (requires current password confirmation).
     *
     * @param Request $request
     * @param PlayerService $player
     * @return JsonResponse
     */
    public function recoveryCodes(Request $request, PlayerService $player): JsonResponse
    {
        $user = $player->getUser();
        if (!Hash::check((string) $request->input('password', ''), (string) $user->password)) {
            return response()->json([
                'success' => false,
                'message' => __('t_ingame.options.msg_password_incorrect'),
                'recovery_codes' => [],
            ], 422);
        }

        if (empty($user->two_factor_secret)) {
            return response()->json([
                'recovery_codes' => [],
            ]);
        }

        return response()->json([
            'recovery_codes' => $user->recoveryCodes(),
        ]);
    }

    /**
     * Regenerate recovery codes for the current player (requires current password confirmation).
     *
     * @param Request $request
     * @param PlayerService $player
     * @param GenerateNewRecoveryCodes $generate
     * @return JsonResponse
     */
    public function regenerateRecoveryCodes(
        Request $request,
        PlayerService $player,
        GenerateNewRecoveryCodes $generate
    ): JsonResponse {
        $user = $player->getUser();
        if (!Hash::check((string) $request->input('password', ''), (string) $user->password)) {
            return response()->json([
                'success' => false,
                'message' => __('t_ingame.options.msg_password_incorrect'),
                'recovery_codes' => [],
            ], 422);
        }

        if (empty($user->two_factor_secret)) {
            return response()->json([
                'success' => false,
                'recovery_codes' => [],
            ], 400);
        }

        $generate($user);

        return response()->json([
            'success' => true,
            'recovery_codes' => $user->recoveryCodes(),
        ]);
    }
}
