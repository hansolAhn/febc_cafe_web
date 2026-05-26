import json
import os
import re
import sys
import threading
import time

import requests
from flask import Flask, jsonify, request
from PIL import Image, ImageDraw
from smartcard.CardConnection import CardConnection
from smartcard.CardMonitoring import CardMonitor, CardObserver
from smartcard.Exceptions import CardConnectionException, NoCardException
from smartcard.System import readers
from smartcard.util import toHexString
import win32api
import win32con
import win32event
import win32gui
import winerror


APP_NAME = "FEBC Cafe NFC Bridge"
APP_VERSION = "2026.05.25-cafe1"
HOST = "127.0.0.1"
PORT = 5010
DEFAULT_CONFIG = {
    "tagPushUrl": "http://localhost:8030/api/cafe/bridge/tag-push.php",
    "kioskId": "main",
    "apiTimeout": 5,
}

app = Flask(__name__)
nfc_monitor_refs = None
single_instance_mutex = None
last_uid = ""
last_uid_at = 0.0
last_status = "starting"
last_tag_at = ""
last_error = ""
last_server_response = ""
config = dict(DEFAULT_CONFIG)

WM_TRAYICON = win32con.WM_USER + 30
SINGLE_INSTANCE_MUTEX_NAME = "FEBC_Cafe_NFC_Bridge"


def config_candidates():
    local_dir = os.path.dirname(os.path.abspath(__file__))
    exe_dir = os.path.dirname(os.path.abspath(getattr(sys, "executable", __file__)))
    return [
        os.path.join(exe_dir, "nfc_bridge_cafe_config.json"),
        os.path.join(local_dir, "nfc_bridge_cafe_config.json"),
    ]


def load_config():
    loaded = dict(DEFAULT_CONFIG)
    for path in config_candidates():
        if not os.path.exists(path):
            continue
        try:
            with open(path, "r", encoding="utf-8") as file:
                data = json.load(file)
            if isinstance(data, dict):
                loaded.update({key: value for key, value in data.items() if value not in (None, "")})
            print("[CONFIG] loaded", path)
            break
        except Exception as exc:
            print("[CONFIG] failed", path, exc)

    loaded["tagPushUrl"] = os.environ.get("FEBC_CAFE_TAG_PUSH_URL", loaded["tagPushUrl"])
    loaded["kioskId"] = os.environ.get("FEBC_CAFE_KIOSK_ID", loaded["kioskId"])
    return loaded


def set_status(status, error=""):
    global last_status, last_error
    last_status = status
    if error:
        last_error = error


def acquire_single_instance():
    global single_instance_mutex
    single_instance_mutex = win32event.CreateMutex(None, True, SINGLE_INSTANCE_MUTEX_NAME)
    if win32api.GetLastError() == winerror.ERROR_ALREADY_EXISTS:
        try:
            win32api.CloseHandle(single_instance_mutex)
        except Exception:
            pass
        single_instance_mutex = None
        win32api.MessageBox(
            0,
            "Cafe NFC Bridge is already running.",
            "Cafe NFC Bridge",
            win32con.MB_OK | win32con.MB_ICONINFORMATION,
        )
        return False
    return True


def release_single_instance():
    global single_instance_mutex
    if single_instance_mutex:
        try:
            win32api.CloseHandle(single_instance_mutex)
        except Exception:
            pass
        single_instance_mutex = None


@app.after_request
def add_cors_headers(response):
    response.headers["Access-Control-Allow-Origin"] = "*"
    response.headers["Access-Control-Allow-Methods"] = "GET,POST,OPTIONS"
    response.headers["Access-Control-Allow-Headers"] = "Content-Type"
    return response


@app.route("/health", methods=["GET", "OPTIONS"])
def health():
    if request.method == "OPTIONS":
        return "", 204
    return jsonify({
        "ok": True,
        "app": APP_NAME,
        "version": APP_VERSION,
        "status": last_status,
        "kioskId": config.get("kioskId"),
        "tagPushUrl": config.get("tagPushUrl"),
        "lastTagAt": last_tag_at,
        "lastError": last_error,
        "lastServerResponse": last_server_response,
    })


def normalize_uid_hex(value):
    uid = re.sub(r"[^0-9A-Fa-f]", "", str(value or "")).upper()
    return uid if uid and len(uid) % 2 == 0 else ""


