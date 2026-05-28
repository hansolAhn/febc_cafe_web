import {
  createOrder,
  getKioskSettings,
  getMenus,
  linkCardToEmployee,
  lookupEmployeeByCard,
  lookupEmployeeNoCard,
  pollBridgeTag
} from "./api.js";

const urlParams = new URLSearchParams(window.location.search);
const APP_MODE = urlParams.get("mode") === "app";
const KIOSK_ID = urlParams.get("kioskId") || window.localStorage.getItem("cafeKioskId") || "main";
const BRIDGE_POLL_INTERVAL_MS = 900;
const AUTO_RESET_SECONDS = 10;
const OPTION_GROUPS = [
  { key: "sweetness", label: "당도", values: ["덜 달게", "기본", "더 달게"] },
  { key: "shot", label: "샷", values: ["연하게", "기본", "샷 추가"] },
  { key: "ice", label: "얼음", values: ["적게", "기본", "많이"] },
  { key: "syrup", label: "시럽", values: ["없음", "바닐라", "헤이즐넛"] }
];

const state = {
  screen: "start",
  menus: [],
  category: "전체",
  cart: [],
  employeeData: null,
  selectedCardUid: "",
  pendingLinkCardUid: "",
  lastBridgeEventId: "",
  authMethod: "CARD",
  activeWalletId: "",
  cartExpanded: false,
  submitting: false,
  optionMenu: null,
  optionValues: {},
  doneTimer: null,
  doneRemaining: AUTO_RESET_SECONDS
};

let bridgePollTimer = null;
let bridgePollInFlight = false;
let bridgePollHealthy = false;

if (urlParams.get("kioskId")) {
  window.localStorage.setItem("cafeKioskId", KIOSK_ID);
}
if (APP_MODE) {
  document.body.classList.add("is-app-mode");
}

const el = {
  startScreen: document.getElementById("startScreen"),
  kioskScreen: document.getElementById("kioskScreen"),
  paymentScreen: document.getElementById("paymentScreen"),
  doneScreen: document.getElementById("doneScreen"),
  startTagInput: document.getElementById("startTagInput"),
  startTagButton: document.getElementById("startTagButton"),
  startReaderStatus: document.getElementById("startReaderStatus"),
  startMessage: document.getElementById("startMessage"),
  noCardButton: document.getElementById("noCardButton"),
  noCardModal: document.getElementById("noCardModal"),
  noCardCloseButton: document.getElementById("noCardCloseButton"),
  noCardCancelButton: document.getElementById("noCardCancelButton"),
  noCardSubmitButton: document.getElementById("noCardSubmitButton"),
  noCardNameInput: document.getElementById("noCardNameInput"),
  noCardPhoneInput: document.getElementById("noCardPhoneInput"),
  noCardMessage: document.getElementById("noCardMessage"),
  linkCardModal: document.getElementById("linkCardModal"),
  linkCardCloseButton: document.getElementById("linkCardCloseButton"),
  linkCardCancelButton: document.getElementById("linkCardCancelButton"),
  linkCardSubmitButton: document.getElementById("linkCardSubmitButton"),
  linkCardNameInput: document.getElementById("linkCardNameInput"),
  linkCardPhoneInput: document.getElementById("linkCardPhoneInput"),
  linkCardUidText: document.getElementById("linkCardUidText"),
  linkCardMessage: document.getElementById("linkCardMessage"),
  optionModal: document.getElementById("optionModal"),
  optionTitle: document.getElementById("optionTitle"),
  optionMenuName: document.getElementById("optionMenuName"),
  optionGroups: document.getElementById("optionGroups"),
  optionQuantityInput: document.getElementById("optionQuantityInput"),
  optionCloseButton: document.getElementById("optionCloseButton"),
  optionCancelButton: document.getElementById("optionCancelButton"),
  optionAddButton: document.getElementById("optionAddButton"),
  resetButton: document.getElementById("resetButton"),
  doneResetButton: document.getElementById("doneResetButton"),
  doneCountdown: document.getElementById("doneCountdown"),
  backToMenuButton: document.getElementById("backToMenuButton"),
  categoryList: document.getElementById("categoryList"),
  employeeBar: document.getElementById("employeeBar"),
  employeeName: document.getElementById("employeeName"),
  employeeMeta: document.getElementById("employeeMeta"),
  walletSelectorMenu: document.getElementById("walletSelectorMenu"),
  walletSelectorPayment: document.getElementById("walletSelectorPayment"),
  menuGrid: document.getElementById("menuGrid"),
  cartItems: document.getElementById("cartItems"),
  cartTotal: document.getElementById("cartTotal"),
  goPaymentButton: document.getElementById("goPaymentButton"),
  clearCartButton: document.getElementById("clearCartButton"),
  expandCartButton: document.getElementById("expandCartButton"),
  message: document.getElementById("message"),
  paymentEmployeeBox: document.getElementById("paymentEmployeeBox"),
  paymentItems: document.getElementById("paymentItems"),
  currentBalance: document.getElementById("currentBalance"),
  paymentTotal: document.getElementById("paymentTotal"),
  nextBalance: document.getElementById("nextBalance"),
  submitOrderButton: document.getElementById("submitOrderButton"),
  doneSummary: document.getElementById("doneSummary")
};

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

