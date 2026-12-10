(function () {
	var COOKIE_NAME = 'omnisendContactID';
	var POLL_INTERVAL_MS = 100;
	var MAX_WAIT_MS = 10000;

	var contactID = window.omnisendContact && window.omnisendContact.contactID;
	var startedAt = Date.now();

	if ( ! contactID ) {
		return;
	}

	function contactCookieValues() {
		return document.cookie
			.split( ';' )
			.map( function ( cookie ) {
				return cookie.trim();
			} )
			.filter( function ( cookie ) {
				return cookie.indexOf( COOKIE_NAME + '=' ) === 0;
			} )
			.map( function ( cookie ) {
				return cookie.slice( COOKIE_NAME.length + 1 );
			} );
	}

	function hasMarketingConsent( consent ) {
		return !! consent && consent.marketing === true;
	}

	function setContactCookie() {
		var value = encodeURIComponent( contactID );
		var existing = contactCookieValues();
		var hostname = location.hostname;
		var domain = hostname.replace( /^www\./i, '' );

		var isSameContact = existing.every( function ( current ) {
			return current === value;
		} );

		if ( existing.length && isSameContact ) {
			return;
		}

		if ( existing.length && domain !== hostname ) {
			document.cookie = COOKIE_NAME + '=; path=/; domain=' + hostname + '; max-age=0';
		}

		document.cookie =
			COOKIE_NAME + '=' + value + '; path=/; domain=.' + domain + '; max-age=31536000';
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
