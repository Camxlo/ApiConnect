// /apimonitor/registro.js
document.addEventListener("DOMContentLoaded", () => {
  const API_BASE  = window.API_BASE || "/apimonitor";
  const REG_URL   = `${API_BASE}/backend/registro.php`;
  const COOPS_URL = `${API_BASE}/backend/listar_cooperativas.php`;

  // -------- helpers --------
  const $ = (sel, root = document) => root.querySelector(sel);
  const validarEmail = (email) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test((email || "").toLowerCase());
  const getParam = (k) => new URLSearchParams(location.search).get(k);

  function setMsg(el, texto, tipo = "info") {
    if (!el) return;
    el.textContent = texto || "";
    el.classList.remove("hidden");
    // limpia colores previos
    el.className = (el.className || "")
      .replace(/\btext-(red|green|gray)-\d+\b/g, "")
      .trim();
    if (tipo === "error")   el.classList.add("text-red-600");
    else if (tipo === "ok") el.classList.add("text-green-700");
    else                    el.classList.add("text-gray-700");
  }

  function ensureMsgBox(form) {
    let box = form.querySelector("#server-message") || form.querySelector("[data-msg]");
    if (!box) {
      box = document.createElement("p");
      box.id = "server-message";
      box.className = "mb-3 text-sm text-gray-700";
      box.setAttribute("data-msg", "1");
      form.prepend(box);
    }
    return box;
  }

  async function postJSON(url, payload) {
    const resp = await fetch(url, {
      method: "POST",
      headers: {"Content-Type": "application/json"},
      body: JSON.stringify(payload),
    });
    const txt = await resp.text();
    let data = {};
    try { data = JSON.parse(txt); } catch {}
    return { ok: resp.ok && data.ok !== false, status: resp.status, data, raw: txt };
  }

  /**
   * Carga cooperativas en un <select>. Si se pasa preselectId, lo selecciona.
   */
  async function cargarCooperativas(selectEl, preselectId) {
    if (!selectEl) return;
    try {
      const r = await fetch(COOPS_URL, { cache: "no-store" });
      const j = await r.json();
      const rows = j?.rows || j || [];

      const current = selectEl.value; // para intentar mantener selección si no hay preselect

      selectEl.innerHTML = "";
      const opt0 = document.createElement("option");
      opt0.value = "";
      opt0.textContent = "Selecciona tu cooperativa";
      selectEl.appendChild(opt0);

      rows.forEach(c => {
        const o = document.createElement("option");
        o.value = c.id;
        o.textContent = c.nombre + (c.codigo ? ` (${c.codigo})` : "");
        selectEl.appendChild(o);
      });

      const target = (preselectId != null && preselectId !== "")
        ? String(preselectId)
        : (current || "");

      if (target && [...selectEl.options].some(op => op.value === String(target))) {
        selectEl.value = String(target);
      }
    } catch (e) {
      console.warn("No se pudieron cargar cooperativas:", e);
      // deja el option base
      if (!selectEl.options.length) {
        const opt0 = document.createElement("option");
        opt0.value = "";
        opt0.textContent = "Selecciona tu cooperativa";
        selectEl.appendChild(opt0);
      }
    }
  }

  // ================== Registro COOPERATIVA ==================
  const formCoop = $("#registerFormCoop");
  if (formCoop) {
    const emailInput = $("#email", formCoop);
    const passwordInput = $("#password", formCoop);
    const confirmPasswordInput = $("#confirm-password", formCoop);
    const nameInput = $("#coop_name", formCoop);

    const emailError = $("#email-error", formCoop);
    const passwordError = $("#password-error", formCoop);
    const serverMessage = ensureMsgBox(formCoop);

    // Validación en tiempo real
    emailInput?.addEventListener("input", () => {
      if (!emailError) return;
      validarEmail(emailInput.value)
        ? emailError.classList.add("hidden")
        : emailError.classList.remove("hidden");
    });
    confirmPasswordInput?.addEventListener("input", () => {
      if (!passwordError) return;
      passwordInput.value === confirmPasswordInput.value
        ? passwordError.classList.add("hidden")
        : passwordError.classList.remove("hidden");
    });

    formCoop.addEventListener("submit", async (e) => {
      e.preventDefault();

      // Validación simple
      if (!nameInput?.value.trim()) { setMsg(serverMessage, "El nombre de la cooperativa es obligatorio.", "error"); return; }
      if (!validarEmail(emailInput?.value || "")) { setMsg(serverMessage, "Correo inválido.", "error"); return; }
      if ((passwordInput?.value || "") !== (confirmPasswordInput?.value || "")) { setMsg(serverMessage, "Las contraseñas no coinciden.", "error"); return; }
      if ((passwordInput?.value || "").length < 6) { setMsg(serverMessage, "La contraseña debe tener al menos 6 caracteres.", "error"); return; }

      const btn = formCoop.querySelector("button[type='submit']");
      const old = btn?.textContent; if (btn) { btn.disabled = true; btn.textContent = "Registrando…"; }

      try {
        const payload = {
          role: "cooperativa",
          coop_name: nameInput.value.trim(),
          email: (emailInput?.value || "").trim(),
          password: passwordInput.value,
        };
        const { ok, status, data } = await postJSON(REG_URL, payload);
        if (!ok) {
          setMsg(
            serverMessage,
            data?.error || (status === 409 ? "El email ya está registrado." : "No se pudo registrar la cooperativa."),
            "error"
          );
          return;
        }

        // Si el backend devuelve cooperativa_id, mandamos directo al registro de apicultor con preselect
        if (data?.cooperativa_id) {
          setMsg(serverMessage, "✅ Cooperativa creada. Continuemos con el registro de apicultor…", "ok");
          setTimeout(() => {
            window.location.href = `${API_BASE}/registroapi.html?coop_id=${encodeURIComponent(data.cooperativa_id)}`;
          }, 900);
        } else {
          // Fallback
          setMsg(serverMessage, "✅ Cooperativa creada. Redirigiendo…", "ok");
          setTimeout(() => { window.location.href = `${API_BASE}/registroapi.html`; }, 900);
        }

        formCoop.reset();
      } catch (err) {
        console.error(err);
        setMsg(serverMessage, "⚠️ Error de conexión. Inténtalo más tarde.", "error");
      } finally {
        if (btn) { btn.disabled = false; btn.textContent = old; }
      }
    });
  }

  // ================== Registro APICULTOR ==================
  const formApi = $("#registerFormApi");
  if (formApi) {
    const emailInput = $("#email", formApi);
    const passwordInput = $("#password", formApi);
    const confirmPasswordInput = $("#confirm-password", formApi);
    const nameInput = $("#name", formApi);

    // El select de cooperativa puede tener distintos ids/names
    const coopSelect =
      $("#coop-select", formApi) ||
      $("#cooperativa_id", formApi) ||
      $("#coop_id", formApi) ||
      formApi.querySelector("select[name='coop_id']");

    const emailError = $("#email-error", formApi);
    const passwordError = $("#password-error", formApi);
    const serverMessage = ensureMsgBox(formApi);

    const preselectIdFromURL = getParam("coop_id");
    cargarCooperativas(coopSelect, preselectIdFromURL);

    // Botón para recargar lista
    $("#reload-coops", formApi)?.addEventListener("click", () => {
      cargarCooperativas(coopSelect, preselectIdFromURL);
    });

    emailInput?.addEventListener("input", () => {
      if (!emailError) return;
      validarEmail(emailInput.value)
        ? emailError.classList.add("hidden")
        : emailError.classList.remove("hidden");
    });
    confirmPasswordInput?.addEventListener("input", () => {
      if (!passwordError) return;
      passwordInput.value === confirmPasswordInput.value
        ? passwordError.classList.add("hidden")
        : passwordError.classList.remove("hidden");
    });

    formApi.addEventListener("submit", async (e) => {
      e.preventDefault();

      if (!nameInput?.value.trim()) { setMsg(serverMessage, "El nombre es obligatorio.", "error"); return; }
      if (!validarEmail(emailInput?.value || "")) { setMsg(serverMessage, "Correo inválido.", "error"); return; }
      if ((passwordInput?.value || "") !== (confirmPasswordInput?.value || "")) { setMsg(serverMessage, "Las contraseñas no coinciden.", "error"); return; }
      if ((passwordInput?.value || "").length < 6) { setMsg(serverMessage, "La contraseña debe tener al menos 6 caracteres.", "error"); return; }

      const btn = formApi.querySelector("button[type='submit']");
      const old = btn?.textContent; if (btn) { btn.disabled = true; btn.textContent = "Registrando…"; }

      try {
        const payload = {
          role: "apicultor",
          name: nameInput.value.trim(),
          email: (emailInput?.value || "").trim(),
          password: passwordInput.value,
        };
        const selVal = coopSelect && coopSelect.value ? parseInt(coopSelect.value, 10) : 0;
        if (selVal > 0) payload.coop_id = selVal;

        const { ok, status, data } = await postJSON(REG_URL, payload);
        if (!ok) {
          setMsg(
            serverMessage,
            data?.error || (status === 409 ? "El email ya está registrado." : "No se pudo registrar."),
            "error"
          );
          return;
        }

        setMsg(serverMessage, "✅ Usuario registrado. Redirigiendo al login…", "ok");
        setTimeout(() => { window.location.href = `${API_BASE}/login.html?registered=api`; }, 900);
        formApi.reset();
      } catch (err) {
        console.error(err);
        setMsg(serverMessage, "⚠️ Error de conexión. Inténtalo más tarde.", "error");
      } finally {
        if (btn) { btn.disabled = false; btn.textContent = old; }
      }
    });
  }

  // ================== Compat: Form único antiguo ==================
  const formOld = $("#registerForm");
  if (formOld && !formCoop && !formApi) {
    const emailInput = $("#email", formOld);
    const passwordInput = $("#password", formOld);
    const confirmPasswordInput = $("#confirm-password", formOld);
    const nameInput = $("#name", formOld);

    const emailError = $("#email-error", formOld);
    const passwordError = $("#password-error", formOld);
    const serverMessage = ensureMsgBox(formOld);

    formOld.addEventListener("submit", async (e) => {
      e.preventDefault();
      if (!nameInput?.value.trim()) { setMsg(serverMessage, "El nombre es obligatorio.", "error"); return; }
      if (!validarEmail(emailInput?.value || "")) { setMsg(serverMessage, "Correo inválido.", "error"); return; }
      if ((passwordInput?.value || "") !== (confirmPasswordInput?.value || "")) { setMsg(serverMessage, "Las contraseñas no coinciden.", "error"); return; }

      const role = (formOld.querySelector('select[name="role"]')?.value || "apicultor").toLowerCase();
      const payload = {
        role,
        name: (nameInput?.value || "").trim(),
        email: (emailInput?.value || "").trim(),
        password: passwordInput.value
      };

      const { ok, status, data } = await postJSON(REG_URL, payload);
      if (!ok) {
        setMsg(serverMessage, data?.error || (status === 409 ? "El email ya está registrado." : "No se pudo registrar."), "error");
        return;
      }
      setMsg(serverMessage, "✅ Usuario registrado. Redirigiendo al login…", "ok");
      setTimeout(() => { window.location.href = `${API_BASE}/login.html`; }, 900);
      formOld.reset();
    });
  }
});
