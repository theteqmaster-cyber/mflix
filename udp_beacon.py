#!/usr/bin/env python3
"""
udp_beacon.py — Lightweight Local Wi-Fi UDP Discovery Responder for MFlix Native APK.
Listens on UDP port 45456 for "MFLIX_DISCOVER_V1" packets from the local LAN and
replies immediately with the Gateway's current LAN IPv4, hostname, and gateway_id.
"""
import hashlib
import json
import os
import re
import socket
import subprocess
import time

UDP_PORT = 45456


def get_master_password() -> str:
    env_val = os.environ.get("GATEWAY_MASTER_PASSWORD", "").strip()
    if env_val:
        return env_val
    for env_path in (
        "/etc/mphatic-gateway.env",
        "/home/mphatic/.config/mphatic-gateway/gateway.env",
        "/var/www/html/.env",
    ):
        try:
            if not os.path.isfile(env_path):
                continue
            with open(env_path, "r", encoding="utf-8", errors="ignore") as f:
                for raw_line in f:
                    line = raw_line.strip()
                    if not line or line.startswith("#"):
                        continue
                    if line.startswith("GATEWAY_MASTER_PASSWORD="):
                        val = line.split("=", 1)[1].strip().strip("\"'")
                        if val:
                            return val
        except Exception:
            pass
    try:
        with open("/var/www/html/ci_guard.php", "r", encoding="utf-8", errors="ignore") as f:
            src = f.read()
        m = re.search(r"\$MASTER_PASSWORD\s*=\s*['\"]([^'\"]+)['\"]", src)
        if m:
            return m.group(1)
    except Exception:
        pass
    return ""


def get_gateway_id() -> str:
    host = socket.gethostname() or "mphatic"
    # Matches mobile_api.php hash('sha256', gethostname() . getMasterPassword())
    seed = f"{host}{get_master_password()}"
    return hashlib.sha256(seed.encode("utf-8")).hexdigest()


def get_lan_ip_and_ssid():
    wifi_ip = ""
    eth_ip = ""
    fallback_ip = ""
    ssid = ""
    try:
        out = subprocess.check_output(["ip", "-o", "-4", "addr", "show", "up"], text=True, timeout=1.5)
        for line in out.splitlines():
            m = re.match(r"^\d+:\s+(\S+)\s+inet\s+([0-9.]+)/", line.strip())
            if not m:
                continue
            iface, addr = m.group(1), m.group(2)
            if iface == "lo" or re.match(r"^(docker|br-|veth|virbr|tun|tap|wg|tailscale)", iface, re.I):
                continue
            if addr.startswith("127.") or addr.startswith("169.254."):
                continue
            if re.match(r"^(wl|wlan)", iface, re.I):
                if not wifi_ip:
                    wifi_ip = addr
            elif re.match(r"^(eth|en)", iface, re.I):
                if not eth_ip:
                    eth_ip = addr
            elif not fallback_ip:
                fallback_ip = addr
    except Exception:
        pass

    ip = wifi_ip or eth_ip or fallback_ip

    try:
        ssid = subprocess.check_output(["iwgetid", "-r"], text=True, timeout=1.0).strip()
    except Exception:
        ssid = ""

    return ip or "127.0.0.1", ssid


def main():
    sock = socket.socket(socket.AF_INET, socket.SOCK_DGRAM)
    sock.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
    try:
        sock.setsockopt(socket.SOL_SOCKET, socket.SO_BROADCAST, 1)
    except Exception:
        pass
    sock.bind(("0.0.0.0", UDP_PORT))
    gateway_id = get_gateway_id()

    while True:
        try:
            data, addr = sock.recvfrom(1024)
            msg = data.decode("utf-8", errors="ignore").strip()
            if msg.startswith("MFLIX_DISCOVER"):
                lan_ip, ssid = get_lan_ip_and_ssid()
                reply = json.dumps({
                    "ok": True,
                    "service": "MFLIX_GATEWAY_V1",
                    "gateway_id": gateway_id,
                    "lan_ip": lan_ip,
                    "hostname": "mphatic.local",
                    "wifi_ssid": ssid,
                    "http_port": 80,
                    "name": "MFlix Cinema & Anime Gateway",
                    "timestamp": int(time.time()),
                }).encode("utf-8")
                sock.sendto(reply, addr)
        except Exception:
            time.sleep(0.2)


if __name__ == "__main__":
    main()

