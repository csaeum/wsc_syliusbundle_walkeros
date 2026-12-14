/*
 * This file is part of WSC Sylius WalkerOS Bundle.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

/*
 * Loads walker.js in the shop after the visitor consented on the Sulu website.
 *
 * The shop has no banner (variant A). Consent and device id arrive with the handover token; the
 * server turns them into the cookie wsc_walkeros_consent ("a1m0": analytics yes, marketing no) and
 * the device id cookie elbDeviceId. This script only reads the consent cookie. No consent cookie, or
 * both no: walker.js is not loaded and nothing is sent. Withdrawal happens on the website, the next
 * handover brings the new state (elb 'walker consent' then reaches walkerOS with false).
 *
 * With marketing consent and the server path (Conversions API) for Meta or Pinterest without the pixel
 * in the browser, the click IDs (_fbc, _fbp, _epik) are written as cookies, same as the Sulu loader.
 * They only reach the collector if the shop and the collector share a parent domain (cookieDomain).
 *
 * Product cards in lists ("product impression", "product click"): the card sits in a link that the Twig Hooks
 * cannot wrap, so a hidden marker (data-wsc-card, JSON with the product) in the card tells this script what to
 * report. Impression: once per card when half of it is visible. Click: a click on a link in the card. The
 * position is the place of the card in its list (1-based). Only runs with consent, like everything else here.
 *
 * Rendered by wsc_walkeros_loader() as <script defer> with the addresses in data attributes.
 */