function makeClientRequestId() {
  if (typeof crypto !== "undefined" && crypto.randomUUID) return crypto.randomUUID();
  return `kiosk-${Date.now()}-${Math.random().toString(16).slice(2)}`;
}

function applyKioskSettings(settings) {
  if (!settings) return;
  const root = document.documentElement;
  if (settings.heroImageUrl) root.style.setProperty("--start-image-url", cssUrl(settings.heroImageUrl));
  root.style.setProperty("--start-brand-display", isSettingEnabled(settings.showBrandLogo) ? "block" : "none");
  root.style.setProperty("--start-brand-overlay-opacity", isSettingEnabled(settings.showBrandOverlay) ? "1" : "0");
  root.style.setProperty("--start-brand-shadow", isSettingEnabled(settings.showBrandShadow) ? "0 1px 3px rgba(0, 0, 0, 0.38)" : "none");
  if (settings.tagBarBackgroundColor) root.style.setProperty("--start-bar-bg", settings.tagBarBackgroundColor);
  if (settings.tagMessageBackgroundColor) root.style.setProperty("--start-message-bg", settings.tagMessageBackgroundColor);
  if (settings.tagTextColor) root.style.setProperty("--start-text-color", settings.tagTextColor);
  if (settings.tagSearchButtonBackground) root.style.setProperty("--start-search-bg", settings.tagSearchButtonBackground);
  if (settings.tagSearchButtonIconColor) root.style.setProperty("--start-search-color", settings.tagSearchButtonIconColor);
  if (settings.tagSearchButtonBorderColor) root.style.setProperty("--start-search-border", settings.tagSearchButtonBorderColor);
}

function cartTotal() {
  return state.cart.reduce((sum, item) => sum + item.price * item.quantity, 0);
}

function clearDoneTimer() {
  if (state.doneTimer) window.clearInterval(state.doneTimer);
  state.doneTimer = null;
}

function setScreen(screen) {
  state.screen = screen;
  el.startScreen.classList.toggle("hidden", screen !== "start");
  el.kioskScreen.classList.toggle("hidden", screen !== "menu");
  el.paymentScreen.classList.toggle("hidden", screen !== "payment");
  el.doneScreen.classList.toggle("hidden", screen !== "done");
  if (screen !== "done") clearDoneTimer();
}

function setMessage(message) {
  el.message.textContent = message || "";
}

function setStartMessage(message) {
  el.startMessage.textContent = message || "";
}

function setReaderStatus(message) {
  if (el.startReaderStatus) el.startReaderStatus.textContent = message || "";
}

function isModalOpen(modal) {
  return modal && !modal.classList.contains("hidden");
}

function canPollBridgeTags() {
  return state.screen === "start" && !state.pendingLinkCardUid && !isModalOpen(el.noCardModal) && !isModalOpen(el.linkCardModal);
}

function isDrinkMenu(menu) {
  const category = String(menu.category || "");
  return /커피|음료|라떼|티|에이드|주스|논커피/i.test(category);
}

function getImageUrl(menu) {
  return menu.imageUrl || menu.image_url || "";
}

