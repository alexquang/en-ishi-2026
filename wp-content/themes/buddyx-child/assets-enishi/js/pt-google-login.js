/**
 * Nextend Social Login (Google) — Popup + postMessage + AJAX UI Refresh.
 * Preserves exact scroll position and updates header/nonces without reloading the page.
 */
(function () {
  "use strict";

  var POPUP_WIDTH = 500;
  var POPUP_HEIGHT = 620;
  var SCROLL_STORAGE_KEY = "nsl_google_login_scroll_restore";
  var activePopup = null;
  var isRefreshingUi = false;

  function getAjaxUrl() {
    if (
      typeof window.ptGoogleLoginData !== "undefined" &&
      window.ptGoogleLoginData.ajaxUrl
    ) {
      return window.ptGoogleLoginData.ajaxUrl;
    }
    if (typeof window.ptMap !== "undefined" && window.ptMap.ajax_url) {
      return window.ptMap.ajax_url;
    }
    return "/wp-admin/admin-ajax.php";
  }

  function setPopupFlowCookie(active) {
    var secure = window.location.protocol === "https:" ? "; Secure" : "";
    if (active) {
      document.cookie =
        "nsl_popup_flow=1; Max-Age=300; Path=/; SameSite=Lax" + secure;
    } else {
      document.cookie =
        "nsl_popup_flow=; Max-Age=0; Path=/; SameSite=Lax" + secure;
    }
  }

  function showLoginToast(message) {
    if (typeof window.showToast === "function") {
      window.showToast(message);
      return;
    }
    var existing = document.getElementById("pt-login-toast");
    if (existing) existing.remove();

    var toast = document.createElement("div");
    toast.id = "pt-login-toast";
    toast.textContent = message;
    toast.style.cssText =
      "position:fixed;bottom:24px;right:24px;z-index:999999;" +
      "background:#111827;color:#fff;padding:10px 18px;border-radius:8px;" +
      "font-size:14px;font-weight:500;box-shadow:0 8px 24px rgba(0,0,0,0.22);" +
      "opacity:0;transform:translateY(8px);transition:opacity .2s ease,transform .2s ease;";
    document.body.appendChild(toast);

    requestAnimationFrame(function () {
      toast.style.opacity = "1";
      toast.style.transform = "translateY(0)";
    });

    setTimeout(function () {
      toast.style.opacity = "0";
      toast.style.transform = "translateY(8px)";
      setTimeout(function () {
        if (toast.parentNode) toast.parentNode.removeChild(toast);
      }, 250);
    }, 3000);
  }

  function restoreScrollFromFallbackIfAny() {
    var raw = null;
    try {
      raw = sessionStorage.getItem(SCROLL_STORAGE_KEY);
    } catch (e) {}
    if (!raw) return;

    var state = null;
    try {
      state = JSON.parse(raw);
    } catch (e) {
      try {
        sessionStorage.removeItem(SCROLL_STORAGE_KEY);
      } catch (err) {}
      return;
    }

    if (!state || !state.ts || Date.now() - state.ts > 10 * 60 * 1000) {
      try {
        sessionStorage.removeItem(SCROLL_STORAGE_KEY);
      } catch (e) {}
      return;
    }

    var currentBase =
      window.location.origin +
      window.location.pathname +
      window.location.search;
    if (state.base && state.base !== currentBase) return;

    try {
      sessionStorage.removeItem(SCROLL_STORAGE_KEY);
    } catch (e) {}

    if (state.hash && window.location.hash !== state.hash) {
      try {
        window.history.replaceState(null, "", currentBase + state.hash);
      } catch (e) {}
    }

    var targetY = Number(state.scrollY) || 0;
    if (targetY > 0) {
      var apply = function () {
        window.scrollTo({ top: targetY, left: 0, behavior: "instant" });
      };
      apply();
      requestAnimationFrame(apply);
      window.addEventListener("load", apply, { once: true });
    }
  }

  function applyNavigationFragments(fragments) {
    if (!fragments || !fragments.navigation) return;

    var parser = new DOMParser();
    var doc = parser.parseFromString(fragments.navigation, "text/html");
    var newNav = doc.querySelector("#site-navigation");
    var curNav = document.querySelector("#site-navigation");
    if (!newNav || !curNav) return;

    // 1. Mobile account/icons block
    var newMobileIcons = newNav.querySelector(
      ".buddypress-icons-wrapper.buddyx-mobile-icon"
    );
    var curMobileIcons = curNav.querySelector(
      ".buddypress-icons-wrapper.buddyx-mobile-icon"
    );
    if (newMobileIcons && curMobileIcons) {
      curMobileIcons.innerHTML = newMobileIcons.innerHTML;
    }

    // 2. Desktop account/icons block
    var newDesktopIcons = newNav.querySelector(
      ".buddypress-icons-wrapper:not(.buddyx-mobile-icon)"
    );
    var curDesktopIcons = curNav.querySelector(
      ".buddypress-icons-wrapper:not(.buddyx-mobile-icon)"
    );
    if (newDesktopIcons && curDesktopIcons) {
      curDesktopIcons.innerHTML = newDesktopIcons.innerHTML;
    }

    // 3. Mobile drawer menu (user header + nav + mobile user profile menu)
    var newMobileMenu = newNav.querySelector(".buddyx-mobile-menu");
    var curMobileMenu = curNav.querySelector(".buddyx-mobile-menu");
    if (newMobileMenu && curMobileMenu) {
      curMobileMenu.innerHTML = newMobileMenu.innerHTML;
    }

    // 4. Desktop primary menu + PMPro member level pill (preserving .gtranslate_wrapper)
    var newDesktopMenu = newNav.querySelector(".buddyx-desktop-menu");
    var curDesktopMenu = curNav.querySelector(".buddyx-desktop-menu");
    if (newDesktopMenu && curDesktopMenu) {
      var newPrimary = newDesktopMenu.querySelector("#primary-menu");
      var curPrimary = curDesktopMenu.querySelector("#primary-menu");
      if (newPrimary && curPrimary) {
        curPrimary.innerHTML = newPrimary.innerHTML;
      }

      var newMemberLevel = newDesktopMenu.querySelector(".pt-member-level");
      var curLangWrap = curDesktopMenu.querySelector(".pt-header-language");
      if (curLangWrap) {
        var curMemberLevel = curLangWrap.querySelector(".pt-member-level");
        if (newMemberLevel) {
          if (curMemberLevel) {
            curMemberLevel.outerHTML = newMemberLevel.outerHTML;
          } else {
            curLangWrap.insertAdjacentHTML(
              "afterbegin",
              newMemberLevel.outerHTML
            );
          }
        } else if (curMemberLevel) {
          curMemberLevel.remove();
        }
      }
    }

    // 5. BuddyNext left rail (`nav.bn-app__rail`) if present on page
    if (fragments.rail) {
      var curRail = document.querySelector("nav.bn-app__rail");
      if (curRail) {
        var railDoc = parser.parseFromString(fragments.rail, "text/html");
        var newRail = railDoc.querySelector("nav.bn-app__rail");
        if (newRail) {
          curRail.innerHTML = newRail.innerHTML;
        }
      }
    }

    // Re-init Superfish dropdowns if active
    if (
      typeof window.jQuery !== "undefined" &&
      window.jQuery.fn &&
      typeof window.jQuery.fn.superfish === "function"
    ) {
      try {
        window
          .jQuery(".buddyx-desktop-menu #primary-menu")
          .superfish("destroy")
          .superfish();
      } catch (e) {
        try {
          window.jQuery(".buddyx-desktop-menu #primary-menu").superfish();
        } catch (e2) {}
      }
    }

    // Re-apply GTranslate UI dictionary translations if registered
    if (typeof window.ptApplyMenuTranslations === "function") {
      window.ptApplyMenuTranslations();
    }
  }

  function updateGlobalNoncesAndState(data) {
    if (!data) return;

    document.body.classList.add("logged-in");
    document.body.classList.remove("logged-out");

    // Standard WordPress REST API nonce
    window.wpApiSettings = window.wpApiSettings || {};
    if (data.rest_nonce) {
      window.wpApiSettings.nonce = data.rest_nonce;
    }

    var nonces = data.nonces || {};

    // Maps global state & AI search nonce
    window.gmUserLoggedIn = true;
    if (typeof window.ptMap !== "undefined") {
      window.ptMap.isLoggedIn = true;
      if (nonces.pt_ai_search_nonce) {
        window.ptMap.ai_nonce = nonces.pt_ai_search_nonce;
      }
    }

    // Livestream config & nonces
    if (typeof window.ptLiveConfig !== "undefined") {
      window.ptLiveConfig.isLoggedIn = true;
      if (data.user_id) window.ptLiveConfig.userId = data.user_id;
      if (data.display_name) window.ptLiveConfig.userName = data.display_name;
      if (data.avatar) window.ptLiveConfig.userAvatar = data.avatar;
      if (data.rest_nonce) window.ptLiveConfig.restNonce = data.rest_nonce;
      if (nonces.pt_live_nonce) {
        window.ptLiveConfig.nonce = nonces.pt_live_nonce;
      }
    }

    // Profile chat nonce
    if (
      typeof window.ptChatConfig !== "undefined" &&
      nonces.pt_profile_chat_nonce
    ) {
      window.ptChatConfig.nonce = nonces.pt_profile_chat_nonce;
    }

    // BuddyPress group tabs config
    if (typeof window.ptGroupTabsConfig !== "undefined" && data.user_id) {
      window.ptGroupTabsConfig.currentUserId = data.user_id;
    }
  }

  function refreshUiAfterLogin() {
    if (isRefreshingUi) return Promise.resolve();
    isRefreshingUi = true;

    var savedX = window.scrollX || window.pageXOffset || 0;
    var savedY = window.scrollY || window.pageYOffset || 0;
    var ajaxEndpoint = getAjaxUrl() + "?action=nsl_refresh_ui";

    return fetch(ajaxEndpoint, {
      method: "GET",
      credentials: "same-origin",
      cache: "no-store",
    })
      .then(function (res) {
        if (!res.ok) throw new Error("Failed to refresh UI");
        return res.json();
      })
      .then(function (json) {
        if (!json || !json.success || !json.data) {
          throw new Error("Invalid UI refresh response");
        }

        var data = json.data;
        updateGlobalNoncesAndState(data);
        applyNavigationFragments(data.fragments);

        // Preserve exact scroll position after header DOM replacement
        if (
          (window.scrollY || window.pageYOffset || 0) !== savedY ||
          (window.scrollX || window.pageXOffset || 0) !== savedX
        ) {
          window.scrollTo({ top: savedY, left: savedX, behavior: "instant" });
        }

        showLoginToast("Logged in successfully!");

        // Dispatch required custom event
        window.dispatchEvent(
          new CustomEvent("app:userLoggedIn", { detail: data })
        );

        // Dispatch existing theme event so Maps / Live / Header modules stay synced
        window.dispatchEvent(
          new CustomEvent("pt:google_login_success", {
            detail: {
              logged_in: true,
              user_id: data.user_id,
              display_name: data.display_name,
              avatar: data.avatar,
              rest_nonce: data.rest_nonce,
              ai_nonce:
                data.nonces && data.nonces.pt_ai_search_nonce
                  ? data.nonces.pt_ai_search_nonce
                  : "",
            },
          })
        );
      })
      .catch(function () {})
      .finally(function () {
        isRefreshingUi = false;
      });
  }

  function openCenteredPopup(url, width, height) {
    var dualLeft =
      window.screenLeft !== undefined ? window.screenLeft : window.screenX || 0;
    var dualTop =
      window.screenTop !== undefined ? window.screenTop : window.screenY || 0;
    var viewportW =
      window.innerWidth ||
      document.documentElement.clientWidth ||
      window.screen.width;
    var viewportH =
      window.innerHeight ||
      document.documentElement.clientHeight ||
      window.screen.height;

    var left = Math.max(0, Math.round(dualLeft + (viewportW - width) / 2));
    var top = Math.max(0, Math.round(dualTop + (viewportH - height) / 2));

    var features =
      "width=" +
      width +
      ",height=" +
      height +
      ",left=" +
      left +
      ",top=" +
      top +
      ",scrollbars=yes,resizable=yes,status=no,toolbar=no,menubar=no";

    return window.open(url, "nsl_google_oauth_popup", features);
  }

  function handlePopupMessagePayload(payload) {
    if (!payload || typeof payload !== "object") return;

    if (payload.type === "NSL_LOGIN_OK") {
      setPopupFlowCookie(false);
      refreshUiAfterLogin();
    } else if (payload.type === "NSL_LOGIN_ADMIN_BLOCKED") {
      setPopupFlowCookie(false);
      showLoginToast(
        "Administrator accounts cannot log in with Google. Please use /wp-login.php."
      );
    }
  }

  // Strict postMessage listener from `/?nsl_done=1` popup
  window.addEventListener("message", function (event) {
    if (event.origin !== window.location.origin) return;
    if (!event.data || typeof event.data !== "object") return;
    handlePopupMessagePayload(event.data);
  });

  // Same-origin BroadcastChannel fallback when COOP headers sever window.opener
  if (typeof BroadcastChannel === "function") {
    try {
      var fallbackBc = new BroadcastChannel("nsl_popup_postmessage_fallback");
      fallbackBc.onmessage = function (event) {
        if (event && event.data) {
          handlePopupMessagePayload(event.data);
        }
      };
    } catch (e) {}
  }

  // Intercept clicks on Nextend Social Login Google buttons in capture phase
  document.addEventListener(
    "click",
    function (e) {
      var btn =
        e.target && e.target.closest
          ? e.target.closest('a[data-plugin="nsl"][data-provider="google"]')
          : null;
      if (!btn || !btn.href) return;

      e.preventDefault();
      e.stopPropagation();
      if (typeof e.stopImmediatePropagation === "function") {
        e.stopImmediatePropagation();
      }

      if (activePopup && !activePopup.closed) {
        try {
          activePopup.focus();
          return;
        } catch (err) {}
      }

      var popupTargetUrl = "";
      var fallbackTargetUrl = "";
      try {
        var cloned = new URL(btn.href, window.location.origin);
        cloned.searchParams.delete("display");
        cloned.searchParams.set(
          "redirect",
          window.location.origin + "/?nsl_done=1"
        );
        popupTargetUrl = cloned.toString();

        var fallbackUrl = new URL(btn.href, window.location.origin);
        fallbackUrl.searchParams.delete("display");
        fallbackUrl.searchParams.set("redirect", window.location.href);
        fallbackTargetUrl = fallbackUrl.toString();
      } catch (err) {
        return;
      }

      setPopupFlowCookie(true);
      activePopup = openCenteredPopup(
        popupTargetUrl,
        POPUP_WIDTH,
        POPUP_HEIGHT
      );

      // Graceful fallback when popup is blocked by the browser
      if (
        !activePopup ||
        activePopup.closed ||
        typeof activePopup.closed === "undefined"
      ) {
        setPopupFlowCookie(false);
        try {
          sessionStorage.setItem(
            SCROLL_STORAGE_KEY,
            JSON.stringify({
              base:
                window.location.origin +
                window.location.pathname +
                window.location.search,
              hash: window.location.hash || "",
              scrollY: Math.round(window.scrollY || window.pageYOffset || 0),
              ts: Date.now(),
            })
          );
        } catch (storageErr) {}
        window.location.assign(fallbackTargetUrl);
        return;
      }

      if (typeof activePopup.focus === "function") {
        activePopup.focus();
      }
    },
    true
  );

  // Clean `?nsl_admin_blocked=1` query notice if reached via non-popup fallback
  try {
    var curParams = new URLSearchParams(window.location.search || "");
    if (curParams.get("nsl_admin_blocked") === "1") {
      showLoginToast(
        "Administrator accounts cannot log in with Google. Please use /wp-login.php."
      );
      curParams.delete("nsl_admin_blocked");
      var cleanUrl =
        window.location.pathname +
        (curParams.toString() ? "?" + curParams.toString() : "") +
        window.location.hash;
      window.history.replaceState({}, "", cleanUrl);
    }
  } catch (e) {}

  function ensureGuestCreateGroupTab() {
    if (!document.body || document.body.classList.contains("logged-in")) {
      return;
    }
    var navUl = document.querySelector(
      ".pt-groups-top-bar ul.groups-nav, .groups-type-navs ul.groups-nav"
    );
    if (!navUl) return;
    if (
      navUl.querySelector("#groups-create, .create-group-nav, .group-create")
    ) {
      return;
    }
    var li = document.createElement("li");
    li.id = "groups-create";
    li.className = "no-ajax group-create create-button create-group-nav";
    var a = document.createElement("a");
    a.href = window.location.origin + "/groups/create/";
    a.setAttribute("data-requires-login", "1");
    a.textContent = "Create Group";
    li.appendChild(a);
    navUl.appendChild(li);
  }

  // Expose helpers expected by existing child theme scripts
  window.ptRefreshHeaderMenu = refreshUiAfterLogin;
  window.ptInstallSeamlessGoogleLoginHook = function () {};

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", function () {
      restoreScrollFromFallbackIfAny();
      ensureGuestCreateGroupTab();
    });
  } else {
    restoreScrollFromFallbackIfAny();
    ensureGuestCreateGroupTab();
  }
})();
