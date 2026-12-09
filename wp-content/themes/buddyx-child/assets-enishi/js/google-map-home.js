/**
 * Google Maps Home Integration - Full Google Maps Experience
 */

let map;
let marker;
let userLocationMarker = null;
let userLocationCircle = null;
const PT_USER_COORDS_STORAGE_KEY = "pt_maps_user_coords";
const PT_USER_COORDS_MAX_AGE_MS = 60 * 60 * 1000;

function loadUserCoordsFromStorage() {
  try {
    const raw = localStorage.getItem(PT_USER_COORDS_STORAGE_KEY);
    if (!raw) return null;
    const parsed = JSON.parse(raw);
    if (
      parsed &&
      typeof parsed.lat === "number" &&
      typeof parsed.lng === "number" &&
      Number.isFinite(parsed.lat) &&
      Number.isFinite(parsed.lng) &&
      (!parsed.updatedAt || Date.now() - parsed.updatedAt <= PT_USER_COORDS_MAX_AGE_MS)
    ) {
      return { lat: parsed.lat, lng: parsed.lng };
    }
  } catch (e) {}
  return null;
}

function saveUserCoordsToStorage(coords) {
  try {
    if (
      coords &&
      typeof coords.lat === "number" &&
      typeof coords.lng === "number" &&
      Number.isFinite(coords.lat) &&
      Number.isFinite(coords.lng)
    ) {
      localStorage.setItem(
        PT_USER_COORDS_STORAGE_KEY,
        JSON.stringify({
          lat: coords.lat,
          lng: coords.lng,
          updatedAt: Date.now(),
        })
      );
    }
  } catch (e) {}
}

function isMapIdleForAutoCenter() {
  const pacInput = document.getElementById("pac-input");
  const dirPanel = document.getElementById("gm-directions-panel");
  const hasSearch = Boolean(pacInput && pacInput.value.trim());
  const hasActiveCat = Boolean(document.querySelector(".cat-btn.active"));
  const hasDirOpen = Boolean(dirPanel && dirPanel.style.display !== "none");
  return !currentPlaceDetails && !hasSearch && !hasActiveCat && !hasDirOpen;
}

function applyUserLocationUpdate(coords, opts, isIpFallback) {
  const prevCoords = userCoords;
  const hadRealGps = !!(prevCoords && !prevCoords.isIpFallback);
  if (isIpFallback && hadRealGps) {
    return;
  }

  userCoords = {
    lat: Number(coords.lat),
    lng: Number(coords.lng),
    isIpFallback: !!isIpFallback,
  };

  if (!isIpFallback) {
    saveUserCoordsToStorage({ lat: userCoords.lat, lng: userCoords.lng });
  }

  const movedSignificantly =
    !prevCoords ||
    (!!prevCoords.isIpFallback && !isIpFallback) ||
    Math.abs(prevCoords.lat - userCoords.lat) > 0.0001 ||
    Math.abs(prevCoords.lng - userCoords.lng) > 0.0001;

  if (map) {
    renderUserLocationDot(userCoords);
    const shouldCenter =
      opts.forceCenter ||
      (!mapRestoredFromState && (!hadRealGps || movedSignificantly)) ||
      (opts.centerIfIdle && isMapIdleForAutoCenter() && (!hadRealGps || movedSignificantly));

    if (shouldCenter) {
      if (opts.pan) {
        map.panTo({ lat: userCoords.lat, lng: userCoords.lng });
      } else {
        map.setCenter({ lat: userCoords.lat, lng: userCoords.lng });
      }
      map.setZoom(opts.zoom || (isIpFallback ? 13 : 15));
      loadNearbyPlaces(userCoords.lat, userCoords.lng);
    }
  }
}

function fetchIpGeolocationFallback(opts) {
  if (userCoords && !userCoords.isIpFallback) {
    return;
  }
  const url = ajaxUrl + "?action=pt_get_ip_geolocation";
  fetch(url, { method: "GET", credentials: "same-origin" })
    .then(function (r) {
      return r.json();
    })
    .then(function (json) {
      if (
        json &&
        json.success &&
        json.data &&
        typeof json.data.lat === "number" &&
        typeof json.data.lng === "number"
      ) {
        applyUserLocationUpdate(json.data, opts || {}, true);
      }
    })
    .catch(function () {});
}

function refreshUserGeolocation(options) {
  const opts = options || {};
  if (!navigator.geolocation) {
    fetchIpGeolocationFallback(opts);
    if (typeof opts.onError === "function") {
      opts.onError(new Error("Geolocation unsupported"));
    }
    return;
  }

  function handleSuccess(pos) {
    applyUserLocationUpdate(
      { lat: pos.coords.latitude, lng: pos.coords.longitude },
      opts,
      false
    );
    if (typeof opts.onSuccess === "function") {
      opts.onSuccess(userCoords);
    }
  }

  function handleFinalError(err) {
    console.warn("GPS unavailable:", err && err.message ? err.message : err);
    fetchIpGeolocationFallback(opts);
    if (typeof opts.onError === "function") {
      opts.onError(err);
    }
  }

  navigator.geolocation.getCurrentPosition(
    handleSuccess,
    function (err) {
      // On desktop/first visit, high-accuracy GPS can time out; retry with network/Wi-Fi accuracy
      if (err && (err.code === 2 || err.code === 3)) {
        navigator.geolocation.getCurrentPosition(
          handleSuccess,
          handleFinalError,
          { enableHighAccuracy: false, timeout: 10000, maximumAge: 300000 }
        );
        return;
      }
      handleFinalError(err);
    },
    { enableHighAccuracy: true, timeout: 8000, maximumAge: 60000 }
  );
}

let userCoords = loadUserCoordsFromStorage();
let autocomplete;
let originAutocomplete;
let destAutocomplete;
let markers = [];
let selectedMarker = null;
let infoWindow = null;
let trafficLayer;
let transitLayer;
let bikeLayer;
let layerControlsInitialized = false;
let service;
let directionsService;
let directionsRenderer;
let currentTravelMode = "DRIVING";
let currentPlaceDetails = null;
let lightboxImages = [];
let lightboxIndex = 0;
let pendingLoginAction = null;
let mapRestoredFromState = false;

// AJAX URL linh hoạt theo domain hiện tại
const ajaxUrl =
  typeof ptMap !== "undefined" && ptMap.ajax_url
    ? ptMap.ajax_url
    : "/wp-admin/admin-ajax.php";