function getWallets() {
  if (!state.employeeData) return [];

  const monthlyStatus = state.employeeData.monthlyStatus;
  const wallets = [
    {
      id: "personal",
      type: "PERSONAL",
      label: "개인 포인트",
      balance: Number(monthlyStatus?.balance ?? 0),
      isCharged: Boolean(monthlyStatus?.isCharged)
    }
  ];

  const departmentWallets = state.employeeData.departmentWallets || state.employeeData.wallets || [];
  departmentWallets.forEach((wallet) => {
    wallets.push({
      id: `department:${wallet.id || wallet.department || wallet.name}`,
      type: "DEPARTMENT",
      walletId: wallet.id || "",
      label: wallet.name || wallet.department || "부서 포인트",
      balance: Number(wallet.balance || 0),
      isCharged: true
    });
  });

  return wallets;
}

function getActiveWallet() {
  const wallets = getWallets();
  return wallets.find((wallet) => wallet.id === state.activeWalletId) || wallets[0] || null;
}

function resetAll() {
  clearDoneTimer();
  state.category = "전체";
  state.cart = [];
  state.employeeData = null;
  state.selectedCardUid = "";
  state.pendingLinkCardUid = "";
  state.authMethod = "CARD";
  state.activeWalletId = "";
  state.cartExpanded = false;
  state.submitting = false;
  state.optionMenu = null;
  el.startTagInput.value = "";
  setMessage("");
  setStartMessage("");
  renderAll();
  setScreen("start");
}

function renderCategories() {
  const categories = ["전체", ...new Set(state.menus.map((menu) => menu.category).filter(Boolean))];
  el.categoryList.innerHTML = "";

  categories.forEach((category) => {
    const button = document.createElement("button");
    button.type = "button";
    button.textContent = category;
    button.className = category === state.category ? "is-active" : "";
    button.addEventListener("click", () => {
      state.category = category;
      renderCategories();
      renderMenus();
    });
    el.categoryList.appendChild(button);
  });
}

function renderMenus() {
  const menus = state.menus.filter((menu) => state.category === "전체" || menu.category === state.category);
  el.menuGrid.innerHTML = "";

  if (menus.length === 0) {
    const empty = document.createElement("div");
    empty.className = "mutedBox cartItem";
    empty.textContent = "등록된 메뉴가 없습니다.";
    el.menuGrid.appendChild(empty);
    return;
  }

  menus.forEach((menu) => {
    const imageUrl = getImageUrl(menu);
    const soldOut = Number(menu.is_sold_out || menu.isSoldOut) === 1;
    const button = document.createElement("button");
    button.type = "button";
    button.className = `menuCard${soldOut ? " is-soldout" : ""}${imageUrl ? " menuCard--image" : ""}`;
    button.disabled = soldOut;
    button.innerHTML = `
      ${imageUrl ? `<div class="menuCard__image" style="background-image:${cssUrl(imageUrl)}"></div>` : ""}
      <div class="menuCard__body">
        <div>
          <div class="menuCard__category">${escapeHtml(menu.category)}</div>
          <div class="menuCard__name">${escapeHtml(menu.name)}</div>
        </div>
        <div class="menuCard__price">${soldOut ? "품절" : formatPrice(menu.price)}</div>
      </div>
    `;
    button.addEventListener("click", () => {
      if (isDrinkMenu(menu)) openOptionModal(menu);
      else addToCart(menu, 1, "");
    });
    el.menuGrid.appendChild(button);
  });
}

function optionTextFromValues(values) {
  return OPTION_GROUPS
    .map((group) => {
      const value = values[group.key] || "기본";
      if (value === "기본" || value === "없음") return "";
      return `${group.label}: ${value}`;
    })
    .filter(Boolean)
    .join(" / ");
}

function openOptionModal(menu) {
  state.optionMenu = menu;
  state.optionValues = {};
  OPTION_GROUPS.forEach((group) => {
    state.optionValues[group.key] = group.values.includes("기본") ? "기본" : group.values[0];
  });
  el.optionTitle.textContent = "옵션 선택";
  el.optionMenuName.textContent = `${menu.name} · ${formatPrice(menu.price)}`;
  el.optionQuantityInput.value = "1";
  renderOptionGroups();
  el.optionModal.classList.remove("hidden");
}

function closeOptionModal() {
  el.optionModal.classList.add("hidden");
  state.optionMenu = null;
  state.optionValues = {};
}

