const NFC_BRIDGE_BASE_URL = "http://127.0.0.1:5000";
const NFC_BRIDGE_STREAM_URL = `${NFC_BRIDGE_BASE_URL}/stream`;
const NFC_BRIDGE_DISPLAYED_URL = `${NFC_BRIDGE_BASE_URL}/displayed`;

function normalizePayload(raw) {
  const text = String(raw || "").trim();
  if (!text || text === "ping" || text === "keepalive") return null;

  let payload = text;
  try {
    payload = JSON.parse(text);
  } catch {
    payload = text;
  }

  if (payload && typeof payload === "object" && !Array.isArray(payload)) {
    const value = String(
      payload.pid ??
        payload.employee_pid ??
        payload.employeePid ??
        payload.cardUid ??
        payload.card_uid ??
        payload.uid ??
        payload.value ??
        payload.data ??
        ""
    ).trim();

    return value ? { value, uid: payload.uid ?? payload.card_uid ?? payload.cardUid ?? "" } : null;
  }

  return { value: String(payload).trim(), uid: "" };
}

export function createCardTagReader({ onTag, onStatus, enabled = () => true }) {
  let closed = false;
  let reconnectTimer = null;
  let controller = null;
  let lastValue = "";
  let lastScanAt = 0;

  function emitStatus(message) {
    if (typeof onStatus === "function") onStatus(message);
  }

  function handlePayload(raw) {
    if (!enabled()) return;

    const normalized = normalizePayload(raw);
    if (!normalized || !normalized.value) return;

    const now = Date.now();
    if (normalized.value === lastValue && now - lastScanAt < 1500) return;

    lastValue = normalized.value;
    lastScanAt = now;
    onTag(normalized.value);

    fetch(NFC_BRIDGE_DISPLAYED_URL, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ pid: normalized.value, uid: normalized.uid || "" })
    }).catch(() => {});
  }

  async function connect() {
    controller = new AbortController();

    try {
      emitStatus("NFC 브리지 연결 중");
      const response = await fetch(NFC_BRIDGE_STREAM_URL, {
        signal: controller.signal,
        cache: "no-store",
        headers: { Accept: "text/event-stream" }
      });

      if (!response.ok || !response.body) {
        throw new Error(`NFC bridge stream failed: ${response.status}`);
      }

      emitStatus("NFC 브리지 연결됨");
      const reader = response.body.getReader();
      const decoder = new TextDecoder();
      let buffer = "";

      while (!closed) {
        const { value, done } = await reader.read();
        if (done) break;

        buffer += decoder.decode(value, { stream: true });
        const lines = buffer.split(/\r?\n/);
        buffer = lines.pop() ?? "";

        lines.forEach((line) => {
          const trimmed = line.trim();
          if (!trimmed || trimmed.startsWith(":")) return;
          if (trimmed.startsWith("data:")) {
            handlePayload(trimmed.slice(5).trim());
          }
        });
      }
    } catch (error) {
      if (!closed && error?.name !== "AbortError") {
        emitStatus("NFC 브리지 연결을 확인해 주세요.");
      }
    }

    if (!closed) {
      reconnectTimer = window.setTimeout(connect, 800);
    }
  }

  function handleKeyboardScan(event) {
    if (!enabled()) return;

    const target = event.target;
    const tagName = target?.tagName;
    const editable =
      target?.isContentEditable || tagName === "INPUT" || tagName === "TEXTAREA" || tagName === "SELECT";
    if (editable && !target?.disabled) return;

    if (!handleKeyboardScan.buffer) handleKeyboardScan.buffer = "";

    function resetBuffer() {
      handleKeyboardScan.buffer = "";
      if (handleKeyboardScan.timer) {
        window.clearTimeout(handleKeyboardScan.timer);
        handleKeyboardScan.timer = null;
      }
    }

    if (event.key === "Enter") {
      const scanned = handleKeyboardScan.buffer.trim();
      resetBuffer();
      if (scanned.length >= 3) {
        event.preventDefault();
        handlePayload(scanned);
      }
      return;
    }

    if (event.key.length !== 1 || event.ctrlKey || event.altKey || event.metaKey) return;

    event.preventDefault();
    if (handleKeyboardScan.timer) window.clearTimeout(handleKeyboardScan.timer);
    handleKeyboardScan.buffer += event.key;
    handleKeyboardScan.timer = window.setTimeout(resetBuffer, 350);
  }

  window.addEventListener("keydown", handleKeyboardScan, true);
  connect();

  return {
    close() {
      closed = true;
      if (controller) controller.abort();
      if (reconnectTimer) window.clearTimeout(reconnectTimer);
      window.removeEventListener("keydown", handleKeyboardScan, true);
    }
  };
}
