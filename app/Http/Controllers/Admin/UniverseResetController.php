<?php

namespace OGame\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\View\View;
use OGame\Http\Controllers\OGameController;
use OGame\Models\Alliance;
use OGame\Models\FleetMission;
use OGame\Models\Planet;
use OGame\Models\User;
use Throwable;

class UniverseResetController extends OGameController
{
    /**
     * Show the universe reset page.
     */
    public function index(): View
    {
        $stats = [
            'users' => User::count(),
            'planets' => Planet::count(),
            'active_missions' => FleetMission::where('processed', false)->count(),
            'alliances' => Alliance::count(),
        ];

        return view('ingame.admin.reset-universe', [
            'stats' => $stats,
        ]);
    }

    /**
     * Execute the universe reset.
     */
    public function reset(Request $request): RedirectResponse
    {
        $confirmation = strtoupper(trim((string) $request->input('confirmation')));

        if ($confirmation !== 'RESET') {
            return redirect()
                ->route('admin.reset-universe.index')
                ->with('error', 'Le mot de confirmation est incorrect. Vous devez saisir exactement RESET en majuscules.');
        }

        try {
            $exitCode = Artisan::call('ogamex:reset:universe', [
                '--confirm' => 'RESET',
            ]);

            if ($exitCode === 0) {
                return redirect()
                    ->route('admin.reset-universe.index')
                    ->with('success', 'L\'univers a été réinitialisé avec succès ! Toutes les planètes, colonies, flottes et classements ont été remis à zéro.');
            }

            return redirect()
                ->route('admin.reset-universe.index')
                ->with('error', 'Une erreur est survenue lors de la réinitialisation de l\'univers (Code de sortie: ' . $exitCode . ').');
        } catch (Throwable $e) {
            return redirect()
                ->route('admin.reset-universe.index')
                ->with('error', 'Erreur critique lors de la réinitialisation : ' . $e->getMessage());
        }
    }
}