function renderOptionGroups() {
  el.optionGroups.innerHTML = OPTION_GROUPS.map((group) => `
    <div class="optionGroup">
      <strong>${group.label}</strong>
      <div class="optionChoices">
        ${group.values.map((value) => `
          <button type="button" class="${state.optionValues[group.key] === value ? "is-active" : ""}" data-option-key="${group.key}" data-option-value="${escapeHtml(value)}">
            ${escapeHtml(value)}
          </button>
        `).join("")}
      </div>
    </div>
  `).join("");

  el.optionGroups.querySelectorAll("[data-option-key]").forEach((button) => {
    button.addEventListener("click", () => {
      state.optionValues[button.dataset.optionKey] = button.dataset.optionValue;
      renderOptionGroups();
    });
  });
}

function submitOptionAdd() {
  if (!state.optionMenu) return;
  const quantity = Math.max(1, Math.min(20, Number(el.optionQuantityInput.value || 1)));
  addToCart(state.optionMenu, quantity, optionTextFromValues(state.optionValues));
  closeOptionModal();
}

function addToCart(menu, quantity = 1, optionText = "") {
  const found = state.cart.find((item) => item.menuItemId === menu.id && item.optionText === optionText);
  if (found) {
    found.quantity += quantity;
  } else {
    state.cart.push({
      id: `${menu.id}-${Date.now()}-${Math.random().toString(16).slice(2)}`,
      menuItemId: menu.id,
      name: menu.name,
      price: Number(menu.price),
      quantity,
      optionText
    });
  }
  renderCart();
}

function updateQuantity(id, diff) {
  const item = state.cart.find((cartItem) => cartItem.id === id);
  if (!item) return;
  item.quantity += diff;
  if (item.quantity <= 0) {
    state.cart = state.cart.filter((cartItem) => cartItem.id !== id);
  }
  renderCart();
}

function renderCartInto(container, expanded) {
  container.innerHTML = "";
  if (state.cart.length === 0) {
    const empty = document.createElement("div");
    empty.className = "mutedBox cartItem";
    empty.textContent = "메뉴를 선택하면 주문 내역이 표시됩니다.";
    container.appendChild(empty);
    return;
  }

  const visibleItems = expanded ? state.cart : state.cart.slice(0, 3);
  visibleItems.forEach((item) => {
    const row = document.createElement("div");
    row.className = "cartItem";
    row.innerHTML = `
      <div>
        <strong>${escapeHtml(item.name)}</strong>
        ${item.optionText ? `<span>${escapeHtml(item.optionText)}</span>` : ""}
        <span>${item.quantity}개 · ${formatPrice(item.price * item.quantity)}</span>
      </div>
      <div class="qtyControls">
        <button type="button" data-action="minus">-</button>
        <strong>${item.quantity}</strong>
        <button type="button" data-action="plus">+</button>
      </div>
    `;
    row.querySelector('[data-action="minus"]').addEventListener("click", () => updateQuantity(item.id, -1));
    row.querySelector('[data-action="plus"]').addEventListener("click", () => updateQuantity(item.id, 1));
    container.appendChild(row);
  });

  if (!expanded && state.cart.length > 3) {
    const more = document.createElement("button");
    more.type = "button";
    more.className = "cartItem moreCartItem";
    more.innerHTML = `<strong>+${state.cart.length - 3}개 더보기</strong><span>주문 전체보기</span>`;
    more.addEventListener("click", () => {
      state.cartExpanded = true;
      renderCart();
    });
    container.appendChild(more);
  }
}

function renderCart() {
  const total = cartTotal();
  const cartPanel = document.querySelector(".cartPanel");
  cartPanel?.classList.toggle("is-expanded", state.cartExpanded);
  el.expandCartButton.textContent = state.cartExpanded ? "접기" : "전체보기";
  el.expandCartButton.classList.toggle("hidden", state.cart.length <= 3);
  renderCartInto(el.cartItems, state.cartExpanded);
  renderCartInto(el.paymentItems, true);
  el.cartTotal.textContent = formatPrice(total);
  el.paymentTotal.textContent = formatPrice(total);
  el.goPaymentButton.disabled = state.cart.length === 0;
  el.clearCartButton.disabled = state.cart.length === 0;
  renderPaymentSummary();
}

