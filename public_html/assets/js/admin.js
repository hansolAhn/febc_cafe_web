import {
  deleteAdminMenu,
  getAdminEmployees,
  getAdminMenus,
  getAdminStats,
  getKioskSettings,
  getMonthlyStatuses,
  saveAdminMenu,
  saveKioskSettings,
  saveMonthlyStatus,
  uploadKioskHeroImage
} from "./api.js";

const THEME_PRESETS = [
  {
    key: "coffee",
    label: "커피 브라운",
    tagBarBackgroundColor: "#d6975c",
    tagMessageBackgroundColor: "#b97843",
    tagTextColor: "#ffffff",
    tagSearchButtonBackground: "rgba(255, 255, 255, 0.26)",
    tagSearchButtonIconColor: "#533514",
    tagSearchButtonBorderColor: "rgba(255, 255, 255, 0.34)"
  },
  {
    key: "cream",
    label: "크림 오렌지",
    tagBarBackgroundColor: "#f3b28e",
    tagMessageBackgroundColor: "#ef7e51",
    tagTextColor: "#ffffff",
    tagSearchButtonBackground: "rgba(255, 255, 255, 0.34)",
    tagSearchButtonIconColor: "#6b351f",
    tagSearchButtonBorderColor: "rgba(255, 255, 255, 0.46)"
  },
  {
    key: "navy",
    label: "차분한 네이비",
    tagBarBackgroundColor: "#314050",
    tagMessageBackgroundColor: "#172033",
    tagTextColor: "#ffffff",
    tagSearchButtonBackground: "rgba(255, 255, 255, 0.22)",
    tagSearchButtonIconColor: "#ffffff",
    tagSearchButtonBorderColor: "rgba(255, 255, 255, 0.3)"
  }
];

const tabs = Array.from(document.querySelectorAll(".adminTabs button"));
const panels = Array.from(document.querySelectorAll("[data-panel]"));
const monthlyMonthInput = document.getElementById("monthlyMonthInput");
const monthlySearchInput = document.getElementById("monthlySearchInput");
const monthlyReloadButton = document.getElementById("monthlyReloadButton");
const monthlySummary = document.getElementById("monthlySummary");
const monthlyList = document.getElementById("monthlyList");
const employeeSearchInput = document.getElementById("employeeSearchInput");
const employeeReloadButton = document.getElementById("employeeReloadButton");
const employeeList = document.getElementById("employeeList");
const menuList = document.getElementById("adminMenuList");
const menuForm = document.getElementById("menuForm");
const menuMessage = document.getElementById("menuMessage");
const menuResetButton = document.getElementById("menuResetButton");
const statsMonthInput = document.getElementById("statsMonthInput");
const statsReloadButton = document.getElementById("statsReloadButton");
const statsSummary = document.getElementById("statsSummary");
const menuStatsList = document.getElementById("menuStatsList");
const orderList = document.getElementById("adminOrderList");
const themePresetList = document.getElementById("themePresetList");
const heroImageInput = document.getElementById("heroImageInput");
const heroImageUrlInput = document.getElementById("heroImageUrlInput");
const showBrandLogoInput = document.getElementById("showBrandLogoInput");
const showBrandOverlayInput = document.getElementById("showBrandOverlayInput");
const showBrandShadowInput = document.getElementById("showBrandShadowInput");
const uploadHeroButton = document.getElementById("uploadHeroButton");
const saveKioskSettingsButton = document.getElementById("saveKioskSettingsButton");
const kioskSettingsMessage = document.getElementById("kioskSettingsMessage");
const kioskPreview = document.querySelector(".kioskPreview");

let activeSettings = {
  ...THEME_PRESETS[0],
  heroImageUrl: "/assets/coffee.jpg",
  showBrandLogo: false,
  showBrandOverlay: false,
  showBrandShadow: false
};
let menus = [];
const HERO_MIN_WIDTH = 960;
const HERO_MIN_HEIGHT = 1168;
const HERO_TARGET_RATIO = HERO_MIN_WIDTH / HERO_MIN_HEIGHT;

function currentYearMonth() {
  return new Date().toISOString().slice(0, 7);
}

function formatPrice(value) {
  return `${Number(value || 0).toLocaleString("ko-KR")}P`;
}

