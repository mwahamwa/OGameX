<?php

use Illuminate\Support\Facades\Route;
use OGame\Http\Controllers\Admin\ActivityLogsController;
use OGame\Http\Controllers\Admin\CronTasksController;
use OGame\Http\Controllers\Admin\DeveloperShortcutsController;
use OGame\Http\Controllers\Admin\FleetTimingController;
use OGame\Http\Controllers\Admin\ModulesController;
use OGame\Http\Controllers\Admin\RulesController as AdminRulesController;
use OGame\Http\Controllers\Admin\ServerAdministrationController;
use OGame\Http\Controllers\Admin\ServerSettingsController as AdminServerSettingsController;
use OGame\Http\Controllers\Admin\UniverseResetController;
use OGame\Http\Controllers\AllianceController;
use OGame\Http\Controllers\AllianceDepotController;
use OGame\Http\Controllers\ArtifactShopController;
use OGame\Http\Controllers\BuddiesController;
use OGame\Http\Controllers\ChangeNickController;
use OGame\Http\Controllers\CharacterClassController;
use OGame\Http\Controllers\ChatController;
use OGame\Http\Controllers\CombatSimulatorController;
use OGame\Http\Controllers\DefenseController;
use OGame\Http\Controllers\DirectivesController;
use OGame\Http\Controllers\EmpireController;
use OGame\Http\Controllers\FacilitiesController;
use OGame\Http\Controllers\FleetController;
use OGame\Http\Controllers\FleetEventsController;
use OGame\Http\Controllers\GalaxyController;
use OGame\Http\Controllers\HallOfFameController;
use OGame\Http\Controllers\HighscoreController;
use OGame\Http\Controllers\JumpGateController;
use OGame\Http\Controllers\LanguageController;
use OGame\Http\Controllers\LifeformController;
use OGame\Http\Controllers\MerchantController;
use OGame\Http\Controllers\MessagesController;
use OGame\Http\Controllers\NotesController;
use OGame\Http\Controllers\OptionsController;
use OGame\Http\Controllers\OverviewController;
use OGame\Http\Controllers\PaymentController;
use OGame\Http\Controllers\PhalanxController;
use OGame\Http\Controllers\PlanetAbandonController;
use OGame\Http\Controllers\PlanetMoveController;
use OGame\Http\Controllers\PremiumController;
use OGame\Http\Controllers\ProductionQueueController;
use OGame\Http\Controllers\ProfileController;
use OGame\Http\Controllers\ResearchController;
use OGame\Http\Controllers\ResourcesController;
use OGame\Http\Controllers\RulesController;
use OGame\Http\Controllers\SearchController;
use OGame\Http\Controllers\ServerSettingsController;
use OGame\Http\Controllers\ShipyardController;
use OGame\Http\Controllers\ShopController;
use OGame\Http\Controllers\TechtreeController;
use OGame\Http\Controllers\TwoFactorAuthenticationController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::permanentRedirect('/', '/overview');

// Language switcher — accessible to both guests and authenticated users.
Route::get('/lang/{lang}', [LanguageController::class, 'switchLang'])->name('language.switch');

// Public AJAX endpoints (no auth required).
Route::get('/ajax/main/rules', [RulesController::class, 'ajaxRules'])->name('rules.ajax');
Route::get('/ajax/main/legal', [RulesController::class, 'ajaxLegal'])->name('legal.ajax');
Route::get('/ajax/main/privacy-policy', [RulesController::class, 'ajaxPrivacyPolicy'])->name('privacypolicy.ajax');
Route::get('/ajax/main/terms', [RulesController::class, 'ajaxTerms'])->name('terms.ajax');
Route::get('/ajax/main/contact', [RulesController::class, 'ajaxContact'])->name('contact.ajax');

