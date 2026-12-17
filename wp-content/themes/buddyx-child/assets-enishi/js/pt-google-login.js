/**
 * Global Seamless Google Login (Nextend Social Login) — Background Partial Refresh / AJAX
 *
 * - Intercepts ALL "Login with Google" links/buttons across the entire website
 *   (Header, Maps modal, Groups modal, PMPro cards, BuddyNext /login/, wp-login.php).
 * - Opens a centered OAuth popup directed to `/?nsl_done=1` so the parent window NEVER reloads.
 * - Receives completion via `postMessage` / `BroadcastChannel` / `storage` / popup-close watch.
 * - Performs an AJAX partial refresh (`nsl_refresh_ui`) + conditional background DOM swap
 *   for guest-gated content areas while keeping heavy interactive views (Maps, Live Stream,
 *   Metaverse 3D, scroll position) completely intact.
 */
(function () {
  "use strict";

  // Safety guard: if this window itself is the popup and somehow landed on a normal logged-in page,
  // notify the opener/parent tab and close immediately so the popup never lingers.
  if (
    (window.name === "nsl_google_oauth_popup" ||
      window.name === "nsl-social-connect") &&
    document.documentElement &&
    ((document.body && document.body.classList.contains("logged-in")) ||
      window.gmUserLoggedIn === true)
  ) {
    var autoMsg = { type: "NSL_LOGIN_OK", ts: Date.now() };
    try {
      if (window.opener && !window.opener.closed) {
        window.opener.postMessage(autoMsg, window.location.origin);
      }
    } catch (e) {}
    try {
      if (typeof BroadcastChannel === "function") {
        var autoBc = new BroadcastChannel("nsl_popup_postmessage_fallback");
        autoBc.postMessage(autoMsg);
        autoBc.close();
      }
    } catch (e) {}
    window.close();
    return;
  }

  var POPUP_WIDTH = 520;
  var POPUP_HEIGHT = 640;
  var activePopup = null;
  var popupWatchTimer = null;
  var isRefreshingUi = false;
  var awaitingPopupLogin = false;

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

  function getDoneCallbackUrl() {
    var base =
      typeof window.ptGoogleLoginData !== "undefined" &&
      window.ptGoogleLoginData.homeUrl
        ? window.ptGoogleLoginData.homeUrl
        : window.location.origin + "/";
    var sep = base.indexOf("?") !== -1 ? "&" : "?";
    return base + sep + "nsl_done=1";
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

  function showGlobalLoginToast(message) {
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
    if (document.body) {
      document.body.appendChild(toast);
    }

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

  function executeInlineScripts(rootEl) {
    if (!rootEl) return;
    var scripts = rootEl.querySelectorAll("script");
    for (var i = 0; i < scripts.length; i++) {
      var oldScript = scripts[i];
      var type = (oldScript.getAttribute("type") || "").trim();
      if (
        type &&
        type !== "text/javascript" &&
        type !== "application/javascript" &&
        type !== "module"
      ) {
        // Keep JSON state/context blocks (e.g. application/json) untouched
        continue;
      }
      var newScript = document.createElement("script");
      for (var j = 0; j < oldScript.attributes.length; j++) {
        var attr = oldScript.attributes[j];
        newScript.setAttribute(attr.name, attr.value);
      }
      if (oldScript.textContent) {
        newScript.textContent = oldScript.textContent;
      }
      if (oldScript.parentNode) {
        oldScript.parentNode.replaceChild(newScript, oldScript);
      }
    }
  }

  /**
   * Apply partial HTML fragments returned by `nsl_refresh_ui` to the header,
   * account icons, mobile drawer, BuddyNext left rail, and first-login guide.
   */
  function applyHeaderAndShellFragments(fragments) {
    if (!fragments) return;

    var parser = new DOMParser();

    if (fragments.navigation) {
      var doc = parser.parseFromString(fragments.navigation, "text/html");
      var newNav = doc.querySelector("#site-navigation");
      var curNav = document.querySelector("#site-navigation");

      if (newNav && curNav) {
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

        // 3. Mobile drawer menu (user header + primary menu + mobile user profile menu)
        var newMobileMenu = newNav.querySelector(".buddyx-mobile-menu");
        var curMobileMenu = curNav.querySelector(".buddyx-mobile-menu");
        if (newMobileMenu && curMobileMenu) {
          curMobileMenu.innerHTML = newMobileMenu.innerHTML;
        }

        // 4. Desktop primary menu & PMPro member level pill (preserving .gtranslate_wrapper)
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
      }
    }

    // 5. BuddyNext left rail (`nav.bn-app__rail` or `.buddynext-rail`)
    if (fragments.rail) {
      var curRail = document.querySelector(
        "nav.bn-app__rail, .buddynext-rail"
      );
      if (curRail) {
        var railDoc = parser.parseFromString(fragments.rail, "text/html");
        var newRail = railDoc.querySelector(
          "nav.bn-app__rail, .buddynext-rail"
        );
        if (newRail) {
          curRail.innerHTML = newRail.innerHTML;
        }
      }
    }

    // 6. BuddyNext mobile bottom nav (`.bn-mobile-nav`)
    if (fragments.mobile_nav) {
      var curMobileNav = document.querySelector(".bn-mobile-nav");
      if (curMobileNav) {
        var mNavDoc = parser.parseFromString(fragments.mobile_nav, "text/html");
        var newMobileNav = mNavDoc.querySelector(".bn-mobile-nav");
        if (newMobileNav) {
          curMobileNav.innerHTML = newMobileNav.innerHTML;
        }
      }
    }

    // 7. First-login onboarding guide modal (if user hasn't dismissed it yet)
    if (
      fragments.owner_guide &&
      !document.getElementById("pt-owner-guide-overlay") &&
      document.body
    ) {
      var guideWrap = document.createElement("div");
      guideWrap.innerHTML = fragments.owner_guide;
      while (guideWrap.firstChild) {
        document.body.appendChild(guideWrap.firstChild);
      }
      var injectedGuide = document.getElementById("pt-owner-guide-overlay");
      if (injectedGuide && injectedGuide.parentNode) {
        executeInlineScripts(document.body);
      }
    }

    // Re-init Superfish dropdowns on desktop menu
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

    // Re-apply GTranslate UI translations if active
    if (typeof window.ptApplyMenuTranslations === "function") {
      window.ptApplyMenuTranslations();
    }
  }

  /**
   * Update all in-memory JS globals, WordPress REST nonces, and BuddyNext Interactivity contexts
   * so existing interactive widgets work immediately as the logged-in user without a page reload.
   */
  function updateGlobalNoncesAndState(data) {
    if (!data) return;

    if (document.body) {
      document.body.classList.add("logged-in");
      document.body.classList.remove("logged-out");
    }

    var restNonce = data.rest_nonce || "";
    var nonces = data.nonces || {};

    // WordPress REST API settings
    window.wpApiSettings = window.wpApiSettings || {};
    if (restNonce) {
      window.wpApiSettings.nonce = restNonce;
    }

    // Maps global state & AI search nonce
    window.gmUserLoggedIn = true;
    if (typeof window.ptMap !== "undefined") {
      window.ptMap.isLoggedIn = true;
      if (nonces.pt_ai_search_nonce || data.ai_nonce) {
        window.ptMap.ai_nonce = nonces.pt_ai_search_nonce || data.ai_nonce;
      }
    }

    // Livestream config & nonces
    if (typeof window.ptLiveConfig !== "undefined") {
      window.ptLiveConfig.isLoggedIn = true;
      if (data.user_id) window.ptLiveConfig.userId = data.user_id;
      if (data.display_name) window.ptLiveConfig.userName = data.display_name;
      if (data.avatar) window.ptLiveConfig.userAvatar = data.avatar;
      if (data.user_room) window.ptLiveConfig.userRoom = data.user_room;
      if (restNonce) window.ptLiveConfig.restNonce = restNonce;
      if (nonces.pt_live_nonce) {
        window.ptLiveConfig.nonce = nonces.pt_live_nonce;
      }
      if (typeof data.flower_balance === "number") {
        window.ptLiveConfig.flowerBalance = data.flower_balance;
      }
    }

    // Profile chat config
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

    // Update DOM attributes holding REST nonces (BuddyNext cards, modals, triggers)
    if (restNonce) {
      document
        .querySelectorAll("[data-bn-rest-nonce]")
        .forEach(function (el) {
          el.setAttribute("data-bn-rest-nonce", restNonce);
        });
      document.querySelectorAll("[data-rest-nonce]").forEach(function (el) {
        el.setAttribute("data-rest-nonce", restNonce);
      });
      document.querySelectorAll("[data-wp-context]").forEach(function (el) {
        var rawCtx = el.getAttribute("data-wp-context");
        if (!rawCtx) return;
        try {
          var parsedCtx = JSON.parse(rawCtx);
          var changed = false;
          if (parsedCtx && typeof parsedCtx === "object") {
            if ("restNonce" in parsedCtx) {
              parsedCtx.restNonce = restNonce;
              changed = true;
            }
            if ("nonce" in parsedCtx) {
              parsedCtx.nonce = restNonce;
              changed = true;
            }
          }
          if (changed) {
            el.setAttribute("data-wp-context", JSON.stringify(parsedCtx));
          }
        } catch (e) {}
      });
    }

    // Remove guest login guards on triggers
    document.querySelectorAll('[data-requires-login="1"]').forEach(function (el) {
      el.removeAttribute("data-requires-login");
    });

    // Close any open guest login dialogs
    var gmDialog = document.getElementById("gmLoginDialog");
    if (gmDialog) {
      gmDialog.classList.remove("show", "is-open");
    }
    var grpDialog = document.getElementById("ptGroupLoginDialog");
    if (grpDialog) {
      grpDialog.classList.remove("is-open");
    }
  }

  /**
   * Determine if the current page is a heavy interactive / media view whose main canvas
   * MUST NOT be replaced (Maps, Live Stream, Metaverse 3D/Lobby).
   */
  function isProtectedInteractiveView() {
    if (
      document.getElementById("map") ||
      document.querySelector(".ptlive-wrapper") ||
      document.querySelector(".pt-mv-lobby") ||
      document.querySelector("canvas#application-canvas")
    ) {
      return true;
    }
    return false;
  }

  /**
   * Background Partial Content Refresh:
   * When the user logs in while viewing a guest-gated card or static content page
   * (e.g. PMPro Login Card on `/membership-account/`, `/membership-levels/`, BuddyNext `/login/`,
   * BuddyPress directory/profile), fetch the updated HTML in the background and swap ONLY
   * the main content container without reloading the browser tab.
   */
  function maybeRefreshMainContentPartially() {
    if (isProtectedInteractiveView()) {
      return Promise.resolve();
    }

    var isLoginRoute =
      window.location.pathname.indexOf("wp-login.php") !== -1 ||
      /^\/login\/?$/i.test(window.location.pathname) ||
      !!document.querySelector(".bn-app--auth, .bn-auth-page");

    var hasGuestLoginCard = !!document.querySelector(
      ".enishi-pmpro-google-login-card"
    );

    var hasSwappableMain = !!(
      document.querySelector(".bn-app__region") ||
      document.querySelector("main#bn-main-content") ||
      document.querySelector("main#primary.site-main")
    );

    if (!isLoginRoute && !hasGuestLoginCard && !hasSwappableMain) {
      return Promise.resolve();
    }

    var targetFetchUrl = window.location.href.split("#")[0];
    var pushUrlAfterSwap = "";

    // If user was on a dedicated login screen (/login/ or wp-login.php), fetch the destination page
    // in the background and swap its main content + URL via history.replaceState (still no hard reload
    // when shares the same theme shell; on standalone wp-login.php we swap body cleanly).
    if (isLoginRoute) {
      try {
        var params = new URLSearchParams(window.location.search || "");
        var redir = params.get("redirect_to") || params.get("redirect") || "";
        if (redir && redir.indexOf(window.location.origin) === 0) {
          targetFetchUrl = redir;
          pushUrlAfterSwap = redir;
        } else {
          targetFetchUrl = window.location.origin + "/activity/";
          pushUrlAfterSwap = targetFetchUrl;
        }
      } catch (e) {
        targetFetchUrl = window.location.origin + "/activity/";
        pushUrlAfterSwap = targetFetchUrl;
      }
    }

    var savedX = window.scrollX || window.pageXOffset || 0;
    var savedY = window.scrollY || window.pageYOffset || 0;

    return fetch(targetFetchUrl, {
      method: "GET",
      credentials: "include",
      cache: "no-store",
    })
      .then(function (r) {
        if (!r.ok) return null;
        return r.text();
      })
      .then(function (html) {
        if (!html) return;
        var parser = new DOMParser();
        var nextDoc = parser.parseFromString(html, "text/html");
        if (!nextDoc || !nextDoc.body) return;

        // Avoid swapping if the target document is Maps/Live/Metaverse (those require full JS boot if coming from /login/)
        var targetNeedsDedicatedBoot =
          !document.getElementById("site-navigation") &&
          window.location.pathname.indexOf("wp-login.php") !== -1;

        var swapped = false;

        // Case A: Transitioning from BuddyNext `/login/` auth shell -> regular hub/page content
        var curAuthApp = document.querySelector(".bn-app--auth");
        var nextHubApp = nextDoc.querySelector("#bn-app:not(.bn-app--auth)");
        if (!swapped && curAuthApp && nextHubApp) {
          curAuthApp.replaceWith(nextHubApp);
          executeInlineScripts(nextHubApp);
          swapped = true;
        }

        // Case B: BuddyNext hub region (`.bn-app__region`)
        if (!swapped) {
          var curBnRegion = document.querySelector(".bn-app__region");
          var nextBnRegion = nextDoc.querySelector(".bn-app__region");
          if (curBnRegion && nextBnRegion) {
            curBnRegion.innerHTML = nextBnRegion.innerHTML;
            executeInlineScripts(curBnRegion);
            swapped = true;
          }
        }

        // Case C: Standard BuddyX / PMPro / BuddyPress main content (`main#primary`)
        if (!swapped) {
          var curPrimary = document.querySelector("main#primary");
          var nextPrimary = nextDoc.querySelector("main#primary");
          if (curPrimary && nextPrimary) {
            // Do not overwrite BuddyPress groups directory if user just opened Create Group modal
            var isGroupsCreatePending =
              !!document.getElementById("ptGroupLoginDialog") &&
              !hasGuestLoginCard;
            if (!isGroupsCreatePending) {
              curPrimary.innerHTML = nextPrimary.innerHTML;
              executeInlineScripts(curPrimary);
              swapped = true;
            }
          }
        }

        // Case D: Standalone `wp-login.php` (no theme `#site-navigation` present)
        if (!swapped && targetNeedsDedicatedBoot && nextDoc.getElementById("page")) {
          // Inject stylesheets from nextDoc head that aren't loaded yet
          nextDoc
            .querySelectorAll('head link[rel="stylesheet"]')
            .forEach(function (lnk) {
              var href = lnk.getAttribute("href");
              if (
                href &&
                !document.querySelector(
                  'link[rel="stylesheet"][href="' + href + '"]'
                )
              ) {
                document.head.appendChild(lnk.cloneNode(true));
              }
            });
          document.body.className = nextDoc.body.className;
          document.body.innerHTML = nextDoc.body.innerHTML;
          executeInlineScripts(document.body);
          swapped = true;
        }

        if (swapped) {
          if (nextDoc.title) {
            document.title = nextDoc.title;
          }
          if (pushUrlAfterSwap) {
            try {
              window.history.replaceState({}, nextDoc.title || "", pushUrlAfterSwap);
            } catch (e) {}
            window.scrollTo({ top: 0, left: 0, behavior: "instant" });
          } else {
            window.scrollTo({ top: savedY, left: savedX, behavior: "instant" });
          }

          if (typeof window.ptApplyMenuTranslations === "function") {
            window.ptApplyMenuTranslations();
          }

          document.dispatchEvent(
            new CustomEvent("buddynext:navigated", {
              detail: { href: pushUrlAfterSwap || targetFetchUrl },
            })
          );
        }
      })
      .catch(function () {});
  }

  /**
   * Start lightweight background realtime notification polling if the page
   * was originally loaded as a guest (since PHP only prints the poller when logged in).
   */
  var guestRealtimePollerStarted = false;
  function ensureRealtimeNotificationsActive(data) {
    if (guestRealtimePollerStarted || !data || !data.nonces) return;
    var notifNonce = data.nonces.pt_realtime_notif_nonce;
    if (!notifNonce) return;
    guestRealtimePollerStarted = true;

    var ajaxUrl = getAjaxUrl();
    function syncBadgeCount(count) {
      count = Math.max(0, parseInt(count, 10) || 0);
      var disp99 = count > 99 ? "99+" : String(count);
      document
        .querySelectorAll(".bn-block-notification-bell")
        .forEach(function (bell) {
          var link = bell.querySelector(".bn-notification-bell-link");
          var badge = bell.querySelector(".bn-notification-badge");
          if (count > 0) {
            if (badge) {
              badge.textContent = disp99;
              badge.hidden = false;
              badge.style.display = "";
            } else if (link) {
              var span = document.createElement("span");
              span.className = "bn-badge bn-notification-badge";
              span.setAttribute("data-tone", "danger");
              span.setAttribute("aria-hidden", "true");
              span.textContent = disp99;
              link.appendChild(span);
            }
          } else if (badge) {
            badge.textContent = "";
            badge.hidden = true;
            badge.style.display = "none";
          }
        });
    }

    if (typeof data.unread_notifs === "number") {
      syncBadgeCount(data.unread_notifs);
    }

    setInterval(function () {
      if (document.hidden) return;
      var body = new URLSearchParams();
      body.append("action", "pt_get_realtime_notifications");
      body.append("nonce", notifNonce);
      body.append("_t", String(Date.now()));
      fetch(ajaxUrl, {
        method: "POST",
        credentials: "same-origin",
        cache: "no-store",
        body: body,
      })
        .then(function (r) {
          return r.json();
        })
        .then(function (res) {
          if (res && res.success && res.data) {
            syncBadgeCount(res.data.unread_count);
          }
        })
        .catch(function () {});
    }, 5000);
  }

  /**
   * Master background UI refresh after Google OAuth completes in the popup.
   */
  function refreshUiAfterGoogleLogin(redirectHintUrl) {
    if (isRefreshingUi) return Promise.resolve();
    isRefreshingUi = true;
    awaitingPopupLogin = false;

    var loginTextEl = document.getElementById("gmLoginRequiredText");
    var originalText = loginTextEl ? loginTextEl.innerHTML : "";
    if (loginTextEl) {
      loginTextEl.innerHTML =
        '<i class="fa-solid fa-spinner fa-spin"></i> Signing in with Google...';
    }

    var nslOverlay = document.getElementById("nsl-redirect-overlay");
    if (nslOverlay) nslOverlay.remove();

    var savedX = window.scrollX || window.pageXOffset || 0;
    var savedY = window.scrollY || window.pageYOffset || 0;
    var endpoint = getAjaxUrl() + "?action=nsl_refresh_ui&_t=" + Date.now();

    function requestUiPayload() {
      return fetch(endpoint, {
        method: "GET",
        credentials: "include",
        cache: "no-store",
      }).then(function (r) {
        if (!r.ok) throw new Error("UI refresh HTTP error");
        return r.json();
      });
    }

    return requestUiPayload()
      .then(function (json) {
        if (json && json.success && json.data && json.data.logged_in) {
          return json;
        }
        // Retry once after 350ms in case auth cookie write just completed
        return new Promise(function (resolve) {
          setTimeout(resolve, 350);
        }).then(requestUiPayload);
      })
      .then(function (json) {
        if (loginTextEl && originalText) {
          loginTextEl.innerHTML = originalText;
        }

        if (!json || !json.success || !json.data || !json.data.logged_in) {
          if (
            redirectHintUrl &&
            redirectHintUrl.indexOf("nsl_admin_blocked=1") !== -1
          ) {
            showGlobalLoginToast(
              "Administrator accounts cannot log in with Google. Please use /wp-login.php."
            );
          }
          return;
        }

        var data = json.data;

        // 1. Update global JS variables, REST nonces, body classes, and close login modals
        updateGlobalNoncesAndState(data);

        // 2. Replace header navigation, user dropdown, PMPro level pill, and BuddyNext rail
        applyHeaderAndShellFragments(data.fragments);

        // 3. Preserve exact scroll position after header DOM update
        if (
          (window.scrollY || window.pageYOffset || 0) !== savedY ||
          (window.scrollX || window.pageXOffset || 0) !== savedX
        ) {
          window.scrollTo({ top: savedY, left: savedX, behavior: "instant" });
        }

        // 4. Start realtime notification badge updates for sessions that started as guest
        ensureRealtimeNotificationsActive(data);

        // 5. Conditionally swap guest-gated main content in the background (never on Maps/Live/Metaverse)
        return maybeRefreshMainContentPartially().then(function () {
          showGlobalLoginToast("Logged in successfully!");

          window.dispatchEvent(
            new CustomEvent("app:userLoggedIn", { detail: data })
          );

          window.dispatchEvent(
            new CustomEvent("pt:google_login_success", {
              detail: data,
            })
          );
        });
      })
      .catch(function () {
        if (loginTextEl && originalText) {
          loginTextEl.innerHTML = originalText;
        }
      })
      .finally(function () {
        isRefreshingUi = false;
      });
  }

  /**
   * Lock `window.nslRedirect` so Nextend's built-in `nsl.js` can NEVER execute `window.location = url`.
   */
  function installSeamlessGoogleLoginHook() {
    var customRedirect = function (url) {
      setPopupFlowCookie(false);
      refreshUiAfterGoogleLogin(url || "");
    };

    try {
      Object.defineProperty(window, "nslRedirect", {
        configurable: true,
        enumerable: true,
        get: function () {
          return customRedirect;
        },
        set: function () {
          // Ignore attempts by nsl.js to overwrite nslRedirect with full-page reload
        },
      });
    } catch (e) {
      window.nslRedirect = customRedirect;
    }
  }

  installSeamlessGoogleLoginHook();

  function openCenteredGooglePopup(url, width, height) {
    var w = parseInt(width, 10) || POPUP_WIDTH;
    var h = parseInt(height, 10) || POPUP_HEIGHT;
    var dualLeft =
      window.screenLeft !== undefined ? window.screenLeft : window.screenX || 0;
    var dualTop =
      window.screenTop !== undefined ? window.screenTop : window.screenY || 0;
    var viewportW =
      window.outerWidth ||
      document.documentElement.clientWidth ||
      window.screen.width;
    var viewportH =
      window.outerHeight ||
      document.documentElement.clientHeight ||
      window.screen.height;

    var left = Math.max(0, Math.round(dualLeft + (viewportW - w) / 2));
    var top = Math.max(0, Math.round(dualTop + (viewportH - h) / 2.2));

    var features =
      "width=" +
      w +
      ",height=" +
      h +
      ",left=" +
      left +
      ",top=" +
      top +
      ",scrollbars=yes,resizable=yes,status=no,toolbar=no,menubar=no";

    return window.open(url, "nsl_google_oauth_popup", features);
  }

  function watchPopupUntilClosed(popup) {
    if (!popup) return;
    if (popupWatchTimer) {
      clearInterval(popupWatchTimer);
      popupWatchTimer = null;
    }
    var ticks = 0;
    popupWatchTimer = setInterval(function () {
      ticks++;
      if (ticks > 750) {
        clearInterval(popupWatchTimer);
        popupWatchTimer = null;
        return;
      }
      var isClosed = false;
      try {
        isClosed = !!popup.closed;
      } catch (e) {
        isClosed = false;
      }
      if (isClosed) {
        clearInterval(popupWatchTimer);
        popupWatchTimer = null;
        setPopupFlowCookie(false);
        if (
          !isRefreshingUi &&
          (!document.body || !document.body.classList.contains("logged-in"))
        ) {
          refreshUiAfterGoogleLogin("");
        }
      }
    }, 400);
  }

  function buildGooglePopupTargetUrl(linkEl) {
    var rawHref = linkEl.getAttribute("href") || linkEl.href || "";
    if (!rawHref || rawHref === "#") return "";

    var doneUrl = getDoneCallbackUrl();
    try {
      var parsed = new URL(rawHref, window.location.origin);
      parsed.searchParams.delete("display");
      parsed.searchParams.set("redirect", doneUrl);
      return parsed.toString();
    } catch (e) {
      var baseHref = rawHref.replace(/([?&])(redirect|display)=[^&]*(&|$)/g, "$1");
      var sep = baseHref.indexOf("?") !== -1 ? "&" : "?";
      return baseHref + sep + "redirect=" + encodeURIComponent(doneUrl);
    }
  }

  function handlePopupSignal(payload) {
    if (!payload || typeof payload !== "object") return;

    if (payload.type === "NSL_LOGIN_OK") {
      window._nslHasOpenedPopup = false;
      awaitingPopupLogin = false;
      setPopupFlowCookie(false);
      refreshUiAfterGoogleLogin("");
    } else if (payload.type === "NSL_LOGIN_ADMIN_BLOCKED") {
      window._nslHasOpenedPopup = false;
      awaitingPopupLogin = false;
      setPopupFlowCookie(false);
      showGlobalLoginToast(
        "Administrator accounts cannot log in with Google. Please use /wp-login.php."
      );
    } else if (payload.action === "redirect") {
      window._nslHasOpenedPopup = false;
      awaitingPopupLogin = false;
      setPopupFlowCookie(false);
      refreshUiAfterGoogleLogin(payload.href || "");
    }
  }

  // 1. Direct `window.opener.postMessage` listener from `/?nsl_done=1`
  window.addEventListener("message", function (event) {
    if (event.origin !== window.location.origin) return;
    if (!event.data || typeof event.data !== "object") return;
    handlePopupSignal(event.data);
  });

  // 2. BroadcastChannel listeners (handles COOP-isolated opener windows)
  if (typeof BroadcastChannel === "function") {
    try {
      var popupBc = new BroadcastChannel("nsl_popup_postmessage_fallback");
      popupBc.onmessage = function (event) {
        if (event && event.data) {
          handlePopupSignal(event.data);
        }
      };
    } catch (e) {}

    try {
      var legacyNslBc = new BroadcastChannel("nsl_login_broadcast_channel");
      legacyNslBc.onmessage = function (event) {
        if (event && event.data) {
          handlePopupSignal(event.data);
        }
      };
    } catch (e) {}
  }

  // 3. `storage` event listener fallback (works across tabs/popups even if BroadcastChannel/opener is restricted)
  window.addEventListener("storage", function (event) {
    if (event.key !== "enishi_nsl_popup_signal" || !event.newValue) return;
    try {
      var parsed = JSON.parse(event.newValue);
      handlePopupSignal(parsed);
    } catch (e) {}
  });

  // 4. Window focus fallback when user returns from the OAuth popup
  window.addEventListener("focus", function () {
    if (
      awaitingPopupLogin &&
      !isRefreshingUi &&
      (!document.body || !document.body.classList.contains("logged-in"))
    ) {
      // Check if popup already closed
      var closed = true;
      if (activePopup) {
        try {
          closed = !!activePopup.closed;
        } catch (e) {
          closed = true;
        }
      }
      if (closed) {
        awaitingPopupLogin = false;
        setPopupFlowCookie(false);
        refreshUiAfterGoogleLogin("");
      }
    }
  });

  // Intercept clicks on ALL Google Login buttons in the capture phase
  document.addEventListener(
    "click",
    function (e) {
      if (!e.target || typeof e.target.closest !== "function") return;

      var googleLink = e.target.closest(
        'a[data-plugin="nsl"][data-provider="google"], ' +
          'a[data-plugin="nsl"][href*="loginSocial=google"], ' +
          'a[href*="loginSocial=google"], ' +
          "a.social-google[href*=\"loginSocial=google\"]"
      );

      if (!googleLink) return;

      // Ignore unlink action if user is disconnecting account in profile settings
      if (googleLink.getAttribute("data-action") === "unlink") {
        return;
      }

      e.preventDefault();
      e.stopPropagation();
      if (typeof e.stopImmediatePropagation === "function") {
        e.stopImmediatePropagation();
      }

      installSeamlessGoogleLoginHook();

      if (activePopup && !activePopup.closed) {
        try {
          activePopup.focus();
          return;
        } catch (err) {}
      }

      var targetPopupUrl = buildGooglePopupTargetUrl(googleLink);
      if (!targetPopupUrl) return;

      var popupW =
        googleLink.getAttribute("data-popupwidth") || POPUP_WIDTH;
      var popupH =
        googleLink.getAttribute("data-popupheight") || POPUP_HEIGHT;

      setPopupFlowCookie(true);
      awaitingPopupLogin = true;
      window._nslHasOpenedPopup = true;

      activePopup = openCenteredGooglePopup(targetPopupUrl, popupW, popupH);

      if (!activePopup) {
        awaitingPopupLogin = false;
        window._nslHasOpenedPopup = false;
        setPopupFlowCookie(false);
        showGlobalLoginToast(
          "Popup was blocked by your browser. Please allow popups for this site to sign in without reloading the page."
        );
        return;
      }

      if (typeof activePopup.focus === "function") {
        try {
          activePopup.focus();
        } catch (err) {}
      }

      watchPopupUntilClosed(activePopup);
    },
    true
  );

  // Clean `?nsl_admin_blocked=1` query notice if present in URL
  try {
    var curParams = new URLSearchParams(window.location.search || "");
    if (curParams.get("nsl_admin_blocked") === "1") {
      showGlobalLoginToast(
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

  // Expose public helpers used across child-theme scripts
  window.ptRefreshHeaderMenu = function () {
    return refreshUiAfterGoogleLogin("");
  };
  window.ptInstallSeamlessGoogleLoginHook = installSeamlessGoogleLoginHook;

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", ensureGuestCreateGroupTab);
  } else {
    ensureGuestCreateGroupTab();
  }
})();
