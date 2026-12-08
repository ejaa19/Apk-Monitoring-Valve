// ==============================================================================
// File: assets/js/main.js
// Deskripsi: Modul JavaScript utama untuk interaktivitas antarmuka FNI Monitoring.
//            Mengatur animasi counter angka, jam digital & detektor shift kerja otomatis,
//            toggle sidebar mobile, modal pop-up, filter pencarian tabel instan, dan auto-hide toast.
// ==============================================================================

document.addEventListener("DOMContentLoaded", function () {
  // 1. Inisialisasi navigasi sidebar responsif untuk perangkat bergerak (Mobile Drawer)
  initSidebarToggle();

  // 2. Inisialisasi penutupan otomatis notifikasi toast dengan transisi memudar halus
  initToasts();

  // 3. Inisialisasi animasi pertambahan angka bertahap pada kartu metrik (CountUp)
  initCountUp();

  // 4. Inisialisasi jam digital real-time dan pelacak shift kerja (Pabrik Cikarang)
  initLiveClock();

  // 4b. Inisialisasi tanggal & waktu otomatis real-time pada form catat insiden
  initRealtimeIncidentFields();

  // 5. Inisialisasi efek riak visual saat tombol diklik (Ripple Effect)
  initRippleEffect();

  // 6. Inisialisasi animasi progress bar persentase perbaikan
  initAnimatedProgressBars();

  // 7. Inisialisasi popover / dropdown notifikasi lonceng sistem
  initNotificationPopover();

  // 7b. Inisialisasi polling notifikasi real-time khusus Administrator
  initAdminNotifications();

  // 8. Inisialisasi tombol intip/sembunyikan karakter password pada login
  initPasswordToggle();

  // 9. Inisialisasi filter pencarian cepat instan di seluruh tabel data tanpa reload
  initTableQuickSearch();
});

/**
 * Fungsi: initSidebarToggle
 * Deskripsi: Membuka dan menutup bilah menu samping pada layar kecil/ponsel
 */
function initSidebarToggle() {
  const sidebarToggleBtn = document.getElementById("sidebarToggle");
  const appSidebar = document.getElementById("appSidebar");

  if (sidebarToggleBtn && appSidebar) {
    sidebarToggleBtn.addEventListener("click", function (e) {
      e.stopPropagation();
      appSidebar.classList.toggle("show");
    });

    document.addEventListener("click", function (e) {
      if (appSidebar.classList.contains("show") && !appSidebar.contains(e.target)) {
        appSidebar.classList.remove("show");
      }
    });
  }
}

/**
 * Toast Auto-dismiss with Bootstrap Toast
 */
function initToasts() {
  const toastElements = document.querySelectorAll(".toast");
  toastElements.forEach(function (toastEl) {
    setTimeout(function () {
      if (typeof bootstrap !== "undefined") {
        const toast = new bootstrap.Toast(toastEl);
        toast.hide();
      }
    }, 4500);
  });
}

/**
 * CountUp Animated Number Counters for Stat Cards
 */
function initCountUp() {
  const prefersReduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const statValues = document.querySelectorAll(".stat-card-value");

  statValues.forEach(function (el) {
    const rawText = el.textContent.trim();
    // Parse integer from string (e.g. "45", "12", "0")
    const match = rawText.match(/\d+/);
    if (!match) return;

    const targetValue = parseInt(match[0], 10);
    if (isNaN(targetValue) || targetValue === 0 || prefersReduced) {
      return;
    }

    const duration = 1200; // ms
    const startTime = performance.now();

    function updateCounter(currentTime) {
      const elapsed = currentTime - startTime;
      const progress = Math.min(elapsed / duration, 1);

      // Ease Out Expo: 1 - 2^(-10 * progress)
      const easeProgress = progress === 1 ? 1 : 1 - Math.pow(2, -10 * progress);
      const currentValue = Math.floor(easeProgress * targetValue);

      el.textContent = rawText.replace(match[0], currentValue.toString());

      if (progress < 1) {
        requestAnimationFrame(updateCounter);
      } else {
        el.textContent = rawText; // Ensure exact final value
      }
    }

    // Set initial 0 value and start animation
    el.textContent = rawText.replace(match[0], "0");
    requestAnimationFrame(updateCounter);
  });
}