// Group: all logged in pages:
Route::middleware(['auth', 'banned', 'globalgame', 'locale', 'firstlogin'])->group(function () {
    // Overview
    Route::get('/overview', [OverviewController::class, 'index'])->name('overview.index');

    // Empire Overview
    Route::get('/empire', [EmpireController::class, 'index'])->name('empire.index');

    // Resources
    Route::get('/resources', [ResourcesController::class, 'index'])->name('resources.index');
    Route::get('/resources/settings', [ResourcesController::class, 'settings'])->name('resources.settings');
    Route::post('/resources/settings', [ResourcesController::class, 'settingsUpdate'])->name('resources.settingsUpdate');
    Route::get('/ajax/resources', [ResourcesController::class, 'ajax'])->name('resources.ajax');
    Route::get('/resources/add-buildrequest', [ResourcesController::class, 'addBuildRequest'])->name('resources.addbuildrequest');
    Route::post('/resources/add-buildrequest', [ResourcesController::class, 'addBuildRequest'])->name('resources.addbuildrequest.post');
    Route::post('/resources/downgrade', [ResourcesController::class, 'downgradeBuildRequest'])->name('resources.downgrade');
    Route::post('/resources/cancel-buildrequest', [ResourcesController::class, 'cancelBuildRequest'])->name('resources.cancelbuildrequest');

    // Facilities
    Route::get('/facilities', [FacilitiesController::class, 'index'])->name('facilities.index');
    Route::get('/ajax/facilities', [FacilitiesController::class, 'ajax'])->name('facilities.ajax');
    Route::get('/facilities/add-buildrequest', [FacilitiesController::class, 'addBuildRequest'])->name('facilities.addbuildrequest');
    Route::post('/facilities/add-buildrequest', [FacilitiesController::class, 'addBuildRequest'])->name('facilities.addbuildrequest.post');
    Route::post('/facilities/downgrade', [FacilitiesController::class, 'downgradeBuildRequest'])->name('facilities.downgrade');
    Route::post('/facilities/cancel-buildrequest', [FacilitiesController::class, 'cancelBuildRequest'])->name('facilities.cancelbuildrequest');
    Route::post('/ajax/facilities/halve-building', [FacilitiesController::class, 'halveBuilding'])->name('facilities.halvebuilding');
    Route::post('/ajax/facilities/complete-building', [FacilitiesController::class, 'completeBuilding'])->name('facilities.completebuilding');
    Route::post('/ajax/facilities/start-repairs', [FacilitiesController::class, 'startRepairs'])->name('facilities.startrepairs');
    Route::post('/ajax/facilities/complete-repairs', [FacilitiesController::class, 'completeRepairs'])->name('facilities.completerepairs');
    Route::post('/ajax/facilities/burn-wreck-field', [FacilitiesController::class, 'burnWreckField'])->name('facilities.burnwreckfield');
    Route::get('/ajax/facilities/wreck-field-status', [FacilitiesController::class, 'getWreckFieldStatus'])->name('facilities.wreckfieldstatus');
    Route::get('/ajax/facilities/destroy-rockets', [FacilitiesController::class, 'destroyRocketsOverlay'])->name('facilities.destroy-rockets-overlay');
    Route::post('/ajax/facilities/destroy-rockets', [FacilitiesController::class, 'destroyRockets'])->name('facilities.destroy-rockets');

    // Research
    Route::get('/research', [ResearchController::class, 'index'])->name('research.index');
    Route::get('/ajax/research', [ResearchController::class, 'ajax'])->name('research.ajax');
    Route::get('/research/add-buildrequest', [ResearchController::class, 'addBuildRequest'])->name('research.addbuildrequest');
    Route::post('/research/add-buildrequest', [ResearchController::class, 'addBuildRequest'])->name('research.addbuildrequest.post');
    Route::post('/research/cancel-buildrequest', [ResearchController::class, 'cancelBuildRequest'])->name('research.cancelbuildrequest');
    Route::post('/ajax/research/halve-research', [ResearchController::class, 'halveResearch'])->name('research.halveresearch');
    Route::post('/ajax/research/complete-research', [ResearchController::class, 'completeResearch'])->name('research.completeresearch');

    // Shipyard
    Route::get('/shipyard', [ShipyardController::class, 'index'])->name('shipyard.index');
    Route::get('/ajax/shipyard', [ShipyardController::class, 'ajax'])->name('shipyard.ajax');
    Route::post('/shipyard/add-buildrequest', [ShipyardController::class, 'addBuildRequest'])->name('shipyard.addbuildrequest');
    Route::post('/ajax/shipyard/halve-unit', [ShipyardController::class, 'halveUnit'])->name('shipyard.halveunit');
    Route::post('/ajax/shipyard/complete-unit', [ShipyardController::class, 'completeUnit'])->name('shipyard.completeunit');

    // Defense
    Route::get('/defense', [DefenseController::class, 'index'])->name('defense.index');
    Route::get('/ajax/defense', [DefenseController::class, 'ajax'])->name('defense.ajax');
    Route::post('/defense/add-buildrequest', [DefenseController::class, 'addBuildRequest'])->name('defense.addbuildrequest');

    // Techtree
    Route::get('/ajax/techtree', [TechtreeController::class, 'ajax'])->name('techtree.ajax');

    // Lifeforms
    Route::get('/lifeforms', [LifeformController::class, 'index'])->name('lifeforms.index');
    Route::get('/lifeforms/buildings', [LifeformController::class, 'buildings'])->name('lifeforms.buildings');
    Route::match(['get', 'post'], '/lifeforms/buildings/ajax', [LifeformController::class, 'buildingsAjax'])->name('lifeforms.buildings.ajax');
    Route::post('/lifeforms/buildings/build', [LifeformController::class, 'build'])->name('lifeforms.buildings.build');
    Route::get('/lifeforms/research', [LifeformController::class, 'research'])->name('lifeforms.research');
    Route::match(['get', 'post'], '/lifeforms/research/ajax', [LifeformController::class, 'researchAjax'])->name('lifeforms.research.ajax');
    Route::post('/lifeforms/research/upgrade', [LifeformController::class, 'upgradeTech'])->name('lifeforms.research.upgrade');
    Route::post('/lifeforms/choose-race', [LifeformController::class, 'chooseRace'])->name('lifeforms.choose-race');
    Route::post('/lifeforms/research/reroll-random', [LifeformController::class, 'rerollRandom'])->name('lifeforms.research.reroll-random');
    Route::post('/lifeforms/research/swap-artifacts', [LifeformController::class, 'swapArtifacts'])->name('lifeforms.research.swap-artifacts');
    Route::post('/lifeforms/research/reset-tier', [LifeformController::class, 'resetTier'])->name('lifeforms.research.reset-tier');
    Route::get('/lifeforms/bonuses', [LifeformController::class, 'bonuses'])->name('lifeforms.bonuses');

    // Artifact Shop
    Route::get('/artifact-shop', [ArtifactShopController::class, 'index'])->name('artifactshop.index');
    Route::post('/artifact-shop/buy', [ArtifactShopController::class, 'buy'])->name('artifactshop.buy');

    // Fleet
    Route::get('/fleet', [FleetController::class, 'index'])->name('fleet.index');
    Route::get('/fleet/movement', [FleetController::class, 'movement'])->name('fleet.movement');

    Route::post('/ajax/fleet/dispatch/check-target', [FleetController::class, 'dispatchCheckTarget'])->name('fleet.dispatch.checktarget');
    Route::post('/ajax/fleet/dispatch/send-fleet', [FleetController::class, 'dispatchSendFleet'])->name('fleet.dispatch.sendfleet');
    Route::post('/ajax/fleet/dispatch/send-mini-fleet', [FleetController::class, 'dispatchSendMiniFleet'])->name('fleet.dispatch.sendminifleet');
    Route::post('/ajax/fleet/dispatch/recycle-all-debris', [FleetController::class, 'recycleAllDebris'])->name('fleet.dispatch.recyclealldebris');
    Route::post('/ajax/fleet/dispatch/recall-fleet', [FleetController::class, 'dispatchRecallFleet'])->name('fleet.dispatch.recallfleet');
    Route::post('/ajax/fleet/tactical-retreat', [FleetController::class, 'updateTacticalRetreat'])->name('fleet.tacticalretreat');

    // ACS Fleet Unions
    Route::post('/ajax/fleet/union/create', [FleetController::class, 'createUnion'])->name('fleet.union.create');
    Route::post('/ajax/fleet/union/join', [FleetController::class, 'joinUnion'])->name('fleet.union.join');
    Route::get('/ajax/fleet/union/available', [FleetController::class, 'getAvailableUnions'])->name('fleet.union.available');
    Route::get('/overlay/fleet/federation', [FleetController::class, 'federationOverlay'])->name('fleet.federation.overlay');

    // Fleet Templates (Standard Fleets)
    Route::get('/ajax/fleet/templates', [FleetController::class, 'getTemplates'])->name('fleet.templates.index');
    Route::post('/ajax/fleet/templates', [FleetController::class, 'saveTemplate'])->name('fleet.templates.store');
    Route::delete('/ajax/fleet/templates/{id}', [FleetController::class, 'deleteTemplate'])->name('fleet.templates.delete');

    // Combat Simulator
    Route::get('/simulator', [CombatSimulatorController::class, 'index'])->name('simulator.index');
    Route::post('/ajax/simulator/simulate', [CombatSimulatorController::class, 'simulate'])->middleware('throttle:10,1')->name('simulator.simulate');

    Route::get('/ajax/fleet/eventbox/fetch', [FleetEventsController::class, 'fetchEventBox'])->name('fleet.eventbox.fetch');
    Route::get('/ajax/fleet/eventlist/fetch', [FleetEventsController::class, 'fetchEventList'])->name('fleet.eventlist.fetch');
    Route::post('/ajax/fleet/eventlist/checkevents', [FleetEventsController::class, 'checkEvents'])->name('fleet.eventlist.checkevents');

    // Galaxy
    Route::get('/galaxy', [GalaxyController::class, 'index'])->name('galaxy.index');
    Route::post('/ajax/galaxy', [GalaxyController::class, 'ajax'])->name('galaxy.ajax');
    Route::post('/ajax/galaxy/discover', [GalaxyController::class, 'discover'])->name('galaxy.discover');
    Route::post('/ajax/galaxy/discover-system', [GalaxyController::class, 'discoverSystem'])->name('galaxy.discover-system');
    Route::post('/ajax/galaxy/spy-system', [GalaxyController::class, 'spySystem'])->name('galaxy.spy-system');
    Route::get('/overlay/galaxy/missile-attack', [GalaxyController::class, 'missileAttackOverlay'])->name('galaxy.missile-attack.overlay');
    Route::post('/ajax/galaxy/missile-attack', [GalaxyController::class, 'missileAttack'])->name('galaxy.missile-attack');

    // Phalanx
    Route::post('/ajax/phalanx/scan', [PhalanxController::class, 'scan'])->name('phalanx.scan');
    Route::post('/ajax/phalanx/scan-system', [PhalanxController::class, 'scanSystem'])->name('phalanx.scan-system');

    // Jump Gate
    Route::get('/ajax/jumpgate', [JumpGateController::class, 'index'])->name('jumpgate.index');
    Route::post('/ajax/jumpgate/execute', [JumpGateController::class, 'executeJump'])->name('jumpgate.execute');
    Route::post('/ajax/jumpgate/set-default-target', [JumpGateController::class, 'setDefaultTarget'])->name('jumpgate.setdefaulttarget');

    // Alliance Depot
    Route::get('/ajax/alliance-depot', [AllianceDepotController::class, 'index'])->name('alliance-depot.index');
    Route::post('/ajax/alliance-depot/send-supply-rocket', [AllianceDepotController::class, 'sendSupplyRocket'])->name('alliance-depot.send-supply-rocket');

    // Messages
    Route::get('/messages', [MessagesController::class, 'index'])->name('messages.index');
    Route::post('/messages', [MessagesController::class, 'post'])->name('messages.post');
    Route::get('/ajax/messages', [MessagesController::class, 'ajaxGetTabContents'])->name('messages.ajax.gettabcontents');
    Route::get('/ajax/messages/{messageId}', [MessagesController::class, 'ajaxGetMessage'])->name('messages.ajax.getmessage');
    Route::get('/overlay/messages/share/{messageId}', [MessagesController::class, 'shareOverlay'])->name('messages.share.overlay');

    // Misc
    Route::get('/merchant', [MerchantController::class, 'index'])->name('merchant.index');
    Route::get('/merchant/resource-market', [MerchantController::class, 'resourceMarket'])->name('merchant.resource-market');
    Route::post('/merchant/buy-resources', [MerchantController::class, 'buyResources'])->name('merchant.buy-resources');
    Route::get('/merchant/market/{type}', [MerchantController::class, 'showMarket'])->name('merchant.market');
    Route::post('/merchant/call', [MerchantController::class, 'callMerchant'])->name('merchant.call');
    Route::post('/merchant/trade', [MerchantController::class, 'executeTrade'])->name('merchant.trade');
    Route::post('/merchant/dismiss', [MerchantController::class, 'dismissMerchant'])->name('merchant.dismiss');
    Route::get('/merchant/scrap', [MerchantController::class, 'scrap'])->name('merchant.scrap');
    Route::post('/merchant/scrap/bargain', [MerchantController::class, 'scrapBargain'])->name('merchant.scrap.bargain');
    Route::post('/merchant/scrap/execute', [MerchantController::class, 'scrapExecute'])->name('merchant.scrap.execute');
    Route::get('/merchant/auctioneer', [MerchantController::class, 'auctioneer'])->name('merchant.auctioneer');
    Route::post('/merchant/auctioneer/bid', [MerchantController::class, 'bidAuctioneer'])->name('merchant.auctioneer.bid');
    Route::get('/merchant/import-export', [MerchantController::class, 'importExport'])->name('merchant.import-export');
    Route::post('/merchant/import-export/buy', [MerchantController::class, 'buyImportExport'])->name('merchant.import-export.buy');
    Route::post('/merchant/import-export/reroll', [MerchantController::class, 'rerollImportExport'])->name('merchant.import-export.reroll');

    Route::get('/alliance', [AllianceController::class, 'index'])->name('alliance.index');
    Route::get('/alliance/apply/{alliance_id}', [AllianceController::class, 'showApplicationForm'])->name('alliance.application.form');
    Route::get('/alliance/info/{alliance_id}', [AllianceController::class, 'info'])->name('alliance.info');
    Route::get('/ajax/alliance/create', [AllianceController::class, 'ajaxCreate'])->name('alliance.ajax.create');
    Route::get('/ajax/alliance/overview', [AllianceController::class, 'ajaxOverview'])->name('alliance.ajax.overview');
    Route::get('/ajax/alliance/management', [AllianceController::class, 'ajaxManagement'])->name('alliance.ajax.management');
    Route::get('/ajax/alliance/broadcast', [AllianceController::class, 'ajaxBroadcast'])->name('alliance.ajax.broadcast');
    Route::get('/ajax/alliance/applications', [AllianceController::class, 'ajaxApplications'])->name('alliance.ajax.applications');
    Route::get('/ajax/alliance/classes', [AllianceController::class, 'ajaxClasses'])->name('alliance.ajax.classes');
    Route::post('/ajax/alliance/classes/select', [AllianceController::class, 'selectClass'])->name('alliance.classes.select');
    Route::get('/ajax/alliance/new-application', [AllianceController::class, 'ajaxNewApplication'])->name('alliance.ajax.new-application');
    Route::get('/ajax/alliance/handle-application/{alliance_id}', [AllianceController::class, 'ajaxHandleApplication'])->name('alliance.ajax.handleapplication');
    Route::post('/alliance/store', [AllianceController::class, 'store'])->name('alliance.store');
    Route::post('/alliance/apply', [AllianceController::class, 'apply'])->name('alliance.apply');
    Route::post('/alliance/action', [AllianceController::class, 'action'])->name('alliance.action');
    Route::post('/alliance/rank/create', [AllianceController::class, 'createRank'])->name('alliance.rank.create');
    Route::post('/alliance/members/kick', [AllianceController::class, 'kickMemberAction'])->name('alliance.members.kick');
    Route::post('/alliance/members/assign-rank', [AllianceController::class, 'assignRankAction'])->name('alliance.members.assign-rank');
    Route::post('/alliance/text/update', [AllianceController::class, 'updateAllianceText'])->name('alliance.text.update');
    Route::post('/alliance/war/declare', [AllianceController::class, 'declareWar'])->name('alliance.war.declare');
    Route::post('/alliance/war/ceasefire', [AllianceController::class, 'requestCeasefire'])->name('alliance.war.ceasefire');
    Route::post('/alliance/pact/propose', [AllianceController::class, 'proposePact'])->name('alliance.pact.propose');
    Route::post('/alliance/pact/accept', [AllianceController::class, 'acceptPact'])->name('alliance.pact.accept');
    Route::post('/alliance/beacon/deploy', [AllianceController::class, 'deployBeacon'])->name('alliance.beacon.deploy');

    // Tournament & Seasonal Leagues

    Route::get('/shop', [ShopController::class, 'index'])->name('shop.index');
    Route::post('/shop/buy', [ShopController::class, 'buy'])->name('shop.buy');
    Route::post('/shop/activate', [ShopController::class, 'activate'])->name('shop.activate');

    // Character Class
    Route::get('/characterclass', [CharacterClassController::class, 'index'])->name('characterclass.index');
    Route::post('/characterclass/select', [CharacterClassController::class, 'selectClass'])->name('characterclass.select');
    Route::post('/characterclass/deselect', [CharacterClassController::class, 'deselectClass'])->name('characterclass.deselect');

    Route::get('/options', [OptionsController::class, 'index'])->name('options.index');
    Route::post('/options', [OptionsController::class, 'save'])->name('options.save');
    Route::post('/ajax/options/change-setting', [OptionsController::class, 'ajaxChangeSetting'])->name('options.ajax.change-setting');
    Route::post('/options/two-factor/enable', [TwoFactorAuthenticationController::class, 'enable'])->name('options.two-factor.enable');
    Route::post('/options/two-factor/confirm', [TwoFactorAuthenticationController::class, 'confirm'])->name('options.two-factor.confirm');
    Route::post('/options/two-factor/disable', [TwoFactorAuthenticationController::class, 'disable'])->name('options.two-factor.disable');
    Route::post('/options/two-factor/recovery-codes/view', [TwoFactorAuthenticationController::class, 'recoveryCodes'])->name('options.two-factor.recovery-codes');
    Route::post('/options/two-factor/recovery-codes', [TwoFactorAuthenticationController::class, 'regenerateRecoveryCodes'])->name('options.two-factor.regenerate-recovery-codes');

    Route::get('/highscore', [HighscoreController::class, 'index'])->name('highscore.index');
    Route::post('/ajax/highscore', [HighscoreController::class, 'ajax'])->name('highscore.ajax');

    // Hall of Fame & Combat Statistics
    Route::get('/hall-of-fame', [HallOfFameController::class, 'index'])->name('halloffame.index');
    Route::get('/hall-of-fame/{id}', [HallOfFameController::class, 'show'])->name('halloffame.show');

    Route::impersonate();

    // Chat
    Route::get('/chat', [ChatController::class, 'index'])->name('chat.index');
    Route::post('/chat/send', [ChatController::class, 'sendMessage'])->middleware('throttle:20,1')->name('chat.send');
    Route::post('/chat/history', [ChatController::class, 'getHistory'])->middleware('throttle:60,1')->name('chat.history');
    Route::post('/chat/more', [ChatController::class, 'loadMore'])->middleware('throttle:60,1')->name('chat.more');
    Route::post('/chat/read', [ChatController::class, 'markRead'])->middleware('throttle:60,1')->name('chat.read');
    Route::post('/chat/visibility', [ChatController::class, 'toggleVisibility'])->middleware('throttle:60,1')->name('chat.visibility');
    Route::post('/chat/report', [ChatController::class, 'reportMessage'])->middleware('throttle:10,1')->name('chat.report');

    Route::get('/buddies', [BuddiesController::class, 'index'])->name('buddies.index');
    Route::post('/buddies', [BuddiesController::class, 'post'])->name('buddies.post');
    Route::get('/buddies/request-dialog', [BuddiesController::class, 'showRequestDialog'])->name('buddies.requestdialog');
    Route::post('/buddies/send-request', [BuddiesController::class, 'sendRequest'])->name('buddies.sendrequest');
    Route::post('/buddies/ignore', [BuddiesController::class, 'ignorePlayer'])->name('buddies.ignore');
    Route::post('/buddies/unignore', [BuddiesController::class, 'unignorePlayer'])->name('buddies.unignore');
    Route::get('/buddies/online', [BuddiesController::class, 'getOnlineBuddies'])->name('buddies.online');

    Route::get('/productionqueue', [ProductionQueueController::class, 'index'])->name('productionqueue.index');
    Route::get('/rewards', [ProductionQueueController::class, 'index'])->name('rewards.index');
    Route::get('/directives/layer', [DirectivesController::class, 'layer'])->name('directives.layer');
    Route::match(['get', 'post'], '/directives/action', [DirectivesController::class, 'action'])->name('directives.action');
    Route::get('/directives', [DirectivesController::class, 'index'])->name('directives.index');
    Route::get('/planet-move', [PlanetMoveController::class, 'index'])->name('planetMove.index');
    Route::post('/ajax/planet-move', [PlanetMoveController::class, 'move'])->name('planetMove.move');
    Route::post('/ajax/planet-move/cancel', [PlanetMoveController::class, 'cancel'])->name('planetMove.cancel');

    Route::get('/overlay/search', [SearchController::class, 'overlay'])->name('search.overlay');
    Route::post('/ajax/search', [SearchController::class, 'search'])->name('search.ajax');

    Route::match(['get', 'post'], '/overlay/notes', [NotesController::class, 'overlay'])->name('notes.overlay');
    Route::get('/overlay/notes/view', [NotesController::class, 'view'])->name('notes.view');
    Route::post('/ajax/notes/create', [NotesController::class, 'ajaxCreate'])->name('notes.ajax.create');

    Route::get('/overlay/planet-abandon', [PlanetAbandonController::class, 'overlay'])->name('planetabandon.overlay');
    Route::post('ajax/planet-abandon/rename', [PlanetAbandonController::class, 'rename'])->name('planetabandon.rename');
    Route::post('ajax/planet-abandon/abandon-confirm', [PlanetAbandonController::class, 'abandonConfirm'])->name('planetabandon.abandon.confirm');
    Route::post('ajax/planet-abandon/abandon', [PlanetAbandonController::class, 'abandon'])->name('planetabandon.abandon');

    Route::get('/overlay/changenick', [ChangeNickController::class, 'overlay'])->name('changenick.overlay');
    Route::post('ajax/changenick/rename', [ChangeNickController::class, 'rename'])->name('changenick.rename');

    Route::get('/overlay/payment', [PaymentController::class, 'overlay'])->name('payment.overlay');
    Route::get('/overlay/payment/iframe', [PaymentController::class, 'iframe'])->name('payment.iframesrc');

    Route::get('/overlay/server-settings', [ServerSettingsController::class, 'overlay'])->name('serversettings.overlay');

    Route::get('/premium', [PremiumController::class, 'index'])->name('premium.index');
    Route::get('ajax/premium', [PremiumController::class, 'ajax'])->name('premium.ajax');
    Route::post('/premium/hire', [PremiumController::class, 'hire'])->name('premium.hire');
    Route::post('/premium/hire-pack', [PremiumController::class, 'hirePack'])->name('premium.hirePack');

    // Player Profile & Achievements (Phase 2)
    Route::get('/profile', [ProfileController::class, 'index'])->name('profile.index');
    Route::get('/profile/{id}', [ProfileController::class, 'show'])->name('profile.show');
    Route::post('/profile/set-title', [ProfileController::class, 'setTitle'])->name('profile.setTitle');
    Route::post('/profile/set-badge', [ProfileController::class, 'setBadge'])->name('profile.setBadge');
});

