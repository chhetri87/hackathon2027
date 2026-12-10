/**
 * Gantabya Geoapify Live Map & Highway Routing Helper
 * Powers real Nepal road polylines, geocoding, distance/ETA, and live bus tracking.
 */
window.GantabyaGeoapify = (function () {
    // Built-in fast lookup for common Nepal hubs (used as instant seed / fallback)
    var NEPAL_HUBS = {
        'kathmandu':     [27.7172, 85.3240],
        'dhading':       [27.9114, 84.8966],
        'dhadhing':      [27.9114, 84.8966],
        'dhading besi':  [27.9114, 84.8966],
        'malekhu':       [27.8094, 84.8286],
        'galchhi':       [27.7916, 85.0169],
        'naubise':       [27.7175, 85.1497],
        'thankot':       [27.6889, 85.2078],
        'mugling':       [27.8548, 84.5600],
        'abukhaireni':   [27.9015, 84.5398],
        'gorkha':        [28.0000, 84.6333],
        'pokhara':       [28.2096, 83.9856],
        'chitwan':       [27.5291, 84.3542],
        'narayangadh':   [27.7024, 84.4216],
        'bharatpur':     [27.6833, 84.4333],
        'butwal':        [27.7006, 83.4483],
        'bhairahawa':    [27.5057, 83.4502],
        'lumbini':       [27.4840, 83.2760],
        'nepalgunj':     [28.0500, 81.6167],
        'nepaljung':     [28.0500, 81.6167],
        'birgunj':       [27.0104, 84.8770],
        'biratnagar':    [26.4525, 87.2718],
        'dharan':        [26.8125, 87.2835],
        'itahari':       [26.6646, 87.2718],
        'janakpur':      [26.7288, 85.9263],
        'hetauda':       [27.4287, 85.0322],
        'dhangadhi':     [28.6852, 80.6216],
        'surkhet':       [28.6000, 81.6333],
        'dang':          [28.0468, 82.4900],
        'palpa':         [27.8673, 83.5467],
        'tansen':        [27.8673, 83.5467],
        'baglung':       [28.2719, 83.5898],
        'mustang':       [28.9985, 83.8473],
        'ilam':          [26.9094, 87.9282],
        'sindhuli':      [27.2569, 85.9713],
        'banepa':        [27.6325, 85.5214],
        'dhulikhel':     [27.6221, 85.5561],
        'dolakha':       [27.6785, 86.0752],
        'charikot':      [27.6681, 86.0292]
    };

    function cleanPlace(name) {
        return String(name || '').replace(/[,]+/g, ' ').replace(/\s+/g, ' ').trim();
    }

    function fmtDuration(sec) {
        var mins = Math.max(1, Math.round(sec / 60));
        var h = Math.floor(mins / 60);
        var m = mins % 60;
        return h > 0 ? (h + 'h ' + (m > 0 ? m + 'm' : '')) : (m + ' min');
    }

    function initMap(elId, apiKey, style, center, zoom) {
        var map = L.map(elId).setView(center || [27.7172, 85.3240], zoom || 8);
        var mapStyle = style || 'osm-bright';
        if (apiKey) {
            L.tileLayer('https://maps.geoapify.com/v1/tile/' + encodeURIComponent(mapStyle) + '/{z}/{x}/{y}.png?&apiKey=' + encodeURIComponent(apiKey), {
                maxZoom: 20,
                attribution: 'Powered by <a href="https://www.geoapify.com/" target="_blank" rel="noopener">Geoapify</a> | &copy; OpenStreetMap'
            }).addTo(map);
        } else {
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 18,
                attribution: '&copy; OpenStreetMap'
            }).addTo(map);
        }
        return map;
    }

    function geocodePlace(place, apiKey) {
        var cleaned = cleanPlace(place);
        if (!cleaned) return Promise.resolve(null);
        var key = cleaned.toLowerCase();
        if (NEPAL_HUBS[key]) {
            return Promise.resolve({ name: cleaned, lat: NEPAL_HUBS[key][0], lng: NEPAL_HUBS[key][1] });
        }
        var cacheKey = 'gg_geo_' + key;
        try {
            var cached = sessionStorage.getItem(cacheKey);
            if (cached) return Promise.resolve(JSON.parse(cached));
        } catch (_) {}

        if (!apiKey) return Promise.resolve(null);

        var url = 'https://api.geoapify.com/v1/geocode/search?text=' + encodeURIComponent(cleaned + ', Nepal') +
                  '&filter=countrycode:np&limit=1&apiKey=' + encodeURIComponent(apiKey);
        return fetch(url)
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d && d.features && d.features.length > 0) {
                    var c = d.features[0].geometry.coordinates;
                    var res = { name: cleaned, lat: c[1], lng: c[0] };
                    try { sessionStorage.setItem(cacheKey, JSON.stringify(res)); } catch (_) {}
                    return res;
                }
                return null;
            })
            .catch(function () { return null; });
    }

    function fetchDrivingRoute(waypoints, apiKey) {
        if (!apiKey || !waypoints || waypoints.length < 2) return Promise.resolve(null);
        var wpStr = waypoints.map(function (w) { return w.lat + ',' + w.lng; }).join('|');
        var url = 'https://api.geoapify.com/v1/routing?waypoints=' + encodeURIComponent(wpStr) + '&mode=drive&apiKey=' + encodeURIComponent(apiKey);
        return fetch(url)
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d || !d.features || !d.features.length) return null;
                var feat = d.features[0];
                var latlngs = [];
                if (feat.geometry.type === 'MultiLineString') {
                    feat.geometry.coordinates.forEach(function (seg) {
                        seg.forEach(function (pt) { latlngs.push([pt[1], pt[0]]); });
                    });
                } else if (feat.geometry.type === 'LineString') {
                    feat.geometry.coordinates.forEach(function (pt) { latlngs.push([pt[1], pt[0]]); });
                }
                return {
                    latlngs: latlngs,
                    distanceKm: (feat.properties.distance / 1000).toFixed(1),
                    durationSec: feat.properties.time,
                    durationText: fmtDuration(feat.properties.time)
                };
            })
            .catch(function () { return null; });
    }

    function makePinIcon(label, bg) {
        return L.divIcon({
            className: 'gg-map-pin',
            html: '<div style="width:28px;height:28px;border-radius:50%;background:' + bg + ';color:#fff;font-weight:800;font-size:12px;display:flex;align-items:center;justify-content:center;border:2.5px solid #fff;box-shadow:0 3px 10px rgba(0,0,0,.28)">' + label + '</div>',
            iconSize: [28, 28],
            iconAnchor: [14, 14]
        });
    }

    function makeBusIcon() {
        return L.divIcon({
            className: 'gg-bus-pin',
            html: '<div style="width:36px;height:36px;border-radius:50%;background:#14966e;color:#fff;font-size:16px;display:flex;align-items:center;justify-content:center;border:3px solid #fff;box-shadow:0 0 0 6px rgba(20,150,110,.25),0 4px 12px rgba(0,0,0,.3)"><i class="fa-solid fa-bus"></i></div>',
            iconSize: [36, 36],
            iconAnchor: [18, 18]
        });
    }

    function drawLiveRoute(map, apiKey, opts) {
        var layerGroup = L.layerGroup().addTo(map);
        var names = [opts.source];
        if (Array.isArray(opts.stops)) {
            opts.stops.forEach(function (st) {
                if (st) names.push(st);
            });
        }
        names.push(opts.destination);

        return Promise.all(names.map(function (nm) { return geocodePlace(nm, apiKey); }))
            .then(function (resolved) {
                var pts = resolved.filter(Boolean);
                if (pts.length < 2) {
                    if (opts.onRouteInfo) opts.onRouteInfo(null);
                    return { layerGroup: layerGroup, dest: null };
                }

                var startPt = pts[0];
                var destPt  = pts[pts.length - 1];

                // Start & destination markers
                L.marker([startPt.lat, startPt.lng], { icon: makePinIcon('A', '#14966e') })
                    .bindPopup('<strong>Start:</strong> ' + startPt.name).addTo(layerGroup);
                L.marker([destPt.lat, destPt.lng], { icon: makePinIcon('B', '#dc2626') })
                    .bindPopup('<strong>Destination:</strong> ' + destPt.name).addTo(layerGroup);

                // Intermediate stop markers
                for (var i = 1; i < pts.length - 1; i++) {
                    L.circleMarker([pts[i].lat, pts[i].lng], {
                        radius: 6, color: '#0f5c42', weight: 2, fillColor: '#fff', fillOpacity: 1
                    }).bindPopup('<strong>Stop:</strong> ' + pts[i].name).addTo(layerGroup);
                }

                return fetchDrivingRoute(pts, apiKey).then(function (route) {
                    var activeLatLngs = [];
                    if (route && route.latlngs.length > 1) {
                        activeLatLngs = route.latlngs;
                        // Halo + main highway line
                        L.polyline(route.latlngs, { color: '#ffffff', weight: 8, opacity: 0.85 }).addTo(layerGroup);
                        var mainLine = L.polyline(route.latlngs, { color: '#14966e', weight: 4.5, opacity: 0.95 }).addTo(layerGroup);
                        map.fitBounds(mainLine.getBounds(), { padding: [36, 36] });
                    } else {
                        // Straight fallback line if no API key yet
                        var fallbackPts = pts.map(function (p) { return [p.lat, p.lng]; });
                        activeLatLngs = fallbackPts;
                        var fbLine = L.polyline(fallbackPts, { color: '#14966e', weight: 3.5, dashArray: '8, 8', opacity: 0.8 }).addTo(layerGroup);
                        map.fitBounds(fbLine.getBounds(), { padding: [36, 36] });
                    }

                    // If bus has live GPS, also compute remaining live distance & ETA to destination
                    if (opts.busLat != null && opts.busLng != null && apiKey) {
                        return fetchDrivingRoute([{ lat: opts.busLat, lng: opts.busLng }, destPt], apiKey).then(function (rem) {
                            if (rem && rem.latlngs.length > 1) {
                                L.polyline(rem.latlngs, { color: '#f59e0b', weight: 4, dashArray: '6, 6', opacity: 0.9 }).addTo(layerGroup);
                            }
                            if (opts.onRouteInfo) {
                                opts.onRouteInfo({
                                    total: route,
                                    remaining: rem,
                                    dest: destPt,
                                    latlngs: activeLatLngs
                                });
                            }
                            return { layerGroup: layerGroup, dest: destPt, latlngs: activeLatLngs, total: route };
                        });
                    }

                    if (opts.onRouteInfo) {
                        opts.onRouteInfo({ total: route, remaining: null, dest: destPt, latlngs: activeLatLngs });
                    }
                    return { layerGroup: layerGroup, dest: destPt, latlngs: activeLatLngs, total: route };
                });
            });
    }

    function reverseGeocode(lat, lng, apiKey) {
        if (apiKey) {
            var url = 'https://api.geoapify.com/v1/geocode/reverse?lat=' + encodeURIComponent(lat) +
                      '&lon=' + encodeURIComponent(lng) + '&apiKey=' + encodeURIComponent(apiKey);
            return fetch(url)
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (d && d.features && d.features.length > 0) {
                        var p = d.features[0].properties || {};
                        var name = p.city || p.town || p.village || p.suburb || p.municipality || p.county || p.state_district || p.formatted;
                        if (name) return String(name).split(',')[0].trim();
                    }
                    return lat.toFixed(4) + ', ' + lng.toFixed(4);
                })
                .catch(function () { return lat.toFixed(4) + ', ' + lng.toFixed(4); });
        }
        // Fallback to Nominatim if Geoapify key is not set yet
        var nomUrl = 'https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=' + encodeURIComponent(lat) + '&lon=' + encodeURIComponent(lng);
        return fetch(nomUrl)
            .then(function (r) { return r.json(); })
            .then(function (d) {
                var a = (d && d.address) ? d.address : {};
                var name = a.city || a.town || a.village || a.municipality || a.suburb || a.county || (d && d.name);
                return name ? String(name).trim() : (lat.toFixed(4) + ', ' + lng.toFixed(4));
            })
            .catch(function () { return lat.toFixed(4) + ', ' + lng.toFixed(4); });
    }

    var pickerState = null;

    function ensurePickerModal() {
        if (document.getElementById('ggMapPickerModal')) return;
        var wrap = document.createElement('div');
        wrap.id = 'ggMapPickerModal';
        wrap.style.cssText = 'display:none;position:fixed;inset:0;background:rgba(15,23,42,.58);z-index:3000;align-items:center;justify-content:center;padding:16px;backdrop-filter:blur(4px)';
        wrap.innerHTML =
            '<div class="card" style="width:100%;max-width:820px;margin:0;padding:20px;border-radius:20px;box-shadow:0 24px 64px rgba(15,23,42,.32)">' +
                '<div class="row between" style="gap:10px;margin-bottom:12px;align-items:center;flex-wrap:wrap">' +
                    '<div>' +
                        '<h3 style="margin:0 0 2px"><i class="fa-solid fa-map-pin" style="color:var(--brand);margin-right:6px"></i>Pick Source &amp; Destination on Map</h3>' +
                        '<small class="muted">Click anywhere on the Nepal map to place <strong>A (Source)</strong> and <strong>B (Destination)</strong>.</small>' +
                    '</div>' +
                    '<button type="button" class="btn btn-sm btn-ghost" id="ggMpClose"><i class="fa-solid fa-xmark"></i> Close</button>' +
                '</div>' +
                '<div class="row" style="gap:8px;margin-bottom:10px;flex-wrap:wrap;align-items:center">' +
                    '<button type="button" class="btn btn-sm" id="ggMpModeA" style="border-radius:999px;font-weight:700">' +
                        '<span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:#14966e;margin-right:5px"></span>A · Source: <span id="ggMpLabelA">Click map</span>' +
                    '</button>' +
                    '<button type="button" class="btn btn-sm" id="ggMpModeB" style="border-radius:999px;font-weight:700">' +
                        '<span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:#dc2626;margin-right:5px"></span>B · Destination: <span id="ggMpLabelB">Click map</span>' +
                    '</button>' +
                    '<button type="button" class="btn btn-sm btn-ghost" id="ggMpGps" title="Use my current GPS as Source" style="margin-left:auto">' +
                        '<i class="fa-solid fa-location-crosshairs"></i> My GPS' +
                    '</button>' +
                '</div>' +
                '<div id="ggMpRouteInfo" class="row" style="gap:8px;flex-wrap:wrap;margin-bottom:10px;min-height:22px"></div>' +
                '<div id="ggMpCanvas" style="height:370px;border-radius:14px;border:1px solid var(--line);cursor:crosshair"></div>' +
                '<div class="row between" style="margin-top:14px;gap:10px;flex-wrap:wrap;align-items:center">' +
                    '<small class="muted" id="ggMpHint">Step 1: Click on the map to set Source (A).</small>' +
                    '<div class="row" style="gap:8px">' +
                        '<button type="button" class="btn btn-sm btn-ghost" id="ggMpClear">Clear Pins</button>' +
                        '<button type="button" class="btn btn-sm btn-primary" id="ggMpApply"><i class="fa-solid fa-check"></i> Confirm Locations</button>' +
                    '</div>' +
                '</div>' +
            '</div>';
        document.body.appendChild(wrap);
    }

    function openPicker(opts) {
        ensurePickerModal();
        var modal   = document.getElementById('ggMapPickerModal');
        var btnA    = document.getElementById('ggMpModeA');
        var btnB    = document.getElementById('ggMpModeB');
        var lblA    = document.getElementById('ggMpLabelA');
        var lblB    = document.getElementById('ggMpLabelB');
        var infoEl  = document.getElementById('ggMpRouteInfo');
        var hintEl  = document.getElementById('ggMpHint');
        var closeEl = document.getElementById('ggMpClose');
        var clearEl = document.getElementById('ggMpClear');
        var applyEl = document.getElementById('ggMpApply');
        var gpsEl   = document.getElementById('ggMpGps');

        var apiKey   = opts.apiKey || '';
        var mapStyle = opts.mapStyle || 'osm-bright';
        var fromEl   = opts.fromInput ? document.querySelector(opts.fromInput) : null;
        var toEl     = opts.toInput ? document.querySelector(opts.toInput) : null;

        modal.style.display = 'flex';

        if (!pickerState) {
            var map = initMap('ggMpCanvas', apiKey, mapStyle, [27.7172, 85.3240], 8);
            pickerState = {
                map: map,
                mode: 'A',
                ptA: null,
                ptB: null,
                markerA: null,
                markerB: null,
                routeLayer: null,
                fromEl: null,
                toEl: null,
                apiKey: apiKey
            };

            function syncModeButtons() {
                btnA.style.background = pickerState.mode === 'A' ? '#14966e' : '#f1f5f3';
                btnA.style.color      = pickerState.mode === 'A' ? '#fff' : '#0f172a';
                btnB.style.background = pickerState.mode === 'B' ? '#dc2626' : '#f1f5f3';
                btnB.style.color      = pickerState.mode === 'B' ? '#fff' : '#0f172a';
                hintEl.textContent    = pickerState.mode === 'A'
                    ? 'Click anywhere on the map to set Source (A).'
                    : 'Click anywhere on the map to set Destination (B).';
            }

            function drawPickedRoute() {
                if (pickerState.routeLayer) {
                    pickerState.map.removeLayer(pickerState.routeLayer);
                    pickerState.routeLayer = null;
                }
                if (!pickerState.ptA || !pickerState.ptB) {
                    infoEl.innerHTML = '';
                    return;
                }
                infoEl.innerHTML = '<span class="muted" style="font-size:.8rem"><i class="fa-solid fa-spinner fa-spin"></i> Calculating live road route...</span>';
                fetchDrivingRoute([pickerState.ptA, pickerState.ptB], pickerState.apiKey).then(function (r) {
                    if (pickerState.routeLayer) pickerState.map.removeLayer(pickerState.routeLayer);
                    if (r && r.latlngs.length > 1) {
                        pickerState.routeLayer = L.polyline(r.latlngs, { color: '#14966e', weight: 4.5, opacity: 0.92 }).addTo(pickerState.map);
                        pickerState.map.fitBounds(pickerState.routeLayer.getBounds(), { padding: [36, 36] });
                        infoEl.innerHTML =
                            '<span class="tag" style="background:#eef8f3;color:#0f5c42;font-weight:700"><i class="fa-solid fa-road"></i> ' + r.distanceKm + ' km</span>' +
                            '<span class="tag" style="background:#eef8f3;color:#0f5c42;font-weight:700"><i class="fa-regular fa-clock"></i> Est. ' + r.durationText + '</span>';
                    } else {
                        pickerState.routeLayer = L.polyline([[pickerState.ptA.lat, pickerState.ptA.lng], [pickerState.ptB.lat, pickerState.ptB.lng]], {
                            color: '#14966e', weight: 3.5, dashArray: '7, 7'
                        }).addTo(pickerState.map);
                        infoEl.innerHTML = '';
                    }
                });
            }

            function setPoint(which, lat, lng, knownName) {
                var isA = (which === 'A');
                var markerKey = isA ? 'markerA' : 'markerB';
                if (pickerState[markerKey]) pickerState.map.removeLayer(pickerState[markerKey]);
                pickerState[markerKey] = L.marker([lat, lng], {
                    icon: makePinIcon(which, isA ? '#14966e' : '#dc2626')
                }).addTo(pickerState.map);

                var lbl = isA ? lblA : lblB;
                lbl.textContent = knownName || 'Resolving...';
                var ptObj = { lat: lat, lng: lng, name: knownName || (lat.toFixed(4) + ', ' + lng.toFixed(4)) };
                if (isA) pickerState.ptA = ptObj; else pickerState.ptB = ptObj;

                var finish = function (resolvedName) {
                    ptObj.name = resolvedName;
                    lbl.textContent = resolvedName;
                    pickerState[markerKey].bindPopup('<strong>' + (isA ? 'Source' : 'Destination') + ':</strong> ' + resolvedName);
                    drawPickedRoute();
                };

                if (knownName) {
                    finish(knownName);
                } else {
                    reverseGeocode(lat, lng, pickerState.apiKey).then(finish);
                }
            }

            pickerState.syncModeButtons = syncModeButtons;
            pickerState.setPoint = setPoint;
            pickerState.clearAll = function () {
                if (pickerState.markerA) { pickerState.map.removeLayer(pickerState.markerA); pickerState.markerA = null; }
                if (pickerState.markerB) { pickerState.map.removeLayer(pickerState.markerB); pickerState.markerB = null; }
                if (pickerState.routeLayer) { pickerState.map.removeLayer(pickerState.routeLayer); pickerState.routeLayer = null; }
                pickerState.ptA = null;
                pickerState.ptB = null;
                lblA.textContent = 'Click map';
                lblB.textContent = 'Click map';
                infoEl.innerHTML = '';
                pickerState.mode = 'A';
                syncModeButtons();
            };

            map.on('click', function (ev) {
                var lat = ev.latlng.lat;
                var lng = ev.latlng.lng;
                if (pickerState.mode === 'A') {
                    setPoint('A', lat, lng);
                    pickerState.mode = 'B';
                    syncModeButtons();
                } else {
                    setPoint('B', lat, lng);
                }
            });

            btnA.addEventListener('click', function () { pickerState.mode = 'A'; syncModeButtons(); });
            btnB.addEventListener('click', function () { pickerState.mode = 'B'; syncModeButtons(); });
            closeEl.addEventListener('click', function () { modal.style.display = 'none'; });
            modal.addEventListener('click', function (e) { if (e.target === modal) modal.style.display = 'none'; });
            clearEl.addEventListener('click', function () { pickerState.clearAll(); });
            gpsEl.addEventListener('click', function () {
                if (!navigator.geolocation) return;
                gpsEl.disabled = true;
                navigator.geolocation.getCurrentPosition(function (pos) {
                    gpsEl.disabled = false;
                    setPoint('A', pos.coords.latitude, pos.coords.longitude);
                    pickerState.map.setView([pos.coords.latitude, pos.coords.longitude], 12);
                    pickerState.mode = 'B';
                    syncModeButtons();
                }, function () { gpsEl.disabled = false; });
            });
            applyEl.addEventListener('click', function () {
                if (pickerState.ptA && pickerState.fromEl) {
                    pickerState.fromEl.value = pickerState.ptA.name;
                    pickerState.fromEl.dispatchEvent(new Event('input', { bubbles: true }));
                }
                if (pickerState.ptB && pickerState.toEl) {
                    pickerState.toEl.value = pickerState.ptB.name;
                    pickerState.toEl.dispatchEvent(new Event('input', { bubbles: true }));
                }
                modal.style.display = 'none';
            });
        }

        pickerState.fromEl = fromEl;
        pickerState.toEl   = toEl;
        pickerState.apiKey = apiKey;
        pickerState.clearAll();
        pickerState.mode = (opts.startMode === 'B') ? 'B' : 'A';
        pickerState.syncModeButtons();

        setTimeout(function () {
            pickerState.map.invalidateSize();
            // Pre-populate existing typed values onto the map if present
            if (fromEl && fromEl.value.trim()) {
                geocodePlace(fromEl.value.trim(), apiKey).then(function (p) {
                    if (p) pickerState.setPoint('A', p.lat, p.lng, p.name);
                });
            }
            if (toEl && toEl.value.trim()) {
                geocodePlace(toEl.value.trim(), apiKey).then(function (p) {
                    if (p) pickerState.setPoint('B', p.lat, p.lng, p.name);
                });
            }
        }, 70);
    }

    /**
     * Smoothly animates a live bus marker along a Geoapify road polyline
     * with pulsing radar ring, dynamic progress trail, and real-time remaining distance/ETA.
     */
    function createRouteAnimator(map, latlngs, opts) {
        if (!latlngs || latlngs.length < 2) return null;
        opts = opts || {};

        // Inject pulse animation CSS once
        if (!document.getElementById('ggBusPulseCss')) {
            var st = document.createElement('style');
            st.id = 'ggBusPulseCss';
            st.textContent =
                '@keyframes ggBusPulse{0%{box-shadow:0 0 0 0 rgba(20,150,110,.55),0 4px 12px rgba(0,0,0,.3)}70%{box-shadow:0 0 0 14px rgba(20,150,110,0),0 4px 12px rgba(0,0,0,.3)}100%{box-shadow:0 0 0 0 rgba(20,150,110,0),0 4px 12px rgba(0,0,0,.3)}}' +
                '.gg-live-bus-dot{width:38px;height:38px;border-radius:50%;background:linear-gradient(135deg,#14966e,#0f5c42);color:#fff;font-size:16px;display:flex;align-items:center;justify-content:center;border:3px solid #fff;animation:ggBusPulse 1.8s ease-out infinite}';
            document.head.appendChild(st);
        }

        // Precompute cumulative distances for constant-speed road motion
        var cum = [0];
        var totalDeg = 0;
        for (var i = 1; i < latlngs.length; i++) {
            var dLat = latlngs[i][0] - latlngs[i - 1][0];
            var dLng = latlngs[i][1] - latlngs[i - 1][1];
            totalDeg += Math.sqrt(dLat * dLat + dLng * dLng);
            cum.push(totalDeg);
        }
        if (totalDeg <= 0) return null;

        var totalKm  = opts.totalKm ? parseFloat(opts.totalKm) : (totalDeg * 111);
        var totalSec = opts.totalSec ? parseFloat(opts.totalSec) : (totalKm / 40) * 3600;
        var loopDurationSec = opts.loopSeconds || 360; // Calm, realistic highway pace (~6 min full route)
        var busLabel = opts.busName || 'Gantabya Bus';

        var liveIcon = L.divIcon({
            className: 'gg-bus-pin',
            html: '<div class="gg-live-bus-dot"><i class="fa-solid fa-bus"></i></div>',
            iconSize: [38, 38],
            iconAnchor: [19, 19]
        });

        var layer = L.layerGroup().addTo(map);
        var trailLine = L.polyline([latlngs[0]], { color: '#0f5c42', weight: 5.5, opacity: 0.95 }).addTo(layer);
        var aheadLine = L.polyline(latlngs, { color: '#f59e0b', weight: 4, dashArray: '7, 7', opacity: 0.85 }).addTo(layer);
        var marker = L.marker(latlngs[0], { icon: liveIcon, zIndexOffset: 700 }).addTo(layer);
        marker.bindPopup('<strong>' + busLabel + '</strong><br>Live on route');

        var progress = typeof opts.startProgress === 'number' ? opts.startProgress : 0;
        var running = false;
        var arrived = false;
        var rafId = 0;
        var lastTs = 0;
        var lastInfoTick = 0;

        function pointAt(frac) {
            var clamped = Math.max(0, Math.min(1, frac));
            if (clamped >= 1) {
                var last = latlngs[latlngs.length - 1];
                return { lat: last[0], lng: last[1], idx: latlngs.length - 1 };
            }
            var target = clamped * totalDeg;
            var lo = 0, hi = cum.length - 1;
            while (lo < hi - 1) {
                var mid = (lo + hi) >> 1;
                if (cum[mid] <= target) lo = mid; else hi = mid;
            }
            var segLen = cum[hi] - cum[lo];
            var t = segLen > 0 ? (target - cum[lo]) / segLen : 0;
            var lat = latlngs[lo][0] + (latlngs[hi][0] - latlngs[lo][0]) * t;
            var lng = latlngs[lo][1] + (latlngs[hi][1] - latlngs[lo][1]) * t;
            return { lat: lat, lng: lng, idx: lo };
        }

        function renderAt(frac, now, forceTick) {
            var p = pointAt(frac);
            marker.setLatLng([p.lat, p.lng]);

            // Update trail behind & remaining dashed line ahead
            if (frac >= 1) {
                trailLine.setLatLngs(latlngs);
                aheadLine.setLatLngs([]);
            } else {
                var trail = latlngs.slice(0, p.idx + 1);
                trail.push([p.lat, p.lng]);
                trailLine.setLatLngs(trail);

                var ahead = [[p.lat, p.lng]].concat(latlngs.slice(p.idx + 1));
                aheadLine.setLatLngs(ahead);
            }

            if (opts.onTick && (forceTick || !lastInfoTick || now - lastInfoTick > 250)) {
                lastInfoTick = now;
                var remFrac = Math.max(0, 1 - frac);
                opts.onTick({
                    progress: frac,
                    lat: p.lat,
                    lng: p.lng,
                    arrived: frac >= 1,
                    remainingKm: (totalKm * remFrac).toFixed(1),
                    remainingText: frac >= 1 ? 'Arrived' : fmtDuration(totalSec * remFrac),
                    pct: Math.round(frac * 100)
                });
            }
        }

        function step(now) {
            if (!running) return;
            if (!lastTs) {
                lastTs = now;
                rafId = requestAnimationFrame(step);
                return;
            }
            var dt = Math.min((now - lastTs) / 1000, 0.1);
            lastTs = now;
            progress += dt / loopDurationSec;
            if (progress >= 1) {
                progress = 1;
                arrived = true;
                running = false;
                renderAt(1, now, true);
                marker.bindPopup('<strong>' + busLabel + '</strong><br>Arrived at destination').openPopup();
                if (opts.onArrive) opts.onArrive();
                return;
            }
            renderAt(progress, now, false);
            rafId = requestAnimationFrame(step);
        }

        function start() {
            if (running) return;
            if (arrived || progress >= 1) {
                progress = 0;
                arrived = false;
            }
            running = true;
            lastTs = 0;
            rafId = requestAnimationFrame(step);
        }

        function pause() {
            running = false;
            if (rafId) cancelAnimationFrame(rafId);
        }

        function destroy() {
            pause();
            if (map.hasLayer(layer)) map.removeLayer(layer);
        }

        function jumpTo(lat, lng) {
            var bestIdx = 0, bestD = Infinity;
            for (var k = 0; k < latlngs.length; k++) {
                var d = Math.pow(latlngs[k][0] - lat, 2) + Math.pow(latlngs[k][1] - lng, 2);
                if (d < bestD) { bestD = d; bestIdx = k; }
            }
            progress = totalDeg > 0 ? (cum[bestIdx] / totalDeg) : 0;
            arrived = (progress >= 1);
            renderAt(progress, performance.now(), true);
        }

        renderAt(progress, performance.now(), true);

        return {
            start: start,
            pause: pause,
            toggle: function () { if (running) pause(); else start(); return running; },
            isRunning: function () { return running; },
            jumpTo: jumpTo,
            destroy: destroy,
            marker: marker
        };
    }

    return {
        initMap: initMap,
        geocodePlace: geocodePlace,
        reverseGeocode: reverseGeocode,
        fetchDrivingRoute: fetchDrivingRoute,
        drawLiveRoute: drawLiveRoute,
        createRouteAnimator: createRouteAnimator,
        openPicker: openPicker,
        makeBusIcon: makeBusIcon,
        fmtDuration: fmtDuration
    };
})();