/**
 * Live Real-time Industrial Digital Clock & Shift Tracker
 */
function initLiveClock() {
  const clockEl = document.getElementById("liveClockTime");
  const shiftEl = document.getElementById("currentShiftBadge");

  if (!clockEl && !shiftEl) return;

  function updateClock() {
    const now = new Date();
    const hours = String(now.getHours()).padStart(2, '0');
    const minutes = String(now.getMinutes()).padStart(2, '0');
    const seconds = String(now.getSeconds()).padStart(2, '0');

    if (clockEl) {
      clockEl.innerHTML = `${hours}<span class="colon">:</span>${minutes}<span class="colon">:</span>${seconds} <span style="font-size: 10px; color: #64748b; font-weight: 700;">WIB</span>`;
    }

    if (shiftEl) {
      const currentHour = now.getHours();
      let shiftName = "Shift 1";
      if (currentHour >= 7 && currentHour < 15) {
        shiftName = "Shift 1 (Pagi)";
      } else if (currentHour >= 15 && currentHour < 23) {
        shiftName = "Shift 2 (Sore)";
      } else {
        shiftName = "Shift 3 (Malam)";
      }
      shiftEl.textContent = shiftName;
    }
  }

  updateClock();
  setInterval(updateClock, 1000);
}

/**
 * Interactive Ripple Click Effect on Buttons
 */
function initRippleEffect() {
  const rippleTargets = document.querySelectorAll(".btn-primary-custom, .btn, .priority-card-item");

  rippleTargets.forEach(function (button) {
    button.addEventListener("click", function (e) {
      // Don't interfere with forms or links default action
      const circle = document.createElement("span");
      const diameter = Math.max(button.clientWidth, button.clientHeight);
      const radius = diameter / 2;

      const rect = button.getBoundingClientRect();
      circle.style.width = circle.style.height = `${diameter}px`;
      circle.style.left = `${e.clientX - rect.left - radius}px`;
      circle.style.top = `${e.clientY - rect.top - radius}px`;
      circle.classList.add("ripple-wave");

      // Check if button already has ripple-wave, remove older
      const existingRipple = button.querySelector(".ripple-wave");
      if (existingRipple) {
        existingRipple.remove();
      }

      button.appendChild(circle);

      setTimeout(function () {
        circle.remove();
      }, 650);
    });
  });
}

/**
 * Animate Progress Bars from 0 to Final Width
 */
function initAnimatedProgressBars() {
  const progressBars = document.querySelectorAll(".progress-thin .progress-bar, .progress-bar");

  progressBars.forEach(function (bar) {
    const targetWidth = bar.style.width;
    if (!targetWidth || targetWidth === "0%") return;

    bar.style.width = "0%";
    setTimeout(function () {
      bar.style.width = targetWidth;
    }, 120);
  });
}

/**
 * Automatic Real-time Date & Time Fields on Catat Insiden Forms
 */
