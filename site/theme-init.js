(function () {
  "use strict";
  try {
    var params = new URLSearchParams(window.location.search);
    var urlTheme = params.get("theme");
    var storedTheme = localStorage.getItem("zen-toolkit-theme");
    var pref = (urlTheme === "light" || urlTheme === "dark" || urlTheme === "system")
      ? urlTheme
      : (storedTheme === "light" || storedTheme === "dark" || storedTheme === "system" ? storedTheme : "system");
    var dark = pref === "dark" || (pref === "system" && window.matchMedia && window.matchMedia("(prefers-color-scheme: dark)").matches);
    var resolved = dark ? "dark" : "light";
    var schemeMeta = document.querySelector('meta[name="color-scheme"]');
    if (schemeMeta) schemeMeta.setAttribute("content", pref === "system" ? "light dark" : pref);
    document.documentElement.setAttribute("data-theme", resolved);
    document.documentElement.setAttribute("data-theme-pref", pref);
    document.documentElement.style.colorScheme = resolved;
    var meta = document.getElementById("meta-theme-color");
    if (meta) meta.setAttribute("content", dark ? "#141122" : "#f4ede0");
  } catch (e) {
    document.documentElement.setAttribute("data-theme", "light");
    document.documentElement.style.colorScheme = "light";
  }
})();
