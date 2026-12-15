document.addEventListener("DOMContentLoaded", () => {
  const statusFilter = document.getElementById("statusFilter");
  const tableRows = document.querySelectorAll("#recentApplicationsTable tbody tr[data-status]");

  if (!statusFilter || tableRows.length === 0) {
    return;
  }

  statusFilter.addEventListener("change", () => {
    const selectedStatus = statusFilter.value.toLowerCase();

    tableRows.forEach((row) => {
      const rowStatus = (row.getAttribute("data-status") || "").toLowerCase();
      if (selectedStatus === "all" || rowStatus === selectedStatus) {
        row.style.display = "";
      } else {
        row.style.display = "none";
      }
    });
  });
});