function renderWalletSelectors() {
  const wallets = getWallets();
  const render = (target) => {
    target.innerHTML = "";
    if (wallets.length === 0) {
      target.innerHTML = '<div class="walletEmpty">사원증을 태그한 후 포인트를 선택할 수 있습니다.</div>';
      return;
    }

    wallets.forEach((wallet) => {
      const button = document.createElement("button");
      button.type = "button";
      button.className = `walletButton${wallet.id === state.activeWalletId ? " is-active" : ""}`;
      button.innerHTML = `${escapeHtml(wallet.label)}<span>${formatPrice(wallet.balance)}</span>`;
      button.addEventListener("click", () => {
        state.activeWalletId = wallet.id;
        renderEmployee();
        renderPaymentSummary();
      });
      target.appendChild(button);
    });
  };

  render(el.walletSelectorMenu);
  render(el.walletSelectorPayment);
}

function renderEmployee() {
  const data = state.employeeData;
  if (!data) {
    el.employeeBar.classList.add("hidden");
    el.paymentEmployeeBox.className = "employeeBox mutedBox";
    el.paymentEmployeeBox.textContent = "사원증을 태그하면 직원 정보가 표시됩니다.";
    renderWalletSelectors();
    return;
  }

  const employee = data.employee;
  const activeWallet = getActiveWallet();
  const pointSetupText = data.needsPointSetup ? " · 포인트 미충전" : "";
  el.employeeBar.classList.remove("hidden");
  el.employeeName.textContent = employee.name;
  el.employeeMeta.textContent = `${employee.department} · ${employee.position}${pointSetupText}`;
  el.paymentEmployeeBox.className = "employeeBox mutedBox";
  el.paymentEmployeeBox.innerHTML = `
    <strong>${escapeHtml(employee.name)}</strong>
    <span>${escapeHtml(employee.department)} · ${escapeHtml(employee.position)}</span>
    <p class="helperText">${
      data.needsPointSetup
        ? "카페 포인트가 아직 충전되지 않았습니다. 관리자에게 문의해 주세요."
        : `선택한 포인트: ${activeWallet ? escapeHtml(activeWallet.label) : "-"}`
    }</p>
  `;
  renderWalletSelectors();
}

function renderPaymentSummary() {
  const total = cartTotal();
  const wallet = getActiveWallet();
  const balance = wallet?.balance;
  const next = typeof balance === "number" ? balance - total : null;
  const isCharged = Boolean(wallet?.isCharged);

  el.currentBalance.textContent = typeof balance === "number" ? formatPrice(balance) : "-";
  el.nextBalance.textContent = typeof next === "number" ? formatPrice(next) : "-";
  el.submitOrderButton.disabled =
    state.submitting || !state.employeeData || !isCharged || state.cart.length === 0 || next < 0;

  if (state.employeeData?.needsPointSetup) {
    setMessage("카페 포인트가 아직 충전되지 않았습니다. 관리자 화면에서 월 포인트를 충전해야 주문할 수 있습니다.");
  } else if (!isCharged && state.employeeData && state.screen === "payment") {
    setMessage("이번 달 개인 포인트 충전 내역이 없습니다.");
  } else if (next < 0 && state.screen === "payment") {
    setMessage("포인트가 부족합니다.");
  } else if (state.screen === "payment") {
    setMessage("");
  }
}

function renderAll() {
  renderCategories();
  renderMenus();
  renderCart();
  renderEmployee();
}

async function loadMenus() {
  try {
    const data = await getMenus();
    state.menus = data.menus || [];
  } catch (error) {
    setStartMessage(error.message);
  }
  renderAll();
}

async function loadKioskSettings() {
  try {
    const settings = await getKioskSettings();
    applyKioskSettings(settings);
  } catch (error) {
    setStartMessage(error.message);
  }
}

function scheduleBridgePoll(delay = BRIDGE_POLL_INTERVAL_MS) {
  if (bridgePollTimer) window.clearTimeout(bridgePollTimer);
  bridgePollTimer = window.setTimeout(runBridgePoll, delay);
}

