<?php

namespace OGame\Http\Controllers;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;
use OGame\Models\User;
use OGame\Services\PlayerService;

class OptionsController extends OGameController
{
    /**
     * Shows the overview index page
     *
     * @param PlayerService $player
     * @return View
     */
    public function index(PlayerService $player): View
    {
        $this->setBodyId('preferences');

        $canUpdateUsername = true;
        if ($lastChange = $player->getLastUsernameChange()) {
            $canUpdateUsername = $lastChange->addWeek()->isPast();
        }

        return view('ingame.options.index')->with([
            'username' => $player->getUsername(),
            'current_email' => $player->getEmail(),
            'canUpdateUsername' => $canUpdateUsername,
            'player' => $player,
            'espionage_probes_amount' => $player->getEspionageProbesAmount(),
            'disable_discovery_warning' => $player->getDisableDiscoveryWarning(),
            'activate_autofocus' => (bool) ($player->getUser()->activate_autofocus ?? true),
            'two_factor_enabled' => $player->hasTwoFactorAuthenticationEnabled(),
            'planet_sort' => $player->getPlanetSort(),
            'planet_sort_order' => $player->getPlanetSortOrder(),
            'user_options' => $player->getUser()->getOptionsWithDefaults(),
        ]);
    }

    /**
     * Process discovery warning preference save request.
     *
     * @param Request $request
     * @param PlayerService $player
     * @return array<string,string>|null
     */
    public function processDiscoveryWarning(Request $request, PlayerService $player): array|null
    {
        if (!array_key_exists('submitted_general_settings', $request->all()) && !array_key_exists('disable_discovery_warning', $request->all())) {
            return null;
        }

        $disable = $request->has('disable_discovery_warning');
        if ($disable !== $player->getDisableDiscoveryWarning()) {
            $player->setDisableDiscoveryWarning($disable);
            $player->save();
            return array('success' => __('t_ingame.options.msg_settings_saved'));
        }

        return null;
    }

    /**
     * Process highscore autofocus preference save request.
     *
     * @param Request $request
     * @param PlayerService $player
     * @return array<string,string>|null
     */
    public function processActivateAutofocus(Request $request, PlayerService $player): array|null
    {
        if (!array_key_exists('submitted_display_settings', $request->all()) && !array_key_exists('activate_autofocus', $request->all())) {
            return null;
        }

        $user = $player->getUser();
        $newValue = $request->has('activate_autofocus');
        $currentValue = (bool) ($user->activate_autofocus ?? true);

        if ($newValue !== $currentValue) {
            $user->activate_autofocus = $newValue;
            $user->save();
            return array('success' => __('t_ingame.options.msg_settings_saved'));
        }

        return null;
    }

    /**
     * Process planet sorting preference save request.
     *
     * @param Request $request
     * @param PlayerService $player
     * @return array<string,string>|null
     */
    public function processPlanetSort(Request $request, PlayerService $player): array|null
    {
        if (!array_key_exists('settings_sort', $request->all())) {
            return null;
        }

        $sort = (int) $request->input('settings_sort', 0);
        $order = (int) $request->input('settings_order', 0);

        if (!in_array($sort, [0, 1, 2, 3, 4], true) || !in_array($order, [0, 1], true)) {
            return null;
        }

        $currentSort = $player->getPlanetSort();
        $currentOrder = $player->getPlanetSortOrder();

        if ($sort !== $currentSort || $order !== $currentOrder) {
            $player->setPlanetSort($sort);
            $player->setPlanetSortOrder($order);
            $player->save();

            return ['success' => __('t_ingame.options.msg_settings_saved')];
        }

        return null;
    }

    /**
     * Process change username submit request.
     *
     * @param Request $request
     * @param PlayerService $player
     *
     * @return array<string,string>
     * @throws Exception
     */
    public function processChangeUsername(Request $request, PlayerService $player): array|null
    {
        $name = $request->input('new_username_username');
        if (!empty($name)) {
            // Check if username validates.
            $validationResult = $player->isUsernameValid($name);
            if (!$validationResult['valid']) {
                return array('error' => $validationResult['error']);
            }

            // Update username
            $player->setUsername($name);
            $player->save();

            return array('success' => __('t_ingame.options.msg_settings_saved'));
        }

        return array();
    }

