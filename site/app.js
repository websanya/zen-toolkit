(function () {
  "use strict";

  var KEY = "zen-toolkit-theme";
  var ORDER = ["system", "light", "dark"];

  function handleLegacyLangParam() {
    try {
      var params = new URLSearchParams(window.location.search);
      var lang = params.get("lang");
      if (!lang) return;
      var htmlLang = (document.documentElement.getAttribute("lang") || "en").toLowerCase();
      var rawBase = document.documentElement.getAttribute("data-asset-base") || "";
      // Allowlist: rejects protocol-relative, foreign and unknown bases. Add any other shipped base here.
      if (rawBase !== "" && rawBase !== "../") return;
      // Only string literals reach the URL, never the DOM value itself.
      var base = rawBase === "../" ? "../" : "";
      var path;
      if (lang === "ru" && htmlLang !== "ru") {
        path = base + "ru/";
      } else if (lang === "en" && htmlLang !== "en") {
        path = base || "../";
      } else {
        return;
      }
      // Resolve against the current page, not the bare origin, so subdirectory hosting keeps working.
      var target = new URL(path, window.location.href);
      if (target.origin !== window.location.origin) return;
      target.hash = window.location.hash;
      window.location.replace(target.href);
    } catch (e) {
      // Leave current document untouched.
    }
  }

  function resolveTheme(pref) {
    if (pref === "dark") return "dark";
    if (pref === "light") return "light";
    return window.matchMedia && window.matchMedia("(prefers-color-scheme: dark)").matches
      ? "dark"
      : "light";
  }

  function applyTheme(pref) {
    var resolved = resolveTheme(pref);
    var schemeMeta = document.querySelector('meta[name="color-scheme"]');
    if (schemeMeta) schemeMeta.setAttribute("content", pref === "system" ? "light dark" : pref);
    document.documentElement.setAttribute("data-theme", resolved);
    document.documentElement.setAttribute("data-theme-pref", pref);
    document.documentElement.style.colorScheme = resolved;
    var meta = document.getElementById("meta-theme-color");
    if (meta) meta.setAttribute("content", resolved === "dark" ? "#141122" : "#f4ede0");
    var btn = document.getElementById("theme-toggle");
    if (btn) {
      var label = btn.getAttribute("data-label-" + pref) || pref;
      btn.textContent = label;
      btn.setAttribute("aria-pressed", resolved === "dark" ? "true" : "false");
    }
  }

  function initThemeToggle() {
    var btn = document.getElementById("theme-toggle");
    if (!btn) return;
    var current = document.documentElement.getAttribute("data-theme-pref") || "system";
    applyTheme(current);
    btn.addEventListener("click", function () {
      var cur = document.documentElement.getAttribute("data-theme-pref") || "system";
      var next = ORDER[(ORDER.indexOf(cur) + 1) % ORDER.length];
      try {
        if (next === "system") {
          localStorage.removeItem(KEY);
        } else {
          localStorage.setItem(KEY, next);
        }
      } catch (e) {
        // Ignore storage errors in private browsing modes.
      }
      applyTheme(next);
    });
    window.addEventListener("storage", function (ev) {
      if (ev.key !== KEY) return;
      var val = ev.newValue;
      var pref = (val === "light" || val === "dark") ? val : "system";
      applyTheme(pref);
    });
    if (window.matchMedia) {
      var mq = window.matchMedia("(prefers-color-scheme: dark)");
      var onMediaChange = function () {
        var cur = document.documentElement.getAttribute("data-theme-pref") || "system";
        if (cur === "system") applyTheme("system");
      };
      if (mq.addEventListener) mq.addEventListener("change", onMediaChange);
    }
  }

  function initCopyButtons() {
    var buttons = document.querySelectorAll("[data-copy-target]");
    for (var i = 0; i < buttons.length; i++) {
      (function (btn) {
        btn.addEventListener("click", function () {
          var targetId = btn.getAttribute("data-copy-target");
          var el = targetId ? document.getElementById(targetId) : null;
          if (!el || !navigator.clipboard) return;
          var orig = btn.getAttribute("data-copy-label") || btn.textContent;
          var done = btn.getAttribute("data-copied-label") || "Copied";
          navigator.clipboard.writeText(el.textContent || "").then(function () {
            btn.textContent = done;
            window.setTimeout(function () {
              btn.textContent = orig;
            }, 1600);
          });
        });
      })(buttons[i]);
    }
  }

  handleLegacyLangParam();

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", function () {
      initThemeToggle();
      initCopyButtons();
    });
  } else {
    initThemeToggle();
    initCopyButtons();
  }
})();