async function runBridgePoll() {
  if (!canPollBridgeTags() || bridgePollInFlight) {
    scheduleBridgePoll();
    return;
  }

  bridgePollInFlight = true;

  try {
    const data = await pollBridgeTag(KIOSK_ID);
    if (!bridgePollHealthy) {
      bridgePollHealthy = true;
    }

    const event = data?.event;
    if (event?.cardUid && event.id !== state.lastBridgeEventId) {
      state.lastBridgeEventId = event.id || `${event.cardUid}:${event.createdAt || Date.now()}`;
      setReaderStatus("사원증 인식됨");
      el.startTagInput.value = event.cardUid;
      await fetchEmployeeByCard(event.cardUid, { allowRegistration: true });
    }
  } catch (error) {
    bridgePollHealthy = false;
    setReaderStatus("NFC 리더기 연결을 확인해 주세요. 카페 PC의 NFC 브릿지가 실행 중이어야 합니다.");
  } finally {
    bridgePollInFlight = false;
    scheduleBridgePoll();
  }
}

function startBridgePolling() {
  scheduleBridgePoll(0);
}

async function fetchEmployeeByCard(rawValue, options = {}) {
  const cardUid = String(rawValue || "").trim();
  if (!cardUid) {
    setStartMessage("카드값을 입력하거나 사원증을 태그해 주세요.");
    return;
  }

  try {
    setMessage("");
    setStartMessage("");
    const data = await lookupEmployeeByCard(cardUid);
    state.employeeData = data;
    state.selectedCardUid = cardUid;
    state.authMethod = "CARD";
    state.activeWalletId = "personal";
    renderEmployee();
    renderPaymentSummary();
    setScreen("menu");
  } catch (error) {
    if (options.allowRegistration && error.status === 404) {
      state.employeeData = null;
      renderEmployee();
      renderPaymentSummary();
      openLinkCardModal(cardUid);
      return;
    }

    state.employeeData = null;
    renderEmployee();
    renderPaymentSummary();
    setStartMessage(error.message);
    setMessage(error.message);
  }
}

function openLinkCardModal(cardUid) {
  state.pendingLinkCardUid = cardUid;
  el.linkCardUidText.textContent = cardUid;
  el.linkCardModal.classList.remove("hidden");
  el.linkCardMessage.textContent = "";
  setStartMessage("미등록 사원증입니다. 이름과 휴대폰 번호를 입력해 등록해 주세요.");
  setReaderStatus("미등록 사원증 인식됨");
  el.linkCardNameInput.focus();
}

function closeLinkCardModal() {
  el.linkCardModal.classList.add("hidden");
  state.pendingLinkCardUid = "";
  el.linkCardUidText.textContent = "-";
  el.linkCardNameInput.value = "";
  el.linkCardPhoneInput.value = "";
  el.linkCardMessage.textContent = "";
}

async function submitLinkCard() {
  const cardUid = state.pendingLinkCardUid;
  const name = el.linkCardNameInput.value.trim();
  const phone = el.linkCardPhoneInput.value.trim();
  if (!cardUid) return;

  el.linkCardMessage.textContent = "";
  el.linkCardSubmitButton.disabled = true;

  try {
    const data = await linkCardToEmployee({ cardUid, name, phone });
    state.employeeData = data;
    state.selectedCardUid = cardUid;
    state.authMethod = "CARD";
    state.activeWalletId = "personal";
    closeLinkCardModal();
    setStartMessage("");
    setReaderStatus("사원증 등록 완료");
    renderEmployee();
    renderPaymentSummary();
    setScreen("menu");
  } catch (error) {
    el.linkCardMessage.textContent = error.message;
  } finally {
    el.linkCardSubmitButton.disabled = false;
  }
}

function openNoCardModal() {
  el.noCardModal.classList.remove("hidden");
  el.noCardMessage.textContent = "";
  el.noCardNameInput.focus();
}

function closeNoCardModal() {
  el.noCardModal.classList.add("hidden");
  el.noCardNameInput.value = "";
  el.noCardPhoneInput.value = "";
  el.noCardMessage.textContent = "";
}

async function submitNoCardLookup() {
  const name = el.noCardNameInput.value.trim();
  const phone = el.noCardPhoneInput.value.trim();
  el.noCardMessage.textContent = "";

  try {
    const data = await lookupEmployeeNoCard({ name, phone });
    state.employeeData = data;
    state.selectedCardUid = "";
    state.authMethod = "NO_CARD";
    state.activeWalletId = "personal";
    closeNoCardModal();
    renderEmployee();
    renderPaymentSummary();
    setScreen("menu");
  } catch (error) {
    el.noCardMessage.textContent = error.message;
  }
}

