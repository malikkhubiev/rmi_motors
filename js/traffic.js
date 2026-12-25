/** Уникальные визиты RMI: cookie + localStorage → /api/track.php
 *  Включается только после согласия на аналитику (RmiConsent). */
(function rmiTraffic() {
  const ATTR_KEY = "rmi_attr";
  const UTM_KEYS = ["utm_source", "utm_medium", "utm_campaign", "utm_content", "utm_term"];

  function clip(value, max) {
    return String(value || "").trim().slice(0, max || 255);
  }

  function parseAttr(raw) {
    try {
      if (!raw) return {};
      const data = JSON.parse(raw);
      return data && typeof data === "object" ? data : {};
    } catch {
      return {};
    }
  }

  function readStoredAttr() {
    let local = {};
    let session = {};
    try {
      local = parseAttr(localStorage.getItem(ATTR_KEY));
    } catch {}
    try {
      session = parseAttr(sessionStorage.getItem("rmi_utm"));
    } catch {}
    return Object.assign({}, session, local);
  }

  function writeStoredAttr(attr) {
    try {
      localStorage.setItem(ATTR_KEY, JSON.stringify(attr));
    } catch {}
    try {
      const utm = {};
      UTM_KEYS.forEach(function (key) {
        if (attr[key]) utm[key] = attr[key];
      });
      if (Object.keys(utm).length) {
        sessionStorage.setItem("rmi_utm", JSON.stringify(utm));
      }
    } catch {}
  }

  function isExternalReferrer(ref) {
    try {
      const url = new URL(ref);
      return !!url.host && url.host !== location.host;
    } catch {
      return false;
    }
  }

  function persistAttribution() {
    const stored = readStoredAttr();
    const next = Object.assign({}, stored);
    let changed = false;
    try {
      const params = new URLSearchParams(location.search);
      UTM_KEYS.forEach(function (key) {
        const value = clip(params.get(key) || "");
        if (!value) return;
        if (next[key] !== value) {
          next[key] = value;
          changed = true;
        }
      });
    } catch {}
    try {
      const ref = clip(document.referrer || "", 255);
      if (ref && isExternalReferrer(ref) && !next.referrer) {
        next.referrer = ref;
        changed = true;
      }
    } catch {}
    if (changed || next.utm_source || next.referrer) {
      writeStoredAttr(next);
    }
    return next;
  }

  persistAttribution();

  function currentAttribution() {
    const attr = persistAttribution();
    const payload = {};
    UTM_KEYS.forEach(function (key) {
      if (attr[key]) payload[key] = clip(attr[key]);
    });
    if (attr.referrer) payload.referrer = clip(attr.referrer, 255);
    return payload;
  }

  function startTraffic() {
    const COOKIE = "rmi_vid";
    const LS_VID = "rmi_vid";
    const LS_DWELL = "rmi_dwell_sec";
    const YEAR = 365 * 24 * 60 * 60;
    const PAGE_LANDING = window.PAGE_LANDING || "home";
    const PAGE_HIT_LANDINGS = { offer: 1, privacy: 1, consent: 1 };
    const TRACK_SCROLL_KEYS = {
      uslugi: 1,
      preimushestva: 1,
      zapisatsya: 1,
    };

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
    function writeCookie(name, value) {
      try {
        document.cookie =
          name + "=" + encodeURIComponent(value) + "; path=/; max-age=" + YEAR + "; SameSite=Lax";
      } catch {}
    }
    function readStoredDwell() {
      try {
        return Math.max(0, parseInt(localStorage.getItem(LS_DWELL) || "0", 10) || 0);
      } catch {
        return 0;
      }
    }
    function writeStoredDwell(sec) {
      try {
        localStorage.setItem(LS_DWELL, String(Math.max(0, Math.floor(sec))));
      } catch {}
    }
    function visitorId() {
      let id = "";
      try {
        id = localStorage.getItem(LS_VID) || "";
      } catch {}
      if (!id) id = readCookie(COOKIE);
      if (!id) {
        id = "v" + Math.random().toString(36).slice(2) + Date.now().toString(36);
      }
      try {
        localStorage.setItem(LS_VID, id);
      } catch {}
      writeCookie(COOKIE, id);
      return id;
    }

    const vid = visitorId();
    let baseDwell = readStoredDwell();
    let pageDwellSec = 0;
    let visibleSince = document.hidden ? null : Date.now();
    let lastSentDwell = baseDwell;
    const reachedSections = Object.create(null);
    let pendingSections = [];

    function pageLiveSec() {
      if (visibleSince == null) return 0;
      return Math.max(0, Math.floor((Date.now() - visibleSince) / 1000));
    }
    function activeDwell() {
      return baseDwell + pageDwellSec + pageLiveSec();
    }
    function flushToStorage() {
      if (visibleSince != null) {
        pageDwellSec += pageLiveSec();
        visibleSince = null;
      }
      baseDwell += pageDwellSec;
      pageDwellSec = 0;
      writeStoredDwell(baseDwell);
    }

    function send(extra) {
      const sec = activeDwell();
      writeStoredDwell(sec);
      const payload = Object.assign(
        {
          visitor_key: vid,
          dwell_sec: String(sec),
          landing: PAGE_LANDING,
        },
        currentAttribution(),
        extra || {}
      );
      if (PAGE_HIT_LANDINGS[PAGE_LANDING]) {
        payload["hit_" + PAGE_LANDING] = "1";
      }
      if (pendingSections.length) {
        payload.sections = pendingSections.join(",");
        pendingSections = [];
      }
      const body = new URLSearchParams(payload).toString();
      try {
        fetch("/api/track.php", {
          method: "POST",
          headers: { "Content-Type": "application/x-www-form-urlencoded;charset=UTF-8" },
          body,
          keepalive: true,
          credentials: "same-origin",
        }).catch(function () {});
      } catch {}
    }

    function maybeSendDwell(force) {
      const sec = activeDwell();
      writeStoredDwell(sec);
      const crossed10 = lastSentDwell < 10 && sec >= 10;
      const crossed60 = lastSentDwell < 60 && sec >= 60;
      if (!force && !crossed10 && !crossed60 && sec - lastSentDwell < 15) return;
      lastSentDwell = sec;
      send({ dwell_sec: sec });
    }

    function markSection(key) {
      if (!TRACK_SCROLL_KEYS[key] || reachedSections[key]) return;
      reachedSections[key] = true;
      pendingSections.push(key);
      send({ sections: pendingSections.join(",") });
    }

    (function observeSections() {
      const list = Array.isArray(window.PAGE_SECTIONS) ? window.PAGE_SECTIONS : [];
      const targets = [];
      list.forEach(function (item) {
        const key = item && item.key;
        const id = item && item.id;
        if (!key || !TRACK_SCROLL_KEYS[key] || !id) return;
        const el = document.getElementById(id);
        if (el) targets.push({ el: el, key: key });
      });
      if (!targets.length) return;
      if (!("IntersectionObserver" in window)) {
        targets.forEach(function (t) {
          markSection(t.key);
        });
        return;
      }
      const io = new IntersectionObserver(
        function (entries) {
          entries.forEach(function (e) {
            if (!e.isIntersecting) return;
            const hit = targets.find(function (t) {
              return t.probe === e.target || t.el === e.target;
            });
            if (!hit) return;
            markSection(hit.key);
            io.unobserve(e.target);
          });
        },
        { threshold: 0, rootMargin: "0px 0px -35% 0px" }
      );
      targets.forEach(function (t) {
        const probe = t.el.querySelector("h1, h2, h3, .benefit-title, .service-category") || t.el;
        t.probe = probe;
        io.observe(probe);
      });
    })();

    document.addEventListener("visibilitychange", function () {
      if (document.hidden) {
        flushToStorage();
        maybeSendDwell(true);
      } else {
        visibleSince = Date.now();
        baseDwell = readStoredDwell();
        pageDwellSec = 0;
      }
    });
    window.addEventListener("pagehide", function () {
      flushToStorage();
      maybeSendDwell(true);
    });

    send();
    setInterval(function () {
      maybeSendDwell(false);
    }, 5000);
  }

  function runWhenAnalytics(fn) {
    if (window.RmiConsent && typeof window.RmiConsent.whenAnalytics === "function") {
      window.RmiConsent.whenAnalytics(fn);
      return;
    }
    fn();
  }

  runWhenAnalytics(startTraffic);
})();