function initRealtimeIncidentFields() {
  const dateDisplay = document.getElementById("realtimeDateDisplay");
  const dateHidden = document.getElementById("realtimeDateValue");
  const timeDisplay = document.getElementById("realtimeTimeDisplay");
  const timeHidden = document.getElementById("realtimeTimeValue");

  if (!dateDisplay && !timeDisplay) return;

  const monthsShort = ["Jan", "Feb", "Mar", "Apr", "Mei", "Jun", "Jul", "Agu", "Sep", "Okt", "Nov", "Des"];

  function updateIncidentDateTime() {
    const now = new Date();
    // Konversi ke WIB (Asia/Jakarta, UTC+7)
    const jakartaStr = now.toLocaleString("en-US", { timeZone: "Asia/Jakarta" });
    const wib = new Date(jakartaStr);

    const year = wib.getFullYear();
    const monthIndex = wib.getMonth();
    const monthNum = String(monthIndex + 1).padStart(2, "0");
    const day = String(wib.getDate()).padStart(2, "0");
    const hours = String(wib.getHours()).padStart(2, "0");
    const minutes = String(wib.getMinutes()).padStart(2, "0");
    const seconds = String(wib.getSeconds()).padStart(2, "0");

    if (dateDisplay) dateDisplay.value = `${day} ${monthsShort[monthIndex]} ${year}`;
    if (dateHidden) dateHidden.value = `${year}-${monthNum}-${day}`;
    if (timeDisplay) timeDisplay.value = `${hours}:${minutes}:${seconds} WIB`;
    if (timeHidden) timeHidden.value = `${hours}:${minutes}:${seconds}`;
  }

  updateIncidentDateTime();
  setInterval(updateIncidentDateTime, 1000);
}

/**
 * Interactive Notification Popover Toggle
 */
function initNotificationPopover() {
  const notifBtn = document.getElementById("notifButton");
  const notifMenu = document.getElementById("notifDropdown");

  if (!notifBtn || !notifMenu) return;

  notifBtn.addEventListener("click", function (e) {
    e.stopPropagation();
    notifMenu.classList.toggle("show");
  });

  document.addEventListener("click", function (e) {
    if (notifMenu.classList.contains("show") && !notifMenu.contains(e.target)) {
      notifMenu.classList.remove("show");
    }
  });
}

/**
 * Real-time Admin Notifications Polling & Mark-as-Read
 */