// Group: all logged in pages:
Route::middleware(['auth', 'globalgame', 'locale', 'admin'])->group(function () {
    // Universe Reset
    Route::get('/admin/reset-universe', [UniverseResetController::class, 'index'])->name('admin.reset-universe.index');
    Route::post('/admin/reset-universe', [UniverseResetController::class, 'reset'])->name('admin.reset-universe.execute');

    // Server settings
    Route::get('/admin/server-settings', [AdminServerSettingsController::class, 'index'])->name('admin.serversettings.index');
    Route::post('/admin/server-settings', [AdminServerSettingsController::class, 'update'])->name('admin.serversettings.update');

    // Rules
    Route::get('/admin/rules', [AdminRulesController::class, 'index'])->name('admin.rules.index');
    Route::post('/admin/rules', [AdminRulesController::class, 'update'])->name('admin.rules.update');

    // Fleet Timing Control (test tool)
    Route::get('/admin/fleet-timing', [FleetTimingController::class, 'index'])->name('admin.fleettiming.index');
    Route::post('/admin/fleet-timing/fast-forward', [FleetTimingController::class, 'fastForward'])->name('admin.fleettiming.fast-forward');
    Route::post('/admin/fleet-timing/fast-forward-all', [FleetTimingController::class, 'fastForwardAll'])->name('admin.fleettiming.fast-forward-all');
    Route::post('/admin/fleet-timing/reduce', [FleetTimingController::class, 'reduceTime'])->name('admin.fleettiming.reduce');

    // Activity logs (constructions, fleets, research)
    Route::get('/admin/activity-logs', [ActivityLogsController::class, 'index'])->name('admin.activitylogs.index');

    // Modules management
    Route::get('/admin/modules', [ModulesController::class, 'index'])->name('admin.modules.index');
    Route::post('/admin/modules/toggle', [ModulesController::class, 'toggle'])->name('admin.modules.toggle');

    // Cron / scheduled task management
    Route::get('/admin/cron-tasks', [CronTasksController::class, 'index'])->name('admin.crontasks.index');
    Route::post('/admin/cron-tasks/run', [CronTasksController::class, 'run'])->name('admin.crontasks.run');
    Route::post('/admin/cron-tasks/toggle', [CronTasksController::class, 'toggle'])->name('admin.crontasks.toggle');

    // Server administration (multi-account detection, bans)
    Route::get('/admin/server-administration', [ServerAdministrationController::class, 'index'])->name('admin.server-administration.index');
    Route::post('/admin/server-administration/ban', [ServerAdministrationController::class, 'ban'])->name('admin.server-administration.ban');
    Route::post('/admin/server-administration/unban', [ServerAdministrationController::class, 'unban'])->name('admin.server-administration.unban');
    Route::post('/admin/server-administration/detection-settings', [ServerAdministrationController::class, 'saveDetectionSettings'])->name('admin.server-administration.detection-settings');
    Route::post('/admin/server-administration/dismiss', [ServerAdministrationController::class, 'dismiss'])->name('admin.server-administration.dismiss');
    Route::post('/admin/server-administration/clear-cache', [ServerAdministrationController::class, 'clearCache'])->name('admin.server-administration.clear-cache');
    Route::post('/admin/server-administration/attack-block', [ServerAdministrationController::class, 'saveAttackBlock'])->name('admin.server-administration.attack-block');
    Route::post('/admin/server-administration/broadcast', [ServerAdministrationController::class, 'broadcastMessage'])->name('admin.server-administration.broadcast');
    Route::post('/admin/server-administration/stuck-missions/settings', [ServerAdministrationController::class, 'saveStuckMissionSettings'])->name('admin.server-administration.stuck-missions.settings');
    Route::post('/admin/server-administration/stuck-missions/process', [ServerAdministrationController::class, 'processStuckMission'])->name('admin.server-administration.stuck-missions.process');
    Route::post('/admin/server-administration/stuck-missions/recover-homeworld', [ServerAdministrationController::class, 'recoverStuckMissionToHomeworld'])->name('admin.server-administration.stuck-missions.recover-homeworld');
    Route::post('/admin/server-administration/chat-report/dismiss', [ServerAdministrationController::class, 'dismissChatReport'])->name('admin.server-administration.chat-report.dismiss');

    // Developer shortcuts
    Route::get('/admin/developer-shortcuts', [DeveloperShortcutsController::class, 'index'])->name('admin.developershortcuts.index');
    Route::post('/admin/developer-shortcuts', [DeveloperShortcutsController::class, 'update'])->name('admin.developershortcuts.update');
    Route::post('/admin/developer-shortcuts/resources', [DeveloperShortcutsController::class, 'updateResources'])->name('admin.developershortcuts.update-resources');
    Route::post('/admin/developer-shortcuts/impersonate', [DeveloperShortcutsController::class, 'impersonate'])->name('admin.developershortcuts.impersonate');
    Route::post('/admin/developershortcuts/create-at-coords', [DeveloperShortcutsController::class, 'createAtCoords'])->name('admin.developershortcuts.create-at-coords');
    Route::post('/admin/developershortcuts/create-debris', [DeveloperShortcutsController::class, 'createDebris'])->name('admin.developershortcuts.create-debris');
    Route::post('/admin/developershortcuts/update-dark-matter', [DeveloperShortcutsController::class, 'updateDarkMatter'])->name('admin.developershortcuts.update-dark-matter');
});
