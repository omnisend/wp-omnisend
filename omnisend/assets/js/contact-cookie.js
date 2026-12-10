(function () {
	var COOKIE_NAME = 'omnisendContactID';
	var POLL_INTERVAL_MS = 100;
	var MAX_WAIT_MS = 10000;

	var contactID = window.omnisendContact && window.omnisendContact.contactID;
	var startedAt = Date.now();

	if ( ! contactID ) {
		return;
	}

	function hasContactCookie() {
		return document.cookie.split( ';' ).some( function ( cookie ) {
			return cookie.trim().indexOf( COOKIE_NAME + '=' ) === 0;
		} );
	}

	function hasMarketingConsent( consent ) {
		return !! consent && consent.marketing === true;
	}

	function setContactCookie() {
		if ( hasContactCookie() ) {
			return;
		}

		var domain = location.hostname.replace( /^www\./i, '' );
		document.cookie =
			COOKIE_NAME + '=' + encodeURIComponent( contactID ) + '; path=/; domain=.' + domain + '; max-age=31536000';
	}

	function waitForConsent() {
		var api = window.__omnisend_api;
		var consentManager = api && api.consent && api.consent.consentManager;

		if ( ! consentManager ) {
			if ( Date.now() - startedAt < MAX_WAIT_MS ) {
				setTimeout( waitForConsent, POLL_INTERVAL_MS );
			}
			return;
		}

		if ( hasMarketingConsent( consentManager.getConsent() ) ) {
			setContactCookie();
			return;
		}

		var unsubscribe = consentManager.subscribeConsent( function ( consent ) {
			if ( ! hasMarketingConsent( consent ) ) {
				return;
			}
			setContactCookie();
			if ( typeof unsubscribe === 'function' ) {
				unsubscribe();
			}
		} );
	}

	waitForConsent();
})();