function initAdminNotifications() {
  const notifBtn = document.getElementById("notifButton");
  if (!notifBtn || notifBtn.getAttribute("data-admin-notif") !== "1") return;

  const badgeEl = document.getElementById("notifBadgeCount");
  const headerUnreadEl = document.getElementById("notifHeaderUnread");
  const markAllBtn = document.getElementById("markAllNotifsReadBtn");
  const notifListEl = document.getElementById("notifList");
  const popupModalEl = document.getElementById("modalAdminNotifPopup");
  const dashCountEl = document.getElementById("dashboardNotifCount");
  const dashListEl = document.getElementById("dashboardIncidentNotifList");

  let popupModalInstance = null;
  if (popupModalEl && typeof bootstrap !== "undefined") {
    popupModalInstance = new bootstrap.Modal(popupModalEl);
    if (popupModalEl.getAttribute("data-has-unread") === "1") {
      popupModalInstance.show();
    }
  }

  let lastKnownId = parseInt(notifBtn.getAttribute("data-latest-notif-id") || "0", 10);

  function escapeHtml(text) {
    const div = document.createElement("div");
    div.textContent = text == null ? "" : String(text);
    return div.innerHTML;
  }

  function updateBadgeUI(unreadCount) {
    if (badgeEl) {
      if (unreadCount > 0) {
        badgeEl.textContent = unreadCount > 99 ? "99+" : String(unreadCount);
        badgeEl.style.display = "flex";
      } else {
        badgeEl.style.display = "none";
      }
    }
    if (headerUnreadEl) {
      if (unreadCount > 0) {
        headerUnreadEl.textContent = `${unreadCount} Baru`;
        headerUnreadEl.style.display = "inline-block";
      } else {
        headerUnreadEl.style.display = "none";
      }
    }
    if (markAllBtn) {
      markAllBtn.style.display = unreadCount > 0 ? "inline-block" : "none";
    }
  }

  function renderDashboardNotifPopup(unreadCount, items, shouldOpenIfUnread) {
    if (!popupModalEl || !dashListEl) return;
    const unreadItems = Array.isArray(items)
      ? items.filter(function (n) { return Number(n.is_read) === 0; }).slice(0, 8)
      : [];

    if (unreadCount <= 0 || unreadItems.length === 0) {
      dashListEl.innerHTML = "";
      if (dashCountEl) dashCountEl.textContent = "0 Baru";
      if (popupModalInstance) popupModalInstance.hide();
      return;
    }

    if (dashCountEl) {
      dashCountEl.textContent = `${unreadCount} Baru`;
    }

    dashListEl.innerHTML = unreadItems.map(function (n) {
      const notifId = Number(n.id);
      const incidentId = Number(n.incident_id || 0);
      const isTaskDone = (n.notif_type || "incident") === "task_completed";
      const badgeClass = isTaskDone ? "bg-success-subtle text-success" : "bg-danger-subtle text-danger";
      const href = escapeHtml(n.link || (isTaskDone ? "../admin/status-perbaikan.php" : "../admin/monitoring.php"));

      let actionsHtml = "";
      if (!isTaskDone && incidentId > 0) {
        actionsHtml = `
          <a href="status-perbaikan.php?assign_incident=${incidentId}" class="btn btn-sm btn-primary fw-semibold px-2 py-1 dash-notif-action" data-notif-id="${notifId}" style="font-size: 12px;">Tugaskan</a>
          <a href="${href}" class="btn btn-sm btn-outline-secondary fw-semibold px-2 py-1 dash-notif-action" data-notif-id="${notifId}" style="font-size: 12px;">Lihat</a>
        `;
      } else {
        actionsHtml = `
          <a href="${href}" class="btn btn-sm btn-success fw-semibold px-2 py-1 dash-notif-action" data-notif-id="${notifId}" style="font-size: 12px;">Lihat Status</a>
        `;
      }

      return `
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-2 p-3 rounded-3 bg-white border shadow-sm" data-dashboard-notif-id="${notifId}">
          <div class="small">
            <div class="d-flex align-items-center gap-2 flex-wrap">
              <span class="badge ${badgeClass} fw-bold" style="font-size: 11px;">${escapeHtml(n.title)}</span>
              <span class="text-muted" style="font-size: 11px;">${escapeHtml(n.formatted_time || "")} WIB</span>
            </div>
            <div class="text-dark fw-medium mt-1">${escapeHtml(n.message)}</div>
          </div>
          <div class="d-flex align-items-center gap-2 flex-shrink-0">
            ${actionsHtml}
            <button type="button" class="btn btn-sm btn-light border text-muted px-2 py-1 dash-notif-dismiss" data-notif-id="${notifId}" title="Tandai sudah dibaca" style="font-size: 12px;">&times;</button>
          </div>
        </div>
      `;
    }).join("");

    if (shouldOpenIfUnread && popupModalInstance) {
      popupModalInstance.show();
    }
  }

  function markOneRead(notifId, keepaliveOnly) {
    const formData = new FormData();
    formData.append("action", "mark_read");
    formData.append("id", notifId);
    return fetch("../actions/notifications-api.php", {
      method: "POST",
      body: formData,
      keepalive: !!keepaliveOnly
    })
      .then(function (res) { return keepaliveOnly ? null : res.json(); })
      .then(function (data) {
        if (data && data.success) {
          updateBadgeUI(data.unread_count || 0);
          renderNotificationsList(data.notifications || []);
          renderDashboardNotifPopup(data.unread_count || 0, data.notifications || [], false);
        }
      })
      .catch(function () {});
  }

  function renderNotificationsList(items) {
    if (!notifListEl) return;
    if (!items || items.length === 0) {
      notifListEl.innerHTML = '<div class="p-4 text-center text-muted small">Belum ada notifikasi masuk.</div>';
      return;
    }
    notifListEl.innerHTML = items.map(function (n) {
      const isTaskDone = (n.notif_type || "incident") === "task_completed";
      const unreadClass = Number(n.is_read) === 0 ? "unread" : "";
      const unreadDot = Number(n.is_read) === 0 ? '<span class="notif-unread-dot" title="Belum dibaca"></span>' : "";
      const iconCircleClass = isTaskDone ? "bg-success-subtle text-success" : "bg-danger-subtle text-danger";
      const iconSvg = isTaskDone
        ? '<svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path></svg>'
        : '<svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>';
      const href = escapeHtml(n.link || (isTaskDone ? "../admin/status-perbaikan.php" : "../admin/monitoring.php"));
      return `
        <a href="${href}" class="notif-item ${unreadClass}" data-notif-id="${Number(n.id)}">
          <div class="notif-icon-circle ${iconCircleClass}">
            ${iconSvg}
          </div>
          <div class="flex-grow-1 min-w-0">
            <div class="d-flex justify-content-between align-items-start gap-2">
              <p class="mb-0 fw-bold small text-dark">${escapeHtml(n.title)}</p>
              ${unreadDot}
            </div>
            <p class="mb-1 text-muted" style="font-size: 11.5px; line-height: 1.4;">${escapeHtml(n.message)}</p>
            <small class="text-secondary" style="font-size: 10px;">${escapeHtml(n.formatted_time || "")} WIB</small>
          </div>
        </a>
      `;
    }).join("");
  }

  function showLiveAdminToast(notif) {
    let container = document.getElementById("adminLiveNotifContainer");
    if (!container) {
      container = document.createElement("div");
      container.id = "adminLiveNotifContainer";
      container.className = "position-fixed bottom-0 end-0 p-3";
      container.style.zIndex = "1085";
      document.body.appendChild(container);
    }

    const isTaskDone = (notif.notif_type || "incident") === "task_completed";
    const headerBg = isTaskDone ? "#059669" : "#dc2626";
    const href = escapeHtml(notif.link || (isTaskDone ? "../admin/status-perbaikan.php" : "../admin/monitoring.php"));
    const btnText = isTaskDone ? "Lihat Status &rarr;" : "Lihat Laporan &rarr;";

    const toastEl = document.createElement("div");
    toastEl.className = "toast border-0 shadow-lg show mb-2";
    toastEl.setAttribute("role", "alert");
    toastEl.style.background = "#0f172a";
    toastEl.style.color = "#ffffff";
    toastEl.innerHTML = `
      <div class="toast-header border-0 text-white" style="background: ${headerBg};">
        <strong class="me-auto small">${escapeHtml(notif.title)}</strong>
        <small class="text-white-50">Baru saja</small>
        <button type="button" class="btn-close btn-close-white ms-2" data-bs-dismiss="toast" aria-label="Close"></button>
      </div>
      <div class="toast-body small">
        <div class="mb-2">${escapeHtml(notif.message)}</div>
        <a href="${href}" class="btn btn-sm btn-light fw-bold py-1 px-2" style="font-size: 11px;">${btnText}</a>
      </div>
    `;
    container.appendChild(toastEl);

    setTimeout(function () {
      if (typeof bootstrap !== "undefined") {
        const bsToast = new bootstrap.Toast(toastEl);
        bsToast.hide();
      } else {
        toastEl.remove();
      }
    }, 7000);
  }

  function handleMarkAllRead(e) {
    if (e) {
      e.preventDefault();
      e.stopPropagation();
    }
    if (markAllBtn) {
      markAllBtn.disabled = true;
      markAllBtn.textContent = "Memproses...";
    }
    const formData = new FormData();
    formData.append("action", "mark_all_read");
    fetch("../actions/notifications-api.php", {
      method: "POST",
      body: formData,
      credentials: "same-origin"
    })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (data && data.success) {
          updateBadgeUI(data.unread_count || 0);
          renderNotificationsList(data.notifications || []);
          renderDashboardNotifPopup(data.unread_count || 0, data.notifications || [], false);
        }
      })
      .catch(function () {})
      .finally(function () {
        if (markAllBtn) {
          markAllBtn.disabled = false;
          markAllBtn.textContent = "Tandai semua";
        }
      });
  }

  window.markAllAdminNotifsRead = handleMarkAllRead;

  if (markAllBtn) {
    markAllBtn.addEventListener("click", handleMarkAllRead);
  }

  if (notifListEl) {
    notifListEl.addEventListener("click", function (e) {
      const item = e.target.closest(".notif-item[data-notif-id]");
      if (!item) return;
      markOneRead(item.getAttribute("data-notif-id"), true);
    });
  }

  if (dashListEl) {
    dashListEl.addEventListener("click", function (e) {
      const dismissBtn = e.target.closest(".dash-notif-dismiss[data-notif-id]");
      if (dismissBtn) {
        markOneRead(dismissBtn.getAttribute("data-notif-id"), false);
        return;
      }
      const actionLink = e.target.closest(".dash-notif-action[data-notif-id]");
      if (actionLink) {
        markOneRead(actionLink.getAttribute("data-notif-id"), true);
      }
    });
  }

  setInterval(function () {
    fetch("../actions/notifications-api.php?action=fetch")
      .then(function (res) { return res.ok ? res.json() : null; })
      .then(function (data) {
        if (!data || !data.success) return;
        updateBadgeUI(data.unread_count || 0);
        renderNotificationsList(data.notifications || []);

        const newLatestId = parseInt(data.latest_id || "0", 10);
        const hasNewArrival = (newLatestId > lastKnownId);
        renderDashboardNotifPopup(data.unread_count || 0, data.notifications || [], hasNewArrival);

        if (hasNewArrival && Array.isArray(data.notifications) && data.notifications.length > 0) {
          const newest = data.notifications.find(function (item) {
            return parseInt(item.id, 10) === newLatestId && Number(item.is_read) === 0;
          });
          if (newest && !popupModalEl) {
            showLiveAdminToast(newest);
          }
          lastKnownId = newLatestId;
        } else if (newLatestId > lastKnownId) {
          lastKnownId = newLatestId;
        }
      })
      .catch(function () {});
  }, 5000);
}

