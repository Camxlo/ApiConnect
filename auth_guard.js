/* /apimonitor/auth_guard.js  —  sesión + control de acceso por rol */
(() => {
  // RAÍZ del proyecto (sin /backend)
  const RAW  = window.API_BASE || "/apimonitor";
  const ROOT = RAW.replace(/\/backend\/?$/i, ""); // -> "/apimonitor"

  const SESSION_URL = `${ROOT}/backend/session_check.php`;
  const LOGOUT_URL  = `${ROOT}/backend/logout.php`;
  const LOGIN_URL   = `${ROOT}/login.html`;
  const STORAGE_KEY = "apimonitor:user";

  // Página de inicio por rol
  const ROLE_HOME = {
    cooperativa: `${ROOT}/coop.html`,
    apicultor:   `${ROOT}/estado.html`,
    operador:    `${ROOT}/estado.html`,
    admin:       `${ROOT}/estado.html`,
  };

  // Allowlist de acceso por archivo (solo el nombre del archivo)
  // Coop usa sus páginas dedicadas; "reportes.html" queda para apicultor.
  const ACCESS = {
    "coop.html":           ["cooperativa"],
    "comcoop.html":        ["cooperativa"],

    "estado.html":         ["apicultor", "operador", "admin"],
    "lotes.html":          ["apicultor", "operador", "admin"],
    "umbrales.html":       ["apicultor", "operador", "admin"],
    "calefaccion.html":    ["apicultor", "operador", "admin"],
    "recomendaciones.html":["apicultor", "operador", "admin"],
    "comentarios.html":    ["apicultor", "operador", "admin"],
    "reportes.html":       ["apicultor", "operador", "admin"],

    // puedes añadir más aquí si creas nuevas vistas
  };

  function putUserName(u) {
    const el = document.getElementById("user-name");
    if (el) el.textContent = u?.nombre || u?.name || u?.email || "";
  }

  function getCurrentFile() {
    // Obtiene el último segmento del path (ignora query/hash).
    const p = location.pathname.split("/").pop() || "";
    return p || "index.html";
  }

  function goToRoleHome(role) {
    const url = ROLE_HOME[(role || "").toLowerCase()] || `${ROOT}/estado.html`;
    if (location.href !== url) location.replace(url);
  }

  async function checkSessionAndAccess() {
    // Si estás en login, solo redirige si YA hay sesión activa.
    const isLogin = /\/login\.html$/i.test(location.pathname);

    try {
      const res = await fetch(SESSION_URL, {
        credentials: "include",
        cache: "no-store",
        headers: { Accept: "application/json" }
      });
      const j = await res.json().catch(() => ({}));

      if (res.ok && j?.ok && j.user) {
        // Sesión válida
        localStorage.setItem(STORAGE_KEY, JSON.stringify(j.user));
        putUserName(j.user);

        // cambia donde obtienes el role:
        const role = String(j.user.role ?? j.user.rol ?? "").toLowerCase();
        const file = getCurrentFile();

        // Si está en login y ya tiene sesión -> a su home
        if (isLogin) return goToRoleHome(role);

        // Si la página está acotada y su rol no está permitido -> a su home
        const allowed = ACCESS[file];
        if (Array.isArray(allowed) && !allowed.includes(role)) {
          return goToRoleHome(role);
        }
        return true;
      }
    } catch (e) {
      console.warn("session_check error:", e);
    }

    // Sin sesión -> a login (con ?next)
    localStorage.removeItem(STORAGE_KEY);
    if (!isLogin) {
      const next = encodeURIComponent(location.pathname + location.search);
      location.replace(`${LOGIN_URL}?next=${next}`);
    }
    return false;
  }

  // API pública
  window.ApiAuth = {
    getUser() {
      try { return JSON.parse(localStorage.getItem(STORAGE_KEY) || "null"); }
      catch { return null; }
    },
    async logout() {
      try { await fetch(LOGOUT_URL, { credentials: "include" }); }
      finally {
        localStorage.removeItem(STORAGE_KEY);
        location.href = LOGIN_URL;
      }
    }
  };

  document.addEventListener("DOMContentLoaded", checkSessionAndAccess);
})();
