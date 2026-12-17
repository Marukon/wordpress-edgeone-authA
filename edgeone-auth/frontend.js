(function() {
    var cfg = window.edgeoneAuthConfig || { ajaxUrl: '', ttl: 900 };
    var cache = {};
    var observer = null;

    function isFresh(entry) {
        if (!entry || !entry.url || !entry.at) return false;
        var ttl = parseInt(cfg.ttl, 10) || 900;
        var safeSec = ttl > 60 ? (ttl - 60) : Math.max(10, Math.floor(ttl / 2));
        return (Date.now() - entry.at) < safeSec * 1000;
    }

    function fetchBatch(items, cb) {
        if (!items.length || !cfg.ajaxUrl) {
            cb({});
            return;
        }
        var body = 'action=edgeone_sign_urls&items=' + encodeURIComponent(JSON.stringify(items));
        if (typeof window.fetch === 'function') {
            window.fetch(cfg.ajaxUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                body: body,
                credentials: 'same-origin',
                cache: 'no-store'
            }).then(function(r) {
                return r.json();
            }).then(function(res) {
                cb((res && res.success && res.data && res.data.map) ? res.data.map : {});
            }).catch(function() {
                cb({});
            });
            return;
        }
        var xhr = new XMLHttpRequest();
        xhr.open('POST', cfg.ajaxUrl, true);
        xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');
        xhr.onreadystatechange = function() {
            if (xhr.readyState !== 4) return;
            try {
                var res = JSON.parse(xhr.responseText);
                if (res && res.success && res.data && res.data.map) {
                    cb(res.data.map);
                    return;
                }
            } catch (e) {}
            cb({});
        };
        xhr.send(body);
    }

    function collectElementItems(el, outMap, forceRefresh) {
        function add(u, s) {
            if (!u || !s) return;
            if (!forceRefresh && isFresh(cache[u])) return;
            outMap[u] = s;
        }
        add(el.getAttribute('data-eo-src'), el.getAttribute('data-eo-sig'));
        add(el.getAttribute('data-eo-poster'), el.getAttribute('data-eo-poster-sig'));

        var srcsetJson = el.getAttribute('data-eo-srcset');
        if (srcsetJson) {
            try {
                var list = JSON.parse(srcsetJson);
                for (var i = 0; i < list.length; i++) {
                    if (list[i] && list[i].u && list[i].s) {
                        add(list[i].u, list[i].s);
                    }
                }
            } catch (e) {}
        }

        if (el.tagName === 'VIDEO') {
            var sources = el.querySelectorAll('source[data-eo-src]');
            for (var j = 0; j < sources.length; j++) {
                add(sources[j].getAttribute('data-eo-src'), sources[j].getAttribute('data-eo-sig'));
            }
        }
    }

    function resolveUrl(u) {
        return (cache[u] && cache[u].url) ? cache[u].url : u;
    }

    function applyToElement(el, resumeTime) {
        var changedSource = false;
        var rawSrc = el.getAttribute('data-eo-src');
        if (rawSrc) {
            var signedSrc = resolveUrl(rawSrc);
            if (el.getAttribute('src') !== signedSrc) {
                el.setAttribute('src', signedSrc);
                el._eoSignedAt = (cache[rawSrc] && cache[rawSrc].at) ? cache[rawSrc].at : Date.now();
                changedSource = true;
            }
        }

        var rawPoster = el.getAttribute('data-eo-poster');
        if (rawPoster) {
            var signedPoster = resolveUrl(rawPoster);
            if (el.getAttribute('poster') !== signedPoster) {
                el.setAttribute('poster', signedPoster);
            }
        }

        var srcsetJson = el.getAttribute('data-eo-srcset');
        if (srcsetJson) {
            try {
                var list = JSON.parse(srcsetJson);
                var parts = [];
                for (var i = 0; i < list.length; i++) {
                    var item = list[i];
                    if (!item || !item.u) continue;
                    var u = item.s ? resolveUrl(item.u) : item.u;
                    parts.push(item.d ? (u + ' ' + item.d) : u);
                }
                if (parts.length) {
                    el.setAttribute('srcset', parts.join(', '));
                }
            } catch (e) {}
        }

        if (el.tagName === 'VIDEO') {
            var sources = el.querySelectorAll('source[data-eo-src]');
            var updatedChild = false;
            for (var j = 0; j < sources.length; j++) {
                var sEl = sources[j];
                var sRaw = sEl.getAttribute('data-eo-src');
                if (sRaw) {
                    var sSigned = resolveUrl(sRaw);
                    if (sEl.getAttribute('src') !== sSigned) {
                        sEl.setAttribute('src', sSigned);
                        el._eoSignedAt = (cache[sRaw] && cache[sRaw].at) ? cache[sRaw].at : Date.now();
                        updatedChild = true;
                    }
                }
            }
            if (updatedChild && typeof el.load === 'function') {
                el.load();
            }
            if ((changedSource || updatedChild) && resumeTime && resumeTime > 0) {
                var seekOnce = function() {
                    el.removeEventListener('loadedmetadata', seekOnce);
                    try {
                        if (isFinite(el.duration) && resumeTime < el.duration) {
                            el.currentTime = resumeTime;
                        }
                    } catch (e) {}
                };
                el.addEventListener('loadedmetadata', seekOnce);
            }
            if (el._eoAutoResume && typeof el.play === 'function') {
                el._eoAutoResume = false;
                var rp = el.play();
                if (rp && typeof rp.catch === 'function') rp.catch(function() {});
            }
        }

        el.setAttribute('data-eo-ready', '1');
    }

    function bindElementEvents(el) {
        if (el._eoBound) return;
        el._eoBound = true;

        el.addEventListener('error', function() {
            if (el._eoRetried) return;
            el._eoRetried = true;
            var resumeTime = (el.tagName === 'VIDEO' && !isNaN(el.currentTime)) ? el.currentTime : 0;
            var wasPlaying = (el.tagName === 'VIDEO' && !el.paused);
            signElements([el], true, function() {
                if (wasPlaying && typeof el.play === 'function') {
                    var p = el.play();
                    if (p && typeof p.catch === 'function') p.catch(function() {});
                }
            }, resumeTime);
        }, false);

        if (el.tagName === 'VIDEO') {
            el.addEventListener('play', function() {
                if (el._eoSignedAt && !isFresh({ url: '1', at: el._eoSignedAt })) {
                    var resumeTime = !isNaN(el.currentTime) ? el.currentTime : 0;
                    el._eoSignedAt = Date.now();
                    if (typeof el.pause === 'function') {
                        el.pause();
                    }
                    signElements([el], true, function() {
                        if (typeof el.play === 'function') {
                            var p = el.play();
                            if (p && typeof p.catch === 'function') p.catch(function() {});
                        }
                    }, resumeTime);
                }
            }, false);
        }
    }

    function signElements(elements, forceRefresh, done, resumeTime) {
        var reqMap = {};
        for (var i = 0; i < elements.length; i++) {
            bindElementEvents(elements[i]);
            collectElementItems(elements[i], reqMap, forceRefresh);
        }

        var items = [];
        for (var u in reqMap) {
            if (Object.prototype.hasOwnProperty.call(reqMap, u)) {
                items.push({ u: u, s: reqMap[u] });
            }
        }

        var finish = function() {
            for (var k = 0; k < elements.length; k++) {
                applyToElement(elements[k], resumeTime || 0);
            }
            if (typeof done === 'function') done();
        };

        if (!items.length) {
            finish();
            return;
        }

        fetchBatch(items, function(signedMap) {
            var now = Date.now();
            for (var k in signedMap) {
                if (Object.prototype.hasOwnProperty.call(signedMap, k) && signedMap[k]) {
                    cache[k] = { url: signedMap[k], at: now };
                }
            }
            finish();
        });
    }

    function refreshAll(forceRefresh) {
        var useForce = (typeof forceRefresh === 'boolean') ? forceRefresh : !!cfg.forceInitial;
        var rawNodes = document.querySelectorAll('img[data-eo-src], img[data-eo-srcset], video[data-eo-src], video[data-eo-poster], video');
        var nodes = [];
        for (var f = 0; f < rawNodes.length; f++) {
            var n = rawNodes[f];
            if (n.tagName !== 'VIDEO' || n.getAttribute('data-eo-src') || n.getAttribute('data-eo-poster') || n.querySelector('source[data-eo-src]')) {
                nodes.push(n);
            }
        }

        var eager = [];
        for (var i = 0; i < nodes.length; i++) {
            var el = nodes[i];
            if (!useForce && el.getAttribute('data-eo-ready') === '1') continue;
            if (el.tagName === 'IMG' && !el._eoFailed && el.getAttribute('src') && el.complete && el.naturalWidth > 0) {
                el.setAttribute('data-eo-ready', '1');
                bindElementEvents(el);
                continue;
            }
            bindElementEvents(el);
            if (el.tagName === 'IMG' && el.getAttribute('loading') === 'lazy' && typeof window.IntersectionObserver === 'function') {
                if (!observer) {
                    observer = new window.IntersectionObserver(function(entries) {
                        var visible = [];
                        for (var j = 0; j < entries.length; j++) {
                            if (entries[j].isIntersecting) {
                                observer.unobserve(entries[j].target);
                                visible.push(entries[j].target);
                            }
                        }
                        if (visible.length) {
                            signElements(visible, useForce);
                        }
                    }, { rootMargin: '600px 0px' });
                }
                observer.observe(el);
            } else {
                eager.push(el);
            }
        }

        if (eager.length) {
            signElements(eager, useForce);
        }
    }

    window.edgeoneAuthRefresh = refreshAll;
    refreshAll(!!cfg.forceInitial);
    document.addEventListener('pjax:complete', function() { refreshAll(false); }, false);
    document.addEventListener('instantclick:change', function() { refreshAll(false); }, false);
})();