/**
 * Password Visibility Toggle for Login Screen
 */
function initPasswordToggle() {
  const toggleBtn = document.getElementById("togglePasswordBtn");
  const passwordInput = document.getElementById("passwordInput");

  if (!toggleBtn || !passwordInput) return;

  toggleBtn.addEventListener("click", function () {
    const isPassword = passwordInput.getAttribute("type") === "password";
    passwordInput.setAttribute("type", isPassword ? "text" : "password");

    const eyeIcon = toggleBtn.querySelector("svg");
    if (eyeIcon) {
      if (isPassword) {
        // Show Slash Eye Icon
        eyeIcon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l18 18"></path>';
      } else {
        // Show Normal Eye Icon
        eyeIcon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>';
      }
    }
  });
}

/**
 * Instant Client-side Table Search Filter
 */
function initTableQuickSearch() {
  const searchInputs = document.querySelectorAll(".table-search-input");

  searchInputs.forEach(function (input) {
    const targetTableSelector = input.getAttribute("data-target-table") || ".table-custom";
    const targetTable = document.querySelector(targetTableSelector);
    if (!targetTable) return;

    const rows = targetTable.querySelectorAll("tbody tr");

    input.addEventListener("input", function () {
      const keyword = input.value.toLowerCase().trim();

      rows.forEach(function (row) {
        const text = row.textContent.toLowerCase();
        if (keyword === "" || text.includes(keyword)) {
          row.style.display = "";
          row.style.animation = "fadeIn 0.25s ease both";
        } else {
          row.style.display = "none";
        }
      });
    });
  });
}

