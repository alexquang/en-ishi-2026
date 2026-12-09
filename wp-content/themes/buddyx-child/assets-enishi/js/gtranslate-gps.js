/**
 * Official GTranslate WordPress Plugin Companion (GTranslate v5.x / lib.min.js)
 * - Connects the header custom flag + uppercase dropdown (.pt-gt-custom) directly to the
 *   official GTranslate WordPress plugin (.gt_selector / __GT.translator / __GT_TRANSLATE_LANGS).
 * - Cleans up legacy googtrans cookies across all domain levels so old sessions never conflict.
 * - Supports automatic first-visit country detection without overriding manual user choices.
 */
(function () {
  "use strict";

  var GT_STORAGE_KEY = "__GT_TRANSLATE_LANGS";
  var USER_LANG_KEY = "pt_gtranslate_selected_lang";
  var USER_MANUAL_KEY = "pt_gtranslate_user_manual";
  var AUTO_COUNTRY_KEY = "pt_gtranslate_auto_country";
  var GT_LIB_SRC = "https://cdn.gtranslate.net/widgets/latest/lib.min.js";

  var cfg = typeof window.ptGTranslateData === "object" && window.ptGTranslateData
    ? window.ptGTranslateData
    : {};
  var defaultLang = cfg.defaultLang || "en";
  var useNativeNames = cfg.nativeNames !== false;
  var flagsBaseUrl = cfg.flagsBaseUrl || "/wp-content/plugins/gtranslate/flags/svg/";
  if (flagsBaseUrl.charAt(flagsBaseUrl.length - 1) !== "/") {
    flagsBaseUrl += "/";
  }

  var langNamesEnglish = {
    af: "Afrikaans", sq: "Albanian", am: "Amharic", ar: "Arabic", hy: "Armenian",
    az: "Azerbaijani", eu: "Basque", be: "Belarusian", bn: "Bengali", bs: "Bosnian",
    bg: "Bulgarian", ca: "Catalan", ceb: "Cebuano", ny: "Chichewa", "zh-CN": "Chinese (Simplified)",
    "zh-TW": "Chinese (Traditional)", co: "Corsican", hr: "Croatian", cs: "Czech", da: "Danish",
    nl: "Dutch", en: "English", eo: "Esperanto", et: "Estonian", tl: "Filipino",
    fi: "Finnish", fr: "French", fy: "Frisian", gl: "Galician", ka: "Georgian",
    de: "German", el: "Greek", gu: "Gujarati", ht: "Haitian Creole", ha: "Hausa",
    haw: "Hawaiian", iw: "Hebrew", hi: "Hindi", hmn: "Hmong", hu: "Hungarian",
    is: "Icelandic", ig: "Igbo", id: "Indonesian", ga: "Irish", it: "Italian",
    ja: "Japanese", jw: "Javanese", kn: "Kannada", kk: "Kazakh", km: "Khmer",
    ko: "Korean", ku: "Kurdish (Kurmanji)", ky: "Kyrgyz", lo: "Lao", la: "Latin",
    lv: "Latvian", lt: "Lithuanian", lb: "Luxembourgish", mk: "Macedonian", mg: "Malagasy",
    ms: "Malay", ml: "Malayalam", mt: "Maltese", mi: "Maori", mr: "Marathi",
    mn: "Mongolian", my: "Myanmar (Burmese)", ne: "Nepali", no: "Norwegian", ps: "Pashto",
    fa: "Persian", pl: "Polish", pt: "Portuguese", pa: "Punjabi", ro: "Romanian",
    ru: "Russian", sm: "Samoan", gd: "Scottish Gaelic", sr: "Serbian", st: "Sesotho",
    sn: "Shona", sd: "Sindhi", si: "Sinhala", sk: "Slovak", sl: "Slovenian",
    so: "Somali", es: "Spanish", su: "Sundanese", sw: "Swahili", sv: "Swedish",
    tg: "Tajik", ta: "Tamil", te: "Telugu", th: "Thai", tr: "Turkish",
    uk: "Ukrainian", ur: "Urdu", uz: "Uzbek", vi: "Vietnamese", cy: "Welsh",
    xh: "Xhosa", yi: "Yiddish", yo: "Yoruba", zu: "Zulu"
  };

  var langNamesNative = {
    af: "Afrikaans", sq: "Shqip", am: "\u12a0\u121b\u122d\u129b", ar: "\u0627\u0644\u0639\u0631\u0628\u064a\u0629",
    hy: "\u0540\u0561\u0575\u0565\u0580\u0565\u0576", az: "Az\u0259rbaycan dili", eu: "Euskara",
    be: "\u0411\u0435\u043b\u0430\u0440\u0443\u0441\u043a\u0430\u044f \u043c\u043e\u0432\u0430",
    bn: "\u09ac\u09be\u0982\u09b2\u09be", bs: "Bosanski", bg: "\u0411\u044a\u043b\u0433\u0430\u0440\u0441\u043a\u0438",
    ca: "Catal\u00e0", ceb: "Cebuano", ny: "Chichewa", "zh-CN": "\u7b80\u4f53\u4e2d\u6587",
    "zh-TW": "\u7e41\u9ad4\u4e2d\u6587", co: "Corsu", hr: "Hrvatski", cs: "\u010ce\u0161tina",
    da: "Dansk", nl: "Nederlands", en: "English", eo: "Esperanto", et: "Eesti",
    tl: "Filipino", fi: "Suomi", fr: "Fran\u00e7ais", fy: "Frysk", gl: "Galego",
    ka: "\u10e5\u10d0\u10e0\u10d7\u10e3\u10da\u10d8", de: "Deutsch", el: "\u0395\u03bb\u03bb\u03b7\u03bd\u03b9\u03ba\u03ac",
    gu: "\u0a97\u0ac1\u0a9c\u0ab0\u0abe\u0aa4\u0ac0", ht: "Kreyol ayisyen", ha: "Harshen Hausa",
    haw: "\u014clelo Hawai\u02bbi", iw: "\u05e2\u05b4\u05d1\u05b0\u05e8\u05b4\u05d9\u05ea",
    hi: "\u0939\u093f\u0928\u094d\u0926\u0940", hmn: "Hmong", hu: "Magyar", is: "\u00cdslenska",
    ig: "Igbo", id: "Bahasa Indonesia", ga: "Gaeilge", it: "Italiano", ja: "\u65e5\u672c\u8a9e",
    jw: "Basa Jawa", kn: "\u0c95\u0ca8\u0ccd\u0ca8\u0ca1", kk: "\u049a\u0430\u0437\u0430\u049b \u0442\u0456\u043b\u0456",
    km: "\u1797\u17b6\u179f\u17b6\u1781\u17d2\u1798\u17c2\u179a", ko: "\ud55c\uad6d\uc5b4",
    ku: "\u0643\u0648\u0631\u062f\u06cc", ky: "\u041a\u044b\u0440\u0433\u044b\u0437\u0447\u0430",
    lo: "\u0e9e\u0eb2\u0eaa\u0eb2\u0ea5\u0eb2\u0ea7", la: "Latin", lv: "Latvie\u0161u valoda",
    lt: "Lietuvi\u0173 kalba", lb: "L\u00ebtzebuergesch", mk: "\u041c\u0430\u043a\u0435\u0434\u043e\u043d\u0441\u043a\u0438 \u0458\u0430\u0437\u0438\u043a",
    mg: "Malagasy", ms: "Bahasa Melayu", ml: "\u0d2e\u0d32\u0d2f\u0d3e\u0d33\u0d02", mt: "Maltese",
    mi: "Te Reo M\u0101ori", mr: "\u092e\u0930\u093e\u0920\u0940", mn: "\u041c\u043e\u043d\u0433\u043e\u043b",
    my: "\u1017\u1019\u102c\u1005\u102c", ne: "\u0928\u0947\u092a\u093e\u0932\u0940", no: "Norsk bokm\u00e5l",
    ps: "\u067e\u069a\u062a\u0648", fa: "\u0641\u0627\u0631\u0633\u06cc", pl: "Polski", pt: "Portuguese",
    pa: "\u0a2a\u0a70\u0a1c\u0a3e\u0a2c\u0a40", ro: "Rom\u00e2n\u0103", ru: "\u0420\u0443\u0441\u0441\u043a\u0438\u0439",
    sm: "Samoan", gd: "G\u00e0idhlig", sr: "\u0421\u0440\u043f\u0441\u043a\u0438 \u0458\u0435\u0437\u0438\u043a",
    st: "Sesotho", sn: "Shona", sd: "\u0633\u0646\u068c\u064a", si: "\u0dc3\u0dd2\u0d82\u0dc4\u0dbd",
    sk: "Sloven\u010dina", sl: "Sloven\u0161\u010dina", so: "Afsoomaali", es: "Espa\u00f1ol",
    su: "Basa Sunda", sw: "Kiswahili", sv: "Svenska", tg: "\u0422\u043e\u04b7\u0438\u043a\u04e3",
    ta: "\u0ba4\u0bae\u0bbf\u0bb4\u0bcd", te: "\u0c24\u0c46\u0c32\u0c41\u0c17\u0c41", th: "\u0e44\u0e17\u0e22",
    tr: "T\u00fcrk\u00e7e", uk: "\u0423\u043a\u0440\u0430\u0457\u043d\u0441\u044c\u043a\u0430",
    ur: "\u0627\u0631\u062f\u0648", uz: "O\u2018zbekcha", vi: "Ti\u1ebfng Vi\u1ec7t", cy: "Cymraeg",
    xh: "isiXhosa", yi: "\u05d9\u05d9\u05d3\u05d9\u05e9", yo: "Yor\u00f9b\u00e1", zu: "Zulu"
  };

  var countryToLanguage = {
    AF: "ps", AL: "sq", DZ: "ar", AD: "ca", AO: "pt", AM: "hy", AZ: "az",
    AR: "es", AU: "en", AT: "de", BH: "ar", BD: "bn", BY: "be", BE: "nl",
    BO: "es", BA: "bs", BR: "pt", BG: "bg", KH: "km", CM: "fr", CA: "en",
    CL: "es", CN: "zh-CN", CO: "es", CR: "es", HR: "hr", CZ: "cs", DK: "da",
    DO: "es", EC: "es", EG: "ar", EE: "et", FI: "fi", FR: "fr", GE: "ka",
    DE: "de", GH: "en", GR: "el", GT: "es", HK: "zh-TW", HU: "hu", IS: "is",
    IN: "hi", ID: "id", IQ: "ar", IE: "en", IL: "iw", IT: "it", JP: "ja",
    JO: "ar", KE: "en", KR: "ko", KW: "ar", LA: "lo", LV: "lv", LB: "ar",
    LT: "lt", LU: "fr", MY: "ms", MV: "en", MX: "es", MD: "ro", MN: "mn",
    MA: "ar", MM: "my", NP: "ne", NL: "nl", NZ: "en", NI: "es", NG: "en",
    NO: "no", OM: "ar", PK: "ur", PA: "es", PY: "es", PE: "es", PH: "tl",
    PL: "pl", PT: "pt", QA: "ar", RO: "ro", RU: "ru", SA: "ar", RS: "sr",
    SG: "en", SK: "sk", SI: "sl", ZA: "en", ES: "es", LK: "si", SE: "sv",
    CH: "de", TW: "zh-TW", TZ: "sw", TH: "th", TN: "ar", TR: "tr", UA: "uk",
    AE: "ar", GB: "en", US: "en", UY: "es", UZ: "uz", VE: "es", VN: "vi",
    YE: "ar"
  };

  var langLabels = useNativeNames ? langNamesNative : langNamesEnglish;
  var activeLanguage = defaultLang;
  var pendingWaitTimer = null;
  var isSyncingSelect = false;

  document.documentElement.classList.remove("pt-gtranslate-loading");

  function clearLegacyGoogTransCookies() {
    try {
      if (!document.cookie || document.cookie.indexOf("googtrans=") === -1) return;
      var exp = "expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/";
      document.cookie = "googtrans=; " + exp + ";";
      var hostParts = (window.location.hostname || "").split(".");
      for (var i = 0; i < hostParts.length - 1; i++) {
        var dom = hostParts.slice(i).join(".");
        document.cookie = "googtrans=; " + exp + "; domain=" + dom + ";";
        document.cookie = "googtrans=; " + exp + "; domain=." + dom + ";";
      }
    } catch (e) {}
  }

  function getFlagUrl(lang) {
    if (lang === "en") {
      return flagsBaseUrl + "en-us.svg";
    }
    return flagsBaseUrl + lang + ".svg";
  }

  function getLangLabelUpper(lang) {
    return String(langLabels[lang] || langNamesEnglish[lang] || lang).toUpperCase();
  }

  function getStoredLanguage() {
    try {
      var isManual = localStorage.getItem(USER_MANUAL_KEY) === "1";
      var manualLang = localStorage.getItem(USER_LANG_KEY);
      if (isManual && manualLang && langNamesEnglish[manualLang]) {
        return manualLang;
      }
      var gtRaw = localStorage.getItem(GT_STORAGE_KEY);
      if (gtRaw) {
        var gtObj = JSON.parse(gtRaw);
        if (gtObj && typeof gtObj.tgtLang === "string" && langNamesEnglish[gtObj.tgtLang]) {
          return gtObj.tgtLang;
        }
      }
      if (manualLang && langNamesEnglish[manualLang]) {
        return manualLang;
      }
    } catch (e) {}
    return "";
  }

  function getManualLanguage() {
    try {
      if (localStorage.getItem(USER_MANUAL_KEY) === "1") {
        var manualLang = localStorage.getItem(USER_LANG_KEY);
        if (manualLang && langNamesEnglish[manualLang]) return manualLang;
      }
    } catch (e) {}
    return "";
  }

  function persistLanguageState(lang, isManual) {
    try {
      localStorage.setItem(USER_LANG_KEY, lang);
      if (isManual) {
        localStorage.setItem(USER_MANUAL_KEY, "1");
      } else {
        localStorage.removeItem(USER_MANUAL_KEY);
      }
      if (lang === defaultLang) {
        localStorage.removeItem(GT_STORAGE_KEY);
      } else {
        localStorage.setItem(
          GT_STORAGE_KEY,
          JSON.stringify({ srcLang: defaultLang, tgtLang: lang })
        );
      }
    } catch (e) {}
  }

  function ensureGTranslateLibLoaded() {
    if (window.__GT && window.__GT.translator) {
      return;
    }
    if (!window.gt_translate_script) {
      var existing = document.querySelector('script[src*="cdn.gtranslate.net/widgets/latest/lib.min.js"]');
      if (existing) {
        window.gt_translate_script = existing;
      } else {
        var s = document.createElement("script");
        s.src = GT_LIB_SRC;
        s.async = true;
        window.gt_translate_script = s;
        (document.body || document.documentElement).appendChild(s);
      }
    }
  }

  function executeGTranslate(sourceLang, targetLang) {
    var src = sourceLang || defaultLang;
    var tgt = targetLang || defaultLang;

    // If reverting to default language and translator library was never loaded, nothing in DOM was translated
    if (
      src === tgt &&
      !(window.__GT && window.__GT.translator) &&
      !window.gt_translate_script
    ) {
      return;
    }

    ensureGTranslateLibLoaded();

    if (window.__GT && window.__GT.translator && window.__GT.translator.libReady) {
      window.__GT.translator.translate(src, tgt);
      return;
    }

    if (pendingWaitTimer) {
      clearInterval(pendingWaitTimer);
      pendingWaitTimer = null;
    }

    var attempts = 0;
    pendingWaitTimer = setInterval(function () {
      attempts++;
      if (window.__GT && window.__GT.translator && window.__GT.translator.libReady) {
        clearInterval(pendingWaitTimer);
        pendingWaitTimer = null;
        window.__GT.translator.translate(src, tgt);
      } else if (attempts >= 250) {
        clearInterval(pendingWaitTimer);
        pendingWaitTimer = null;
      }
    }, 50);
  }

  function syncAllLanguageUI(lang) {
    if (!lang || !langNamesEnglish[lang]) return;
    var pairValue = defaultLang + "|" + lang;
    var upperLabel = getLangLabelUpper(lang);
    var flagSrc = getFlagUrl(lang);

    isSyncingSelect = true;
    try {
      document.querySelectorAll(".gt_selector").forEach(function (sel) {
        sel.classList.add("notranslate");
        sel.setAttribute("translate", "no");
        sel.value = pairValue;
        for (var i = 0; i < sel.options.length; i++) {
          var isMatch = sel.options[i].value === pairValue;
          sel.options[i].selected = isMatch;
          if (isMatch) {
            sel.selectedIndex = i;
          }
        }
      });
    } finally {
      isSyncingSelect = false;
    }

    document.querySelectorAll(".pt-gt-custom").forEach(function (wrap) {
      var flagImg = wrap.querySelector(".pt-gt-trigger .pt-gt-flag");
      var labelEl = wrap.querySelector(".pt-gt-trigger .pt-gt-label");
      if (flagImg) flagImg.src = flagSrc;
      if (labelEl) labelEl.textContent = upperLabel;
      wrap.querySelectorAll(".pt-gt-option").forEach(function (opt) {
        var isOptMatch = opt.getAttribute("data-lang") === lang;
        opt.classList.toggle("is-selected", isOptMatch);
        opt.setAttribute("aria-selected", isOptMatch ? "true" : "false");
      });
    });
  }

  function applyLanguage(lang, isManual) {
    if (!lang || !langNamesEnglish[lang]) return;
    activeLanguage = lang;
    clearLegacyGoogTransCookies();
    persistLanguageState(lang, Boolean(isManual));
    syncAllLanguageUI(lang);
    executeGTranslate(defaultLang, lang);
  }

  function installDoGTranslateOverride() {
    window.doGTranslate = function (langPair) {
      if (!langPair) return;
      if (typeof langPair === "object" && langPair.value) {
        langPair = langPair.value;
      }
      if (typeof langPair !== "string" || langPair.indexOf("|") === -1) return;
      var parts = langPair.split("|");
      var src = parts[0] || defaultLang;
      var tgt = parts[1] || defaultLang;
      activeLanguage = tgt;
      clearLegacyGoogTransCookies();
      persistLanguageState(tgt, true);
      syncAllLanguageUI(tgt);
      executeGTranslate(src, tgt);
    };
  }

  function enhanceGTranslateWrappers() {
    installDoGTranslateOverride();

    document.querySelectorAll(".gtranslate_wrapper").forEach(function (wrapper) {
      wrapper.classList.add("notranslate");
      wrapper.setAttribute("translate", "no");

      var selEl = wrapper.querySelector("select.gt_selector");
      if (!selEl) return;

      selEl.classList.add("notranslate");
      selEl.setAttribute("translate", "no");

      if (!wrapper.querySelector(".pt-gt-custom")) {
        var langs = [];
        for (var i = 0; i < selEl.options.length; i++) {
          var val = selEl.options[i].value || "";
          if (val.indexOf("|") !== -1) {
            var code = val.split("|")[1];
            if (code && langs.indexOf(code) === -1) {
              langs.push(code);
            }
          }
        }
        if (langs.length === 0) {
          langs = Object.keys(langNamesEnglish);
        }

        var current = activeLanguage || getStoredLanguage() || defaultLang;

        var customWrap = document.createElement("div");
        customWrap.className = "pt-gt-custom notranslate";
        customWrap.setAttribute("translate", "no");

        var triggerBtn = document.createElement("button");
        triggerBtn.type = "button";
        triggerBtn.className = "pt-gt-trigger notranslate";
        triggerBtn.setAttribute("translate", "no");
        triggerBtn.setAttribute("aria-haspopup", "listbox");
        triggerBtn.setAttribute("aria-expanded", "false");
        triggerBtn.innerHTML =
          '<img class="pt-gt-flag" src="' + getFlagUrl(current) + '" alt="" />' +
          '<span class="pt-gt-label notranslate" translate="no">' + getLangLabelUpper(current) + "</span>" +
          '<svg class="pt-gt-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>';

        var menuEl = document.createElement("div");
        menuEl.className = "pt-gt-menu notranslate";
        menuEl.setAttribute("translate", "no");
        menuEl.setAttribute("role", "listbox");

        langs.forEach(function (code) {
          var optBtn = document.createElement("button");
          optBtn.type = "button";
          optBtn.className = "pt-gt-option notranslate" + (code === current ? " is-selected" : "");
          optBtn.setAttribute("translate", "no");
          optBtn.setAttribute("role", "option");
          optBtn.setAttribute("aria-selected", code === current ? "true" : "false");
          optBtn.setAttribute("data-lang", code);
          optBtn.setAttribute("data-value", defaultLang + "|" + code);
          optBtn.innerHTML =
            '<img class="pt-gt-flag" src="' + getFlagUrl(code) + '" loading="lazy" alt="" />' +
            '<span class="pt-gt-opt-text notranslate" translate="no">' + getLangLabelUpper(code) + "</span>";

          optBtn.addEventListener("click", function (ev) {
            ev.preventDefault();
            ev.stopPropagation();
            customWrap.classList.remove("is-open");
            triggerBtn.setAttribute("aria-expanded", "false");
            applyLanguage(code, true);
          });

          menuEl.appendChild(optBtn);
        });

        triggerBtn.addEventListener("click", function (ev) {
          ev.preventDefault();
          ev.stopPropagation();
          ensureGTranslateLibLoaded();
          var isOpen = customWrap.classList.toggle("is-open");
          triggerBtn.setAttribute("aria-expanded", isOpen ? "true" : "false");
        });

        triggerBtn.addEventListener("pointerenter", ensureGTranslateLibLoaded, { once: true });

        customWrap.appendChild(triggerBtn);
        customWrap.appendChild(menuEl);
        wrapper.appendChild(customWrap);
      }
    });

    syncAllLanguageUI(activeLanguage);
  }

  document.addEventListener("change", function (e) {
    if (isSyncingSelect) return;
    var target = e.target;
    if (target && target.classList && target.classList.contains("gt_selector")) {
      var val = target.value || "";
      if (val.indexOf("|") !== -1) {
        var lang = val.split("|")[1];
        if (lang) {
          applyLanguage(lang, true);
        }
      }
    }
  });

  document.addEventListener("click", function (ev) {
    if (!ev.target || !ev.target.closest || !ev.target.closest(".pt-gt-custom")) {
      document.querySelectorAll(".pt-gt-custom.is-open").forEach(function (wrap) {
        wrap.classList.remove("is-open");
        var btn = wrap.querySelector(".pt-gt-trigger");
        if (btn) btn.setAttribute("aria-expanded", "false");
      });
    }
  });

  document.addEventListener("keydown", function (ev) {
    if (ev.key === "Escape") {
      document.querySelectorAll(".pt-gt-custom.is-open").forEach(function (wrap) {
        wrap.classList.remove("is-open");
        var btn = wrap.querySelector(".pt-gt-trigger");
        if (btn) btn.setAttribute("aria-expanded", "false");
      });
    }
  });

  function detectVisitorCountry() {
    return new Promise(function (resolve) {
      if (cfg.serverCountry) {
        resolve(cfg.serverCountry);
        return;
      }

      var ajaxUrl = cfg.ajaxUrl || "/wp-admin/admin-ajax.php";
      var resolved = false;
      function finish(code) {
        if (resolved) return;
        resolved = true;
        resolve(code);
      }

      fetch(ajaxUrl + "?action=pt_detect_country", { credentials: "same-origin" })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (res && res.success && res.data && res.data.country) {
            finish(res.data.country);
          }
        })
        .catch(function () {});

      setTimeout(function () {
        if (!resolved) {
          var navLang = (navigator.language || navigator.userLanguage || "").toLowerCase();
          if (navLang.indexOf("vi") === 0) finish("VN");
          else if (navLang.indexOf("ja") === 0) finish("JP");
          else if (navLang.indexOf("ko") === 0) finish("KR");
          else if (navLang.indexOf("zh") === 0) finish("CN");
          else if (navLang.indexOf("th") === 0) finish("TH");
          else finish("US");
        }
      }, 1000);
    });
  }

  function installLivestampGTranslateGuard() {
    if (typeof window.jQuery !== "function") return;
    window.jQuery(document).on("change.livestamp", function (e, from, to) {
      var $el = window.jQuery(e.target);
      if ($el.data("ptLivestampLast") === to) {
        e.preventDefault();
        return;
      }
      $el.data("ptLivestampLast", to);
    });
  }

  function boot() {
    clearLegacyGoogTransCookies();
    installLivestampGTranslateGuard();

    var manualLang = getManualLanguage();
    if (manualLang) {
      activeLanguage = manualLang;
    }

    enhanceGTranslateWrappers();

    // Watch briefly in case deferred gt_widget_script_* populates .gtranslate_wrapper right after boot
    var retries = 0;
    var watchTimer = setInterval(function () {
      retries++;
      enhanceGTranslateWrappers();
      if (document.querySelector(".gtranslate_wrapper .pt-gt-custom") || retries >= 25) {
        clearInterval(watchTimer);
      }
    }, 100);

    if (manualLang) {
      applyLanguage(manualLang, true);
      return;
    }

    detectVisitorCountry().then(function (countryCode) {
      // Re-check in case user manually clicked a language while detection was running
      if (getManualLanguage()) return;
      var cc = String(countryCode || "").toUpperCase().trim();
      var autoLang = countryToLanguage[cc] || defaultLang;
      try {
        localStorage.setItem(AUTO_COUNTRY_KEY, cc);
      } catch (e) {}
      applyLanguage(autoLang, false);
    });
  }

  window.ptSetGTranslateLanguage = function (lang) {
    applyLanguage(lang, true);
  };

  window.ptApplyMenuTranslations = function () {
    enhanceGTranslateWrappers();
    if (activeLanguage && activeLanguage !== defaultLang) {
      executeGTranslate(defaultLang, activeLanguage);
    }
  };

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", boot);
  } else {
    boot();
  }
})();