function escapeHtml(value) {
  return String(value ?? "")
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;")
    .replace(/'/g, "&#039;");
}

function cssUrl(value) {
  return `url("${String(value || "").replace(/"/g, '\\"')}")`;
}

function isSettingEnabled(value) {
  return value === true || value === 1 || value === "1" || value === "true" || value === "on" || value === "yes";
}

function syncBrandSettingsFromInputs() {
  activeSettings.showBrandLogo = showBrandLogoInput.checked;
  activeSettings.showBrandOverlay = showBrandOverlayInput.checked;
  activeSettings.showBrandShadow = showBrandShadowInput.checked;
}

function getImageDimensions(file) {
  return new Promise((resolve, reject) => {
    const image = new Image();
    const objectUrl = URL.createObjectURL(file);

    image.onload = () => {
      URL.revokeObjectURL(objectUrl);
      resolve({ width: image.naturalWidth, height: image.naturalHeight });
    };

    image.onerror = () => {
      URL.revokeObjectURL(objectUrl);
      reject(new Error("이미지 크기를 확인하지 못했습니다."));
    };

    image.src = objectUrl;
  });
}

function getHeroImageNotice(dimensions) {
  const notices = [];
  const ratio = dimensions.width / dimensions.height;

  if (dimensions.width < HERO_MIN_WIDTH || dimensions.height < HERO_MIN_HEIGHT) {
    notices.push(`권장 최소 크기 ${HERO_MIN_WIDTH}×${HERO_MIN_HEIGHT}px보다 작아 화면에서 흐리게 보일 수 있습니다.`);
  }

  if (Math.abs(ratio - HERO_TARGET_RATIO) > 0.09) {
    notices.push("권장 비율과 달라 화면에 여백이나 일부 잘림이 생길 수 있습니다.");
  }

  return notices.join(" ");
}

function setTab(tabName) {
  tabs.forEach((tab) => tab.classList.toggle("is-active", tab.dataset.tab === tabName));
  panels.forEach((panel) => panel.classList.toggle("hidden", panel.dataset.panel !== tabName));
}

function renderListEmpty(target, message) {
  target.innerHTML = `<div class="adminEmpty">${escapeHtml(message)}</div>`;
}

function renderMetrics(target, metrics) {
  target.innerHTML = metrics.map((item) => `
    <div class="adminMetric">
      <span>${escapeHtml(item.label)}</span>
      <strong>${escapeHtml(item.value)}</strong>
    </div>
  `).join("");
}

async function loadMonthly() {
  try {
    const data = await getMonthlyStatuses({
      yearMonth: monthlyMonthInput.value || currentYearMonth(),
      search: monthlySearchInput.value.trim()
    });
    const summary = data.summary || {};
    renderMetrics(monthlySummary, [
      { label: "직원", value: `${summary.employeeCount || 0}명` },
      { label: "충전 완료", value: `${summary.chargedCount || 0}명` },
      { label: "사용 포인트", value: formatPrice(summary.usedPoints || 0) },
      { label: "잔여 포인트", value: formatPrice(summary.balance || 0) }
    ]);
    renderMonthlyTable(data.rows || []);
  } catch (error) {
    renderListEmpty(monthlyList, error.message);
  }
}

function renderMonthlyTable(rows) {
  if (rows.length === 0) {
    renderListEmpty(monthlyList, "직원 데이터가 없습니다.");
    return;
  }

  monthlyList.innerHTML = `
    <table class="adminTable">
      <thead>
        <tr>
          <th>직원</th>
          <th>부서/직급</th>
          <th>충전액</th>
          <th>지급 포인트</th>
          <th>사용</th>
          <th>잔액</th>
          <th>상태</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        ${rows.map((row) => `
          <tr data-employee-id="${escapeHtml(row.employeeId)}">
            <td><strong>${escapeHtml(row.name)}</strong><span>${escapeHtml(row.employeeNo)}</span></td>
            <td>${escapeHtml(row.department)}<span>${escapeHtml(row.position)}</span></td>
            <td><input class="chargeInput" type="number" min="0" step="1000" value="${Number(row.chargeAmount || 0)}" /></td>
            <td><input class="grantedInput" type="number" min="0" step="1000" value="${Number(row.grantedPoints || 0)}" /></td>
            <td>${formatPrice(row.usedPoints || 0)}</td>
            <td>${formatPrice(row.balance || 0)}</td>
            <td><label class="inlineCheck"><input class="chargedInput" type="checkbox" ${row.isCharged ? "checked" : ""} /> 충전</label></td>
            <td><button type="button" class="smallGhostButton" data-save-monthly>저장</button></td>
          </tr>
        `).join("")}
      </tbody>
    </table>
  `;

  monthlyList.querySelectorAll("[data-save-monthly]").forEach((button) => {
    button.addEventListener("click", async () => {
      const tr = button.closest("tr");
      button.disabled = true;
      try {
        await saveMonthlyStatus({
          employeeId: tr.dataset.employeeId,
          yearMonth: monthlyMonthInput.value || currentYearMonth(),
          chargeAmount: Number(tr.querySelector(".chargeInput").value || 0),
          grantedPoints: Number(tr.querySelector(".grantedInput").value || 0),
          isCharged: tr.querySelector(".chargedInput").checked
        });
        await loadMonthly();
      } catch (error) {
        window.alert(error.message);
      } finally {
        button.disabled = false;
      }
    });
  });
}

async function loadEmployees() {
  try {
    const data = await getAdminEmployees({ search: employeeSearchInput.value.trim() });
    const rows = data.employees || [];
    if (rows.length === 0) {
      renderListEmpty(employeeList, "직원 데이터가 없습니다.");
      return;
    }

    employeeList.innerHTML = rows.map((employee) => `
      <article class="adminListItem adminListItem--stack">
        <div>
          <strong>${escapeHtml(employee.name)} <small>${escapeHtml(employee.employeeNo)}</small></strong>
          <span>${escapeHtml(employee.department)} · ${escapeHtml(employee.position)}</span>
          <span>사원증: ${employee.cards && employee.cards.length ? employee.cards.map((card) => escapeHtml(card.uid)).join(", ") : "미등록"}</span>
        </div>
        <b class="${employee.monthlyStatus ? "" : "dangerText"}">${employee.monthlyStatus ? formatPrice(employee.monthlyStatus.balance) : "포인트 미충전"}</b>
      </article>
    `).join("");
  } catch (error) {
    renderListEmpty(employeeList, error.message);
  }
}

function readMenuForm() {
  return {
    id: document.getElementById("menuIdInput").value,
    name: document.getElementById("menuNameInput").value.trim(),
    category: document.getElementById("menuCategoryInput").value.trim(),
    price: Number(document.getElementById("menuPriceInput").value || 0),
    imageUrl: document.getElementById("menuImageInput").value.trim(),
    description: document.getElementById("menuDescriptionInput").value.trim(),
    isSoldOut: document.getElementById("menuSoldOutInput").checked,
    isHidden: document.getElementById("menuHiddenInput").checked
  };
}

function fillMenuForm(menu = null) {
  document.getElementById("menuIdInput").value = menu?.id || "";
  document.getElementById("menuNameInput").value = menu?.name || "";
  document.getElementById("menuCategoryInput").value = menu?.category || "";
  document.getElementById("menuPriceInput").value = menu?.price || "";
  document.getElementById("menuImageInput").value = menu?.imageUrl || menu?.image_url || "";
  document.getElementById("menuDescriptionInput").value = menu?.description || "";
  document.getElementById("menuSoldOutInput").checked = Number(menu?.is_sold_out || menu?.isSoldOut || 0) === 1;
  document.getElementById("menuHiddenInput").checked = Number(menu?.is_hidden || menu?.isHidden || 0) === 1;
  menuMessage.textContent = "";
}

async function loadMenusForAdmin() {
  try {
    const data = await getAdminMenus();
    menus = data.menus || [];
    if (menus.length === 0) {
      renderListEmpty(menuList, "등록된 메뉴가 없습니다.");
      return;
    }

    menuList.innerHTML = menus.map((menu) => `
      <article class="adminListItem">
        <div>
          <strong>${escapeHtml(menu.name)}</strong>
          <span>${escapeHtml(menu.category)} · ${Number(menu.is_sold_out || menu.isSoldOut) ? "품절" : "판매중"}</span>
        </div>
        <b>${formatPrice(menu.price)}</b>
        <div class="adminRowActions">
          <button type="button" class="smallGhostButton" data-edit-menu="${escapeHtml(menu.id)}">수정</button>
          <button type="button" class="smallGhostButton" data-delete-menu="${escapeHtml(menu.id)}">삭제</button>
        </div>
      </article>
    `).join("");

    menuList.querySelectorAll("[data-edit-menu]").forEach((button) => {
      button.addEventListener("click", () => fillMenuForm(menus.find((menu) => menu.id === button.dataset.editMenu)));
    });
    menuList.querySelectorAll("[data-delete-menu]").forEach((button) => {
      button.addEventListener("click", async () => {
        if (!window.confirm("이 메뉴를 삭제 처리할까요?")) return;
        await deleteAdminMenu(button.dataset.deleteMenu);
        fillMenuForm();
        await loadMenusForAdmin();
      });
    });
  } catch (error) {
    renderListEmpty(menuList, error.message);
  }
}

async function loadStats() {
  try {
    const data = await getAdminStats({ yearMonth: statsMonthInput.value || currentYearMonth() });
    const summary = data.summary || {};
    renderMetrics(statsSummary, [
      { label: "주문 수", value: `${summary.orderCount || 0}건` },
      { label: "완료", value: `${summary.completedCount || 0}건` },
      { label: "취소", value: `${summary.canceledCount || 0}건` },
      { label: "사용 포인트", value: formatPrice(summary.totalAmount || 0) }
    ]);
    renderStatsLists(data.menuStats || [], data.orders || []);
  } catch (error) {
    renderListEmpty(menuStatsList, error.message);
  }
}

function renderStatsLists(menuStats, orders) {
  if (menuStats.length === 0) renderListEmpty(menuStatsList, "집계할 메뉴가 없습니다.");
  else {
    menuStatsList.innerHTML = menuStats.map((item) => `
      <article class="adminListItem">
        <div>
          <strong>${escapeHtml(item.menuName)}</strong>
          <span>${escapeHtml(item.optionText || "기본")}</span>
        </div>
        <b>${Number(item.quantity || 0)}개</b>
      </article>
    `).join("");
  }

  if (orders.length === 0) renderListEmpty(orderList, "최근 주문이 없습니다.");
  else {
    orderList.innerHTML = orders.map((order) => `
      <article class="adminListItem">
        <div>
          <strong>#${escapeHtml(order.order_number)} ${escapeHtml(order.employee_name)}</strong>
          <span>${escapeHtml(order.status)} · ${escapeHtml(order.created_at)}</span>
        </div>
        <b>${formatPrice(order.total_amount)}</b>
      </article>
    `).join("");
  }
}

function renderThemePresets() {
  themePresetList.innerHTML = THEME_PRESETS.map((theme) => `
    <button type="button" class="themePresetButton${theme.key === activeSettings.themeKey ? " is-active" : ""}" data-theme="${theme.key}">
      ${escapeHtml(theme.label)}
      <span class="themePresetSwatch">
        <span style="background:${theme.tagBarBackgroundColor}"></span>
        <span style="background:${theme.tagMessageBackgroundColor}"></span>
        <span style="background:${theme.tagSearchButtonBackground}"></span>
      </span>
    </button>
  `).join("");

  themePresetList.querySelectorAll("[data-theme]").forEach((button) => {
    button.addEventListener("click", () => {
      const theme = THEME_PRESETS.find((item) => item.key === button.dataset.theme);
      activeSettings = { ...activeSettings, ...theme, themeKey: theme.key };
      renderThemePresets();
      renderKioskPreview();
    });
  });
}

function renderKioskPreview() {
  const showBrandLogo = isSettingEnabled(activeSettings.showBrandLogo);
  const showBrandOverlay = isSettingEnabled(activeSettings.showBrandOverlay);
  const showBrandShadow = isSettingEnabled(activeSettings.showBrandShadow);

  heroImageUrlInput.value = activeSettings.heroImageUrl || "/assets/coffee.jpg";
  showBrandLogoInput.checked = showBrandLogo;
  showBrandOverlayInput.checked = showBrandOverlay;
  showBrandShadowInput.checked = showBrandShadow;

  kioskPreview.style.setProperty("--preview-image-url", cssUrl(heroImageUrlInput.value));
  kioskPreview.style.setProperty("--preview-brand-display", showBrandLogo ? "block" : "none");
  kioskPreview.style.setProperty("--preview-brand-overlay-opacity", showBrandOverlay ? "1" : "0");
  kioskPreview.style.setProperty("--preview-brand-shadow", showBrandShadow ? "0 1px 3px rgba(0, 0, 0, 0.38)" : "none");
  kioskPreview.style.setProperty("--preview-bar-bg", activeSettings.tagBarBackgroundColor);
  kioskPreview.style.setProperty("--preview-message-bg", activeSettings.tagMessageBackgroundColor);
  kioskPreview.style.setProperty("--preview-text-color", activeSettings.tagTextColor);
  kioskPreview.style.setProperty("--preview-search-bg", activeSettings.tagSearchButtonBackground);
  kioskPreview.style.setProperty("--preview-search-color", activeSettings.tagSearchButtonIconColor);
  kioskPreview.style.setProperty("--preview-search-border", activeSettings.tagSearchButtonBorderColor);
}

async function loadKioskSettingsForAdmin() {
  try {
    const settings = await getKioskSettings();
    activeSettings = { ...activeSettings, ...settings };
    if (!activeSettings.themeKey) activeSettings.themeKey = "coffee";
  } catch (error) {
    kioskSettingsMessage.textContent = error.message;
  }
  renderThemePresets();
  renderKioskPreview();
}

async function uploadHeroImage() {
  const file = heroImageInput.files?.[0];
  if (!file) {
    kioskSettingsMessage.textContent = "업로드할 사진을 먼저 선택해 주세요.";
    return;
  }

  let dimensionNotice = "";
  try {
    const dimensions = await getImageDimensions(file);
    dimensionNotice = getHeroImageNotice(dimensions);
  } catch (error) {
    dimensionNotice = error.message;
  }

  try {
    kioskSettingsMessage.textContent = "사진을 업로드하는 중입니다.";
    const result = await uploadKioskHeroImage(file);
    activeSettings.heroImageUrl = result.heroImageUrl;
    heroImageInput.value = "";
    kioskSettingsMessage.textContent = "사진 업로드가 완료되었습니다. 설정 저장을 눌러 적용해 주세요.";
    if (dimensionNotice) {
      kioskSettingsMessage.textContent += ` ${dimensionNotice}`;
    }
    renderKioskPreview();
  } catch (error) {
    kioskSettingsMessage.textContent = error.message;
  }
}

async function saveSettings() {
  try {
    syncBrandSettingsFromInputs();
    activeSettings.heroImageUrl = heroImageUrlInput.value.trim() || "/assets/coffee.jpg";
    kioskSettingsMessage.textContent = "설정을 저장하는 중입니다.";
    const saved = await saveKioskSettings(activeSettings);
    activeSettings = { ...activeSettings, ...saved };
    kioskSettingsMessage.textContent = "키오스크 화면 설정을 저장했습니다.";
    renderKioskPreview();
  } catch (error) {
    kioskSettingsMessage.textContent = error.message;
  }
}

monthlyMonthInput.value = currentYearMonth();
statsMonthInput.value = currentYearMonth();

tabs.forEach((tab) => {
  tab.addEventListener("click", () => setTab(tab.dataset.tab));
});
monthlyReloadButton.addEventListener("click", loadMonthly);
employeeReloadButton.addEventListener("click", loadEmployees);
statsReloadButton.addEventListener("click", loadStats);
menuResetButton.addEventListener("click", () => fillMenuForm());
menuForm.addEventListener("submit", async (event) => {
  event.preventDefault();
  try {
    menuMessage.textContent = "메뉴를 저장하는 중입니다.";
    await saveAdminMenu(readMenuForm());
    menuMessage.textContent = "메뉴를 저장했습니다.";
    fillMenuForm();
    await loadMenusForAdmin();
  } catch (error) {
    menuMessage.textContent = error.message;
  }
});
heroImageUrlInput.addEventListener("input", () => {
  activeSettings.heroImageUrl = heroImageUrlInput.value.trim();
  renderKioskPreview();
});
[showBrandLogoInput, showBrandOverlayInput, showBrandShadowInput].forEach((input) => {
  input.addEventListener("change", () => {
    syncBrandSettingsFromInputs();
    renderKioskPreview();
  });
});
uploadHeroButton.addEventListener("click", uploadHeroImage);
saveKioskSettingsButton.addEventListener("click", saveSettings);

loadMonthly();
loadEmployees();
loadMenusForAdmin();
loadStats();
loadKioskSettingsForAdmin();