/**
 * Initialize Horizontal Machine Bar Chart with Smooth Animation
 */
function initMachineHorizontalChart(canvasId, labels, dataValues) {
  const ctx = document.getElementById(canvasId);
  if (!ctx) return;

  new Chart(ctx, {
    type: 'bar',
    data: {
      labels: labels,
      datasets: [{
        label: 'Total Part Jatuh',
        data: dataValues,
        backgroundColor: '#1d6cf6',
        borderRadius: 6,
        borderSkipped: false
      }]
    },
    options: {
      indexAxis: 'y',
      responsive: true,
      maintainAspectRatio: false,
      animation: {
        duration: 1200,
        easing: 'easeOutQuart'
      },
      plugins: {
        legend: { display: false },
        tooltip: {
          backgroundColor: '#0f172a',
          padding: 12,
          cornerRadius: 8,
          titleFont: { family: 'Plus Jakarta Sans', weight: '700' },
          bodyFont: { family: 'Plus Jakarta Sans' }
        }
      },
      scales: {
        x: {
          grid: { color: '#f1f5f9' },
          ticks: { font: { family: 'Plus Jakarta Sans' } }
        },
        y: {
          grid: { display: false },
          ticks: { font: { family: 'Plus Jakarta Sans', weight: '600' } }
        }
      }
    }
  });
}

