// Global environment fallbacks for legacy OGame scripts
var isMobile = typeof window !== 'undefined' && typeof window.isMobile !== 'undefined' ? window.isMobile : false;
var isMobileApp = typeof window !== 'undefined' && typeof window.isMobileApp !== 'undefined' ? window.isMobileApp : false;
var isMobileOnly = typeof window !== 'undefined' && typeof window.isMobileOnly !== 'undefined' ? window.isMobileOnly : false;
var mobile = isMobile;

if (typeof window !== 'undefined') {
    window.isMobile = isMobile;
    window.isMobileApp = isMobileApp;
    window.isMobileOnly = isMobileOnly;
    window.mobile = mobile;
}

var constants = (typeof window !== 'undefined' && window.constants) ? window.constants : {
    espionage: 6,
    missleattack: 10,
    discover: 18,
    lifeformEnabled: true,
    language: 'en',
    name: '144'
};
if (typeof window !== 'undefined') {
    window.constants = constants;
}
var animatedOverview = typeof window !== 'undefined' && typeof window.animatedOverview !== 'undefined' ? window.animatedOverview : true;
if (typeof window !== 'undefined') {
    window.animatedOverview = animatedOverview;
}
