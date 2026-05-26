import { apiGet, apiPost } from "./api.js";

const board = document.getElementById("orderBoard");
const refreshButton = document.getElementById("refreshButton");
const summary = document.getElementById("orderSummary");
const message = document.getElementById("boardMessage");
const tabButtons = Array.from(document.querySelectorAll("[data-board-tab]"));

const state = {
  tab: "active",
  orders: [],
  knownOrderIds: new Set(),
  freshOrderIds: new Set(),
  lastCompletedOrder: null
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

function statusLabel(status) {
  if (status === "PREPARING") return "제조중";
  if (status === "COMPLETED") return "완료";
  if (status === "CANCELED") return "취소";
  return "신규";
}

function elapsedText(createdAt) {
  const created = new Date(String(createdAt).replace(" ", "T"));
  if (Number.isNaN(created.getTime())) return "";
  const minutes = Math.max(0, Math.floor((Date.now() - created.getTime()) / 60000));
  if (minutes < 1) return "방금";
  if (minutes < 60) return `${minutes}분 경과`;
  return `${Math.floor(minutes / 60)}시간 ${minutes % 60}분 경과`;
}

function visibleOrders() {
  if (state.tab === "completed") {
    return state.orders.filter((order) => order.status === "COMPLETED");
  }
  return state.orders.filter((order) => order.status === "NEW" || order.status === "PREPARING");
}

function beep() {
  try {
    const context = new AudioContext();
    const oscillator = context.createOscillator();
    const gain = context.createGain();
    oscillator.frequency.value = 880;
    gain.gain.value = 0.05;
    oscillator.connect(gain);
    gain.connect(context.destination);
    oscillator.start();
    window.setTimeout(() => {
      oscillator.stop();
      context.close();
    }, 140);
  } catch (error) {
    // Browser may block audio before user interaction.
  }
}

async function loadOrders({ silent = false } = {}) {
  if (!silent) {
    board.innerHTML = '<div class="mutedBox cartItem">주문을 불러오는 중입니다.</div>';
  }

  try {
    const data = await apiGet("/api/cafe/orders/list.php");
    const orders = data.orders || [];
    const activeNewIds = orders
      .filter((order) => (order.status === "NEW" || order.status === "PREPARING") && !state.knownOrderIds.has(order.id))
      .map((order) => order.id);

    if (state.knownOrderIds.size > 0 && activeNewIds.length > 0) {
      activeNewIds.forEach((id) => state.freshOrderIds.add(id));
      message.textContent = `새 주문 ${activeNewIds.length}건이 들어왔습니다.`;
      beep();
      window.setTimeout(() => {
        activeNewIds.forEach((id) => state.freshOrderIds.delete(id));
        render();
      }, 12000);
    }

    state.knownOrderIds = new Set(orders.map((order) => order.id));
    state.orders = orders;
    render();
  } catch (error) {
    board.innerHTML = `<div class="mutedBox cartItem">${escapeHtml(error.message)}</div>`;
  }
}

function render() {
  tabButtons.forEach((button) => button.classList.toggle("is-active", button.dataset.boardTab === state.tab));
  renderSummary(state.orders);
  renderBoard();
}

function renderBoard() {
  const orders = visibleOrders();
  if (orders.length === 0) {
    board.innerHTML = `<div class="mutedBox cartItem">${state.tab === "completed" ? "완료된 주문이 없습니다." : "진행중 주문이 없습니다."}</div>`;
    return;
  }

  board.innerHTML = "";
  orders.forEach((order) => {
    const card = document.createElement("article");
    card.className = `orderCard${state.freshOrderIds.has(order.id) ? " is-fresh" : ""}${order.status === "COMPLETED" ? " is-completed" : ""}`;
    card.tabIndex = 0;
    const items = (order.items || [])
      .map((item) => {
        const option = item.option_text ? `<span>${escapeHtml(item.option_text)}</span>` : "";
        return `<div><strong>${escapeHtml(item.menu_name)}</strong> <em>${Number(item.quantity || 0)}개</em>${option}</div>`;
      })
      .join("");

    card.innerHTML = `
      <div>
        <div class="orderCard__number">${escapeHtml(order.order_number)}</div>
        <div class="orderCard__meta">${statusLabel(order.status)} · ${elapsedText(order.created_at)}</div>
      </div>
      <div>
        <h2>${escapeHtml(order.employee_name)}</h2>
        <p class="orderCard__meta">${escapeHtml(order.employee_department)} · ${formatPrice(order.total_amount)}</p>
        <div class="orderCard__items">${items}</div>
      </div>
      <div class="orderCard__actions">
        ${order.status === "COMPLETED"
          ? '<button type="button" data-status="PREPARING">진행중으로</button>'
          : '<button type="button" data-status="PREPARING">제조중</button><button type="button" data-status="COMPLETED" class="primary">완료</button><button type="button" data-cancel="1">취소</button>'}
      </div>
    `;

    card.querySelectorAll("[data-status]").forEach((button) => {
      button.addEventListener("click", async () => updateStatus(order, button.dataset.status));
    });

    const cancelButton = card.querySelector("[data-cancel]");
    if (cancelButton) {
      cancelButton.addEventListener("click", async () => {
        const reason = window.prompt("취소 사유를 입력하세요.", "주문 취소");
        if (reason === null) return;
        await apiPost("/api/cafe/orders/cancel.php", { orderId: order.id, reason });
        message.textContent = `#${order.order_number} 주문을 취소했습니다.`;
        await loadOrders({ silent: true });
      });
    }

    card.addEventListener("dblclick", () => {
      if (order.status !== "COMPLETED") updateStatus(order, "COMPLETED");
    });
    card.addEventListener("keydown", (event) => {
      if ((event.key === "Enter" || event.key === " ") && order.status !== "COMPLETED") {
        event.preventDefault();
        updateStatus(order, "COMPLETED");
      }
    });

    board.appendChild(card);
  });
}

async function updateStatus(order, status) {
  await apiPost("/api/cafe/orders/status.php", { orderId: order.id, status });
  if (status === "COMPLETED") {
    state.lastCompletedOrder = order;
    message.innerHTML = `#${escapeHtml(order.order_number)} 완료 처리됨 <button type="button" id="undoCompleteButton">되돌리기</button>`;
    document.getElementById("undoCompleteButton")?.addEventListener("click", undoComplete);
  } else {
    message.textContent = `#${order.order_number} 상태가 ${statusLabel(status)}(으)로 변경되었습니다.`;
  }
  await loadOrders({ silent: true });
}

async function undoComplete() {
  if (!state.lastCompletedOrder) return;
  await apiPost("/api/cafe/orders/status.php", {
    orderId: state.lastCompletedOrder.id,
    status: "PREPARING"
  });
  message.textContent = `#${state.lastCompletedOrder.order_number} 주문을 진행중으로 되돌렸습니다.`;
  state.lastCompletedOrder = null;
  await loadOrders({ silent: true });
}

function renderSummary(orders) {
  const activeOrders = orders.filter((order) => order.status === "NEW" || order.status === "PREPARING");
  const quantities = new Map();

  activeOrders.forEach((order) => {
    (order.items || []).forEach((item) => {
      const option = item.option_text ? ` / ${item.option_text}` : "";
      const name = `${item.menu_name || "메뉴"}${option}`;
      quantities.set(name, (quantities.get(name) || 0) + Number(item.quantity || 0));
    });
  });

  if (quantities.size === 0) {
    summary.innerHTML = '<div class="summaryChip"><strong>진행중 주문</strong><span>0</span></div>';
    return;
  }

  summary.innerHTML = Array.from(quantities.entries())
    .sort((a, b) => b[1] - a[1])
    .map(([name, quantity]) => `<div class="summaryChip"><strong>${escapeHtml(name)}</strong><span>${quantity}</span></div>`)
    .join("");
}

tabButtons.forEach((button) => {
  button.addEventListener("click", () => {
    state.tab = button.dataset.boardTab;
    render();
  });
});

refreshButton.addEventListener("click", () => loadOrders());
window.addEventListener("keydown", (event) => {
  if (event.key === "Backspace" && state.lastCompletedOrder) {
    event.preventDefault();
    undoComplete();
  }
});

window.setInterval(() => loadOrders({ silent: true }), 8000);
loadOrders();
