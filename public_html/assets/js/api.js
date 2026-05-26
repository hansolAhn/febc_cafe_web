const JSON_HEADERS = { "Content-Type": "application/json" };

async function parseJsonResponse(response) {
  const payload = await response.json().catch(() => null);
  if (!payload) {
    throw new Error("서버 응답을 읽지 못했습니다.");
  }

  if (!response.ok || payload.ok === false) {
    const error = new Error(payload.message || "요청 처리에 실패했습니다.");
    error.status = response.status;
    error.data = payload.data;
    throw error;
  }

  return payload.data;
}

export async function apiGet(url) {
  const response = await fetch(url, { cache: "no-store" });
  return parseJsonResponse(response);
}

export async function apiPost(url, body) {
  const response = await fetch(url, {
    method: "POST",
    headers: JSON_HEADERS,
    body: JSON.stringify(body || {})
  });
  return parseJsonResponse(response);
}

export async function apiPostForm(url, formData) {
  const response = await fetch(url, {
    method: "POST",
    body: formData
  });
  return parseJsonResponse(response);
}

export function getMenus() {
  return apiGet("/api/cafe/kiosk/menus.php");
}

export function getAdminMenus() {
  return apiGet("/api/cafe/admin/menus.php");
}

export function getKioskSettings() {
  return apiGet("/api/cafe/kiosk/settings.php");
}

export function saveKioskSettings(payload) {
  return apiPost("/api/cafe/admin/kiosk-settings.php", payload);
}

export function uploadKioskHeroImage(file) {
  const formData = new FormData();
  formData.append("heroImage", file);
  return apiPostForm("/api/cafe/admin/kiosk-hero-upload.php", formData);
}

export function lookupEmployeeByCard(cardUid) {
  return apiPost("/api/cafe/kiosk/tag.php", { cardUid });
}

export function pollBridgeTag(kioskId = "main") {
  const params = new URLSearchParams({ kioskId });
  return apiGet(`/api/cafe/bridge/tag-poll.php?${params.toString()}`);
}

export function linkCardToEmployee({ cardUid, name, phone }) {
  return apiPost("/api/cafe/kiosk/link-card.php", { cardUid, name, phone });
}

export function lookupEmployeeNoCard({ name, phone }) {
  return apiPost("/api/cafe/kiosk/no-card.php", { name, phone });
}

export function createOrder(payload) {
  return apiPost("/api/cafe/kiosk/order.php", payload);
}

export function getMonthlyStatuses(params = {}) {
  const query = new URLSearchParams(params);
  return apiGet(`/api/cafe/admin/monthly-list.php?${query.toString()}`);
}

export function saveMonthlyStatus(payload) {
  return apiPost("/api/cafe/admin/monthly-save.php", payload);
}

export function getAdminEmployees(params = {}) {
  const query = new URLSearchParams(params);
  return apiGet(`/api/cafe/admin/employees.php?${query.toString()}`);
}

export function saveAdminMenu(payload) {
  return apiPost("/api/cafe/admin/menu-save.php", payload);
}

export function deleteAdminMenu(menuId) {
  return apiPost("/api/cafe/admin/menu-delete.php", { menuId });
}

export function getAdminStats(params = {}) {
  const query = new URLSearchParams(params);
  return apiGet(`/api/cafe/admin/stats.php?${query.toString()}`);
}