function startDoneCountdown() {
  clearDoneTimer();
  state.doneRemaining = AUTO_RESET_SECONDS;
  el.doneCountdown.textContent = `${state.doneRemaining}초 후 처음 화면으로 돌아갑니다.`;
  state.doneTimer = window.setInterval(() => {
    state.doneRemaining -= 1;
    if (state.doneRemaining <= 0) {
      resetAll();
      return;
    }
    el.doneCountdown.textContent = `${state.doneRemaining}초 후 처음 화면으로 돌아갑니다.`;
  }, 1000);
}

async function submitOrder() {
  if (!state.employeeData || state.submitting) return;

  state.submitting = true;
  renderPaymentSummary();

  try {
    const total = cartTotal();
    const wallet = getActiveWallet();
    const result = await createOrder({
      clientRequestId: makeClientRequestId(),
      cardUid: state.selectedCardUid,
      authMethod: state.authMethod,
      walletType: wallet?.type || "PERSONAL",
      walletId: wallet?.walletId || "",
      employeeId: state.employeeData.employee.id,
      memo: state.cart.map((item) => item.optionText).filter(Boolean).join(" / "),
      items: state.cart.map((item) => ({
        menuItemId: item.menuItemId,
        quantity: item.quantity,
        optionText: item.optionText
      }))
    });

    el.doneSummary.textContent = `주문번호 ${result.orderNumber} · 사용 ${formatPrice(total)} · 잔여 포인트 ${formatPrice(result.nextBalance)}`;
    setScreen("done");
    startDoneCountdown();
  } catch (error) {
    setMessage(error.message);
  } finally {
    state.submitting = false;
    renderPaymentSummary();
  }
}

el.startTagButton.addEventListener("click", () => fetchEmployeeByCard(el.startTagInput.value));
el.startTagInput.addEventListener("keydown", (event) => {
  if (event.key === "Enter") fetchEmployeeByCard(el.startTagInput.value);
});
el.noCardButton.addEventListener("click", openNoCardModal);
el.noCardCloseButton.addEventListener("click", closeNoCardModal);
el.noCardCancelButton.addEventListener("click", closeNoCardModal);
el.noCardSubmitButton.addEventListener("click", submitNoCardLookup);
el.noCardPhoneInput.addEventListener("keydown", (event) => {
  if (event.key === "Enter") submitNoCardLookup();
});
el.noCardNameInput.addEventListener("keydown", (event) => {
  if (event.key === "Enter") el.noCardPhoneInput.focus();
});
el.linkCardCloseButton.addEventListener("click", closeLinkCardModal);
el.linkCardCancelButton.addEventListener("click", closeLinkCardModal);
el.linkCardSubmitButton.addEventListener("click", submitLinkCard);
el.linkCardPhoneInput.addEventListener("keydown", (event) => {
  if (event.key === "Enter") submitLinkCard();
});
el.linkCardNameInput.addEventListener("keydown", (event) => {
  if (event.key === "Enter") el.linkCardPhoneInput.focus();
});
el.optionCloseButton.addEventListener("click", closeOptionModal);
el.optionCancelButton.addEventListener("click", closeOptionModal);
el.optionAddButton.addEventListener("click", submitOptionAdd);
el.resetButton.addEventListener("click", resetAll);
el.doneResetButton.addEventListener("click", resetAll);
el.backToMenuButton.addEventListener("click", () => setScreen("menu"));
el.goPaymentButton.addEventListener("click", () => {
  if (!state.employeeData) {
    setScreen("start");
    setStartMessage("결제하려면 먼저 사원증을 태그해 주세요.");
    el.startTagInput.focus();
    return;
  }
  setScreen("payment");
});
el.clearCartButton.addEventListener("click", () => {
  state.cart = [];
  state.cartExpanded = false;
  renderCart();
});
el.expandCartButton.addEventListener("click", () => {
  state.cartExpanded = !state.cartExpanded;
  renderCart();
});
el.submitOrderButton.addEventListener("click", submitOrder);

loadKioskSettings();
loadMenus();
startBridgePolling();
