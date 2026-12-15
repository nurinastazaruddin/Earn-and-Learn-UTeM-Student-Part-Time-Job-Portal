document.addEventListener("DOMContentLoaded", () => {
  const searchInput = document.getElementById("searchTitle");
  const statusSelect = document.getElementById("filterStatus");
  const rows = document.querySelectorAll("#advertisementsTable tbody tr[data-status]");

  if (rows.length === 0) {
    return;
  }

  function applyFilters() {
    const query = searchInput ? searchInput.value.trim().toLowerCase() : "";
    const status = statusSelect ? statusSelect.value.toLowerCase() : "all";

    rows.forEach((row) => {
      const rowStatus = (row.getAttribute("data-status") || "").toLowerCase();
      const rowTitle = (row.getAttribute("data-title") || "").toLowerCase();

      const matchesStatus = status === "all" || rowStatus === status;
      const matchesTitle = query === "" || rowTitle.includes(query);

      row.style.display = matchesStatus && matchesTitle ? "" : "none";
    });
  }

  if (searchInput) {
    searchInput.addEventListener("input", applyFilters);
  }

  if (statusSelect) {
    statusSelect.addEventListener("change", applyFilters);
  }
});