def is_duplicate_uid(uid_hex):
    global last_uid, last_uid_at
    now = time.time()
    if uid_hex == last_uid and now - last_uid_at < 1.5:
        return True
    last_uid = uid_hex
    last_uid_at = now
    return False


def push_uid_to_cafe_server(uid_hex):
    global last_tag_at, last_server_response
    uid_hex = normalize_uid_hex(uid_hex)
    if not uid_hex:
        return False
    if is_duplicate_uid(uid_hex):
        print("[NFC] duplicate ignored", uid_hex)
        return True

    payload = {
        "kioskId": str(config.get("kioskId") or "main"),
        "cardUid": uid_hex,
        "source": "CAFE_PC_BRIDGE",
        "bridgeVersion": APP_VERSION,
    }

    last_tag_at = time.strftime("%Y-%m-%d %H:%M:%S")
    print("[NFC]", payload)
    try:
        response = requests.post(
            str(config.get("tagPushUrl")),
            json=payload,
            headers={"Content-Type": "application/json"},
            timeout=float(config.get("apiTimeout") or 5),
        )
        last_server_response = response.text[:300]
        if response.ok:
            set_status("last tag sent")
            print("[API] sent", response.status_code, last_server_response)
            return True
        set_status("server error", f"HTTP {response.status_code}: {last_server_response}")
        print("[API] HTTP", response.status_code, last_server_response)
    except Exception as exc:
        set_status("send failed", str(exc))
        print("[API] failed", exc)
    return False


def beep_once(connection):
    try:
        connection.transmit([0xFF, 0x00, 0x40, 0x50, 0x04, 0x01, 0x00, 0x01, 0x01])
    except Exception:
        pass


def beep_error(connection):
    for _ in range(4):
        beep_once(connection)
        time.sleep(0.08)


def mute_reader_auto_buzzer(connection):
    try:
        connection.transmit([0xFF, 0x00, 0x52, 0x00, 0x00])
    except Exception:
        pass


def read_uid(connection):
    data, sw1, sw2 = connection.transmit([0xFF, 0xCA, 0x00, 0x00, 0x00])
    if sw1 == 0x90 and sw2 == 0x00 and data:
        return toHexString(data).replace(" ", "").upper()
    return ""


class NFCObserver(CardObserver):
    def update(self, observable, actions):
        added_cards, _removed_cards = actions
        for card in added_cards:
            connection = None
            try:
                connection = card.createConnection()
                connection.connect(CardConnection.T1_protocol)
                mute_reader_auto_buzzer(connection)
                uid_hex = read_uid(connection)
                if uid_hex and push_uid_to_cafe_server(uid_hex):
                    beep_once(connection)
                else:
                    beep_error(connection)
            except (CardConnectionException, NoCardException) as exc:
                set_status("card error", str(exc))
                print("[NFC] card error", exc)
            except Exception as exc:
                set_status("nfc error", str(exc))
                print("[NFC] error", exc)
            finally:
                try:
                    if connection:
                        connection.disconnect()
                except Exception:
                    pass


def start_nfc_monitor():
    available_readers = readers()
    if not available_readers:
        set_status("reader not found", "ACR122U reader not found")
        print("[NFC] No NFC readers found. Connect ACR122U reader and restart.")
    else:
        set_status("reader ready")
        print("[NFC] readers:", ", ".join(str(reader) for reader in available_readers))
    monitor = CardMonitor()
    observer = NFCObserver()
    monitor.addObserver(observer)
    return monitor, observer


def main():
    global config, nfc_monitor_refs
    config = load_config()
    nfc_monitor_refs = start_nfc_monitor()
    print(f"[{APP_NAME}] v{APP_VERSION}")
    print(f"[HTTP] http://{HOST}:{PORT}/health")
    print("[CAFE] tagPushUrl:", config.get("tagPushUrl"))
    print("[CAFE] kioskId:", config.get("kioskId"))
    app.run(host=HOST, port=PORT, threaded=True, use_reloader=False)


def create_tray_icon():
    image = Image.new("RGBA", (64, 64), (0, 0, 0, 0))
    draw = ImageDraw.Draw(image)
    draw.rounded_rectangle((10, 10, 54, 54), radius=10, fill=(255, 255, 255, 255), outline=(239, 90, 45, 255), width=4)
    draw.ellipse((24, 24, 40, 40), fill=(239, 90, 45, 255))
    path = os.path.join(os.environ.get("TEMP", "."), "febc_cafe_nfc_bridge.ico")
    image.save(path, format="ICO")
    return path