/**
 * Initialize Status Composition Donut Chart with Smooth Animation
 */
function initStatusDonutChart(canvasId, belumCount, dalamCount, selesaiCount) {
  const ctx = document.getElementById(canvasId);
  if (!ctx) return;

  new Chart(ctx, {
    type: 'doughnut',
    data: {
      labels: ['Belum Diperbaiki', 'Dalam Perbaikan', 'Selesai'],
      datasets: [{
        data: [belumCount, dalamCount, selesaiCount],
        backgroundColor: ['#ef4444', '#2563eb', '#0d9488'],
        borderWidth: 0,
        hoverOffset: 6
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      animation: {
        duration: 1400,
        easing: 'easeOutQuart'
      },
      plugins: {
        legend: {
          position: 'bottom',
          labels: {
            font: { family: 'Plus Jakarta Sans', weight: '600' },
            usePointStyle: true,
            boxWidth: 10
          }
        },
        tooltip: {
          backgroundColor: '#0f172a',
          padding: 12,
          cornerRadius: 8,
          titleFont: { family: 'Plus Jakarta Sans', weight: '700' },
          bodyFont: { family: 'Plus Jakarta Sans' }
        }
      },
      cutout: '72%'
    }
  });
}

/**
 * Initialize Line Distribution Vertical Bar Chart with Smooth Animation
 */
function initLineDistributionChart(canvasId, labels, dataValues) {
  const ctx = document.getElementById(canvasId);
  if (!ctx) return;

  new Chart(ctx, {
    type: 'bar',
    data: {
      labels: labels,
      datasets: [{
        label: 'Jumlah Part Jatuh',
        data: dataValues,
        backgroundColor: '#3b82f6',
        borderRadius: 6
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      animation: {
        duration: 1200,
        easing: 'easeOutQuart'
      },
      plugins: {
        legend: { display: false },
        tooltip: {
          backgroundColor: '#0f172a',
          padding: 12,
          cornerRadius: 8,
          titleFont: { family: 'Plus Jakarta Sans', weight: '700' },
          bodyFont: { family: 'Plus Jakarta Sans' }
        }
      },
      scales: {
        x: {
          grid: { display: false },
          ticks: { font: { family: 'Plus Jakarta Sans' } }
        },
        y: {
          grid: { color: '#f1f5f9' },
          ticks: { font: { family: 'Plus Jakarta Sans' } }
        }
      }
    }
  });
}

/**
 * Confirm delete helper
 */
function confirmDelete(message) {
  return confirm(message || "Apakah Anda yakin ingin menghapus data insiden ini?");
}
