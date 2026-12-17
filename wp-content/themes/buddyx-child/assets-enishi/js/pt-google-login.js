/**
 * Global Seamless Google Login (Nextend Social Login)
 * Intercepts NSL popup redirect so the page is NOT reloaded;
 * instead, verifies login status and reloads only the header/navigation menu.
 */
(function () {
  "use strict";

  // If this window IS the Google login popup and it just landed on a logged-in page,
  // notify the parent tab via BroadcastChannel and close this popup immediately.
  if (
    window.name === "nsl-social-connect" &&
    document.documentElement &&
    ((document.body && document.body.classList.contains("logged-in")) ||
      window.gmUserLoggedIn === true)
  ) {
    try {
      if (typeof BroadcastChannel === "function") {
        var doneBc = new BroadcastChannel("nsl_login_broadcast_channel");
        doneBc.postMessage({ action: "redirect", href: window.location.href });
        doneBc.close();
      }
    } catch (e) {}
    window.close();
    return;
  }

  var isHandlingLogin = false;
  var awaitingPopupLogin = false;

  function getAjaxUrl() {
    if (
      typeof ptGoogleLoginData !== "undefined" &&
      ptGoogleLoginData.ajaxUrl
    ) {
      return ptGoogleLoginData.ajaxUrl;
    }
    if (typeof ptMap !== "undefined" && ptMap.ajax_url) {
      return ptMap.ajax_url;
    }
    return "/wp-admin/admin-ajax.php";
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

  function refreshHeaderMenu() {
    var fetchUrl = window.location.href.split("#")[0];

    return fetch(fetchUrl, {
      method: "GET",
      credentials: "include",
      cache: "no-store",
    })
      .then(function (r) {
        if (!r.ok) throw new Error("Failed to fetch updated menu");
        return r.text();
      })
      .then(function (html) {
        var parser = new DOMParser();
        var doc = parser.parseFromString(html, "text/html");

        // Sync body logged-in state classes
        if (doc.body) {
          if (doc.body.classList.contains("logged-in")) {
            document.body.classList.add("logged-in");
            document.body.classList.remove("logged-out");
          }
        }

        // 1. Update mobile icons + profile/login area
        var newMobileIcons = doc.querySelector(
          "#site-navigation .buddypress-icons-wrapper.buddyx-mobile-icon"
        );
        var curMobileIcons = document.querySelector(
          "#site-navigation .buddypress-icons-wrapper.buddyx-mobile-icon"
        );
        if (newMobileIcons && curMobileIcons) {
          curMobileIcons.innerHTML = newMobileIcons.innerHTML;
        }

        // 2. Update desktop icons + profile/login area
        var newDesktopIcons = doc.querySelector(
          "#site-navigation .buddypress-icons-wrapper:not(.buddyx-mobile-icon)"
        );
        var curDesktopIcons = document.querySelector(
          "#site-navigation .buddypress-icons-wrapper:not(.buddyx-mobile-icon)"
        );
        if (newDesktopIcons && curDesktopIcons) {
          curDesktopIcons.innerHTML = newDesktopIcons.innerHTML;
        }

        // 3. Update mobile menu container (user profile, primary menu, mobile user menu)
        var newMobileMenu = doc.querySelector(
          "#site-navigation .buddyx-mobile-menu"
        );
        var curMobileMenu = document.querySelector(
          "#site-navigation .buddyx-mobile-menu"
        );
        if (newMobileMenu && curMobileMenu) {
          curMobileMenu.innerHTML = newMobileMenu.innerHTML;
        }

        // 4. Update desktop menu items & member level while preserving .gtranslate_wrapper
        var newDesktopMenu = doc.querySelector(
          "#site-navigation .buddyx-desktop-menu"
        );
        var curDesktopMenu = document.querySelector(
          "#site-navigation .buddyx-desktop-menu"
        );
        if (newDesktopMenu && curDesktopMenu) {
          var newPrimaryNav = newDesktopMenu.querySelector("#primary-menu");
          var curPrimaryNav = curDesktopMenu.querySelector("#primary-menu");
          if (newPrimaryNav && curPrimaryNav) {
            curPrimaryNav.innerHTML = newPrimaryNav.innerHTML;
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

        // 5. Update BuddyNext rail if present
        var newRail = doc.querySelector(".buddynext-rail");
        var curRail = document.querySelector(".buddynext-rail");
        if (newRail && curRail) {
          curRail.innerHTML = newRail.innerHTML;
        }

        // Re-init superfish dropdowns if available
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

        // Re-apply GTranslate UI dictionary translations to newly injected menu items
        if (typeof window.ptApplyMenuTranslations === "function") {
          window.ptApplyMenuTranslations();
        }
      })
      .catch(function () {});
  }

  function handleSeamlessGoogleLogin(redirectUrl) {
    if (isHandlingLogin) return;
    isHandlingLogin = true;

    var loginTextEl = document.getElementById("gmLoginRequiredText");
    var originalText = loginTextEl ? loginTextEl.innerHTML : "";
    if (loginTextEl) {
      loginTextEl.innerHTML =
        '<i class="fa-solid fa-spinner fa-spin"></i> Signing in with Google...';
    }

    // Remove Nextend redirect overlay if created
    var nslOverlay = document.getElementById("nsl-redirect-overlay");
    if (nslOverlay) nslOverlay.remove();

    var ajaxUrl = getAjaxUrl();

    function fetchLoginStatus() {
      return fetch(ajaxUrl + "?action=pt_check_login_status", {
        method: "GET",
        credentials: "include",
        cache: "no-store",
      }).then(function (r) {
        return r.json();
      });
    }

    fetchLoginStatus()
      .then(function (res) {
        if (res && res.success && res.data && res.data.logged_in) {
          return res;
        }
        // Retry once after a short delay in case auth cookies just settled
        return new Promise(function (resolve) {
          setTimeout(resolve, 350);
        }).then(fetchLoginStatus);
      })
      .then(function (res) {
        if (!res || !res.success || !res.data || !res.data.logged_in) {
          if (loginTextEl && originalText) {
            loginTextEl.innerHTML = originalText;
          }
          if (redirectUrl && redirectUrl.indexOf("nsl_admin_blocked=1") !== -1) {
            showGlobalLoginToast(
              "Administrator accounts cannot log in with Google. Please use /wp-login.php."
            );
            return;
          }
          // Only navigate if NSL explicitly requires an intermediate wp-login/register step
          if (
            redirectUrl &&
            (redirectUrl.indexOf("wp-login.php") !== -1 ||
              redirectUrl.indexOf("register") !== -1)
          ) {
            window.location.assign(redirectUrl);
          }
          return;
        }

        if (loginTextEl && originalText) {
          loginTextEl.innerHTML = originalText;
        }

        // Sync global logged-in flags across all pages without reloading
        document.body.classList.add("logged-in");
        document.body.classList.remove("logged-out");
        window.gmUserLoggedIn = true;
        if (window.ptLiveConfig) {
          window.ptLiveConfig.isLoggedIn = true;
          if (res.data.user_id) {
            window.ptLiveConfig.userId = res.data.user_id;
          }
          if (res.data.display_name) {
            window.ptLiveConfig.userName = res.data.display_name;
          }
        }

        return refreshHeaderMenu().then(function () {
          showGlobalLoginToast("Logged in successfully!");

          window.dispatchEvent(
            new CustomEvent("pt:google_login_success", {
              detail: res.data,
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
        isHandlingLogin = false;
      });
  }

  function installSeamlessGoogleLoginHook() {
    var customRedirect = function (url) {
      handleSeamlessGoogleLogin(url);
    };

    try {
      Object.defineProperty(window, "nslRedirect", {
        configurable: true,
        enumerable: true,
        get: function () {
          return customRedirect;
        },
        set: function () {
          // Keep customRedirect so Nextend Social Login does not reload the entire page
        },
      });
    } catch (e) {
      window.nslRedirect = customRedirect;
    }
  }

  window.ptRefreshHeaderMenu = refreshHeaderMenu;
  window.ptInstallSeamlessGoogleLoginHook = installSeamlessGoogleLoginHook;

  installSeamlessGoogleLoginHook();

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

  var lastNslPopup = null;
  var popupWatchTimer = null;

  function watchNslPopupClose(popup) {
    if (!popup) return;
    if (popupWatchTimer) {
      clearInterval(popupWatchTimer);
      popupWatchTimer = null;
    }
    var checks = 0;
    popupWatchTimer = setInterval(function () {
      checks++;
      if (checks > 600) {
        clearInterval(popupWatchTimer);
        popupWatchTimer = null;
        return;
      }
      if (popup.closed) {
        clearInterval(popupWatchTimer);
        popupWatchTimer = null;
        if (!isHandlingLogin && !document.body.classList.contains("logged-in")) {
          handleSeamlessGoogleLogin("");
        }
      }
    }, 400);
  }

  function openNslPopupFallback(url, title, w, h) {
    window._nslHasOpenedPopup = true;

    if (typeof BroadcastChannel === "function") {
      try {
        var bc = new BroadcastChannel("nsl_login_broadcast_channel");
        bc.onmessage = function (event) {
          if (
            window._nslHasOpenedPopup &&
            event.data &&
            event.data.action === "redirect"
          ) {
            window._nslHasOpenedPopup = false;
            var targetUrl = event.data.href;
            bc.close();
            if (typeof window.nslRedirect === "function") {
              window.nslRedirect(targetUrl);
            } else {
              window.location.assign(targetUrl);
            }
          }
        };
      } catch (err) {}
    }

    var width = parseInt(w, 10) || 600;
    var height = parseInt(h, 10) || 600;
    var screenX =
      window.screenX !== undefined ? window.screenX : window.screenLeft;
    var screenY =
      window.screenY !== undefined ? window.screenY : window.screenTop;
    var outerWidth =
      window.outerWidth !== undefined
        ? window.outerWidth
        : document.documentElement.clientWidth;
    var outerHeight =
      window.outerHeight !== undefined
        ? window.outerHeight
        : document.documentElement.clientHeight - 22;
    var left = parseInt(screenX + (outerWidth - width) / 2, 10);
    var top = parseInt(screenY + (outerHeight - height) / 2.5, 10);
    var features =
      "width=" +
      width +
      ",height=" +
      height +
      ",left=" +
      left +
      ",top=" +
      top +
      ",scrollbars=1,resizable=1,noopener";

    awaitingPopupLogin = true;
    var popup = window.open(url, title || "nsl-social-connect", features);
    if (popup && popup.focus) {
      popup.focus();
    }
    return popup;
  }

  function buildNslPopupUrl(linkEl) {
    var href = linkEl.href;
    if (!href) return "";

    try {
      var parsed = new URL(href, window.location.origin);
      var redirectTo = linkEl.getAttribute("data-redirect");
      if (!parsed.searchParams.has("redirect")) {
        if (redirectTo === "current") {
          parsed.searchParams.set("redirect", window.location.href);
        } else if (redirectTo) {
          parsed.searchParams.set("redirect", redirectTo);
        }
      }
      if (!parsed.searchParams.has("display")) {
        parsed.searchParams.set("display", "popup");
      }
      return parsed.toString();
    } catch (err) {
      var sep = href.indexOf("?") !== -1 ? "&" : "?";
      var next = href;
      if (href.indexOf("redirect=") === -1) {
        var dataRedirect = linkEl.getAttribute("data-redirect");
        if (dataRedirect === "current") {
          next += sep + "redirect=" + encodeURIComponent(window.location.href);
          sep = "&";
        } else if (dataRedirect) {
          next += sep + "redirect=" + encodeURIComponent(dataRedirect);
          sep = "&";
        }
      }
      if (next.indexOf("display=") === -1) {
        next += sep + "display=popup";
      }
      return next;
    }
  }

  // Global BroadcastChannel listener so NSL popup never forces a full page reload
  if (typeof BroadcastChannel === "function") {
    try {
      var globalNslBc = new BroadcastChannel("nsl_login_broadcast_channel");
      globalNslBc.onmessage = function (event) {
        if (event.data && event.data.action === "redirect") {
          window._nslHasOpenedPopup = false;
          awaitingPopupLogin = false;
          handleSeamlessGoogleLogin(event.data.href || "");
        }
      };
    } catch (err) {}
  }

  // Fallback when user returns to this tab after finishing login in the noopener popup
  window.addEventListener("focus", function () {
    if (
      awaitingPopupLogin &&
      !isHandlingLogin &&
      !document.body.classList.contains("logged-in")
    ) {
      awaitingPopupLogin = false;
      handleSeamlessGoogleLogin("");
    }
  });

  document.addEventListener(
    "click",
    function (e) {
      var nslLink = e.target
        ? e.target.closest(
            'a[data-plugin="nsl"][data-action="connect"], a[data-plugin="nsl"][data-action="link"], a[href*="loginSocial=google"]'
          )
        : null;

      if (nslLink) {
        e.preventDefault();
        e.stopPropagation();
        if (typeof e.stopImmediatePropagation === "function") {
          e.stopImmediatePropagation();
        }

        installSeamlessGoogleLoginHook();

        if (lastNslPopup && !lastNslPopup.closed) {
          try {
            lastNslPopup.focus();
            return;
          } catch (err) {}
        }

        var popupUrl = buildNslPopupUrl(nslLink);
        if (!popupUrl) return;

        var width = nslLink.getAttribute("data-popupwidth") || 600;
        var height = nslLink.getAttribute("data-popupheight") || 600;

        // Always open via our controlled noopener popup so NSL can NEVER reload the parent page
        lastNslPopup = openNslPopupFallback(
          popupUrl,
          "nsl-social-connect",
          width,
          height
        );

        if (lastNslPopup) {
          watchNslPopupClose(lastNslPopup);
        }
        return;
      }

      if (
        e.target.closest("#gmNextendGoogleLogin a") ||
        e.target.closest(".gm-login-btn")
      ) {
        installSeamlessGoogleLoginHook();
      }
    },
    true
  );

  function ensureGuestCreateGroupTab() {
    if (!document.body || document.body.classList.contains("logged-in")) {
      return;
    }
    var navUl = document.querySelector(
      ".pt-groups-top-bar ul.groups-nav, .groups-type-navs ul.groups-nav"
    );
    if (!navUl) {
      return;
    }
    if (navUl.querySelector("#groups-create, .create-group-nav, .group-create")) {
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

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", ensureGuestCreateGroupTab);
  } else {
    ensureGuestCreateGroupTab();
  }
})();
