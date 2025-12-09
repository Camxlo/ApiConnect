// /apimonitor/login.js
document.addEventListener("DOMContentLoaded", () => {
  const form = document.querySelector("form");
  if (!form) return;

  const emailInput = document.querySelector("#email");
  const passwordInput = document.querySelector("#password");

  // UI helpers
  let errorBox = document.querySelector("#login-error");
  if (!errorBox) {
    errorBox = document.createElement("div");
    errorBox.id = "login-error";
    errorBox.className = "text-red-600 text-sm mt-2 hidden";
    form.insertBefore(errorBox, form.querySelector("button[type='submit']"));
  }
  const showError = (m) => { errorBox.textContent = m; errorBox.classList.remove("hidden"); };
  const clearError = () => { errorBox.textContent = ""; errorBox.classList.add("hidden"); };
  const isEmail = (v) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v);

  // Rutas/base
  const ROOT        = (window.API_BASE || "/apimonitor").replace(/\/backend\/?$/i, "");
  const LOGIN_EP    = `${ROOT}/backend/login.php`;
  const STORAGE_KEY = "apimonitor:user";

  // Home por rol (debe coincidir con auth_guard.js)
  const ROLE_HOME = {
    cooperativa: `${ROOT}/coop.html`,
    apicultor:   `${ROOT}/estado.html`,
    operador:    `${ROOT}/estado.html`,
    admin:       `${ROOT}/estado.html`,
  };

  form.addEventListener("submit", async (e) => {
    e.preventDefault();
    clearError();

    const email = (emailInput?.value || "").trim();
    const password = (passwordInput?.value || "").trim();

    if (!email || !password) return showError("Por favor completa todos los campos.");
    if (!isEmail(email))      return showError("Ingresa un correo electrónico válido.");
    if (password.length < 6)  return showError("La contraseña debe tener al menos 6 caracteres.");

    const btn = form.querySelector("button[type='submit']");
    const oldText = btn?.textContent;
    if (btn) { btn.disabled = true; btn.textContent = "Iniciando…"; }

    try {
      const res = await fetch(LOGIN_EP, {
        method: "POST",
        headers: { "Content-Type": "application/json", "Accept": "application/json" },
        credentials: "include", // importante para la cookie de sesión
        body: JSON.stringify({ email, password }),
      });

      const raw = await res.text();
      let data;
      try { data = JSON.parse(raw); }
      catch { showError("Respuesta no válida del servidor."); return; }

      if (!res.ok || data.ok === false) {
        showError(data.message || data.error || `Error ${res.status}`);
        return;
      }

      // Guardar usuario (auth_guard lee esta misma clave)
      try { localStorage.setItem(STORAGE_KEY, JSON.stringify(data.user)); } catch {}

      // Redirección: respeta ?next si apunta a /apimonitor/, si no, manda al home del rol
      const role = (data.user?.role || "").toLowerCase();
      const nextParam = new URLSearchParams(location.search).get("next");
      const roleHome = ROLE_HOME[role] || `${ROOT}/estado.html`;

      const target = (nextParam && /^\/apimonitor\//i.test(nextParam)) ? nextParam : roleHome;
      location.href = target;

    } catch (err) {
      showError("⚠️ Error de conexión. Inténtalo más tarde.");
    } finally {
      if (btn) { btn.disabled = false; btn.textContent = oldText; }
    }
  });

  // Mostrar/ocultar contraseña (opcional)
  const toggleBtn = document.getElementById("togglePassword");
  if (toggleBtn && passwordInput) {
    toggleBtn.addEventListener("click", () => {
      const type = passwordInput.type === "password" ? "text" : "password";
      passwordInput.type = type;
      toggleBtn.textContent = type === "password" ? "👁️" : "🙈";
    });
  }
});