function escapeHtml(str) {
  if (!str) return "";
  return String(str)
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;")
    .replace(/'/g, "&#039;");
}

function showToast(message) {
  let toast = document.getElementById("gm-toast-notification");
  if (!toast) {
    toast = document.createElement("div");
    toast.id = "gm-toast-notification";
    toast.className = "gm-toast-notification";
    document.body.appendChild(toast);
  }
  toast.textContent = message;
  toast.classList.add("show");
  clearTimeout(toast._hideTimer);
  toast._hideTimer = setTimeout(function () {
    toast.classList.remove("show");
  }, 2600);
}

function renderStarIcons(rating) {
  const r = Number(rating);
  if (!r || isNaN(r)) return "";
  let html = '<span class="gm-stars-row" aria-label="' + r.toFixed(1) + ' stars">';
  for (let i = 1; i <= 5; i++) {
    if (r >= i - 0.25) {
      html += '<i class="fa-solid fa-star gm-star-full"></i>';
    } else if (r >= i - 0.75) {
      html += '<i class="fa-solid fa-star-half-stroke gm-star-half"></i>';
    } else {
      html += '<i class="fa-regular fa-star gm-star-empty"></i>';
    }
  }
  html += "</span>";
  return html;
}

function formatPriceLevel(priceLevel) {
  if (typeof priceLevel !== "number" || priceLevel <= 0) return "";
  return "$".repeat(Math.min(4, Math.max(1, priceLevel)));
}

const PT_SAVED_PLACES_KEY = "pt_gm_saved_places";

function getSavedPlaces() {
  try {
    return JSON.parse(localStorage.getItem(PT_SAVED_PLACES_KEY) || "[]");
  } catch (e) {
    return [];
  }
}

function isPlaceSaved(placeId) {
  if (!placeId) return false;
  return getSavedPlaces().some(function (p) {
    return p.place_id === placeId;
  });
}

function toggleSavePlace(place) {
  if (!place || !place.place_id) return false;
  const list = getSavedPlaces();
  const idx = list.findIndex(function (p) {
    return p.place_id === place.place_id;
  });
  let saved = false;
  if (idx >= 0) {
    list.splice(idx, 1);
    saved = false;
  } else {
    list.unshift({
      place_id: place.place_id,
      name: place.name || "",
      address: place.formatted_address || "",
      lat: place.geometry?.location ? place.geometry.location.lat() : null,
      lng: place.geometry?.location ? place.geometry.location.lng() : null,
      saved_at: Date.now(),
    });
    saved = true;
  }
  try {
    localStorage.setItem(PT_SAVED_PLACES_KEY, JSON.stringify(list.slice(0, 100)));
  } catch (e) {}
  return saved;
}

function showDroppedPinDetails(latLng) {
  if (!map || !latLng) return;

  if (selectedMarker) {
    selectedMarker.setMap(null);
  }
  selectedMarker = new google.maps.Marker({
    position: latLng,
    map: map,
    animation: google.maps.Animation.DROP,
  });

  const lat = typeof latLng.lat === "function" ? latLng.lat() : Number(latLng.lat);
  const lng = typeof latLng.lng === "function" ? latLng.lng() : Number(latLng.lng);
  const coordsText = `${lat.toFixed(6)}, ${lng.toFixed(6)}`;

  const geocoder = new google.maps.Geocoder();
  geocoder.geocode({ location: { lat, lng } }, function (results, status) {
    const address =
      status === "OK" && results && results[0]
        ? results[0].formatted_address
        : coordsText;

    const resultWrapper = document.querySelector(".result-wrapper");
    if (!resultWrapper) return;

    let popup = document.getElementById("gm-place-popup");
    if (!popup) {
      popup = document.createElement("div");
      popup.id = "gm-place-popup";
      popup.className = "gm-place-popup";
      resultWrapper.appendChild(popup);
    }

    const shareUrl = `https://www.google.com/maps/search/?api=1&query=${lat},${lng}`;

    popup.innerHTML = `
      <button type="button" class="gm-popup-close" id="gm-popup-close" aria-label="Close">
        <i class="fa-solid fa-xmark"></i>
      </button>
      <div class="gm-popup-body" style="padding-top:14px;">
        <div class="gm-dropped-pin-badge"><i class="fa-solid fa-location-pin"></i> Dropped pin</div>
        <h2 class="gm-popup-title">${escapeHtml(address)}</h2>
        <div class="gm-popup-type">${escapeHtml(coordsText)}</div>
        <div class="gm-popup-actions">
          <div class="gm-popup-action" id="gm-pin-directions">
            <div class="gm-popup-action-icon primary"><i class="fa-solid fa-diamond-turn-right"></i></div>
            <span>Directions</span>
          </div>
          <div class="gm-popup-action" id="gm-pin-nearby">
            <div class="gm-popup-action-icon"><i class="fa-solid fa-magnifying-glass-location"></i></div>
            <span>Nearby</span>
          </div>
          <div class="gm-popup-action" id="gm-pin-share">
            <div class="gm-popup-action-icon"><i class="fa-solid fa-share-nodes"></i></div>
            <span>Share</span>
          </div>
        </div>
        <div class="gm-popup-info">
          <div class="gm-popup-row">
            <i class="fa-solid fa-location-dot"></i>
            <div class="gm-popup-row-flex">
              <span>${escapeHtml(address)}</span>
              <button type="button" class="gm-copy-inline-btn" data-copy="${escapeHtml(address)}" title="Copy address">
                <i class="fa-regular fa-copy"></i>
              </button>
            </div>
          </div>
          <div class="gm-popup-row">
            <i class="fa-solid fa-compass"></i>
            <div class="gm-popup-row-flex">
              <span>${escapeHtml(coordsText)}</span>
              <button type="button" class="gm-copy-inline-btn" data-copy="${escapeHtml(coordsText)}" title="Copy coordinates">
                <i class="fa-regular fa-copy"></i>
              </button>
            </div>
          </div>
        </div>
      </div>
    `;

    ensureResultPanelOpen();
    popup.style.display = "";
    popup.classList.add("show");
    syncToggleButtonPosition();

    document.getElementById("gm-popup-close")?.addEventListener("click", function () {
      popup.classList.remove("show");
      popup.style.display = "";
      if (selectedMarker) {
        selectedMarker.setMap(null);
        selectedMarker = null;
      }
      syncToggleButtonPosition();
    });

    document.getElementById("gm-pin-directions")?.addEventListener("click", function () {
      openDirectionsToPlace(coordsText);
    });

    document.getElementById("gm-pin-nearby")?.addEventListener("click", function () {
      loadNearbyPlaces(lat, lng);
    });

    document.getElementById("gm-pin-share")?.addEventListener("click", function () {
      if (navigator.clipboard) {
        navigator.clipboard.writeText(shareUrl).then(function () {
          showToast("Location link copied!");
        });
      }
    });

    popup.querySelectorAll(".gm-copy-inline-btn").forEach(function (btn) {
      btn.addEventListener("click", function () {
        const text = this.dataset.copy;
        if (text && navigator.clipboard) {
          navigator.clipboard.writeText(text).then(function () {
            showToast("Copied to clipboard!");
          });
        }
      });
    });
  });
}

/* =====================================================
   CHUẨN HÓA TỪ KHÓA TÌM KIẾM TIẾNG VIỆT
===================================================== */
function normalizeSearchQuery(query) {
  if (!query) return "";
  let q = query.trim();

  q = q.replace(/\b(tp\.?\s*hcm|tphcm|hcmc)\b/gi, "TP Hồ Chí Minh");

  for (let i = 1; i <= 12; i++) {
    const regex = new RegExp(`\\bq\\.?\\s*${i}\\b`, "gi");
    q = q.replace(regex, `Quận ${i}`);
  }

  q = q.replace(/\bquan\s+(\d+)\b/gi, "Quận $1");
  q = q.replace(/\bp\.?\s*(\d+)\b/gi, "Phường $1");
  q = q.replace(/\bphuong\s+(\d+)\b/gi, "Phường $1");
  q = q.replace(/\bh\.?\s*(\d+)\b/gi, "Huyện $1");
  q = q.replace(/\bhuyen\s+(\d+)\b/gi, "Huyện $1");
  q = q.replace(/\btp\.?\s*thu\s*duc\b/gi, "Thành phố Thủ Đức");
  q = q.replace(/\bxa\s+/gi, "Xã ");
  q = q.replace(/\bx\.\s+/gi, "Xã ");
  q = q.replace(/\btt\.?\s+/gi, "Thị trấn ");
  q = q.replace(/\btx\.?\s+/gi, "Thị xã ");

  const cityAliases = {
    hn: "Hà Nội",
    hanoi: "Hà Nội",
    dn: "Đà Nẵng",
    danang: "Đà Nẵng",
    hp: "Hải Phòng",
    haiphong: "Hải Phòng",
    ct: "Cần Thơ",
    cantho: "Cần Thơ",
  };

  const lower = q.toLowerCase();
  if (cityAliases[lower]) {
    q = cityAliases[lower];
  }

  return q.replace(/\s+/g, " ").trim();
}

/* =====================================================
   LOADING DIALOG KHI SEARCH
===================================================== */
function showSearchLoading() {
  let dialog = document.getElementById("search-loading-dialog");

  if (!dialog) {
    dialog = document.createElement("div");
    dialog.id = "search-loading-dialog";
    dialog.innerHTML = `
      <div class="search-loading-content">
        <span class="search-loading"></span>
        <span>Please wait, searching...</span>
      </div>
    `;
    document.body.appendChild(dialog);
  }

  dialog.style.display = "flex";
}

function hideSearchLoading() {
  const dialog = document.getElementById("search-loading-dialog");
  if (dialog) {
    dialog.style.display = "none";
  }
}

/* =====================================================
   QUẢN LÝ MARKER & VỊ TRÍ NGƯỜI DÙNG
===================================================== */
function clearMarkers() {
  markers.forEach((m) => m.setMap(null));
  markers = [];
}

function renderUserLocationDot(latLng) {
  if (!map) return;

  if (userLocationMarker) {
    userLocationMarker.setPosition(latLng);
  } else {
    userLocationMarker = new google.maps.Marker({
      position: latLng,
      map: map,
      title: "Your Location",
      zIndex: 999,
      icon: {
        path: google.maps.SymbolPath.CIRCLE,
        scale: 8,
        fillColor: "#4285F4",
        fillOpacity: 1,
        strokeColor: "#ffffff",
        strokeWeight: 3,
      },
    });
  }

  if (userLocationCircle) {
    userLocationCircle.setCenter(latLng);
  } else {
    userLocationCircle = new google.maps.Circle({
      map: map,
      center: latLng,
      radius: 120,
      fillColor: "#4285F4",
      fillOpacity: 0.15,
      strokeColor: "#4285F4",
      strokeOpacity: 0.3,
      strokeWeight: 1,
      clickable: false,
    });
  }
}

function syncToggleButtonPosition() {
  const wrapper = document.querySelector(".search-wrapper");
  const resultPanel = document.getElementById("result-panel");
  const popup = document.getElementById("gm-place-popup");
  const toggleBtn = document.getElementById("toggle-results");

  if (!toggleBtn) return;

  const isPanelShown = resultPanel && resultPanel.classList.contains("show");
  const isPopupShown = popup && popup.classList.contains("show");

  if (!isPanelShown && !isPopupShown) {
    toggleBtn.classList.remove("show");
    return;
  }

  toggleBtn.classList.add("show");
  toggleBtn.style.position = "fixed";
  toggleBtn.style.transform = "none";

  const icon = toggleBtn.querySelector("i");

  if (wrapper && wrapper.classList.contains("collapsed")) {
    if (icon) icon.className = "fa-solid fa-chevron-right";
    toggleBtn.style.setProperty("left", "0px", "important");
  } else {
    if (icon) icon.className = "fa-solid fa-chevron-left";
    if (isPopupShown) {
      toggleBtn.style.setProperty("left", "765px", "important");
    } else {
      toggleBtn.style.setProperty("left", "400px", "important");
    }
  }
}

function ensureResultPanelOpen() {
  const searchWrapper = document.querySelector(".search-wrapper");
  const resultWrapper = document.querySelector(".result-wrapper");
  const resultPanel = document.getElementById("result-panel");
  const aiPanel = document.getElementById("ai-result-panel");

  if (aiPanel) {
    aiPanel.style.display = "none";
  }
  if (searchWrapper) {
    searchWrapper.classList.remove("collapsed");
  }
  if (resultWrapper) {
    resultWrapper.style.display = "block";
    resultWrapper.style.width = "400px";
    resultWrapper.style.maxWidth = "400px";
  }
  if (resultPanel) {
    resultPanel.classList.add("show");
    resultPanel.style.display = "block";
  }
  syncToggleButtonPosition();
}

function showRestaurantMarkers(results) {
  clearMarkers();

  const places = results
    .slice(0, 20)
    .filter((place) => place.geometry && place.geometry.location);

  if (places.length === 0) return;

  const bounds = new google.maps.LatLngBounds();

  places.forEach(function (place) {
    const mapMarker = new google.maps.Marker({
      map: map,
      position: place.geometry.location,
      title: place.name,
    });

    markers.push(mapMarker);
    bounds.extend(place.geometry.location);

    mapMarker.addListener("click", function () {
      loadPlaceDetails(place.place_id, mapMarker);
    });
  });

  if (places.length === 1) {
    map.setCenter(places[0].geometry.location);
    map.setZoom(16);
  } else {
    map.fitBounds(bounds);
    google.maps.event.addListenerOnce(map, "idle", function () {
      if (map.getZoom() > 16) {
        map.setZoom(16);
      }
    });
  }
}

function loadNearbyPlaces(lat, lng) {
  if (!map) return;
  const types = ["restaurant", "cafe", "lodging"];
  const placesService = service || new google.maps.places.PlacesService(map);
  const allPlaces = new Map();
  let completed = 0;

  types.forEach((type) => {
    placesService.nearbySearch(
      {
        location: new google.maps.LatLng(lat, lng),
        radius: 3000,
        type: type,
      },
      function (results, status) {
        if (status === google.maps.places.PlacesServiceStatus.OK && results) {
          results.forEach((place) => {
            if (place.place_id) {
              allPlaces.set(place.place_id, place);
            }
          });
        }
        completed++;
        if (completed === types.length) {
          showRestaurantMarkers([...allPlaces.values()]);
        }
      }
    );
  });
}

/* =====================================================
   KHỞI TẠO BẢN ĐỒ GOOGLE MAPS
===================================================== */
window.gm_authFailure = function () {
  const mapElement = document.getElementById("map");
  if (mapElement) {
    mapElement.innerHTML =
      '<div style="display:flex;align-items:center;justify-content:center;height:100%;padding:24px;text-align:center;color:#475569;background:#f8fafc;">Google Maps API authentication failed. Please check the API key or billing settings.</div>';
  }
};

function initMap(userLat, userLng) {
  const initialLat = userLat
    ? Number(userLat)
    : userCoords && typeof userCoords.lat === "number"
      ? userCoords.lat
      : 10.7769;
  const initialLng = userLng
    ? Number(userLng)
    : userCoords && typeof userCoords.lng === "number"
      ? userCoords.lng
      : 106.7009;
  const defaultLat = initialLat;
  const defaultLng = initialLng;
  const center = { lat: defaultLat, lng: defaultLng };

  const mapElement = document.getElementById("map");
  if (!mapElement) return;
  if (typeof google === "undefined" || !google.maps || !google.maps.Map) {
    mapElement.innerHTML =
      '<div style="display:flex;align-items:center;justify-content:center;height:100%;padding:24px;text-align:center;color:#475569;background:#f8fafc;">Unable to load Google Maps. Please refresh the page.</div>';
    return;
  }

  map = new google.maps.Map(mapElement, {
    center: center,
    zoom: 14,
    mapTypeControl: false,
    fullscreenControl: false,
    streetViewControl: false,
    zoomControl: false,
    gestureHandling: "greedy",
    scrollwheel: true,
    draggable: true,
  });

  service = new google.maps.places.PlacesService(map);
  directionsService = new google.maps.DirectionsService();
  directionsRenderer = new google.maps.DirectionsRenderer({
    map: map,
    suppressMarkers: false,
    polylineOptions: {
      strokeColor: "#1a73e8",
      strokeOpacity: 0.9,
      strokeWeight: 6,
    },
  });

  if (userLat && userLng) {
    renderUserLocationDot(center);
  }

  // Autocomplete cho ô tìm kiếm chính
  const input = document.getElementById("pac-input");
  if (input) {
    autocomplete = new google.maps.places.Autocomplete(input, {
      fields: ["formatted_address", "geometry", "name", "place_id", "types"],
    });

    autocomplete.bindTo("bounds", map);

    autocomplete.addListener("place_changed", function () {
      const place = autocomplete.getPlace();
      if (!place.geometry || !place.geometry.location) {
        searchPlaces(input.value);
        return;
      }

      clearMarkers();

      if (selectedMarker) {
        selectedMarker.setMap(null);
        selectedMarker = null;
      }

      if (marker) {
        marker.setMap(null);
      }

      if (place.geometry.viewport) {
        map.fitBounds(place.geometry.viewport);
      } else {
        map.setCenter(place.geometry.location);
        map.setZoom(16);
      }

      selectedMarker = new google.maps.Marker({
        position: place.geometry.location,
        map: map,
        title: place.name,
        animation: google.maps.Animation.DROP,
      });

      renderResults([place]);
      if (place.place_id) {
        loadPlaceDetails(place.place_id, selectedMarker);
      }
    });
  }

  // Autocomplete cho ô Điểm đi / Điểm đến trong bảng Chỉ đường
  const originInput = document.getElementById("gm-dir-origin");
  const destInput = document.getElementById("gm-dir-dest");
  if (originInput) {
    originAutocomplete = new google.maps.places.Autocomplete(originInput, {
      fields: ["formatted_address", "geometry", "name", "place_id"],
    });
    originAutocomplete.bindTo("bounds", map);
    originAutocomplete.addListener("place_changed", function () {
      if (destInput && destInput.value.trim()) {
        calculateAndDisplayRoute();
      }
    });
  }
  if (destInput) {
    destAutocomplete = new google.maps.places.Autocomplete(destInput, {
      fields: ["formatted_address", "geometry", "name", "place_id"],
    });
    destAutocomplete.bindTo("bounds", map);
    destAutocomplete.addListener("place_changed", function () {
      if (originInput && originInput.value.trim()) {
        calculateAndDisplayRoute();
      }
    });
  }

  trafficLayer = new google.maps.TrafficLayer();
  transitLayer = new google.maps.TransitLayer();
  bikeLayer = new google.maps.BicyclingLayer();

  if (!layerControlsInitialized) {
    initLayerControls();
    layerControlsInitialized = true;
  }

  // Click trực tiếp lên địa điểm (POI) hoặc vị trí bất kỳ trên bản đồ giống Google Maps
  map.addListener("click", function (event) {
    if (event.placeId) {
      event.stop();
      if (selectedMarker) {
        selectedMarker.setMap(null);
      }
      selectedMarker = new google.maps.Marker({
        position: event.latLng,
        map: map,
        animation: google.maps.Animation.DROP,
      });
      loadPlaceDetails(event.placeId, selectedMarker);
      return;
    }

    const dirPanel = document.getElementById("gm-directions-panel");
    const isDirOpen = dirPanel && dirPanel.style.display !== "none";
    if (isDirOpen && event.latLng) {
      const originEl = document.getElementById("gm-dir-origin");
      const destEl = document.getElementById("gm-dir-dest");
      if (originEl && (!originEl.value.trim() || document.activeElement === originEl)) {
        const lat = event.latLng.lat().toFixed(6);
        const lng = event.latLng.lng().toFixed(6);
        originEl.value = `${lat}, ${lng}`;
        if (destEl && destEl.value.trim()) {
          calculateAndDisplayRoute();
        }
        return;
      }
    }

    if (event.latLng) {
      showDroppedPinDetails(event.latLng);
    }
  });

  // Hiện nút "Search this area" khi người dùng kéo bản đồ
  map.addListener("dragend", function () {
    const searchAreaBtn = document.getElementById("gm-search-area-btn");
    if (searchAreaBtn) {
      searchAreaBtn.style.display = "inline-flex";
    }
  });

  // Đồng bộ trạng thái nút Street View khi đóng/mở từ giao diện Google Street View
  const panorama = map.getStreetView();
  if (panorama) {
    panorama.addListener("visible_changed", function () {
      const svBtn = document.getElementById("gm-streetview-btn");
      if (svBtn) {
        svBtn.classList.toggle("active", !!panorama.getVisible());
      }
    });
  }

  // Kiểm tra nếu vừa quay lại từ đăng nhập (fallback trên trình duyệt không hỗ trợ popup)
  if (restoreMapStateIfAny()) {
    return;
  }

  // Tự động load địa điểm xung quanh khi bản đồ sẵn sàng
  google.maps.event.addListenerOnce(map, "idle", function () {
    if (!mapRestoredFromState) {
      const targetLat = userCoords ? userCoords.lat : defaultLat;
      const targetLng = userCoords ? userCoords.lng : defaultLng;
      loadNearbyPlaces(targetLat, targetLng);
    }
  });

  // Nếu đã lấy được GPS trước khi initMap chạy xong
  if (userCoords && !mapRestoredFromState) {
    map.setCenter(userCoords);
    map.setZoom(15);
    renderUserLocationDot(userCoords);
  }
}

window.initMap = initMap;

/* =====================================================
   ĐIỀU KHIỂN LỚP BẢN ĐỒ (LAYERS)
===================================================== */
function initLayerControls() {
  const toggleBtn = document.getElementById("layers-toggle");
  const menu = document.getElementById("layers-menu");

  if (toggleBtn && menu) {
    toggleBtn.addEventListener("click", function (e) {
      e.stopPropagation();
      menu.classList.toggle("show");
    });

    document.addEventListener("click", function (e) {
      if (!menu.contains(e.target) && e.target !== toggleBtn) {
        menu.classList.remove("show");
      }
    });
  }

  const trafficCheck = document.getElementById("traffic-layer");
  if (trafficCheck) {
    trafficCheck.addEventListener("change", function () {
      if (trafficLayer) trafficLayer.setMap(this.checked ? map : null);
    });
  }

  const transitCheck = document.getElementById("transit-layer");
  if (transitCheck) {
    transitCheck.addEventListener("change", function () {
      if (transitLayer) transitLayer.setMap(this.checked ? map : null);
    });
  }

  const bikeCheck = document.getElementById("bike-layer");
  if (bikeCheck) {
    bikeCheck.addEventListener("change", function () {
      if (bikeLayer) bikeLayer.setMap(this.checked ? map : null);
    });
  }

  document.querySelectorAll('input[name="maptype"]').forEach(function (radio) {
    radio.addEventListener("change", function () {
      if (map) map.setMapTypeId(this.value);
    });
  });
}

/* =====================================================
   TÌM KIẾM ĐỊA ĐIỂM & LỌC DANH MỤC
===================================================== */
function searchPlaces(overrideKeyword) {
  const input = document.getElementById("pac-input");
  const rawKeyword = overrideKeyword || (input ? input.value.trim() : "");
  const keyword = normalizeSearchQuery(rawKeyword);

  if (!keyword) {
    if (input) input.focus();
    return;
  }

  // Ẩn bảng chỉ đường nếu đang mở
  closeDirectionsPanel(false);

  // Bỏ active trên các nút category
  document.querySelectorAll(".cat-btn").forEach((b) => b.classList.remove("active"));

  showSearchLoading();

  const currentCenter = map
    ? map.getCenter()
    : new google.maps.LatLng(10.7769, 106.7009);
  const placesService = service || new google.maps.places.PlacesService(map);

  placesService.textSearch(
    {
      query: keyword,
      location: currentCenter,
      radius: 5000,
    },
    function (results, status) {
      hideSearchLoading();

      if (status !== google.maps.places.PlacesServiceStatus.OK || !results) {
        console.warn("Places search status:", status);
        renderResults([]);
        return;
      }

      const nearbyResults = results.filter(
        (p) => p.geometry && p.geometry.location
      );
      renderResults(nearbyResults);
    }
  );
}

function searchByType(type, btnElement) {
  if (!map) return;

  document.querySelectorAll(".cat-btn").forEach((b) => b.classList.remove("active"));
  if (btnElement) btnElement.classList.add("active");

  closeDirectionsPanel(false);
  showSearchLoading();

  const placesService = service || new google.maps.places.PlacesService(map);
  placesService.nearbySearch(
    {
      location: map.getCenter(),
      radius: 5000,
      type: type,
    },
    function (results, status) {
      hideSearchLoading();
      if (status === google.maps.places.PlacesServiceStatus.OK && results) {
        renderResults(results);
      } else {
        renderResults([]);
      }
    }
  );
}

/* =====================================================
   HIỂN THỊ DANH SÁCH KẾT QUẢ BÊN TRÁI
===================================================== */
function reapplyCurrentLanguage() {
  if (typeof window.ptApplyMenuTranslations === "function") {
    window.ptApplyMenuTranslations();
  }
}

function renderResults(results) {
  clearMarkers();

  const popup = document.getElementById("gm-place-popup");
  const panel = document.getElementById("results");

  if (popup) {
    popup.classList.remove("show");
    popup.style.display = "";
  }

  ensureResultPanelOpen();
  syncToggleButtonPosition();

  if (!panel) return;
  panel.style.display = "block";
  panel.innerHTML = "";

  if (!results.length) {
    panel.innerHTML = '<div class="gm-empty">No results found</div>';
    reapplyCurrentLanguage();
    return;
  }

  const bounds = new google.maps.LatLngBounds();

  results.forEach((place, idx) => {
    if (!place.geometry || !place.geometry.location) return;
    const position = place.geometry.location;

    const mapMarker = new google.maps.Marker({
      position: position,
      map: map,
      title: place.name,
    });

    mapMarker.addListener("click", function () {
      highlightPlaceCard(place.place_id);
      loadPlaceDetails(place.place_id, mapMarker);
    });

    markers.push(mapMarker);
    const markerIdx = markers.length - 1;
    bounds.extend(position);

    const photo = place.photos?.[0]?.getUrl({ maxWidth: 300 }) || "";
    const address = place.formatted_address || place.vicinity || "";
    const priceStr = formatPriceLevel(place.price_level);
    let cardType = "";
    if (place.types?.length) {
      const t = place.types.find(
        (x) => !["point_of_interest", "establishment"].includes(x)
      );
      if (t) {
        cardType = t
          .replace(/_/g, " ")
          .replace(/\b\w/g, (c) => c.toUpperCase());
      }
    }
    const openNow = place.opening_hours?.isOpen
      ? place.opening_hours.isOpen()
      : place.opening_hours?.open_now;
    const openBadge =
      typeof openNow === "boolean"
        ? `<div class="place-open-status ${openNow ? "is-open" : "is-closed"}">${openNow ? "Open" : "Closed"}</div>`
        : "";

    panel.innerHTML += `
      <div class="place-card"
          data-index="${idx}"
          data-marker-idx="${markerIdx}"
          data-placeid="${escapeHtml(place.place_id || "")}"
          data-name="${escapeHtml(place.name || "")}"
          data-rating="${place.rating || "-"}"
          data-address="${escapeHtml(address)}"
          data-photo="${escapeHtml(photo)}"
          data-lat="${position.lat()}"
          data-lng="${position.lng()}">
          <div class="place-info">
              <h3>${escapeHtml(place.name)}</h3>
              <div class="rating">
                  <span class="rating-score">${place.rating ? Number(place.rating).toFixed(1) : "-"}</span>
                  ${place.rating ? renderStarIcons(place.rating) : '<i class="fa-solid fa-star" style="color: #fbbc04;"></i>'}
                  ${place.user_ratings_total ? `<span class="rating-count">(${Number(place.user_ratings_total).toLocaleString()})</span>` : ""}
                  ${priceStr ? `<span class="rating-price">· ${escapeHtml(priceStr)}</span>` : ""}
              </div>
              ${cardType ? `<div class="place-type">${escapeHtml(cardType)}</div>` : ""}
              <div class="address">${escapeHtml(address)}</div>
              ${openBadge}
          </div>
          ${photo ? `<img src="${escapeHtml(photo)}" class="place-thumb" alt="${escapeHtml(place.name)}">` : ""}
      </div>
    `;
  });

  if (map && results.length > 0) {
    if (results.length === 1) {
      map.setCenter(results[0].geometry.location);
      map.setZoom(16);
    } else {
      map.fitBounds(bounds);
    }
  }

  bindPlaces();
  reapplyCurrentLanguage();
}

function highlightPlaceCard(placeId) {
  document.querySelectorAll(".place-card").forEach((card) => {
    const isMatch = card.dataset.placeid === placeId;
    card.classList.toggle("active", isMatch);
    if (isMatch) {
      card.scrollIntoView({ behavior: "smooth", block: "nearest" });
    }
  });
}

function bindPlaces() {
  document.querySelectorAll(".place-card").forEach(function (item) {
    item.addEventListener("mouseenter", function () {
      const mIdx = parseInt(this.dataset.markerIdx, 10);
      if (!isNaN(mIdx) && markers[mIdx]) {
        markers[mIdx].setAnimation(google.maps.Animation.BOUNCE);
        markers[mIdx].setZIndex(999);
      }
    });

    item.addEventListener("mouseleave", function () {
      const mIdx = parseInt(this.dataset.markerIdx, 10);
      if (!isNaN(mIdx) && markers[mIdx]) {
        markers[mIdx].setAnimation(null);
        markers[mIdx].setZIndex(undefined);
      }
    });

    item.addEventListener("click", function () {
      const placeId = this.dataset.placeid;
      const lat = parseFloat(this.dataset.lat);
      const lng = parseFloat(this.dataset.lng);
      const position = { lat: lat || 0, lng: lng || 0 };

      highlightPlaceCard(placeId);

      if (map) {
        map.panTo(position);
        map.setZoom(17);
      }

      if (selectedMarker) {
        selectedMarker.setMap(null);
      }

      selectedMarker = new google.maps.Marker({
        position: position,
        map: map,
        animation: google.maps.Animation.DROP,
      });

      if (!placeId) {
        alert("Unable to find the Place ID.");
        return;
      }

      loadPlaceDetails(placeId, selectedMarker);
    });
  });
}

/* =====================================================
   CHI TIẾT ĐỊA ĐIỂM (POPUP CHUẨN GOOGLE MAPS)
===================================================== */
function loadPlaceDetails(placeId, clickedMarker) {
  if (!map || !placeId) return;
  const placesService = service || new google.maps.places.PlacesService(map);

  placesService.getDetails(
    {
      placeId: placeId,
      fields: [
        "place_id",
        "name",
        "formatted_address",
        "formatted_phone_number",
        "international_phone_number",
        "website",
        "rating",
        "user_ratings_total",
        "opening_hours",
        "utc_offset_minutes",
        "photos",
        "url",
        "types",
        "reviews",
        "geometry",
        "price_level",
        "business_status",
        "editorial_summary",
        "plus_code",
        "dine_in",
        "takeout",
        "delivery",
        "reservable",
        "wheelchair_accessible_entrance",
        "serves_breakfast",
        "serves_lunch",
        "serves_dinner",
        "serves_beer",
        "serves_wine",
        "serves_vegetarian_food",
      ],
    },
    function (place, status) {
      if (status !== google.maps.places.PlacesServiceStatus.OK || !place) {
        console.error("Place details error:", status);
        return;
      }

      currentPlaceDetails = place;

      const resultWrapper = document.querySelector(".result-wrapper");
      if (!resultWrapper) return;

      let popup = document.getElementById("gm-place-popup");
      if (!popup) {
        popup = document.createElement("div");
        popup.id = "gm-place-popup";
        popup.className = "gm-place-popup";
        resultWrapper.appendChild(popup);
      }

      const photoUrls = (place.photos || []).map((p) =>
        p.getUrl({ maxWidth: 1200, maxHeight: 900 })
      );
      const coverPhoto = photoUrls[0] || "";
      const stripPhotos = photoUrls.slice(1, 5);

      let placeType = "Place";
      if (place.types?.length) {
        const type = place.types.find(
          (t) => !["point_of_interest", "establishment"].includes(t)
        );
        if (type) {
          placeType = type
            .replace(/_/g, " ")
            .replace(/\b\w/g, (c) => c.toUpperCase());
        }
      }

      const priceLevelStr = formatPriceLevel(place.price_level);

      // Trạng thái kinh doanh (Operational / Temporarily closed / Permanently closed)
      let businessStatusHTML = "";
      if (place.business_status === "CLOSED_TEMPORARILY") {
        businessStatusHTML = `<span class="gm-status-pill temp-closed">Temporarily closed</span>`;
      } else if (place.business_status === "CLOSED_PERMANENTLY") {
        businessStatusHTML = `<span class="gm-status-pill perm-closed">Permanently closed</span>`;
      }

      // Trạng thái đang mở cửa / đóng cửa
      let isOpenNow = undefined;
      let openStatusHTML = "";
      if (place.opening_hours) {
        try {
          if (typeof place.opening_hours.isOpen === "function") {
            isOpenNow = place.opening_hours.isOpen();
          } else if (typeof place.opening_hours.open_now === "boolean") {
            isOpenNow = place.opening_hours.open_now;
          }
        } catch (e) {
          isOpenNow = place.opening_hours.open_now;
        }
        if (typeof isOpenNow === "boolean") {
          openStatusHTML = isOpenNow
            ? `<span class="gm-open-badge open">Open</span>`
            : `<span class="gm-open-badge closed">Closed</span>`;
        }
      }

      // Giờ mở cửa hôm nay + danh sách 7 ngày (highlight hôm nay giống Google Maps)
      const jsDay = new Date().getDay(); // 0=Sun..6=Sat
      const googleWeekdayIdx = jsDay === 0 ? 6 : jsDay - 1; // weekday_text: 0=Mon..6=Sun
      let todayHoursText = "";
      let hoursHTML = "";
      if (place.opening_hours && place.opening_hours.weekday_text) {
        const rawToday = place.opening_hours.weekday_text[googleWeekdayIdx] || "";
        const colonIdx = rawToday.indexOf(":");
        todayHoursText = colonIdx !== -1 ? rawToday.slice(colonIdx + 1).trim() : rawToday;

        hoursHTML = `
          <div class="gm-popup-row gm-hours-row">
              <i class="fa-regular fa-clock"></i>
              <div class="gm-hours-wrap">
                  <div class="gm-hours-header" id="gm-hours-toggle">
                      <span class="gm-hours-summary-line">
                        ${openStatusHTML || "<span>Hours</span>"}
                        ${todayHoursText ? `<span class="gm-hours-today-text">· ${escapeHtml(todayHoursText)}</span>` : ""}
                      </span>
                      <i class="fa-solid fa-chevron-down gm-hours-chevron"></i>
                  </div>
                  <div class="gm-hours-list" id="gm-hours-list">
                      ${place.opening_hours.weekday_text
                        .map((day, idx) => {
                          const isToday = idx === googleWeekdayIdx;
                          return `<div class="gm-hours-day ${isToday ? "is-today" : ""}">${escapeHtml(day)}</div>`;
                        })
                        .join("")}
                  </div>
              </div>
          </div>
        `;
      }

      // Tiện ích / Service options kiểu Google Maps
      const attrDefs = [
        { key: "dine_in", label: "Dine-in" },
        { key: "takeout", label: "Takeout" },
        { key: "delivery", label: "Delivery" },
        { key: "reservable", label: "Reservations" },
        { key: "wheelchair_accessible_entrance", label: "Wheelchair accessible" },
        { key: "serves_vegetarian_food", label: "Vegetarian options" },
        { key: "serves_breakfast", label: "Breakfast" },
        { key: "serves_lunch", label: "Lunch" },
        { key: "serves_dinner", label: "Dinner" },
        { key: "serves_beer", label: "Beer" },
        { key: "serves_wine", label: "Wine" },
      ];
      const activeAttrs = attrDefs.filter((a) => place[a.key] === true);
      const attributesHTML = activeAttrs.length
        ? `<div class="gm-attributes-row">
            ${activeAttrs
              .map(
                (a) =>
                  `<span class="gm-attr-chip"><i class="fa-solid fa-check"></i> ${escapeHtml(a.label)}</span>`
              )
              .join("")}
           </div>`
        : "";

      const editorialSummary =
        place.editorial_summary && place.editorial_summary.overview
          ? `<div class="gm-editorial-summary">${escapeHtml(place.editorial_summary.overview)}</div>`
          : "";

      const plusCode =
        place.plus_code && (place.plus_code.compound_code || place.plus_code.global_code)
          ? place.plus_code.compound_code || place.plus_code.global_code
          : "";

      let cleanWebsiteHost = "";
      if (place.website) {
        try {
          cleanWebsiteHost = new URL(place.website).hostname.replace(/^www\./, "");
        } catch (e) {
          cleanWebsiteHost = place.website;
        }
      }

      // Helper render review cards
      const reviews = Array.isArray(place.reviews) ? place.reviews.slice() : [];
      function buildReviewCardsHTML(list) {
        return list
          .map(function (rev) {
            const authorName = escapeHtml(rev.author_name || "Google User");
            const authorPhoto = rev.profile_photo_url || "";
            const rating = rev.rating || 0;
            const reviewText = escapeHtml(rev.text || "");
            const relativeTime = escapeHtml(rev.relative_time_description || "");
            return `
              <div class="gm-review">
                  <div class="gm-review-author">
                      ${
                        authorPhoto
                          ? `<img class="gm-review-avatar" src="${escapeHtml(authorPhoto)}" alt="${authorName}">`
                          : `<div class="gm-review-avatar gm-review-avatar-default">${authorName.charAt(0)}</div>`
                      }
                      <div class="gm-review-author-info">
                          <div class="gm-review-author-name">${authorName}</div>
                          <div class="gm-review-meta">
                              ${renderStarIcons(rating)}
                              <span class="gm-review-time">${relativeTime}</span>
                          </div>
                      </div>
                  </div>
                  ${reviewText ? `<div class="gm-review-text">${reviewText}</div>` : ""}
              </div>
            `;
          })
          .join("");
      }

      // Phân bố số sao (5★ -> 1★) từ danh sách reviews
      const starCounts = { 5: 0, 4: 0, 3: 0, 2: 0, 1: 0 };
      reviews.forEach(function (r) {
        const s = Math.min(5, Math.max(1, Math.round(r.rating || 5)));
        starCounts[s] = (starCounts[s] || 0) + 1;
      });
      const maxStarCount = Math.max(1, reviews.length);

      const ratingHistogramHTML = `
        <div class="gm-reviews-overview-box">
          <div class="gm-reviews-score-col">
            <div class="gm-reviews-big-score">${place.rating ? Number(place.rating).toFixed(1) : "-"}</div>
            ${place.rating ? renderStarIcons(place.rating) : ""}
            <div class="gm-reviews-total-count">${Number(place.user_ratings_total || 0).toLocaleString()} reviews</div>
          </div>
          <div class="gm-rating-bars">
            ${[5, 4, 3, 2, 1]
              .map(function (star) {
                const pct = Math.round((starCounts[star] / maxStarCount) * 100);
                return `
                  <div class="gm-rating-bar-row">
                    <span>${star}</span>
                    <div class="gm-rating-bar-track"><div class="gm-rating-bar-fill" style="width:${pct}%"></div></div>
                  </div>
                `;
              })
              .join("")}
          </div>
        </div>
      `;

      // Preview reviews trong tab Overview
      let overviewReviewsHTML = "";
      if (reviews.length) {
        overviewReviewsHTML = `
          <div class="gm-popup-reviews">
              <div class="gm-reviews-header">
                  <div class="gm-reviews-title">Review summary</div>
                  <button type="button" class="gm-see-all-reviews-btn" id="gm-see-all-reviews">See all</button>
              </div>
              <div class="gm-reviews-list">
                  ${buildReviewCardsHTML(reviews.slice(0, 3))}
              </div>
              <div class="gm-google-attribution">Reviews from Google</div>
          </div>
        `;
      }

      // Full Reviews tab content
      const fullReviewsTabHTML = reviews.length
        ? `
          ${ratingHistogramHTML}
          <div class="gm-reviews-sort-bar">
            <button type="button" class="gm-sort-pill active" data-sort="relevant">Most relevant</button>
            <button type="button" class="gm-sort-pill" data-sort="highest">Highest</button>
            <button type="button" class="gm-sort-pill" data-sort="lowest">Lowest</button>
          </div>
          <div class="gm-reviews-list" id="gm-full-reviews-list">
            ${buildReviewCardsHTML(reviews)}
          </div>
          <div class="gm-google-attribution">Reviews from Google</div>
        `
        : `<div class="gm-empty" style="padding:24px 16px;">No reviews available yet.</div>`;

      const lat = place.geometry?.location ? place.geometry.location.lat() : "";
      const lng = place.geometry?.location ? place.geometry.location.lng() : "";
      const shareUrl =
        place.url ||
        `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(
          place.name || ""
        )}&query_place_id=${encodeURIComponent(placeId)}`;
      const savedNow = isPlaceSaved(placeId);

      popup.innerHTML = `
        <button type="button" class="gm-popup-close" id="gm-popup-close" aria-label="Close">
            <i class="fa-solid fa-xmark"></i>
        </button>
        ${
          coverPhoto
            ? `<div class="gm-popup-cover" id="gm-popup-cover-btn" title="Click to view photos">
                <img src="${escapeHtml(coverPhoto)}" alt="${escapeHtml(place.name)}">
                ${
                  photoUrls.length > 1
                    ? `<span class="gm-cover-photo-count"><i class="fa-regular fa-images"></i> See photos (${photoUrls.length})</span>`
                    : ""
                }
               </div>
               ${
                 stripPhotos.length
                   ? `<div class="gm-popup-photo-strip">
                        ${stripPhotos
                          .map(
                            (u, idx) =>
                              `<button type="button" class="gm-strip-thumb" data-photo-idx="${idx + 1}">
                                <img src="${escapeHtml(u)}" alt="${escapeHtml(place.name)}">
                               </button>`
                          )
                          .join("")}
                      </div>`
                   : ""
               }`
            : ""
        }
        <div class="gm-popup-body">
            <h2 class="gm-popup-title">${escapeHtml(place.name)}</h2>
            <div class="gm-popup-rating">
                <span class="gm-rating-num">${place.rating ? Number(place.rating).toFixed(1) : "-"}</span>
                ${place.rating ? renderStarIcons(place.rating) : '<i class="fa-solid fa-star"></i>'}
                <span>(${Number(place.user_ratings_total || 0).toLocaleString()})</span>
                ${priceLevelStr ? `<span class="gm-rating-dot">·</span><span>${escapeHtml(priceLevelStr)}</span>` : ""}
            </div>
            <div class="gm-popup-type">
              ${escapeHtml(placeType)}
              ${businessStatusHTML}
            </div>
            ${editorialSummary}

            <div class="gm-popup-tabs">
                <button type="button" class="gm-popup-tab active" data-popup-tab="overview">Overview</button>
                <button type="button" class="gm-popup-tab" data-popup-tab="reviews">Reviews</button>
                <button type="button" class="gm-popup-tab gm-message-btn"
                    data-tab="message"
                    data-placeid="${escapeHtml(placeId)}"
                    data-placename="${escapeHtml(place.name || "")}"
                    data-address="${escapeHtml(place.formatted_address || "")}"
                    data-phone="${escapeHtml(place.formatted_phone_number || place.international_phone_number || "")}"
                    data-website="${escapeHtml(place.website || "")}">Message</button>
                <button type="button" class="gm-popup-tab gm-picture-btn" data-tab="picture" data-placeid="${escapeHtml(placeId)}">Picture</button>
                <button type="button" class="gm-popup-tab gm-video-btn" data-tab="video" data-placeid="${escapeHtml(placeId)}">Video</button>
                <button type="button" class="gm-popup-tab gm-live-btn"
                    data-tab="live"
                    data-placeid="${escapeHtml(placeId)}"
                    data-placename="${escapeHtml(place.name || "")}"
                    data-address="${escapeHtml(place.formatted_address || "")}">
                    <span class="gm-live-dot" aria-hidden="true"></span>
                    <span>Live</span>
                    <span class="gm-live-count" style="display:none;"></span>
                </button>
            </div>

            <div id="gm-tab-overview" class="gm-tab-panel active">
              <!-- Thanh nút thao tác nhanh kiểu Google Maps -->
              <div class="gm-popup-actions">
                  <div class="gm-popup-action" id="gm-action-directions"
                       data-name="${escapeHtml(place.name || "")}"
                       data-address="${escapeHtml(place.formatted_address || "")}"
                       data-lat="${lat}"
                       data-lng="${lng}">
                      <div class="gm-popup-action-icon primary">
                          <i class="fa-solid fa-diamond-turn-right"></i>
                      </div>
                      <span>Directions</span>
                  </div>

                  <div class="gm-popup-action ${savedNow ? "saved" : ""}" id="gm-action-save">
                      <div class="gm-popup-action-icon">
                          <i class="${savedNow ? "fa-solid" : "fa-regular"} fa-bookmark"></i>
                      </div>
                      <span>${savedNow ? "Saved" : "Save"}</span>
                  </div>

                  <div class="gm-popup-action" id="gm-action-nearby"
                       data-lat="${lat}"
                       data-lng="${lng}">
                      <div class="gm-popup-action-icon">
                          <i class="fa-solid fa-magnifying-glass-location"></i>
                      </div>
                      <span>Nearby</span>
                  </div>

                  ${
                    place.formatted_phone_number || place.international_phone_number
                      ? `<div class="gm-popup-action" id="gm-action-call"
                              data-phone="${escapeHtml(place.formatted_phone_number || place.international_phone_number || "")}">
                             <div class="gm-popup-action-icon">
                                 <i class="fa-solid fa-phone"></i>
                             </div>
                             <span>Call</span>
                         </div>`
                      : ""
                  }

                  ${
                    place.website
                      ? `<div class="gm-popup-action" id="gm-action-website"
                              data-url="${escapeHtml(place.website)}">
                             <div class="gm-popup-action-icon">
                                 <i class="fa-solid fa-earth-americas"></i>
                             </div>
                             <span>Website</span>
                         </div>`
                      : ""
                  }

                  <div class="gm-popup-action" id="gm-action-share"
                       data-url="${escapeHtml(shareUrl)}"
                       data-name="${escapeHtml(place.name || "")}">
                      <div class="gm-popup-action-icon">
                          <i class="fa-solid fa-share-nodes"></i>
                      </div>
                      <span>Share</span>
                  </div>
              </div>

              ${attributesHTML}

              <div class="gm-popup-info">
                  <div class="gm-popup-row">
                      <i class="fa-solid fa-location-dot"></i>
                      <div class="gm-popup-row-flex">
                          <span>${escapeHtml(place.formatted_address || "")}</span>
                          <button type="button" class="gm-copy-inline-btn" data-copy="${escapeHtml(place.formatted_address || "")}" title="Copy address">
                              <i class="fa-regular fa-copy"></i>
                          </button>
                      </div>
                  </div>
                  ${hoursHTML}
                  ${
                    place.formatted_phone_number
                      ? `<div class="gm-popup-row">
                          <i class="fa-solid fa-phone"></i>
                          <div class="gm-popup-row-flex">
                            <a href="tel:${escapeHtml(place.formatted_phone_number)}">${escapeHtml(place.formatted_phone_number)}</a>
                            <button type="button" class="gm-copy-inline-btn" data-copy="${escapeHtml(place.formatted_phone_number)}" title="Copy phone">
                              <i class="fa-regular fa-copy"></i>
                            </button>
                          </div>
                         </div>`
                      : ""
                  }
                  ${
                    place.website
                      ? `<div class="gm-popup-row">
                          <i class="fa-solid fa-globe"></i>
                          <div class="gm-popup-row-flex">
                            <a href="${escapeHtml(place.website)}" target="_blank" rel="noopener">${escapeHtml(cleanWebsiteHost)}</a>
                            <button type="button" class="gm-copy-inline-btn" data-copy="${escapeHtml(place.website)}" title="Copy website">
                              <i class="fa-regular fa-copy"></i>
                            </button>
                          </div>
                         </div>`
                      : ""
                  }
                  ${
                    plusCode
                      ? `<div class="gm-popup-row">
                          <i class="fa-solid fa-crosshairs"></i>
                          <div class="gm-popup-row-flex">
                            <span>${escapeHtml(plusCode)}</span>
                            <button type="button" class="gm-copy-inline-btn" data-copy="${escapeHtml(plusCode)}" title="Copy Plus Code">
                              <i class="fa-regular fa-copy"></i>
                            </button>
                          </div>
                         </div>`
                      : ""
                  }
                  ${
                    place.url
                      ? `<div class="gm-popup-row">
                          <i class="fa-solid fa-map"></i>
                          <div><a href="${escapeHtml(place.url)}" target="_blank" rel="noopener">View on Google Maps</a></div>
                         </div>`
                      : ""
                  }
                  ${overviewReviewsHTML}
              </div>
            </div>

            <div id="gm-tab-reviews" class="gm-tab-panel">
              ${fullReviewsTabHTML}
            </div>
        </div>
      `;

      // Đảm bảo panel kết quả bên trái hiển thị để popup neo chuẩn ở left: 405px
      ensureResultPanelOpen();

      popup.style.display = "";
      popup.classList.add("show");
      syncToggleButtonPosition();
      refreshPlaceLiveStatus(placeId);

      // Chuyển tab Overview / Reviews inline giống Google Maps
      function switchInlineTab(tabName) {
        popup.querySelectorAll(".gm-popup-tab[data-popup-tab]").forEach((t) => {
          t.classList.toggle("active", t.dataset.popupTab === tabName);
        });
        const overviewPanel = document.getElementById("gm-tab-overview");
        const reviewsPanel = document.getElementById("gm-tab-reviews");
        if (overviewPanel) overviewPanel.classList.toggle("active", tabName === "overview");
        if (reviewsPanel) reviewsPanel.classList.toggle("active", tabName === "reviews");
      }

      popup.querySelectorAll(".gm-popup-tab[data-popup-tab]").forEach((tabBtn) => {
        tabBtn.addEventListener("click", function () {
          switchInlineTab(this.dataset.popupTab);
        });
      });

      document.getElementById("gm-see-all-reviews")?.addEventListener("click", function () {
        switchInlineTab("reviews");
        popup.scrollTop = 0;
      });

      // Sắp xếp đánh giá trong tab Reviews
      popup.querySelectorAll(".gm-sort-pill").forEach((pill) => {
        pill.addEventListener("click", function () {
          popup.querySelectorAll(".gm-sort-pill").forEach((p) => p.classList.remove("active"));
          this.classList.add("active");
          const sortType = this.dataset.sort;
          const sorted = reviews.slice();
          if (sortType === "highest") {
            sorted.sort((a, b) => (b.rating || 0) - (a.rating || 0));
          } else if (sortType === "lowest") {
            sorted.sort((a, b) => (a.rating || 0) - (b.rating || 0));
          }
          const fullListEl = document.getElementById("gm-full-reviews-list");
          if (fullListEl) {
            fullListEl.innerHTML = buildReviewCardsHTML(sorted);
          }
        });
      });

      // Sự kiện đóng popup
      const closeBtn = document.getElementById("gm-popup-close");
      if (closeBtn) {
        closeBtn.addEventListener("click", function () {
          popup.classList.remove("show");
          popup.style.display = "";
          syncToggleButtonPosition();
        });
      }

      // Click ảnh bìa hoặc strip thumbnail mở Lightbox
      const lightboxItems = photoUrls.map((u) => ({
        url: u,
        label: place.name || "Google Photo",
      }));
      const coverBtn = document.getElementById("gm-popup-cover-btn");
      if (coverBtn && lightboxItems.length) {
        coverBtn.addEventListener("click", function () {
          openLightbox(lightboxItems, 0);
        });
      }
      popup.querySelectorAll(".gm-strip-thumb").forEach((thumbBtn) => {
        thumbBtn.addEventListener("click", function () {
          const idx = parseInt(this.dataset.photoIdx, 10) || 0;
          openLightbox(lightboxItems, idx);
        });
      });

      // Thu gọn / mở rộng giờ mở cửa
      const hoursToggle = document.getElementById("gm-hours-toggle");
      const hoursList = document.getElementById("gm-hours-list");
      if (hoursToggle && hoursList) {
        hoursToggle.addEventListener("click", function () {
          hoursList.classList.toggle("expanded");
          hoursToggle.classList.toggle("expanded");
        });
      }

      // Nút copy thông tin
      popup.querySelectorAll(".gm-copy-inline-btn").forEach((btn) => {
        btn.addEventListener("click", function () {
          const text = this.dataset.copy || "";
          if (text && navigator.clipboard) {
            navigator.clipboard.writeText(text);
            showToast("Copied to clipboard!");
          }
        });
      });

      // Các nút thao tác nhanh (Directions, Save, Nearby, Call, Website, Share)
      const dirAction = document.getElementById("gm-action-directions");
      if (dirAction) {
        dirAction.addEventListener("click", function () {
          const destText =
            this.dataset.name && this.dataset.address
              ? `${this.dataset.name}, ${this.dataset.address}`
              : this.dataset.address || this.dataset.name;
          openDirectionsToPlace(destText);
        });
      }

      const saveAction = document.getElementById("gm-action-save");
      if (saveAction) {
        saveAction.addEventListener("click", function () {
          const nowSaved = toggleSavePlace(place);
          this.classList.toggle("saved", nowSaved);
          const iconEl = this.querySelector("i");
          const labelEl = this.querySelector("span");
          if (iconEl) {
            iconEl.className = nowSaved ? "fa-solid fa-bookmark" : "fa-regular fa-bookmark";
          }
          if (labelEl) {
            labelEl.textContent = nowSaved ? "Saved" : "Save";
          }
          showToast(nowSaved ? "Saved to your places!" : "Removed from saved places.");
        });
      }

      const nearbyAction = document.getElementById("gm-action-nearby");
      if (nearbyAction) {
        nearbyAction.addEventListener("click", function () {
          const pLat = parseFloat(this.dataset.lat);
          const pLng = parseFloat(this.dataset.lng);
          if (!isNaN(pLat) && !isNaN(pLng)) {
            if (map) {
              map.panTo({ lat: pLat, lng: pLng });
              map.setZoom(15);
            }
            loadNearbyPlaces(pLat, pLng);
          }
        });
      }

      const callAction = document.getElementById("gm-action-call");
      if (callAction) {
        callAction.addEventListener("click", function () {
          const phone = this.dataset.phone;
          if (phone) {
            window.location.href = `tel:${phone}`;
          } else {
            showToast("Phone number not available for this place.");
          }
        });
      }

      const webAction = document.getElementById("gm-action-website");
      if (webAction) {
        webAction.addEventListener("click", function () {
          const url = this.dataset.url;
          if (url) {
            window.open(url, "_blank", "noopener");
          }
        });
      }

      const shareAction = document.getElementById("gm-action-share");
      if (shareAction) {
        shareAction.addEventListener("click", function () {
          const url = this.dataset.url || window.location.href;
          const title = this.dataset.name || "Google Maps Place";
          if (navigator.share) {
            navigator
              .share({ title: title, url: url })
              .catch(() => {});
          } else if (navigator.clipboard) {
            navigator.clipboard.writeText(url);
            showToast("Link copied to clipboard!");
          }
        });
      }

      if (clickedMarker && map) {
        map.panTo(clickedMarker.getPosition());
      }
    }
  );
}

/* =====================================================
   CHỈ ĐƯỜNG (DIRECTIONS SERVICE & RENDERER)
===================================================== */
function openDirectionsToPlace(destinationText) {
  ensureResultPanelOpen();

  const dirPanel = document.getElementById("gm-directions-panel");
  const originInput = document.getElementById("gm-dir-origin");
  const destInput = document.getElementById("gm-dir-dest");

  if (!dirPanel) return;
  dirPanel.style.display = "block";

  if (destInput && destinationText) {
    destInput.value = destinationText;
  }

  if (originInput && !originInput.value.trim()) {
    if (userCoords) {
      originInput.value = `${userCoords.lat.toFixed(6)}, ${userCoords.lng.toFixed(6)}`;
      originInput.dataset.lat = userCoords.lat;
      originInput.dataset.lng = userCoords.lng;
      calculateAndDisplayRoute();
    } else if (navigator.geolocation) {
      originInput.placeholder = "Locating your position...";
      navigator.geolocation.getCurrentPosition(
        function (pos) {
          userCoords = {
            lat: pos.coords.latitude,
            lng: pos.coords.longitude,
          };
          saveUserCoordsToStorage(userCoords);
          renderUserLocationDot(userCoords);
          originInput.value = `${userCoords.lat.toFixed(6)}, ${userCoords.lng.toFixed(6)}`;
          originInput.dataset.lat = userCoords.lat;
          originInput.dataset.lng = userCoords.lng;
          calculateAndDisplayRoute();
        },
        function () {
          if (map) {
            const c = map.getCenter();
            originInput.value = `${c.lat().toFixed(6)}, ${c.lng().toFixed(6)}`;
            calculateAndDisplayRoute();
          }
        },
        { enableHighAccuracy: true, timeout: 8000, maximumAge: 0 }
      );
    } else if (map) {
      const c = map.getCenter();
      originInput.value = `${c.lat().toFixed(6)}, ${c.lng().toFixed(6)}`;
      calculateAndDisplayRoute();
    }
  } else if (originInput && destInput && destInput.value.trim()) {
    calculateAndDisplayRoute();
  }
}

function closeDirectionsPanel(clearRoute = true) {
  const dirPanel = document.getElementById("gm-directions-panel");
  if (dirPanel) {
    dirPanel.style.display = "none";
  }
  if (clearRoute && directionsRenderer) {
    directionsRenderer.setDirections({ routes: [] });
  }
}

function calculateAndDisplayRoute() {
  if (!directionsService || !directionsRenderer) return;

  const originInput = document.getElementById("gm-dir-origin");
  const destInput = document.getElementById("gm-dir-dest");
  const summaryEl = document.getElementById("gm-dir-summary");
  const stepsEl = document.getElementById("gm-dir-steps");

  const originVal = originInput ? originInput.value.trim() : "";
  const destVal = destInput ? destInput.value.trim() : "";

  if (!originVal || !destVal) {
    showToast("Please enter both starting point and destination.");
    return;
  }

  if (summaryEl) {
    summaryEl.style.display = "block";
    summaryEl.innerHTML = `<div class="gm-dir-loading"><i class="fa-solid fa-spinner fa-spin"></i> Calculating best route...</div>`;
  }
  if (stepsEl) {
    stepsEl.innerHTML = "";
  }

  const travelMode =
    google.maps.TravelMode[currentTravelMode] ||
    google.maps.TravelMode.DRIVING;

  directionsService.route(
    {
      origin: originVal,
      destination: destVal,
      travelMode: travelMode,
      provideRouteAlternatives: true,
    },
    function (response, status) {
      if (status === "OK" && response && response.routes.length) {
        directionsRenderer.setMap(map);
        directionsRenderer.setDirections(response);

        function renderSelectedRoute(routeIdx) {
          const route = response.routes[routeIdx] || response.routes[0];
          const leg = route.legs[0];

          if (typeof directionsRenderer.setRouteIndex === "function") {
            directionsRenderer.setRouteIndex(routeIdx);
          }

          if (summaryEl && leg) {
            summaryEl.style.display = "block";
            const alternativesHTML =
              response.routes.length > 1
                ? `<div class="gm-route-alternatives">
                    ${response.routes
                      .map(function (r, idx) {
                        const rLeg = r.legs[0];
                        return `
                          <button type="button" class="gm-route-option ${idx === routeIdx ? "active" : ""}" data-route-idx="${idx}">
                            <div class="gm-route-opt-top">
                              <span class="gm-route-opt-time">${escapeHtml(rLeg?.duration?.text || "")}</span>
                              <span class="gm-route-opt-dist">${escapeHtml(rLeg?.distance?.text || "")}</span>
                            </div>
                            ${r.summary ? `<div class="gm-route-opt-via">via ${escapeHtml(r.summary)}</div>` : ""}
                          </button>
                        `;
                      })
                      .join("")}
                   </div>`
                : "";

            summaryEl.innerHTML = `
              ${alternativesHTML}
              <div class="gm-route-overview">
                <div class="gm-route-primary">
                  <span class="gm-route-duration">${escapeHtml(leg.duration?.text || "")}</span>
                  <span class="gm-route-distance">(${escapeHtml(leg.distance?.text || "")})</span>
                </div>
                ${route.summary ? `<div class="gm-route-via">via ${escapeHtml(route.summary)}</div>` : ""}
                <div class="gm-route-addresses">
                  <div><strong>From:</strong> ${escapeHtml(leg.start_address || originVal)}</div>
                  <div><strong>To:</strong> ${escapeHtml(leg.end_address || destVal)}</div>
                </div>
              </div>
            `;

            summaryEl.querySelectorAll(".gm-route-option").forEach(function (optBtn) {
              optBtn.addEventListener("click", function () {
                const idx = parseInt(this.dataset.routeIdx, 10) || 0;
                renderSelectedRoute(idx);
              });
            });
          }

          if (stepsEl && leg && leg.steps) {
            stepsEl.innerHTML = leg.steps
              .map(function (step, idx) {
                return `
                  <div class="gm-dir-step" data-lat="${step.start_location.lat()}" data-lng="${step.start_location.lng()}">
                    <div class="gm-step-num">${idx + 1}</div>
                    <div class="gm-step-body">
                      <div class="gm-step-instruction">${step.instructions || ""}</div>
                      <div class="gm-step-meta">
                        <span>${escapeHtml(step.distance?.text || "")}</span>
                        ${step.duration?.text ? `<span>• ${escapeHtml(step.duration.text)}</span>` : ""}
                      </div>
                    </div>
                  </div>
                `;
              })
              .join("");

            stepsEl.querySelectorAll(".gm-dir-step").forEach(function (stepItem) {
              stepItem.addEventListener("click", function () {
                const lat = parseFloat(this.dataset.lat);
                const lng = parseFloat(this.dataset.lng);
                if (!isNaN(lat) && !isNaN(lng) && map) {
                  map.panTo({ lat, lng });
                  map.setZoom(17);
                }
              });
            });
          }
        }

        renderSelectedRoute(0);
      } else if (currentTravelMode === "TWO_WHEELER") {
        // Fallback sang DRIVING nếu khu vực không hỗ trợ TWO_WHEELER
        currentTravelMode = "DRIVING";
        calculateAndDisplayRoute();
      } else {
        if (summaryEl) {
          summaryEl.style.display = "block";
          summaryEl.innerHTML = `<div class="gm-dir-error"><i class="fa-solid fa-circle-exclamation"></i> Could not find route (${escapeHtml(status)}).</div>`;
        }
      }
    }
  );
}

/* =====================================================
   XEM & UPLOAD HÌNH ẢNH / VIDEO + LIGHTBOX
===================================================== */
function openLightbox(images, startIndex = 0) {
  if (!images || !images.length) return;
  lightboxImages = images;
  lightboxIndex = startIndex;

  const dialog = document.getElementById("gmLightboxDialog");
  if (!dialog) return;

  updateLightboxView();
  dialog.classList.add("show");
}

function updateLightboxView() {
  const imgEl = document.getElementById("gmLightboxImg");
  const captionEl = document.getElementById("gmLightboxCaption");
  const item = lightboxImages[lightboxIndex];
  if (!item || !imgEl) return;

  imgEl.src = item.url;
  if (captionEl) {
    captionEl.textContent = `${item.label || "Photo"} (${lightboxIndex + 1} / ${lightboxImages.length})`;
  }
}

function openPlacePictureDialog(placeId) {
  const dialog = document.getElementById("gmPictureDialog");
  const content = document.getElementById("gmPictureContent");
  if (!dialog || !content) return;

  dialog.dataset.placeid = placeId;
  dialog.classList.add("show");
  content.innerHTML = `<div class="gm-empty"><i class="fa-solid fa-spinner fa-spin"></i>&nbsp; Loading pictures...</div>`;

  loadPlacePhotos(placeId);
}

function loadPlacePhotos(placeId) {
  if (!map || !placeId) return;
  const placesService = service || new google.maps.places.PlacesService(map);

  placesService.getDetails(
    {
      placeId: placeId,
      fields: ["name", "photos"],
    },
    function (place, status) {
      fetch(
        `${ajaxUrl}?action=get_place_uploads&place_id=${encodeURIComponent(placeId)}`
      )
        .then((r) => r.json())
        .then((res) => {
          renderPhotos(
            status === google.maps.places.PlacesServiceStatus.OK ? place : null,
            res && res.success && Array.isArray(res.data) ? res.data : []
          );
        })
        .catch(() => {
          renderPhotos(
            status === google.maps.places.PlacesServiceStatus.OK ? place : null,
            []
          );
        });
    }
  );
}

function renderPhotos(place, uploads) {
  const container = document.getElementById("gmPictureContent");
  if (!container) return;

  const allPhotos = [];

  if (place && place.photos) {
    place.photos.forEach((photo) => {
      allPhotos.push({
        url: photo.getUrl({ maxWidth: 1200 }),
        badge: "Google",
        isUser: false,
      });
    });
  }

  if (Array.isArray(uploads)) {
    uploads.forEach((item) => {
      if (item && item.url) {
        allPhotos.push({
          url: item.url,
          badge: "User",
          isUser: true,
        });
      }
    });
  }

  if (!allPhotos.length) {
    container.innerHTML = `<div class="gm-empty">No pictures available for this place yet.</div>`;
    return;
  }

  container.innerHTML = allPhotos
    .map(
      (item, idx) => `
        <div class="gm-photo-item" data-index="${idx}">
            <img src="${escapeHtml(item.url)}" alt="Place photo ${idx + 1}" loading="lazy">
            <span class="gm-badge ${item.isUser ? "gm-user" : ""}">
                ${escapeHtml(item.badge)}
            </span>
        </div>
      `
    )
    .join("");

  container.querySelectorAll(".gm-photo-item").forEach((el) => {
    el.addEventListener("click", function () {
      const idx = parseInt(this.dataset.index, 10) || 0;
      openLightbox(
        allPhotos.map((p) => ({ url: p.url, label: `${p.badge} Photo` })),
        idx
      );
    });
  });
}

function openPlaceVideoDialog(placeId) {
  const dialog = document.getElementById("gmVideoDialog");
  const content = document.getElementById("gmVideoContent");
  if (!dialog || !content) return;

  dialog.dataset.placeid = placeId;
  dialog.classList.add("show");
  content.innerHTML = `<div class="gm-empty"><i class="fa-solid fa-spinner fa-spin"></i>&nbsp; Loading videos...</div>`;

  loadPlaceVideos(placeId);
}

function loadPlaceVideos(placeId) {
  fetch(
    `${ajaxUrl}?action=get_place_uploads_videos&place_id=${encodeURIComponent(placeId)}`
  )
    .then((r) => r.json())
    .then((res) => {
      if (!res || !res.success || !Array.isArray(res.data)) {
        renderVideos([]);
        return;
      }
      renderVideos(res.data);
    })
    .catch((error) => {
      console.error("Load videos error:", error);
      renderVideos([]);
    });
}

function renderVideos(videos) {
  const container = document.getElementById("gmVideoContent");
  if (!container) return;

  if (!videos.length) {
    container.innerHTML = `<div class="gm-empty">No videos uploaded for this place yet.</div>`;
    return;
  }

  container.innerHTML = videos
    .map(
      (video) => `
        <div class="place-video">
          <video
            src="${escapeHtml(video.url)}"
            controls
            playsinline
            preload="metadata"
            style="width:100%; border-radius:12px;"
          ></video>
        </div>
      `
    )
    .join("");
}

function showLoginRequiredDialog(actionInfo = null) {
  if (actionInfo) {
    pendingLoginAction = actionInfo;
  }
  const dialog = document.getElementById("gmLoginRequiredDialog");
  if (dialog) {
    dialog.style.display = "flex";
  }
}

function hideLoginRequiredDialog() {
  const dialog = document.getElementById("gmLoginRequiredDialog");
  if (dialog) {
    dialog.style.display = "none";
  }
}

/* =====================================================
   ĐĂNG NHẬP GOOGLE KHÔNG RELOAD TRANG & GIỮ VỊ TRÍ BẢN ĐỒ
===================================================== */
const PT_MAPS_STATE_KEY = "pt_maps_login_state";

function saveMapStateBeforeLogin() {
  try {
    if (!map) return;
    const center = map.getCenter();
    const pacInput = document.getElementById("pac-input");
    const activeCatBtn = document.querySelector(".cat-btn.active");
    const state = {
      lat: center ? center.lat() : null,
      lng: center ? center.lng() : null,
      zoom: map.getZoom() || 15,
      searchQuery: pacInput ? pacInput.value.trim() : "",
      activeCategory: activeCatBtn ? activeCatBtn.dataset.type || "" : "",
      selectedPlaceId: currentPlaceDetails?.place_id || "",
      selectedPlaceLat: currentPlaceDetails?.geometry?.location
        ? currentPlaceDetails.geometry.location.lat()
        : null,
      selectedPlaceLng: currentPlaceDetails?.geometry?.location
        ? currentPlaceDetails.geometry.location.lng()
        : null,
      pendingAction: pendingLoginAction || null,
      timestamp: Date.now(),
    };
    sessionStorage.setItem(PT_MAPS_STATE_KEY, JSON.stringify(state));
  } catch (e) {}
}

function restoreMapStateIfAny() {
  try {
    const raw = sessionStorage.getItem(PT_MAPS_STATE_KEY);
    if (!raw) return false;
    sessionStorage.removeItem(PT_MAPS_STATE_KEY);

    const state = JSON.parse(raw);
    if (!state || !state.timestamp || Date.now() - state.timestamp > 300000) {
      return false;
    }

    const hasRestoredContext = Boolean(
      state.searchQuery ||
        state.activeCategory ||
        state.selectedPlaceId ||
        (state.pendingAction && gmUserLoggedIn)
    );

    if (typeof state.lat === "number" && typeof state.lng === "number" && map) {
      mapRestoredFromState = hasRestoredContext;
      if (hasRestoredContext || !userCoords) {
        map.setCenter({ lat: state.lat, lng: state.lng });
        if (state.zoom) {
          map.setZoom(state.zoom);
        }
      } else {
        map.setCenter(userCoords);
        map.setZoom(15);
      }
    }

    const pacInput = document.getElementById("pac-input");
    if (state.searchQuery && pacInput) {
      pacInput.value = state.searchQuery;
      searchPlaces(state.searchQuery);
    } else if (state.activeCategory) {
      const catBtn = document.querySelector(
        `.cat-btn[data-type="${state.activeCategory}"]`
      );
      searchByType(state.activeCategory, catBtn);
    } else if (map) {
      const targetLat = typeof state.lat === "number" ? state.lat : (userCoords ? userCoords.lat : defaultLat);
      const targetLng = typeof state.lng === "number" ? state.lng : (userCoords ? userCoords.lng : defaultLng);
      google.maps.event.addListenerOnce(map, "idle", function () {
        loadNearbyPlaces(targetLat, targetLng);
      });
      loadNearbyPlaces(targetLat, targetLng);
    }

    if (userCoords) {
      renderUserLocationDot(userCoords);
    }

    if (state.selectedPlaceId && map) {
      setTimeout(function () {
        if (
          typeof state.selectedPlaceLat === "number" &&
          typeof state.selectedPlaceLng === "number"
        ) {
          if (selectedMarker) selectedMarker.setMap(null);
          selectedMarker = new google.maps.Marker({
            position: {
              lat: state.selectedPlaceLat,
              lng: state.selectedPlaceLng,
            },
            map: map,
          });
        }
        loadPlaceDetails(state.selectedPlaceId, selectedMarker);
      }, 450);
    }

    if (state.pendingAction && gmUserLoggedIn) {
      pendingLoginAction = state.pendingAction;
      setTimeout(function () {
        resumePendingLoginAction();
      }, 750);
    }

    return mapRestoredFromState;
  } catch (e) {
    return false;
  }
}

function resumePendingLoginAction() {
  if (!pendingLoginAction) return;
  const action = pendingLoginAction;
  pendingLoginAction = null;

  if (action.type === "message" && action.placeData) {
    openPlaceMessageDialog(action.placeData);
  } else if (action.type === "upload_photo") {
    document.getElementById("gmUploadPhotoFile")?.click();
  } else if (action.type === "upload_video") {
    document.getElementById("gmUploadVideoFile")?.click();
  }
}

function refreshHeaderAuthArea() {
  if (typeof window.ptRefreshHeaderMenu === "function") {
    return window.ptRefreshHeaderMenu();
  }
}

window.addEventListener("pt:google_login_success", function (e) {
  const data = (e && e.detail) || {};
  gmUserLoggedIn = true;
  window.gmUserLoggedIn = true;

  if (typeof ptMap !== "undefined") {
    ptMap.isLoggedIn = true;
    if (data.ai_nonce) {
      ptMap.ai_nonce = data.ai_nonce;
    }
  }

  try {
    sessionStorage.removeItem(PT_MAPS_STATE_KEY);
  } catch (err) {}

  hideLoginRequiredDialog();
  resumePendingLoginAction();

  // Re-sync fresh GPS after Google login so location dot and idle map stay accurate
  refreshUserGeolocation({ centerIfIdle: true });

  if (map && (!Array.isArray(markers) || markers.length === 0)) {
    const c = map.getCenter();
    if (c) {
      loadNearbyPlaces(c.lat(), c.lng());
    }
  }
});

if (typeof window.ptInstallSeamlessGoogleLoginHook === "function") {
  window.ptInstallSeamlessGoogleLoginHook();
}

/* =====================================================
   GỬI TIN NHẮN CHO CHỦ QUÁN (BUDDYPRESS / BUDDYX MESSAGE)
===================================================== */
let placeMsgPollTimer = null;
let placeMsgPollInFlight = false;
let placeMsgSessionSeq = 0;
let placeMsgMutationSeq = 0;
let lastPlaceMsgSignature = "";
let knownPlaceMsgIds = new Set();

function stopPlaceMessageRealtimePolling() {
  if (placeMsgPollTimer) {
    clearInterval(placeMsgPollTimer);
    placeMsgPollTimer = null;
  }
  placeMsgPollInFlight = false;
}

function pollPlaceMessageHistory(expectedSeq) {
  const dialog = document.getElementById("gmMessageDialog");
  if (
    !dialog ||
    !dialog.classList.contains("show") ||
    dialog.dataset.ownerFound !== "1" ||
    expectedSeq !== placeMsgSessionSeq
  ) {
    stopPlaceMessageRealtimePolling();
    return;
  }

  if (document.hidden || placeMsgPollInFlight) {
    return;
  }

  const ownerId = dialog.dataset.ownerId || "";
  const placeName = dialog.dataset.placename || "";
  if (!ownerId) return;

  placeMsgPollInFlight = true;
  const pollMutationSeq = placeMsgMutationSeq;

  const formData = new FormData();
  formData.append("action", "pt_get_place_owner_messages");
  formData.append("owner_id", ownerId);
  formData.append("place_name", placeName);
  formData.append("_t", String(Date.now()));

  fetch(ajaxUrl, {
    method: "POST",
    body: formData,
    credentials: "same-origin",
    cache: "no-store",
  })
    .then((r) => r.json())
    .then((res) => {
      if (
        expectedSeq !== placeMsgSessionSeq ||
        pollMutationSeq !== placeMsgMutationSeq ||
        !dialog.classList.contains("show") ||
        dialog.dataset.ownerFound !== "1"
      ) {
        return;
      }
      if (res && res.success && Array.isArray(res.data?.history)) {
        renderPlaceMessageHistory(res.data.history, {
          forceScroll: false,
          isInitial: false,
        });
      }
    })
    .catch(() => {})
    .finally(() => {
      placeMsgPollInFlight = false;
    });
}

function startPlaceMessageRealtimePolling(sessionSeq) {
  stopPlaceMessageRealtimePolling();
  placeMsgPollTimer = setInterval(() => {
    pollPlaceMessageHistory(sessionSeq);
  }, 2500);
}

document.addEventListener("visibilitychange", function () {
  if (!document.hidden && placeMsgPollTimer) {
    pollPlaceMessageHistory(placeMsgSessionSeq);
  }
});

function renderPlaceMessageHistory(messages, options = {}) {
  const historyWrap = document.getElementById("gmMessageHistoryWrap");
  const historyList = document.getElementById("gmMessageHistoryList");
  const historyCount = document.getElementById("gmMessageHistoryCount");

  if (!historyWrap || !historyList) return;

  // Khóa dịch tự động (GTranslate / Browser Translate) cho khung Previous Messages: user nhập sao hiển thị nguyên gốc vậy
  historyWrap.classList.add("notranslate");
  historyWrap.setAttribute("translate", "no");
  historyList.classList.add("notranslate");
  historyList.setAttribute("translate", "no");

  // Chỉ hiển thị khi chủ quán Verified in System (messages là mảng)
  if (!Array.isArray(messages)) {
    historyWrap.style.display = "none";
    historyList.innerHTML = "";
    if (historyCount) historyCount.textContent = "";
    lastPlaceMsgSignature = "";
    knownPlaceMsgIds.clear();
    return;
  }

  const forceScroll = Boolean(options.forceScroll);
  const isInitial = Boolean(options.isInitial);

  const signature = messages
    .map((m) => `${m.id || ""}|${m.created_at || ""}|${m.message || ""}`)
    .join("||");

  // Không render lại DOM nếu danh sách tin nhắn chưa thay đổi (giữ nguyên vị trí cuộn của user)
  if (
    !forceScroll &&
    !isInitial &&
    historyWrap.style.display === "block" &&
    signature === lastPlaceMsgSignature
  ) {
    return;
  }

  const wasNearBottom =
    historyList.scrollHeight - historyList.scrollTop - historyList.clientHeight <=
    48;

  let hasNewIncoming = false;
  const newIncomingIds = new Set();
  if (!isInitial && knownPlaceMsgIds.size > 0) {
    messages.forEach((m) => {
      const mid = String(m.id || "");
      if (mid && !knownPlaceMsgIds.has(mid)) {
        if (!m.is_mine) {
          hasNewIncoming = true;
          newIncomingIds.add(mid);
        }
      }
    });
  }

  lastPlaceMsgSignature = signature;
  knownPlaceMsgIds = new Set(messages.map((m) => String(m.id || "")));

  historyWrap.style.display = "block";
  if (historyCount) {
    historyCount.textContent = String(messages.length);
  }

  if (messages.length === 0) {
    historyList.innerHTML =
      '<div class="gm-message-history-empty notranslate" translate="no">No previous messages with this place owner yet.</div>';
    return;
  }

  historyList.innerHTML = messages
    .map((msg) => {
      const isMine = Boolean(msg.is_mine);
      const mid = String(msg.id || "");
      const isNewIncoming = newIncomingIds.has(mid);
      const senderLabel = isMine ? "You" : msg.sender_name || "Place Owner";
      const avatarSrc = msg.avatar || "";
      const timeLabel = msg.time_label || msg.created_at || "";
      const rawBody = String(msg.message ?? "");
      const strippedBody = rawBody
        .replace(
          /\n+-{2,}\s*(?:Tin nhắn cũ|Old message|Previous message|Original message)\s*-{2,}[\s\S]*$/i,
          ""
        )
        .trim();
      const bodyText = strippedBody !== "" ? strippedBody : rawBody.trim();

      return `
        <div class="gm-history-item notranslate ${isMine ? "is-mine" : "is-theirs"}${
          isNewIncoming ? " is-new-incoming" : ""
        }" translate="no">
          ${
            avatarSrc
              ? `<img class="gm-history-avatar" src="${escapeHtml(avatarSrc)}" alt="${escapeHtml(senderLabel)}">`
              : ""
          }
          <div class="gm-history-bubble notranslate" translate="no">
            <div class="gm-history-meta notranslate" translate="no">
              <span class="gm-history-sender notranslate" translate="no">${escapeHtml(senderLabel)}</span>
              ${
                timeLabel
                  ? `<span class="gm-history-time notranslate" translate="no">${escapeHtml(timeLabel)}</span>`
                  : ""
              }
            </div>
            <div class="gm-history-text notranslate" translate="no">${escapeHtml(bodyText)}</div>
          </div>
        </div>
      `;
    })
    .join("");

  if (forceScroll || isInitial || hasNewIncoming || wasNearBottom) {
    requestAnimationFrame(() => {
      historyList.scrollTop = historyList.scrollHeight;
    });
  }
}

function openPlaceMessageDialog(placeData) {
  if (typeof gmUserLoggedIn !== "undefined" && !gmUserLoggedIn) {
    showLoginRequiredDialog({
      type: "message",
      placeData: placeData,
    });
    return;
  }

  const dialog = document.getElementById("gmMessageDialog");
  if (!dialog) return;

  stopPlaceMessageRealtimePolling();
  const currentSeq = ++placeMsgSessionSeq;

  const placeId = placeData.placeId || "";
  const placeName = placeData.placeName || "Place";
  const address = placeData.address || "";
  const phone = placeData.phone || "";
  const website = placeData.website || "";

  dialog.dataset.placeid = placeId;
  dialog.dataset.placename = placeName;
  dialog.dataset.address = address;
  dialog.dataset.phone = phone;
  dialog.dataset.website = website;
  dialog.dataset.ownerFound = "0";
  dialog.dataset.ownerId = "";

  const nameEl = document.getElementById("gmMessagePlaceName");
  const addrEl = document.getElementById("gmMessagePlaceAddress");
  const ownerBox = document.getElementById("gmMessageOwnerBox");
  const subjectInput = document.getElementById("gmMessageSubject");
  const messageInput = document.getElementById("gmMessageText");
  const statusEl = document.getElementById("gmMessageStatus");
  const sendBtn = document.getElementById("gmMessageSendBtn");

  if (nameEl) nameEl.textContent = placeName;
  if (addrEl) addrEl.textContent = address;
  if (subjectInput) subjectInput.value = `Inquiry about ${placeName}`;
  if (messageInput) messageInput.value = "";
  renderPlaceMessageHistory(null);
  if (statusEl) {
    statusEl.style.display = "none";
    statusEl.className = "gm-message-status";
    statusEl.innerHTML = "";
  }
  if (sendBtn) {
    sendBtn.disabled = true;
    sendBtn.innerHTML =
      '<i class="fa-solid fa-paper-plane"></i> <span>Send Message</span>';
  }

  if (ownerBox) {
    ownerBox.innerHTML = `
      <div class="gm-message-owner-loading">
        <i class="fa-solid fa-spinner fa-spin"></i>
        <span>Checking place owner information in the system...</span>
      </div>
    `;
  }

  dialog.classList.add("show");

  const params = new URLSearchParams({
    action: "pt_get_place_owner",
    place_id: placeId,
    place_name: placeName,
    phone: phone,
    website: website,
    _t: String(Date.now()),
  });

  fetch(`${ajaxUrl}?${params.toString()}`, {
    method: "GET",
    credentials: "same-origin",
    cache: "no-store",
  })
    .then((r) => r.json())
    .then((res) => {
      if (!ownerBox || currentSeq !== placeMsgSessionSeq) return;

      if (res && res.success && res.data && res.data.found) {
        const owner = res.data;
        dialog.dataset.ownerFound = "1";
        dialog.dataset.ownerId = owner.owner_id || "";

        ownerBox.innerHTML = `
          <div class="gm-owner-card verified">
            <img class="gm-owner-avatar" src="${escapeHtml(owner.avatar || "")}" alt="${escapeHtml(owner.display_name || "Owner")}">
            <div class="gm-owner-info">
              <div class="gm-owner-name-row">
                <strong>${escapeHtml(owner.display_name || "Place Owner")}</strong>
                <span class="gm-owner-badge"><i class="fa-solid fa-circle-check"></i> Verified in System</span>
              </div>
              <div class="gm-owner-username">@${escapeHtml(owner.username || "")}</div>
            </div>
            ${
              owner.profile_url
                ? `<a href="${escapeHtml(owner.profile_url)}" target="_blank" rel="noopener" class="gm-owner-profile-link" title="View BuddyPress Profile">
                    <i class="fa-solid fa-arrow-up-right-from-square"></i>
                   </a>`
                : ""
            }
          </div>
        `;

        renderPlaceMessageHistory(
          Array.isArray(owner.history) ? owner.history : [],
          { forceScroll: true, isInitial: true }
        );

        startPlaceMessageRealtimePolling(currentSeq);

        if (owner.is_self) {
          if (sendBtn) sendBtn.disabled = true;
          if (statusEl) {
            statusEl.style.display = "block";
            statusEl.className = "gm-message-status info";
            statusEl.innerHTML = `<i class="fa-solid fa-circle-info"></i> You are the registered owner of this place.`;
          }
        } else if (sendBtn) {
          sendBtn.disabled = false;
        }
      } else {
        dialog.dataset.ownerFound = "0";
        stopPlaceMessageRealtimePolling();
        renderPlaceMessageHistory(null);
        ownerBox.innerHTML = `
          <div class="gm-owner-card not-found">
            <div class="gm-owner-not-found-icon">
              <i class="fa-solid fa-user-slash"></i>
            </div>
            <div class="gm-owner-info">
              <div class="gm-owner-name-row">
                <strong>Owner not registered in system</strong>
              </div>
              <div class="gm-owner-note">
                This place does not have owner information in the system yet. Messages can only be sent when the cafe owner has a registered account in the system.
              </div>
            </div>
          </div>
        `;
        if (sendBtn) sendBtn.disabled = true;
      }
    })
    .catch(() => {
      if (currentSeq !== placeMsgSessionSeq) return;
      stopPlaceMessageRealtimePolling();
      renderPlaceMessageHistory(null);
      if (ownerBox) {
        ownerBox.innerHTML = `
          <div class="gm-owner-card not-found">
            <div class="gm-owner-not-found-icon">
              <i class="fa-solid fa-circle-exclamation"></i>
            </div>
            <div class="gm-owner-info">
              <div class="gm-owner-note">Unable to verify place owner right now. Please try again.</div>
            </div>
          </div>
        `;
      }
    });
}

function closePlaceMessageDialog() {
  placeMsgSessionSeq++;
  stopPlaceMessageRealtimePolling();
  const dialog = document.getElementById("gmMessageDialog");
  if (dialog) {
    dialog.classList.remove("show");
  }
}

/* =====================================================
   KHỞI TẠO SỰ KIỆN DOM
===================================================== */
document.addEventListener("DOMContentLoaded", function () {
  if (typeof window.ptInstallSeamlessGoogleLoginHook === "function") {
    window.ptInstallSeamlessGoogleLoginHook();
  }

  const wrapper = document.querySelector(".search-wrapper");
  const resultPanelEl = document.getElementById("result-panel");
  const toggleResultsBtn = document.getElementById("toggle-results");
  const pacInput = document.getElementById("pac-input");
  const clearSearchBtn = document.getElementById("clear-search-btn");

  if (resultPanelEl) resultPanelEl.classList.remove("show");
  if (toggleResultsBtn) toggleResultsBtn.classList.remove("show");

  // 1. Nút Collapse / Expand kết quả (#toggle-results)
  if (toggleResultsBtn && wrapper) {
    toggleResultsBtn.addEventListener("click", function () {
      wrapper.classList.toggle("collapsed");

      const icon = this.querySelector("i");
      const popup = document.getElementById("gm-place-popup");
      const resultWrapper = document.querySelector(".result-wrapper");

      this.style.position = "fixed";
      this.style.transform = "none";

      if (wrapper.classList.contains("collapsed")) {
        if (icon) icon.className = "fa-solid fa-chevron-right";
        this.style.setProperty("left", "0px", "important");
        if (popup && popup.classList.contains("show")) {
          popup.style.display = "none";
        }
        if (resultWrapper) {
          resultWrapper.style.width = "0px";
        }
      } else {
        if (icon) icon.className = "fa-solid fa-chevron-left";
        if (resultWrapper) {
          resultWrapper.style.width = "400px";
          resultWrapper.style.maxWidth = "400px";
        }
        if (popup && popup.classList.contains("show")) {
          popup.style.display = "";
          this.style.setProperty("left", "765px", "important");
        } else {
          this.style.setProperty("left", "400px", "important");
        }
      }
    });
  }

  // 2. Lấy GPS ban đầu của người dùng và lưu vào localStorage
  refreshUserGeolocation();

  // 3. Ô tìm kiếm chính, nút xóa nhanh & nút tìm kiếm
  if (pacInput) {
    pacInput.addEventListener("input", function () {
      if (clearSearchBtn) {
        clearSearchBtn.style.display = this.value.trim() ? "flex" : "none";
      }
    });

    pacInput.addEventListener("keypress", function (e) {
      if (e.key === "Enter") {
        e.preventDefault();
        searchPlaces();
      }
    });
  }

  if (clearSearchBtn && pacInput) {
    clearSearchBtn.addEventListener("click", function () {
      pacInput.value = "";
      this.style.display = "none";
      pacInput.focus();
    });
  }

  const findBtn = document.getElementById("find-btn");
  if (findBtn) {
    findBtn.addEventListener("click", function () {
      searchPlaces();
    });
  }

  // 4. Các nút lọc danh mục nhanh (.cat-btn)
  document.querySelectorAll(".cat-btn[data-type]").forEach(function (btn) {
    btn.addEventListener("click", function () {
      const type = this.dataset.type;
      searchByType(type, this);
    });
  });

  // 5. Sự kiện bảng Chỉ đường (Directions)
  const dirOpenBtn = document.getElementById("directions-open-btn");
  if (dirOpenBtn) {
    dirOpenBtn.addEventListener("click", function () {
      const destVal = pacInput ? pacInput.value.trim() : "";
      openDirectionsToPlace(destVal);
    });
  }

  const dirCloseBtn = document.getElementById("gm-dir-close");
  if (dirCloseBtn) {
    dirCloseBtn.addEventListener("click", function () {
      closeDirectionsPanel(true);
    });
  }

  const dirUseGpsBtn = document.getElementById("gm-dir-use-gps");
  if (dirUseGpsBtn) {
    dirUseGpsBtn.addEventListener("click", function () {
      const originInput = document.getElementById("gm-dir-origin");
      if (!originInput) return;

      if (userCoords) {
        originInput.value = `${userCoords.lat.toFixed(6)}, ${userCoords.lng.toFixed(6)}`;
        calculateAndDisplayRoute();
      } else if (navigator.geolocation) {
        navigator.geolocation.getCurrentPosition(
          function (pos) {
            userCoords = {
              lat: pos.coords.latitude,
              lng: pos.coords.longitude,
            };
            saveUserCoordsToStorage(userCoords);
            renderUserLocationDot(userCoords);
            originInput.value = `${userCoords.lat.toFixed(6)}, ${userCoords.lng.toFixed(6)}`;
            calculateAndDisplayRoute();
          },
          function () {
            showToast("Unable to retrieve your GPS location.");
          },
          { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
        );
      }
    });
  }

  const dirSwapBtn = document.getElementById("gm-dir-swap");
  if (dirSwapBtn) {
    dirSwapBtn.addEventListener("click", function () {
      const originInput = document.getElementById("gm-dir-origin");
      const destInput = document.getElementById("gm-dir-dest");
      if (!originInput || !destInput) return;
      const tmp = originInput.value;
      originInput.value = destInput.value;
      destInput.value = tmp;
      if (originInput.value.trim() && destInput.value.trim()) {
        calculateAndDisplayRoute();
      }
    });
  }

  const dirSearchBtn = document.getElementById("gm-dir-search-btn");
  if (dirSearchBtn) {
    dirSearchBtn.addEventListener("click", function () {
      calculateAndDisplayRoute();
    });
  }

  const dirClearBtn = document.getElementById("gm-dir-clear-btn");
  if (dirClearBtn) {
    dirClearBtn.addEventListener("click", function () {
      const originInput = document.getElementById("gm-dir-origin");
      const destInput = document.getElementById("gm-dir-dest");
      const summaryEl = document.getElementById("gm-dir-summary");
      const stepsEl = document.getElementById("gm-dir-steps");
      if (originInput) originInput.value = "";
      if (destInput) destInput.value = "";
      if (summaryEl) {
        summaryEl.style.display = "none";
        summaryEl.innerHTML = "";
      }
      if (stepsEl) stepsEl.innerHTML = "";
      if (directionsRenderer) {
        directionsRenderer.setDirections({ routes: [] });
      }
    });
  }

  document.querySelectorAll(".gm-dir-mode").forEach(function (modeBtn) {
    modeBtn.addEventListener("click", function () {
      document
        .querySelectorAll(".gm-dir-mode")
        .forEach((b) => b.classList.remove("active"));
      this.classList.add("active");
      currentTravelMode = this.dataset.mode || "DRIVING";
      const originInput = document.getElementById("gm-dir-origin");
      const destInput = document.getElementById("gm-dir-dest");
      if (
        originInput &&
        originInput.value.trim() &&
        destInput &&
        destInput.value.trim()
      ) {
        calculateAndDisplayRoute();
      }
    });
  });

  // Nút "Search this area" kiểu Google Maps
  const searchAreaBtn = document.getElementById("gm-search-area-btn");
  if (searchAreaBtn) {
    searchAreaBtn.addEventListener("click", function () {
      this.style.display = "none";
      if (!map) return;
      const center = map.getCenter();
      if (!center) return;

      const activeCatBtn = document.querySelector(".cat-btn.active");
      const queryVal = document.getElementById("pac-input")?.value.trim();

      if (activeCatBtn && activeCatBtn.dataset.type) {
        searchByType(activeCatBtn.dataset.type, activeCatBtn);
      } else if (queryVal) {
        searchPlaces(queryVal);
      } else {
        loadNearbyPlaces(center.lat(), center.lng());
      }
    });
  }

  // 6. Các nút điều khiển bản đồ góc phải dưới (.gm-map-controls) & nút Layers (.map-layers-control)
  const controlsToggleBtn = document.getElementById("gm-controls-toggle-btn");
  const mapControlsWrap = document.querySelector(".gm-map-controls");
  const layersControlWrap = document.querySelector(".map-layers-control");
  const layersMenuEl = document.getElementById("layers-menu");

  if (controlsToggleBtn) {
    controlsToggleBtn.addEventListener("click", function () {
      const nextVisible = !(
        (mapControlsWrap && mapControlsWrap.classList.contains("is-visible")) ||
        (layersControlWrap && layersControlWrap.classList.contains("is-visible"))
      );

      if (mapControlsWrap) {
        mapControlsWrap.classList.toggle("is-visible", nextVisible);
      }
      if (layersControlWrap) {
        layersControlWrap.classList.toggle("is-visible", nextVisible);
      }
      if (!nextVisible && layersMenuEl) {
        layersMenuEl.classList.remove("show");
      }

      this.classList.toggle("active", nextVisible);
      this.setAttribute("aria-expanded", nextVisible ? "true" : "false");
      const iconEl = this.querySelector("i");
      if (iconEl) {
        iconEl.className = nextVisible
          ? "fa-solid fa-xmark"
          : "fa-solid fa-sliders";
      }
    });
  }

  const myLocBtn = document.getElementById("gm-my-location-btn");
  if (myLocBtn) {
    myLocBtn.addEventListener("click", function () {
      if (!navigator.geolocation) {
        showToast("Geolocation is not supported by your browser.");
        return;
      }
      this.classList.add("locating");
      refreshUserGeolocation({
        forceCenter: true,
        pan: true,
        zoom: 16,
        onSuccess: function () {
          myLocBtn.classList.remove("locating");
        },
        onError: function () {
          myLocBtn.classList.remove("locating");
          showToast("Please allow location access in your browser.");
        },
      });
    });
  }

  const zoomInBtn = document.getElementById("gm-zoom-in-btn");
  if (zoomInBtn) {
    zoomInBtn.addEventListener("click", function () {
      if (map) map.setZoom((map.getZoom() || 14) + 1);
    });
  }

  const zoomOutBtn = document.getElementById("gm-zoom-out-btn");
  if (zoomOutBtn) {
    zoomOutBtn.addEventListener("click", function () {
      if (map) map.setZoom(Math.max(2, (map.getZoom() || 14) - 1));
    });
  }

  const streetViewBtn = document.getElementById("gm-streetview-btn");
  if (streetViewBtn) {
    streetViewBtn.addEventListener("click", function () {
      if (!map) return;
      const panorama = map.getStreetView();
      if (!panorama) return;

      if (panorama.getVisible()) {
        panorama.setVisible(false);
        this.classList.remove("active");
      } else {
        const targetPos =
          currentPlaceDetails?.geometry?.location || map.getCenter();
        const svService = new google.maps.StreetViewService();
        svService.getPanorama(
          { location: targetPos, radius: 100 },
          function (data, status) {
            if (status === google.maps.StreetViewStatus.OK && data?.location) {
              panorama.setPano(data.location.pano);
              panorama.setPov({ heading: 270, pitch: 0 });
              panorama.setVisible(true);
              streetViewBtn.classList.add("active");
            } else {
              showToast("Street View is not available at this location.");
            }
          }
        );
      }
    });
  }

  const fullscreenBtn = document.getElementById("gm-fullscreen-btn");
  if (fullscreenBtn) {
    fullscreenBtn.addEventListener("click", function () {
      const container =
        document.getElementById("google-map-container") ||
        document.querySelector(".google-map-section");
      if (!container) return;

      if (!document.fullscreenElement) {
        container.requestFullscreen?.().catch(() => {});
        this.querySelector("i").className = "fa-solid fa-compress";
      } else {
        document.exitFullscreen?.().catch(() => {});
        this.querySelector("i").className = "fa-solid fa-expand";
      }
    });
  }

  // 7. Tìm kiếm với Gemini AI (#ai-search-btn)
  const aiButton = document.getElementById("ai-search-btn");
  const aiPanel = document.getElementById("ai-result-panel");
  const aiContent = document.getElementById("ai-result-content");
  const closeAiButton = document.getElementById("close-ai-result");
  const aiSearchCache = new Map();
  let aiAbortController = null;

  function getActiveAiLang() {
    try {
      const saved = localStorage.getItem("pt_gtranslate_selected_lang");
      if (saved) return saved;
    } catch (err) {}
    return document.documentElement.lang || "";
  }

  if (aiButton) {
    aiButton.addEventListener("click", function (e) {
      e.preventDefault();
      const query = pacInput ? pacInput.value.trim() : "";

      if (!query) {
        alert("Please enter search content.");
        if (pacInput) pacInput.focus();
        return;
      }

      const resultWrapper = document.querySelector(".result-wrapper");
      if (resultWrapper) {
        resultWrapper.style.display = "none";
      }
      if (toggleResultsBtn) {
        toggleResultsBtn.classList.remove("show");
      }
      if (aiPanel) {
        aiPanel.style.display = "block";
      }

      const lang = getActiveAiLang();
      const cacheKey = `${query}|${lang}`;
      if (aiSearchCache.has(cacheKey)) {
        if (aiContent) {
          aiContent.innerHTML = aiSearchCache.get(cacheKey);
        }
        return;
      }

      if (aiAbortController) {
        aiAbortController.abort();
      }
      aiAbortController = new AbortController();
      const controller = aiAbortController;
      const timeoutId = setTimeout(() => controller.abort(), 25000);

      if (aiContent) {
        aiContent.innerHTML = `
          <div class="ai-loading">
            <i class="fa-solid fa-spinner fa-spin"></i>
            <span>Gemini is searching...</span>
          </div>
        `;
      }

      aiButton.disabled = true;

      fetch(ajaxUrl, {
        method: "POST",
        signal: controller.signal,
        headers: {
          "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
        },
        body: new URLSearchParams({
          action: "pt_ai_search",
          query: query,
          lang: lang,
        }),
      })
        .then((r) => r.json())
        .then((data) => {
          if (!data || !data.success) {
            if (aiContent) {
              aiContent.innerHTML = `
                <div class="ai-error">
                  <i class="fa-solid fa-circle-exclamation"></i>
                  <span>${escapeHtml(data?.data?.message || "Gemini search failed.")}</span>
                </div>
              `;
            }
            return;
          }
          const html = data.data?.html || "No result.";
          if (data.data?.html) {
            aiSearchCache.set(cacheKey, html);
          }
          if (aiContent) {
            aiContent.innerHTML = html;
          }
        })
        .catch((err) => {
          if (err && err.name === "AbortError") {
            return;
          }
          if (aiContent) {
            aiContent.innerHTML = `
              <div class="ai-error">
                <i class="fa-solid fa-circle-exclamation"></i>
                <span>Unable to connect to Gemini.</span>
              </div>
            `;
          }
        })
        .finally(() => {
          clearTimeout(timeoutId);
          if (aiAbortController === controller) {
            aiButton.disabled = false;
          }
        });
    });
  }

  if (closeAiButton) {
    closeAiButton.addEventListener("click", function () {
      if (aiAbortController) {
        aiAbortController.abort();
        aiAbortController = null;
      }
      if (aiButton) {
        aiButton.disabled = false;
      }
      if (aiPanel) {
        aiPanel.style.display = "none";
      }
    });
  }

  // 8. Đóng Dialog Video, Picture, Lightbox & Login
  const videoCloseBtn = document.getElementById("gmVideoClose");
  if (videoCloseBtn) {
    videoCloseBtn.addEventListener("click", function () {
      const dialog = document.getElementById("gmVideoDialog");
      if (dialog) dialog.classList.remove("show");
      const videoContent = document.getElementById("gmVideoContent");
      if (videoContent) videoContent.innerHTML = "";
    });
  }

  const pictureCloseBtn = document.getElementById("gmPictureClose");
  if (pictureCloseBtn) {
    pictureCloseBtn.addEventListener("click", function () {
      const dialog = document.getElementById("gmPictureDialog");
      if (dialog) dialog.classList.remove("show");
    });
  }

  const lightboxDialog = document.getElementById("gmLightboxDialog");
  const lightboxClose = document.getElementById("gmLightboxClose");
  const lightboxPrev = document.getElementById("gmLightboxPrev");
  const lightboxNext = document.getElementById("gmLightboxNext");

  if (lightboxClose && lightboxDialog) {
    lightboxClose.addEventListener("click", function () {
      lightboxDialog.classList.remove("show");
    });
  }
  if (lightboxPrev) {
    lightboxPrev.addEventListener("click", function () {
      if (!lightboxImages.length) return;
      lightboxIndex =
        (lightboxIndex - 1 + lightboxImages.length) % lightboxImages.length;
      updateLightboxView();
    });
  }
  if (lightboxNext) {
    lightboxNext.addEventListener("click", function () {
      if (!lightboxImages.length) return;
      lightboxIndex = (lightboxIndex + 1) % lightboxImages.length;
      updateLightboxView();
    });
  }

  // Upload Photo file change
  const uploadPhotoInput = document.getElementById("gmUploadPhotoFile");
  if (uploadPhotoInput) {
    uploadPhotoInput.addEventListener("change", function () {
      const file = this.files[0];
      if (!file) return;

      const picDialog = document.getElementById("gmPictureDialog");
      const placeId = picDialog ? picDialog.dataset.placeid : "";
      const uploadBtn = document.getElementById("gmUploadPhotoBtn");

      if (!placeId) {
        alert("Place ID not found.");
        return;
      }

      if (uploadBtn) {
        uploadBtn.disabled = true;
        uploadBtn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Uploading...';
      }

      const formData = new FormData();
      formData.append("action", "upload_place_photo");
      formData.append("place_id", placeId);
      formData.append("photo", file);

      fetch(ajaxUrl, {
        method: "POST",
        body: formData,
        credentials: "same-origin",
      })
        .then((r) => r.json())
        .then((res) => {
          if (res && res.success) {
            this.value = "";
            showToast("Photo uploaded successfully!");
            loadPlacePhotos(placeId);
          } else {
            alert(res?.data || "Photo upload failed.");
          }
        })
        .catch(() => {
          alert("Photo upload failed.");
        })
        .finally(() => {
          if (uploadBtn) {
            uploadBtn.disabled = false;
            uploadBtn.innerHTML = '<i class="fa-solid fa-upload"></i> Upload';
          }
        });
    });
  }

  // Upload Video file change
  const uploadVideoInput = document.getElementById("gmUploadVideoFile");
  if (uploadVideoInput) {
    uploadVideoInput.addEventListener("change", function () {
      const file = this.files[0];
      if (!file) return;

      const vidDialog = document.getElementById("gmVideoDialog");
      const placeId = vidDialog ? vidDialog.dataset.placeid : "";
      const uploadBtn = document.getElementById("gmUploadVideoBtn");

      if (!placeId) {
        alert("Place ID not found.");
        return;
      }

      if (!file.type.startsWith("video/")) {
        alert("Please select a valid video file.");
        this.value = "";
        return;
      }

      if (uploadBtn) {
        uploadBtn.disabled = true;
        uploadBtn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Uploading...';
      }

      const formData = new FormData();
      formData.append("action", "upload_place_video");
      formData.append("place_id", placeId);
      formData.append("video", file);

      fetch(ajaxUrl, {
        method: "POST",
        body: formData,
        credentials: "same-origin",
      })
        .then((r) => r.json())
        .then((res) => {
          if (res && res.success) {
            this.value = "";
            showToast("Video uploaded successfully!");
            loadPlaceVideos(placeId);
          } else {
            alert(typeof res?.data === "string" ? res.data : "Video upload failed.");
          }
        })
        .catch((err) => {
          alert("Upload failed: " + err.message);
        })
        .finally(() => {
          if (uploadBtn) {
            uploadBtn.disabled = false;
            uploadBtn.innerHTML = '<i class="fa-solid fa-upload"></i> Upload';
          }
        });
    });
  }
  // Gửi form Message cho chủ quán qua BuddyPress / BuddyX
  const messageForm = document.getElementById("gmMessageForm");
  if (messageForm) {
    messageForm.addEventListener("submit", function (e) {
      e.preventDefault();

      const dialog = document.getElementById("gmMessageDialog");
      if (!dialog) return;

      const placeId = dialog.dataset.placeid || "";
      const placeName = dialog.dataset.placename || "";
      const address = dialog.dataset.address || "";
      const phone = dialog.dataset.phone || "";
      const website = dialog.dataset.website || "";

      const subjectInput = document.getElementById("gmMessageSubject");
      const messageInput = document.getElementById("gmMessageText");
      const statusEl = document.getElementById("gmMessageStatus");
      const sendBtn = document.getElementById("gmMessageSendBtn");

      const subject = subjectInput ? subjectInput.value.trim() : "";
      const message = messageInput ? messageInput.value.trim() : "";

      if (!message) {
        if (statusEl) {
          statusEl.style.display = "block";
          statusEl.className = "gm-message-status error";
          statusEl.innerHTML =
            '<i class="fa-solid fa-circle-exclamation"></i> Please enter your message.';
        }
        return;
      }

      if (sendBtn) {
        sendBtn.disabled = true;
        sendBtn.innerHTML =
          '<i class="fa-solid fa-spinner fa-spin"></i> <span>Sending...</span>';
      }

      placeMsgMutationSeq++;

      const formData = new FormData();
      formData.append("action", "pt_send_place_message");
      formData.append("place_id", placeId);
      formData.append("place_name", placeName);
      formData.append("address", address);
      formData.append("phone", phone);
      formData.append("website", website);
      formData.append("subject", subject);
      formData.append("message", message);

      fetch(ajaxUrl, {
        method: "POST",
        body: formData,
        credentials: "same-origin",
      })
        .then((r) => r.json())
        .then((res) => {
          if (res && res.success) {
            placeMsgMutationSeq++;
            if (messageInput) messageInput.value = "";
            if (Array.isArray(res.data?.history)) {
              renderPlaceMessageHistory(res.data.history, {
                forceScroll: true,
              });
            }
            if (statusEl) {
              const msgUrl = res.data?.messages_url || "";
              statusEl.style.display = "block";
              statusEl.className = "gm-message-status success";
              statusEl.innerHTML = `
                <div><i class="fa-solid fa-circle-check"></i> ${escapeHtml(
                  res.data?.message || "Message sent successfully!"
                )}</div>
                ${
                  msgUrl
                    ? `<a href="${escapeHtml(msgUrl)}" class="gm-open-bp-messages-link" target="_blank" rel="noopener">
                        <i class="fa-solid fa-comments"></i> Open in Messages
                       </a>`
                    : ""
                }
              `;
            }
            showToast(res.data?.message || "Message sent to place owner!");
          } else {
            const errMsg =
              res?.data?.message ||
              (typeof res?.data === "string" ? res.data : "") ||
              "Unable to send message.";
            if (statusEl) {
              statusEl.style.display = "block";
              statusEl.className = "gm-message-status error";
              statusEl.innerHTML = `<i class="fa-solid fa-circle-exclamation"></i> ${escapeHtml(errMsg)}`;
            }
          }
        })
        .catch(() => {
          if (statusEl) {
            statusEl.style.display = "block";
            statusEl.className = "gm-message-status error";
            statusEl.innerHTML =
              '<i class="fa-solid fa-circle-exclamation"></i> Network error while sending message.';
          }
        })
        .finally(() => {
          if (sendBtn && dialog.dataset.ownerFound === "1") {
            sendBtn.disabled = false;
          }
          if (sendBtn) {
            sendBtn.innerHTML =
              '<i class="fa-solid fa-paper-plane"></i> <span>Send Message</span>';
          }
        });
    });
  }
});

// Event delegation cho các nút trong Popup & Dialog
document.addEventListener("click", function (e) {
  // Mở dialog Message
  const messageBtn = e.target.closest(".gm-message-btn");
  if (messageBtn) {
    openPlaceMessageDialog({
      placeId: messageBtn.dataset.placeid || "",
      placeName:
        messageBtn.dataset.placename || currentPlaceDetails?.name || "Place",
      address:
        messageBtn.dataset.address ||
        currentPlaceDetails?.formatted_address ||
        "",
      phone:
        messageBtn.dataset.phone ||
        currentPlaceDetails?.formatted_phone_number ||
        currentPlaceDetails?.international_phone_number ||
        "",
      website: messageBtn.dataset.website || currentPlaceDetails?.website || "",
    });
    return;
  }

  // Đóng dialog Message: chỉ khi click nút Close (X) hoặc Hủy bỏ, click ra ngoài không đóng
  if (
    e.target.closest("#gmMessageClose") ||
    e.target.closest("#gmMessageCancelBtn")
  ) {
    closePlaceMessageDialog();
    return;
  }

  // Mở dialog Picture
  const pictureBtn = e.target.closest(".gm-picture-btn");
  if (pictureBtn) {
    const placeId = pictureBtn.dataset.placeid;
    if (placeId) openPlacePictureDialog(placeId);
    return;
  }

  // Mở dialog Video
  const videoBtn = e.target.closest(".gm-video-btn");
  if (videoBtn) {
    const placeId = videoBtn.dataset.placeid;
    if (placeId) openPlaceVideoDialog(placeId);
    return;
  }

  // Click tab Live
  const liveBtn = e.target.closest(".gm-live-btn");
  if (liveBtn) {
    const placeId = liveBtn.dataset.placeid || "";
    const placeName = liveBtn.dataset.placename || "";
    const placeAddress = liveBtn.dataset.address || "";
    if (placeId) {
      handlePlaceLiveClick({ placeId, placeName, placeAddress });
    }
    return;
  }

  // Đóng dialog Place Live Streams
  if (
    e.target.closest("#gmPlaceLiveClose") ||
    e.target.id === "gmPlaceLiveDialog"
  ) {
    closePlaceLiveListDialog();
    return;
  }

  // Click nút Upload Photo
  if (e.target.closest("#gmUploadPhotoBtn")) {
    if (typeof gmUserLoggedIn !== "undefined" && !gmUserLoggedIn) {
      showLoginRequiredDialog({ type: "upload_photo" });
      return;
    }
    document.getElementById("gmUploadPhotoFile")?.click();
    return;
  }

  // Click nút Upload Video
  if (e.target.closest("#gmUploadVideoBtn")) {
    if (typeof gmUserLoggedIn !== "undefined" && !gmUserLoggedIn) {
      showLoginRequiredDialog({ type: "upload_video" });
      return;
    }
    document.getElementById("gmUploadVideoFile")?.click();
    return;
  }

  // Đóng dialog Login Required
  if (
    e.target.closest("#gmLoginDialogClose") ||
    e.target.closest("#gmLoginDialogCancel")
  ) {
    hideLoginRequiredDialog();
  }
});

// Lưu trạng thái bản đồ trước khi mở popup đăng nhập Google
document.addEventListener(
  "click",
  function (e) {
    if (
      e.target.closest('a[data-plugin="nsl"]') ||
      e.target.closest("#gmNextendGoogleLogin a") ||
      e.target.closest(".gm-login-btn")
    ) {
      if (typeof window.ptInstallSeamlessGoogleLoginHook === "function") {
        window.ptInstallSeamlessGoogleLoginHook();
      }
      saveMapStateBeforeLogin();
    }
  },
  true
);

/* =====================================================
   PLACE LIVESTREAM (LIVE TAB IN PLACE POPUP)
   ===================================================== */
let gmPlaceLivePollTimer = null;
let gmActiveLivePlaceId = "";

function getPlaceLiveBaseUrl() {
  return window.gmLivePageUrl || "/video/";
}

function buildStartPlaceLiveUrl(place) {
  const url = new URL(getPlaceLiveBaseUrl(), window.location.origin);
  url.searchParams.set("mode", "host");
  if (place.placeId) url.searchParams.set("place_id", place.placeId);
  if (place.placeName) url.searchParams.set("place_name", place.placeName);
  if (place.placeAddress) url.searchParams.set("place_address", place.placeAddress);
  return url.toString();
}

function buildJoinPlaceLiveUrl(room) {
  const url = new URL(getPlaceLiveBaseUrl(), window.location.origin);
  url.searchParams.set("room", room);
  return url.toString();
}

function fetchPlaceLivestreams(placeId) {
  const endpoint =
    typeof ajaxUrl !== "undefined" ? ajaxUrl : "/wp-admin/admin-ajax.php";
  return fetch(endpoint, {
    method: "POST",
    headers: {
      "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
    },
    body: new URLSearchParams({
      action: "pt_get_place_livestreams",
      place_id: placeId,
    }),
  })
    .then((res) => res.json())
    .then((json) =>
      json && json.success && json.data && Array.isArray(json.data.streams)
        ? json.data.streams
        : []
    )
    .catch(() => []);
}

function updateLiveTabUI(placeId, streams) {
  const btn = document.querySelector(
    `.gm-live-btn[data-placeid="${CSS.escape(placeId)}"]`
  );
  if (!btn) return;
  const countEl = btn.querySelector(".gm-live-count");
  const count = Array.isArray(streams) ? streams.length : 0;

  if (count > 0) {
    btn.classList.add("is-live");
    if (countEl) {
      if (count >= 2) {
        countEl.textContent = `(${count})`;
        countEl.style.display = "inline";
      } else {
        countEl.textContent = "";
        countEl.style.display = "none";
      }
    }
  } else {
    btn.classList.remove("is-live");
    if (countEl) {
      countEl.textContent = "";
      countEl.style.display = "none";
    }
  }
}

function refreshPlaceLiveStatus(placeId) {
  if (!placeId) return;
  gmActiveLivePlaceId = placeId;

  if (gmPlaceLivePollTimer) {
    clearInterval(gmPlaceLivePollTimer);
    gmPlaceLivePollTimer = null;
  }

  const runCheck = () => {
    if (gmActiveLivePlaceId !== placeId) return;
    const btn = document.querySelector(
      `.gm-live-btn[data-placeid="${CSS.escape(placeId)}"]`
    );
    if (!btn) {
      clearInterval(gmPlaceLivePollTimer);
      gmPlaceLivePollTimer = null;
      return;
    }
    fetchPlaceLivestreams(placeId).then((streams) => {
      if (gmActiveLivePlaceId === placeId) {
        updateLiveTabUI(placeId, streams);
      }
    });
  };

  runCheck();
  gmPlaceLivePollTimer = setInterval(runCheck, 8000);
}

document.addEventListener("visibilitychange", function () {
  if (document.visibilityState === "visible" && gmActiveLivePlaceId) {
    fetchPlaceLivestreams(gmActiveLivePlaceId).then((streams) => {
      updateLiveTabUI(gmActiveLivePlaceId, streams);
    });
  }
});

function openPlaceLiveListDialog(place, streams) {
  const dialog = document.getElementById("gmPlaceLiveDialog");
  const titleEl = document.getElementById("gmPlaceLiveTitle");
  const listEl = document.getElementById("gmPlaceLiveList");
  const startBtn = document.getElementById("gmPlaceLiveStartBtn");
  if (!dialog || !listEl) return;

  if (titleEl) {
    titleEl.textContent = place.placeName
      ? `Live at ${place.placeName} (${streams.length})`
      : `Active Livestreams (${streams.length})`;
  }

  listEl.innerHTML = streams
    .map((s) => {
      const avatar =
        s.host_avatar ||
        "https://www.gravatar.com/avatar/?d=mp&s=96";
      const hostName = escapeHtml(s.host_name || "Streamer");
      const streamTitle = escapeHtml(s.title || "Live now");
      const viewers = Number(s.viewers || 1);
      const room = escapeHtml(s.room || "");
      return `
        <button type="button" class="gm-place-live-item" data-room="${room}">
          <img class="gm-place-live-avatar" src="${escapeHtml(avatar)}" alt="${hostName}" />
          <div class="gm-place-live-info">
            <div class="gm-place-live-host">
              <span>${hostName}</span>
              <span class="gm-place-live-badge"><span class="gm-live-dot"></span>LIVE</span>
            </div>
            <div class="gm-place-live-stream-title">${streamTitle}</div>
            <div class="gm-place-live-viewers">
              <i class="fa-solid fa-eye"></i> ${viewers} watching
            </div>
          </div>
          <span class="gm-place-live-join">Join</span>
        </button>
      `;
    })
    .join("");

  listEl.querySelectorAll(".gm-place-live-item").forEach((item) => {
    item.addEventListener("click", function () {
      const room = this.dataset.room;
      if (room) {
        window.location.href = buildJoinPlaceLiveUrl(room);
      }
    });
  });

  if (startBtn) {
    startBtn.onclick = function () {
      if (typeof gmUserLoggedIn !== "undefined" && !gmUserLoggedIn) {
        closePlaceLiveListDialog();
        showLoginRequiredDialog({ type: "livestream" });
        return;
      }
      window.location.href = buildStartPlaceLiveUrl(place);
    };
  }

  dialog.classList.add("show");
}

function closePlaceLiveListDialog() {
  const dialog = document.getElementById("gmPlaceLiveDialog");
  if (dialog) {
    dialog.classList.remove("show");
  }
}

async function handlePlaceLiveClick(place) {
  const streams = await fetchPlaceLivestreams(place.placeId);
  updateLiveTabUI(place.placeId, streams);

  const isLoggedIn =
    typeof gmUserLoggedIn === "undefined" ? false : Boolean(gmUserLoggedIn);

  if (streams.length >= 2) {
    // >= 2 người đang live: luôn popup danh sách cho viewer click join
    openPlaceLiveListDialog(place, streams);
    return;
  }

  if (streams.length === 1) {
    if (!isLoggedIn) {
      // Viewer chưa login: join thẳng vào live duy nhất đó
      window.location.href = buildJoinPlaceLiveUrl(streams[0].room);
    } else {
      // User đã login: cho chọn join live hiện có hoặc tự phát live mới tại quán
      openPlaceLiveListDialog(place, streams);
    }
    return;
  }

  // Chưa có ai live tại quán này
  if (!isLoggedIn) {
    showLoginRequiredDialog({ type: "livestream" });
    return;
  }

  window.location.href = buildStartPlaceLiveUrl(place);
}

// Auto-search shop on map when navigated from Message (?search=...)
document.addEventListener("DOMContentLoaded", () => {
  try {
    const q = new URLSearchParams(window.location.search).get("search");
    if (!q) return;
    setTimeout(() => {
      const input = document.querySelector("#gm-search-input, #search-input, input[placeholder*='Search'], input[type='search']");
      if (input) {
        input.value = q;
        input.dispatchEvent(new Event("input", { bubbles: true }));
        input.dispatchEvent(new KeyboardEvent("keydown", { key: "Enter", code: "Enter", keyCode: 13, which: 13, bubbles: true }));
      }
    }, 900);
  } catch (e) {}
});

// Auto-focus search input after page finishes loading
window.addEventListener("load", () => {
  const pacInput = document.getElementById("pac-input");
  if (!pacInput) return;
  const active = document.activeElement;
  if (!active || active === document.body || active === document.documentElement) {
    pacInput.focus({ preventScroll: true });
  }
});