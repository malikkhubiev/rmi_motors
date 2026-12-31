/**
 * Согласие на аналитические cookies / Яндекс.Метрику (Хубиев Мусса Магометович).
 * Флаг window.__REQUIRE_COOKIE_CONSENT__ задаётся из config.php через js/consent.php.
 * true (по умолчанию, если флаг не задан) — баннер обязателен до трекинга.
 * false — Метрика и трекинг сразу, без баннера.
 */
(function () {
  const VERSION = 2;
  const LS_KEY = "rmi_cookie_consent";
  const COOKIE = "rmi_analytics";
  const YM_ID = 114172766;
  const YEAR = 365 * 24 * 60 * 60;

  const analyticsReady = [];
  let metrikaStarted = false;

  function requireConsent() {
    return window.__REQUIRE_COOKIE_CONSENT__ !== false;
  }

  function readCookie(name) {
    try {
      const m = document.cookie.match(
        new RegExp("(?:^|; )" + name.replace(/([.$?*|{}()[\]\\/+^])/g, "\\$1") + "=([^;]*)")
      );
      return m ? decodeURIComponent(m[1]) : "";
    } catch {
      return "";
    }
  }

  function writeCookie(name, value, maxAge) {
    try {
      document.cookie =
        name +
        "=" +
        encodeURIComponent(value) +
        "; path=/; max-age=" +
        maxAge +
        "; SameSite=Lax";
    } catch {}
  }

  function readState() {
    try {
      const raw = localStorage.getItem(LS_KEY);
      if (!raw) return null;
      const data = JSON.parse(raw);
      if (!data || data.v !== VERSION || typeof data.analytics !== "boolean") return null;
      return data;
    } catch {
      return null;
    }
  }

  function saveState(analytics) {
    const data = {
      v: VERSION,
      analytics: !!analytics,
      at: new Date().toISOString(),
    };
    try {
      localStorage.setItem(LS_KEY, JSON.stringify(data));
    } catch {}
    writeCookie(COOKIE, analytics ? "1" : "0", YEAR);
    return data;
  }

  function hasDecision() {
    if (!requireConsent()) return true;
    return !!readState();
  }

  function hasAnalytics() {
    if (!requireConsent()) return true;
    const st = readState();
    return !!(st && st.analytics);
  }

  function flushAnalyticsReady() {
    while (analyticsReady.length) {
      const fn = analyticsReady.shift();
      try {
        fn();
      } catch {}
    }
  }

  function loadMetrika() {
    if (metrikaStarted) return;
    metrikaStarted = true;
    (function (m, e, t, r, i, k, a) {
      m[i] =
        m[i] ||
        function () {
          (m[i].a = m[i].a || []).push(arguments);
        };
      m[i].l = 1 * new Date();
      for (var j = 0; j < document.scripts.length; j++) {
        if (document.scripts[j].src === r) return;
      }
      k = e.createElement(t);
      a = e.getElementsByTagName(t)[0];
      k.async = 1;
      k.src = r;
      a.parentNode.insertBefore(k, a);
    })(window, document, "script", "https://mc.yandex.ru/metrika/tag.js?id=" + YM_ID, "ym");

    ym(YM_ID, "init", {
      ssr: true,
      webvisor: true,
      clickmap: true,
      ecommerce: "dataLayer",
      referrer: document.referrer,
      url: location.href,
      accurateTrackBounce: true,
      trackLinks: true,
    });
  }

  function clearAnalyticsIds() {
    try {
      localStorage.removeItem("rmi_vid");
      localStorage.removeItem("rmi_dwell_sec");
    } catch {}
    try {
      document.cookie = "rmi_vid=; path=/; max-age=0; SameSite=Lax";
    } catch {}
  }

  function applyAnalytics(enabled) {
    saveState(enabled);
    hideBanner();
    if (enabled) {
      loadMetrika();
      flushAnalyticsReady();
      try {
        document.dispatchEvent(new CustomEvent("rmi:analytics-consent", { detail: { ok: true } }));
      } catch {}
    } else {
      clearAnalyticsIds();
      try {
        document.dispatchEvent(new CustomEvent("rmi:analytics-consent", { detail: { ok: false } }));
      } catch {}
    }
  }

  function whenAnalytics(fn) {
    if (typeof fn !== "function") return;
    if (hasAnalytics()) {
      loadMetrika();
      try {
        fn();
      } catch {}
      return;
    }
    analyticsReady.push(fn);
  }

  function injectStyles() {
    if (document.getElementById("rmi-consent-style")) return;
    const style = document.createElement("style");
    style.id = "rmi-consent-style";
    style.textContent =
      "#rmi-consent{position:fixed;left:16px;right:16px;bottom:16px;z-index:12000;max-width:560px;margin:0 auto;background:#fff;color:#000;border:2px solid #000;box-shadow:0 18px 48px rgba(0,0,0,.18);padding:18px 18px 16px;font:400 14px/1.55 TikTokSans,system-ui,sans-serif}" +
      "#rmi-consent[hidden]{display:none!important}" +
      "#rmi-consent h2{font:600 18px/1.25 Widock,TikTokSans,sans-serif;margin:0 0 8px;letter-spacing:.04em;text-transform:uppercase}" +
      "#rmi-consent p{margin:0 0 12px;color:#222}" +
      "#rmi-consent a{color:#000;text-decoration:underline}" +
      "#rmi-consent .rmi-actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:4px}" +
      "#rmi-consent button{appearance:none;border:2px solid #000;cursor:pointer;font:600 11px/1 Widock,TikTokSans,sans-serif;letter-spacing:.12em;text-transform:uppercase;padding:14px 18px}" +
      "#rmi-consent .rmi-accept{background:#000;color:#fff}" +
      "#rmi-consent .rmi-reject{background:#fff;color:#000}" +
      "#rmi-consent-manage{position:fixed;right:14px;bottom:14px;z-index:11900;border:2px solid #000;background:#fff;color:#000;font:600 11px/1 Widock,TikTokSans,sans-serif;letter-spacing:.08em;text-transform:uppercase;padding:10px 12px;cursor:pointer}" +
      "#rmi-consent-manage[hidden]{display:none!important}" +
      "@media (max-width:560px){#rmi-consent{left:10px;right:10px;bottom:10px;padding:16px 14px}#rmi-consent .rmi-actions{flex-direction:column}#rmi-consent button{width:100%}}";
    document.head.appendChild(style);
  }

  function bannerHtml() {
    return (
      '<aside id="rmi-consent" role="dialog" aria-labelledby="rmi-consent-title" aria-live="polite">' +
      '<h2 id="rmi-consent-title">Файлы cookie и аналитика</h2>' +
      "<p>Мы используем необходимые технические средства работы сайта. Аналитические cookie и Яндекс.Метрику (включая вебвизор и карту кликов) включаем только после вашего согласия. Подробнее — в <a href=\"/privacy.html#cookies\">политике обработки персональных данных</a>.</p>" +
      '<div class="rmi-actions">' +
      '<button type="button" class="rmi-accept" data-rmi="accept">Принять аналитику</button>' +
      '<button type="button" class="rmi-reject" data-rmi="reject">Только необходимые</button>' +
      "</div></aside>"
    );
  }

  function ensureBanner() {
    injectStyles();
    let el = document.getElementById("rmi-consent");
    if (!el) {
      document.body.insertAdjacentHTML("beforeend", bannerHtml());
      el = document.getElementById("rmi-consent");
      el.addEventListener("click", function (e) {
        const btn = e.target.closest("[data-rmi]");
        if (!btn) return;
        const mode = btn.getAttribute("data-rmi");
        if (mode === "accept") applyAnalytics(true);
        if (mode === "reject") applyAnalytics(false);
      });
    }
    let manage = document.getElementById("rmi-consent-manage");
    if (!manage) {
      manage = document.createElement("button");
      manage.type = "button";
      manage.id = "rmi-consent-manage";
      manage.textContent = "Cookie";
      manage.hidden = true;
      manage.addEventListener("click", openBanner);
      document.body.appendChild(manage);
    }
    return el;
  }

  function hideBanner() {
    const el = document.getElementById("rmi-consent");
    if (el) el.hidden = true;
    const manage = document.getElementById("rmi-consent-manage");
    if (manage) manage.hidden = false;
  }

  function openBanner() {
    const el = ensureBanner();
    el.hidden = false;
    const manage = document.getElementById("rmi-consent-manage");
    if (manage) manage.hidden = true;
  }

  function boot() {
    if (!requireConsent()) {
      loadMetrika();
      flushAnalyticsReady();
      try {
        document.dispatchEvent(new CustomEvent("rmi:analytics-consent", { detail: { ok: true } }));
      } catch {}
      return;
    }
    injectStyles();
    if (hasAnalytics()) {
      loadMetrika();
      flushAnalyticsReady();
      ensureBanner();
      hideBanner();
      return;
    }
    if (hasDecision()) {
      ensureBanner();
      hideBanner();
      return;
    }
    ensureBanner();
  }

  window.RmiConsent = {
    VERSION,
    YM_ID,
    requireConsent,
    hasDecision,
    hasAnalytics,
    whenAnalytics,
    accept: function () {
      applyAnalytics(true);
    },
    reject: function () {
      applyAnalytics(false);
    },
    open: openBanner,
    loadMetrika: function () {
      if (hasAnalytics()) loadMetrika();
    },
  };

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", boot);
  } else {
    boot();
  }
})();