def stop_bridge(hwnd=None):
    global nfc_monitor_refs
    try:
        if nfc_monitor_refs:
            monitor, observer = nfc_monitor_refs
            monitor.deleteObserver(observer)
    except Exception:
        pass
    try:
        if hwnd:
            win32gui.Shell_NotifyIcon(win32gui.NIM_DELETE, (hwnd, 0))
            win32gui.DestroyWindow(hwnd)
    except Exception:
        pass
    release_single_instance()
    os._exit(0)


def show_status():
    win32api.MessageBox(
        0,
        (
            f"{APP_NAME} v{APP_VERSION}\n"
            f"status: {last_status}\n"
            f"kioskId: {config.get('kioskId')}\n"
            f"server: {config.get('tagPushUrl')}\n"
            f"last tag: {last_tag_at or '-'}\n"
            f"last error: {last_error or '-'}"
        ),
        "Cafe NFC Bridge",
        win32con.MB_OK | win32con.MB_ICONINFORMATION,
    )


def confirm_exit(hwnd=None):
    result = win32api.MessageBox(
        0,
        "Cafe NFC Bridge를 종료할까요?",
        "Cafe NFC Bridge",
        win32con.MB_YESNO | win32con.MB_ICONQUESTION,
    )
    if result == win32con.IDYES:
        stop_bridge(hwnd)


def run_tray():
    class_name = "FebcCafeNfcBridgeTray"

    def show_tray_menu(hwnd):
        menu = win32gui.CreatePopupMenu()
        win32gui.AppendMenu(menu, win32con.MF_STRING, 1001, "Status")
        win32gui.AppendMenu(menu, win32con.MF_SEPARATOR, 0, None)
        win32gui.AppendMenu(menu, win32con.MF_STRING, 1002, "Exit")
        pos = win32gui.GetCursorPos()
        win32gui.SetForegroundWindow(hwnd)
        cmd = win32gui.TrackPopupMenu(
            menu,
            win32con.TPM_RETURNCMD | win32con.TPM_RIGHTBUTTON | win32con.TPM_NONOTIFY,
            pos[0],
            pos[1],
            0,
            hwnd,
            None,
        )
        win32gui.PostMessage(hwnd, win32con.WM_NULL, 0, 0)
        try:
            win32gui.DestroyMenu(menu)
        except Exception:
            pass
        if cmd == 1001:
            show_status()
        elif cmd == 1002:
            confirm_exit(hwnd)

    def wnd_proc(hwnd, msg, wparam, lparam):
        if msg == WM_TRAYICON:
            event = int(lparam) & 0xFFFF
            if event == win32con.WM_LBUTTONDBLCLK:
                show_status()
                return 0
            if event in (win32con.WM_RBUTTONUP, win32con.WM_CONTEXTMENU):
                show_tray_menu(hwnd)
                return 0
        elif msg == win32con.WM_CONTEXTMENU:
            show_tray_menu(hwnd)
            return 0
        elif msg == win32con.WM_DESTROY:
            win32gui.PostQuitMessage(0)
            return 0
        return win32gui.DefWindowProc(hwnd, msg, wparam, lparam)

    hinst = win32api.GetModuleHandle(None)
    wnd_class = win32gui.WNDCLASS()
    wnd_class.hInstance = hinst
    wnd_class.lpszClassName = class_name
    wnd_class.lpfnWndProc = wnd_proc
    try:
        win32gui.RegisterClass(wnd_class)
    except Exception:
        pass

    hwnd = win32gui.CreateWindow(class_name, APP_NAME, 0, 0, 0, 0, 0, 0, 0, hinst, None)
    icon_flags = win32gui.LR_LOADFROMFILE | win32gui.LR_DEFAULTSIZE
    icon = win32gui.LoadImage(hinst, create_tray_icon(), win32con.IMAGE_ICON, 0, 0, icon_flags)
    tooltip = f"Cafe NFC Bridge v{APP_VERSION}"
    nid = (hwnd, 0, win32gui.NIF_ICON | win32gui.NIF_MESSAGE | win32gui.NIF_TIP, WM_TRAYICON, icon, tooltip)
    win32gui.Shell_NotifyIcon(win32gui.NIM_ADD, nid)
    win32gui.PumpMessages()


if __name__ == "__main__":
    if not acquire_single_instance():
        os._exit(0)
    threading.Thread(target=main, daemon=True).start()
    try:
        run_tray()
    finally:
        release_single_instance()