    /**
     * Process vacation mode activation/deactivation request.
     *
     * @param Request $request
     * @param PlayerService $player
     *
     * @return array<string,string>
     */
    public function processVacationMode(Request $request, PlayerService $player): array
    {
        $vacationModeChecked = $request->has('urlaubs_modus');

        // If player is currently in vacation mode
        if ($player->isInVacationMode()) {
            // Player wants to deactivate vacation mode
            if (!$vacationModeChecked) {
                if ($player->canDeactivateVacationMode()) {
                    $player->deactivateVacationMode();
                    return array('success' => __('t_ingame.options.msg_vacation_deactivated'));
                } else {
                    return array('error' => __('t_ingame.options.msg_vacation_min_duration'));
                }
            }
            // If checkbox is still checked while in vacation mode, do nothing
            return array();
        } else {
            // Player is not in vacation mode and wants to activate it
            if ($vacationModeChecked) {
                if ($player->canActivateVacationMode()) {
                    $player->activateVacationMode();
                    return array('success' => __('t_ingame.options.msg_vacation_activated'));
                } else {
                    return array('error' => __('t_ingame.options.msg_vacation_fleets_in_transit'));
                }
            }
        }

        return array();
    }

    /**
     * Process password change request.
     *
     * @param Request $request
     * @param PlayerService $player
     * @return array<string,string>|null
     */
    public function processChangePassword(Request $request, PlayerService $player): array|null
    {
        $currentPassword = $request->input('db_password');

        // Only process if the password section was submitted
        if (empty($currentPassword)) {
            return null;
        }

        $newPassword = $request->input('newpass1');
        $confirmPassword = $request->input('newpass2');

        if (!Hash::check($currentPassword, $player->getUser()->password)) {
            return ['error' => __('t_ingame.options.msg_password_incorrect')];
        }

        if ($newPassword !== $confirmPassword) {
            return ['error' => __('t_ingame.options.msg_password_mismatch')];
        }

        $length = strlen($newPassword);
        if ($length < 4 || $length > 128) {
            return ['error' => __('t_ingame.options.msg_password_length_invalid')];
        }

        $player->getUser()->forceFill(['password' => Hash::make($newPassword)])->save();

        return ['success' => __('t_ingame.options.msg_settings_saved')];
    }

    /**
     * Process email change request.
     *
     * @param Request $request
     * @param PlayerService $player
     * @return array<string,string>|null
     */
    public function processChangeEmail(Request $request, PlayerService $player): array|null
    {
        $newEmail = $request->input('db_email');

        // Only process if the email field was submitted and filled
        if (empty($newEmail)) {
            return null;
        }

        $confirmEmail = $request->input('db_email_confirm');
        $password = $request->input('db_email_password');

        if ($newEmail !== $confirmEmail) {
            return ['error' => __('t_ingame.options.msg_email_mismatch')];
        }

        if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
            return ['error' => __('t_ingame.options.msg_email_invalid')];
        }

        if (empty($password) || !Hash::check($password, $player->getUser()->password)) {
            return ['error' => __('t_ingame.options.msg_password_incorrect')];
        }

        // Check if email is already taken by another user
        $exists = User::where('email', $newEmail)->where('id', '!=', $player->getId())->exists();
        if ($exists) {
            return ['error' => __('t_ingame.options.msg_email_taken')];
        }

        $player->getUser()->forceFill(['email' => $newEmail])->save();

