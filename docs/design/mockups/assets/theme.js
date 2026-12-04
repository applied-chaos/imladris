(() => {
  const root = document.documentElement;
  const asked = new URLSearchParams(location.search).get("theme");
  const saved = localStorage.getItem("imladris-theme");
  const theme = asked || saved;
  if (theme === "dark" || theme === "light") root.dataset.theme = theme;
  document.addEventListener("click", (e) => {
    if (!e.target.closest("[data-theme-toggle]")) return;
    const next = root.dataset.theme === "dark" ? "light" : "dark";
    root.dataset.theme = next;
    localStorage.setItem("imladris-theme", next);
  });
})();