(function (root) {
    'use strict';

    var COOKIE = 'wsc_walkeros_consent';

    /**
     * @param {string} cookies document.cookie
     * @returns {{analytics: boolean, marketing: boolean}|null} null: no decision known
     */
    function readConsent(cookies) {
        var match = new RegExp('(?:^|; )' + COOKIE + '=a([01])m([01])(?:;|$)').exec(cookies || '');

        return match ? { analytics: match[1] === '1', marketing: match[2] === '1' } : null;
    }

    function withParam(url, name, value) {
        if (!value) {
            return url;
        }

        return url + (url.indexOf('?') === -1 ? '?' : '&') + name + '=' + encodeURIComponent(value);
    }

    function isGa4Id(id) {
        return typeof id === 'string' && /^G-[A-Z0-9]{4,20}$/.test(id);
    }

    function isNumericId(id) {
        return typeof id === 'string' && /^[0-9]{5,20}$/.test(id);
    }

    var CLICK_COOKIE_MAX_AGE = 90 * 24 * 60 * 60;

    /**
     * Domain for the click cookies: the parent of the collector host (fury.example.com -> example.com),
     * so the cookie reaches the collector subdomain. Empty when the page is not below that domain.
     *
     * @param {string} walkerUrl
     * @param {string} pageHost
     * @returns {string}
     */
    function cookieDomain(walkerUrl, pageHost) {
        var match = /^(?:[a-z][a-z0-9+.-]*:)?\/\/([^/:?#]+)/i.exec(walkerUrl);
        if (!match) {
            return '';
        }
        var labels = match[1].toLowerCase().split('.');
        if (labels.length < 3) {
            return '';
        }
        var parent = labels.slice(1).join('.');
        var host = String(pageHost || '').toLowerCase();

        return host === parent || host.slice(-(parent.length + 1)) === '.' + parent ? parent : '';
    }

    /**
     * Click IDs for the server-only path: without the pixel nobody sets _fbc, _fbp and _epik, so the click
     * ID would only be there on the landing page. Same format as the pixels use; existing cookies stay.
     * Only called with marketing consent.
     *
     * @param {string} search location.search
     * @param {string} cookies document.cookie
     * @param {number} now milliseconds
     * @param {{meta: boolean, pinterest: boolean}} want
     * @returns {Array<{name: string, value: string}>}
     */
    function clickCookies(search, cookies, now, want) {
        var out = [];
        var has = function (name) {
            return ('; ' + cookies).indexOf('; ' + name + '=') !== -1;
        };
        var param = function (name, pattern) {
            var m = new RegExp('[?&]' + name + '=([^&#]*)').exec(search || '');
            var value = m ? decodeURIComponent(m[1]) : '';
            return pattern.test(value) ? value : '';
        };

        if (want.meta) {
            var fbclid = param('fbclid', /^[A-Za-z0-9_-]{1,200}$/);
            if (fbclid) {
                out.push({ name: '_fbc', value: 'fb.1.' + now + '.' + fbclid });
            }
            if (!has('_fbp')) {
                out.push({ name: '_fbp', value: 'fb.1.' + now + '.' + Math.floor(Math.random() * 1e10) });
            }
        }
        if (want.pinterest) {
            var epik = param('epik', /^[A-Za-z0-9_=-]{1,300}$/);
            if (epik) {
                out.push({ name: '_epik', value: epik });
            }
        }

        return out;
    }

    function writeClickCookies(walkerUrl) {
        var doc = root.document;
        var cookies = clickCookies(root.location.search, doc.cookie, Date.now(), serverOnly);
        var domain = cookieDomain(walkerUrl, root.location.hostname);
        cookies.forEach(function (cookie) {
            doc.cookie = cookie.name + '=' + encodeURIComponent(cookie.value) + '; path=/; max-age=' + CLICK_COOKIE_MAX_AGE
                + '; SameSite=Lax' + (root.location.protocol === 'https:' ? '; Secure' : '') + (domain ? '; domain=' + domain : '');
        });
    }

    var serverOnly = { meta: false, pinterest: false };

    /**
     * Data of a card marker plus the position. Anything that is not a JSON object with an id gives null.
     *
     * @param {string|null} json value of data-wsc-card
     * @param {number} position 1-based
     * @returns {Object|null}
     */
    function cardData(json, position) {
        var data;
        try {
            data = JSON.parse(json);
        } catch (e) {
            return null;
        }
        if (!data || typeof data !== 'object' || Array.isArray(data) || !data.id) {
            return null;
        }
        data.position = position;

        return data;
    }

    /**
     * Watches the cards of the page and reports impression and click through elb.
     *
     * @param {Document} doc
     * @param {function} elb
     * @param {function|undefined} Observer IntersectionObserver, missing: no impressions
     */
    function trackCards(doc, elb, Observer) {
        var markers = Array.prototype.slice.call(doc.querySelectorAll('[data-wsc-card]'));
        var counters = [];
        var lists = [];
        var observer = Observer ? new Observer(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting && entry.target.wscCard) {
                    elb('product impression', entry.target.wscCard, 'visible');
                    entry.target.wscCard = null;
                    observer.unobserve(entry.target);
                }
            });
        }, { threshold: 0.5 }) : null;

        markers.forEach(function (marker) {
            var card = marker.parentElement;
            var list = marker.closest('.products-grid') || doc;
            var index = lists.indexOf(list);
            if (index === -1) {
                index = lists.push(list) - 1;
                counters[index] = 0;
            }
            counters[index] += 1;
            var data = cardData(marker.getAttribute('data-wsc-card'), counters[index]);
            var events = (marker.getAttribute('data-wsc-card-events') || '').split(' ');
            if (!card || !data) {
                return;
            }
            if (events.indexOf('impression') !== -1 && observer) {
                card.wscCard = data;
                observer.observe(card);
            }
            if (events.indexOf('click') !== -1) {
                card.addEventListener('click', function (event) {
                    var link = event.target && event.target.closest ? event.target.closest('a') : null;
                    if (link && card.contains(link)) {
                        elb('product click', data, 'click');
                    }
                });
            }
        });
    }

    function init(element) {
        var walkerUrl = element && element.getAttribute('data-walker');
        var consent = readConsent(root.document.cookie);
        if (!walkerUrl || !consent) {
            return;
        }

        var ga4 = element.getAttribute('data-ga4');
        var meta = element.getAttribute('data-meta');
        var pinterest = element.getAttribute('data-pinterest');
        var hasGa4 = isGa4Id(ga4);
        var hasMeta = isNumericId(meta);
        var hasPinterest = isNumericId(pinterest);
        var metaServer = element.getAttribute('data-meta-server') === '1';
        var pinterestServer = element.getAttribute('data-pinterest-server') === '1';
        // Server path without the pixel in the browser: the click IDs are set here (as in the Sulu loader)
        serverOnly = { meta: metaServer && !hasMeta, pinterest: pinterestServer && !hasPinterest };
        walkerUrl = withParam(walkerUrl, 'ga4', hasGa4 ? ga4 : null);
        walkerUrl = withParam(walkerUrl, 'meta', hasMeta ? meta : null);
        walkerUrl = withParam(walkerUrl, 'pinterest', hasPinterest ? pinterest : null);

        // Stub: calls before walker.js has loaded are queued and replayed by walker.js
        root.elbLayer = root.elbLayer || [];
        root.elb = root.elb || function () {
            root.elbLayer.push(arguments);
        };

        // Same keys as the Sulu loader, so the targets in the stack switch the same way
        root.elb('walker consent', {
            analytics: consent.analytics,
            marketing: consent.marketing,
            ga4: consent.analytics && hasGa4,
            meta: consent.marketing && hasMeta,
            pinterest: consent.marketing && hasPinterest,
            metaServer: consent.marketing && metaServer,
            pinterestServer: consent.marketing && pinterestServer,
        });

        if (consent.marketing && (serverOnly.meta || serverOnly.pinterest)) {
            writeClickCookies(walkerUrl);
        }

        if (!(consent.analytics || consent.marketing)) {
            return;
        }
        trackCards(root.document, root.elb, root.IntersectionObserver);
        var script = root.document.createElement('script');
        script.async = true;
        script.src = walkerUrl;
        root.document.head.appendChild(script);
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = { readConsent: readConsent, withParam: withParam, isGa4Id: isGa4Id, isNumericId: isNumericId, clickCookies: clickCookies, cardData: cardData, trackCards: trackCards, cookieDomain: cookieDomain };
    } else if (root.document) {
        init(root.document.currentScript);
    }
})(typeof window !== 'undefined' ? window : globalThis);