        return ['success' => __('t_ingame.options.msg_settings_saved')];
    }

    /**
     * Process espionage probes amount save request.
     *
     * @param Request $request
     * @param PlayerService $player
     * @return array<string,string>|null
     */
    public function processEspionageProbesAmount(Request $request, PlayerService $player): array|null
    {
        // Only process if the field is present in the request
        if (!array_key_exists('espionage_probes_amount', $request->all())) {
            return null;
        }

        $amount = $request->input('espionage_probes_amount');
        $currentAmount = $player->getEspionageProbesAmount();

        // Allow empty string to clear the setting
        if ($amount === '' || $amount === null) {
            if ($currentAmount !== null) {
                $player->setEspionageProbesAmount(null);
                $player->save();
                return array('success' => __('t_ingame.options.msg_settings_saved'));
            }
            return null;
        }

        // Validate that it's a positive integer
        $amount = (int) $amount;
        if ($amount < 1) {
            return array('error' => __('t_ingame.options.msg_probes_min_one'));
        }

        if ($amount !== $currentAmount) {
            $player->setEspionageProbesAmount($amount);
            $player->save();
            return array('success' => __('t_ingame.options.msg_settings_saved'));
        }

        return null;
    }

    /**
     * Save handler for index() form.
     *
     * @param Request $request
     * @param PlayerService $player
     * @return RedirectResponse
     */
    public function save(Request $request, PlayerService $player): RedirectResponse
    {
        // Define change handlers.
        $change_handlers = [
            'processChangeUsername',
            'processChangePassword',
            'processChangeEmail',
            'processVacationMode',
            'processEspionageProbesAmount',
            'processDiscoveryWarning',
            'processActivateAutofocus',
            'processPlanetSort',
            'processUserOptions',
        ];

        $hasSuccess = false;
        $successLogout = null;

        // Loop through change handlers and execute all of them.
        foreach ($change_handlers as $method) {
            $change_handler = $this->{$method}($request, $player);
            if ($change_handler) {
                // If any change handler produced an error, immediately redirect with the error message.
                if (!empty($change_handler['error'])) {
                    return redirect()->route('options.index')->with('error', $change_handler['error']);
                }

                if (!empty($change_handler['success_logout'])) {
                    $successLogout = $change_handler['success_logout'];
                }

                if (!empty($change_handler['success'])) {
                    $hasSuccess = true;
                }
            }
        }

        if ($successLogout) {
            return redirect()->route('options.index')->with('success_logout', $successLogout);
        }

        if ($hasSuccess) {
            return redirect()->route('options.index')->with('success', __('t_ingame.options.msg_settings_saved'));
        }

        // No actual change has been detected, return to index page.
        return redirect()->route('options.index');
    }

    /**
     * Persist general, display, and notification preferences into users.options JSON.
     *
     * @return array<string, string>|null
     */
    public function processUserOptions(Request $request, PlayerService $player): array|null
    {
        $payload = $request->all();
        $isFullForm = array_key_exists('submitted_general_settings', $payload)
            || array_key_exists('submitted_display_settings', $payload);

        $boolMap = [
            'disable_chat_bar' => 'disable_chat_bar',
            'disable_outlaw_warning' => 'disable_outlaw_warning',
            'show_mobile_version' => 'show_mobile_version',
            'show_old_dropdowns' => 'show_old_dropdowns',
            'show_detail_overlay' => 'showDetailOverlay',
            'animated_sliders' => 'animatedSliders',
            'animated_overview' => 'animatedOverview',
            'spio_report_pictures' => 'spioReportPictures',
            'auctioneer_notifications' => 'auctioneerNotifications',
            'economy_notifications' => 'economyNotifications',
            'show_activity_minutes' => 'showActivityMinutes',
            'preserve_system_on_planet_change' => 'preserveSystemOnPlanetChange',
        ];

        $user = $player->getUser();
        $current = $user->getOptionsWithDefaults();
        $updated = $current;

        foreach ($boolMap as $optionKey => $inputName) {
            if ($isFullForm || array_key_exists($inputName, $payload)) {
                $updated[$optionKey] = $request->has($inputName);
            }
        }

        $popupsInput = $request->input('popups');
        $hasPopups = is_array($popupsInput);
        if ($isFullForm || $hasPopups) {
            $updated['popups_notices'] = $hasPopups && !empty($popupsInput['notices']);
            $updated['popups_combatreport'] = $hasPopups && !empty($popupsInput['combatreport']);
        }

        if (array_key_exists('eventsShow', $payload)) {
            $eventsShow = (int) $request->input('eventsShow', 1);
            if (in_array($eventsShow, [1, 2, 3], true)) {
                $updated['events_show'] = $eventsShow;
            }
        }

        if (array_key_exists('msgResultsPerPage', $payload)) {
            $perPage = (int) $request->input('msgResultsPerPage', 10);
            if (in_array($perPage, [10, 25, 50], true)) {
                $updated['msg_results_per_page'] = $perPage;
            }
        }

        if ($updated !== $current) {
            $user->options = $updated;
            $user->save();

            return ['success' => __('t_ingame.options.msg_settings_saved')];
        }

        return null;
    }

    /**
     * Persist individual UI toggle preferences sent by legacy AJAX changeSetting() calls.
     */
    public function ajaxChangeSetting(Request $request, PlayerService $player): JsonResponse
    {
        $key = (string) $request->input('key', '');
        $allowedKeys = ['hideBanner', 'planetOrderLocked', 'headerImage', 'customPlanetOrder'];

        if (!in_array($key, $allowedKeys, true)) {
            return response()->json([
                'error' => true,
                'message' => __('t_ingame.shared.error'),
                'newToken' => csrf_token(),
            ], 422);
        }

        $user = $player->getUser();
        $options = $user->getOptionsWithDefaults();
        $options['ui_' . $key] = $request->input('value');
        $user->options = $options;
        $user->save();

        return response()->json([
            'error' => false,
            'message' => '',
            'newToken' => csrf_token(),
        ]);
    }
}
