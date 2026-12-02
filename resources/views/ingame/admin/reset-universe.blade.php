@extends('ingame.layouts.main')

@section('content')

    @if (session('success'))
        <div class="alert alert-success" style="background: rgba(46, 204, 113, 0.2); border: 1px solid #2ecc71; color: #2ecc71; padding: 12px; border-radius: 4px; margin-bottom: 15px;">
            ✔ {{ session('success') }}
        </div>
    @endif

    @if (session('error'))
        <div class="alert alert-danger" style="background: rgba(231, 76, 60, 0.2); border: 1px solid #e74c3c; color: #e74c3c; padding: 12px; border-radius: 4px; margin-bottom: 15px;">
            ✖ {{ session('error') }}
        </div>
    @endif

    <div id="resourcesettingscomponent" class="maincontent">
        <div id="planet" class="shortHeader">
            <h2>⚠️ Réinitialisation Complète de l'Univers</h2>
        </div>

        <div id="buttonz">
            <div class="header">
                <h2>⚠️ Remettre à zéro l'univers</h2>
            </div>
            <div class="content">
                <div class="buddylistContent" style="margin-bottom: 40px; padding: 15px;">

                    {{-- Warning Banner --}}
                    <div style="background: rgba(231, 76, 60, 0.15); border: 2px solid #e74c3c; border-radius: 6px; padding: 16px; margin-bottom: 20px;">
                        <h3 style="color: #e74c3c; margin: 0 0 10px 0; font-size: 16px;">
                            🛑 ATTENTION : ACTION IRRÉVERSIBLE
                        </h3>
                        <p style="color: #f5b7b1; font-size: 12px; line-height: 1.6; margin: 0 0 10px 0;">
                            Cette opération va remettre l'intégralité du serveur à l'état du premier jour :
                        </p>
                        <ul style="color: #eaeded; font-size: 11px; line-height: 1.6; margin: 0; padding-left: 20px;">
                            <li><strong>Suppression de toutes les planètes, lunes et colonies</strong> (les planètes mères seront recréées pour chaque joueur).</li>
                            <li><strong>Suppression de toutes les flottes</strong> (en vol ou stationnées) et de toutes les défenses.</li>
                            <li><strong>Suppression de toutes les files d'attente</strong> (bâtiments, recherches, chantiers spatiaux).</li>
                            <li><strong>Réinitialisation des formes de vie</strong> (bâtiments, arbres de recherche, découvertes et XP remis à zéro).</li>
                            <li><strong>Réinitialisation des classements et points</strong> (Highscores recalculés à partir de 0).</li>
                            <li><strong>Suppression des messages, rapports de combat et d'espionnage</strong>.</li>
                            <li><strong>Dissolution des alliances et pactes</strong>.</li>
                            <li><em>Les comptes joueurs (identifiants, mots de passe, rôles d'administrateur) sont PRÉSERVÉS.</em></li>
                        </ul>
                    </div>

                    {{-- Universe Statistics --}}
                    <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin-bottom: 25px;">
                        <div style="background: rgba(15, 23, 42, 0.8); border: 1px solid #334155; border-radius: 6px; padding: 12px; text-align: center;">
                            <div style="font-size: 20px; font-weight: bold; color: #38bdf8;">{{ number_format($stats['users']) }}</div>
                            <div style="font-size: 11px; color: #94a3b8; margin-top: 4px;">Comptes Joueurs</div>
                        </div>
                        <div style="background: rgba(15, 23, 42, 0.8); border: 1px solid #334155; border-radius: 6px; padding: 12px; text-align: center;">
                            <div style="font-size: 20px; font-weight: bold; color: #f59e0b;">{{ number_format($stats['planets']) }}</div>
                            <div style="font-size: 11px; color: #94a3b8; margin-top: 4px;">Planètes & Lunes</div>
                        </div>
                        <div style="background: rgba(15, 23, 42, 0.8); border: 1px solid #334155; border-radius: 6px; padding: 12px; text-align: center;">
                            <div style="font-size: 20px; font-weight: bold; color: #ec4899;">{{ number_format($stats['active_missions']) }}</div>
                            <div style="font-size: 11px; color: #94a3b8; margin-top: 4px;">Flottes en transit</div>
                        </div>
                        <div style="background: rgba(15, 23, 42, 0.8); border: 1px solid #334155; border-radius: 6px; padding: 12px; text-align: center;">
                            <div style="font-size: 20px; font-weight: bold; color: #a855f7;">{{ number_format($stats['alliances']) }}</div>
                            <div style="font-size: 11px; color: #94a3b8; margin-top: 4px;">Alliances</div>
                        </div>
                    </div>

                    {{-- Confirmation Form with double check --}}
                    <form action="{{ route('admin.reset-universe.execute') }}" method="POST" onsubmit="return validateResetConfirmation(event);">
                        @csrf
                        <div style="background: rgba(0, 0, 0, 0.4); border: 1px solid #475569; border-radius: 6px; padding: 20px; text-align: center;">
                            <p style="color: #fff; font-size: 13px; margin: 0 0 12px 0;">
                                Pour confirmer cette réinitialisation irréversible, veuillez taper le mot <strong>RESET</strong> ci-dessous :
                            </p>
                            <div style="margin-bottom: 16px;">
                                <input type="text" name="confirmation" id="reset_confirmation_input" placeholder="Tapez RESET ici..." autocomplete="off" style="width: 250px; padding: 10px 14px; font-size: 14px; font-weight: bold; letter-spacing: 2px; text-align: center; border: 2px solid #e74c3c; border-radius: 4px; background: #0f172a; color: #fff; text-transform: uppercase;">
                            </div>
                            <div>
                                <button type="submit" id="reset_submit_button" class="btn_blue" style="background: #c0392b; color: #fff; border: 1px solid #962d22; padding: 12px 30px; font-size: 13px; font-weight: bold; border-radius: 4px; cursor: pointer;">
                                    💥 REMETTRE À ZÉRO L'UNIVERS MAINTENANT
                                </button>
                            </div>
                        </div>
                    </form>

                </div>
            </div>
            <div class="footer"></div>
        </div>
    </div>

    <script type="text/javascript">
        function validateResetConfirmation(e) {
            var val = document.getElementById('reset_confirmation_input').value.trim().toUpperCase();
            if (val !== 'RESET') {
                alert('Veuillez saisir exactement le mot RESET pour valider la réinitialisation.');
                e.preventDefault();
                return false;
            }

            return confirm('⚠️ DERNIÈRE CHANCE :\n\nÊtes-vous absolument sûr de vouloir réinitialiser entièrement l\'univers ?\nToutes les planètes, colonies et flottes seront détruites et remises au jour 1.');
        }
    </script>
@endsection
