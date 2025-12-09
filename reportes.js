// reportes.js
document.addEventListener("DOMContentLoaded", () => {
  const tbl = document.getElementById("tbl");
  const qInput = document.getElementById("q");
  const fromInput = document.getElementById("from");
  const btnFilter = document.getElementById("btnFilter");
  const btnExport = document.getElementById("btnExport");
  const btnOpenSidebar = document.getElementById("btnOpenSidebar");

  /**
   * Filtra las filas de la tabla por búsqueda y fecha mínima
   */
  function filtrarTabla() {
    const query = qInput.value.trim().toLowerCase();
    const minDate = fromInput.value ? new Date(fromInput.value) : null;

    Array.from(tbl.querySelector("tbody").rows).forEach((row) => {
      const [colmena, fechaCell] = [row.cells[0], row.cells[1]];
      const textMatch = colmena.textContent.toLowerCase().includes(query);

      const fecha = new Date(fechaCell.textContent.trim());
      const dateMatch = !minDate || fecha >= minDate;

      row.style.display = textMatch && dateMatch ? "" : "none";
    });
  }

  /**
   * Exporta los datos visibles de la tabla a CSV
   */
  function exportarCSV() {
    const filas = [];
    const rows = tbl.querySelectorAll("tr");

    rows.forEach((row) => {
      if (row.style.display === "none") return; // omitir filas ocultas
      const cols = Array.from(row.cells).map((cell) =>
        `"${cell.textContent.trim()}"`
      );
      filas.push(cols.join(","));
    });

    const csvContent = filas.join("\n");
    const blob = new Blob([csvContent], { type: "text/csv;charset=utf-8;" });
    const url = URL.createObjectURL(blob);

    const link = document.createElement("a");
    link.href = url;
    link.download = "reportes.csv";
    link.click();

    URL.revokeObjectURL(url);
  }

  /**
   * Alterna el sidebar en móvil
   */
  function toggleSidebar() {
    const sidebar = document.querySelector("aside");
    sidebar.classList.toggle("hidden");
  }

  // Eventos
  btnFilter.addEventListener("click", filtrarTabla);
  qInput.addEventListener("input", filtrarTabla);
  fromInput.addEventListener("change", filtrarTabla);
  btnExport.addEventListener("click", exportarCSV);
  btnOpenSidebar.addEventListener("click", toggleSidebar);
});
