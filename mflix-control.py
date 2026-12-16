#!/usr/bin/env python3
import tkinter as tk
from tkinter import ttk, messagebox
import subprocess
import webbrowser
import socket
import os
import sys

class MFlixControl:
    def __init__(self, root):
        self.root = root
        self.root.title("MFlix Controller")
        self.root.geometry("420x320")
        self.root.resizable(False, False)
        
        # Style
        self.style = ttk.Style()
        self.root.configure(bg='#0f172a')
        self.style.configure("TLabel", background="#0f172a", foreground="white", font=("Arial", 10))
        self.style.configure("TButton", font=("Arial", 10))
        self.style.configure("Status.TLabel", font=("Arial", 12, "bold"))
        
        # Header
        self.header = tk.Label(root, text="🎬 MFlix Media Gateway", bg='#0f172a', fg='#e11d48', font=("Arial", 18, "bold"), pady=16)
        self.header.pack()
        
        # Subtitle
        self.sub = tk.Label(root, text="100% Offline Local Streaming Hub", bg='#0f172a', fg='#94a3b8', font=("Arial", 9))
        self.sub.pack(pady=(0, 10))
        
        # Status Section
        self.status_frame = tk.Frame(root, bg='#0f172a')
        self.status_frame.pack(pady=8)
        
        self.status_label = tk.Label(self.status_frame, text="Gateway Status:", bg='#0f172a', fg='white', font=("Arial", 11))
        self.status_label.pack(side=tk.LEFT)
        
        self.status_val = tk.Label(self.status_frame, text="Checking...", bg='#0f172a', fg='#f59e0b', font=("Arial", 11, "bold"))
        self.status_val.pack(side=tk.LEFT, padx=6)
        
        # Link Section
        self.link_label = tk.Label(root, text="Network Access Link:", bg='#0f172a', fg='#64748b', font=("Arial", 9))
        self.link_label.pack()
        
        self.network_link = self.get_network_link()
        self.link_val = tk.Label(root, text=self.network_link, bg='#0f172a', fg='#38bdf8', cursor="hand2", font=("Arial", 10, "underline"))
        self.link_val.pack(pady=4)
        self.link_val.bind("<Button-1>", lambda e: webbrowser.open(self.network_link))
        
        # Open in Browser button
        self.open_btn = tk.Button(root, text="Open MFlix in Browser", command=lambda: webbrowser.open(self.network_link), width=26, bg='#e11d48', fg='white', relief='flat', font=("Arial", 10, "bold"), cursor="hand2", pady=4)
        self.open_btn.pack(pady=12)
        
        # Footer / Offline Note
        self.footer = tk.Label(root, text="Zero Cloud Dependencies • Staging Queue Protected", bg='#0f172a', fg='#475569', font=("Arial", 8))
        self.footer.pack(side=tk.BOTTOM, pady=8)
        
        # Start monitoring
        self.update_status()

    def get_network_link(self):
        try:
            result = subprocess.run(['hostname', '-I'], capture_output=True, text=True)
            ips = result.stdout.strip().split()
            lan_ip = next((ip for ip in ips if ip.startswith('10.') or ip.startswith('192.168.')), None)
            if not lan_ip and ips:
                lan_ip = ips[0]
            host = lan_ip or 'localhost'
            return f"http://{host}/mflix/"
        except:
            return "http://localhost/mflix/"

    def update_status(self):
        try:
            # Check if Apache / Gateway port 80 is listening
            port_active = False
            try:
                with socket.socket(socket.AF_INET, socket.SOCK_STREAM) as s:
                    s.settimeout(0.15)
                    port_active = s.connect_ex(('127.0.0.1', 80)) == 0
            except:
                pass

            if port_active:
                self.status_val.config(text="ONLINE (Port 80)", fg='#10b981')
            else:
                self.status_val.config(text="OFFLINE (Apache stopped)", fg='#ef4444')
        except:
            self.status_val.config(text="ERROR", fg='#ef4444')
        
        self.root.after(3000, self.update_status)

if __name__ == "__main__":
    if "--daemon" in sys.argv or "DISPLAY" not in os.environ:
        print("[MFlix Engine] Running in headless mode (100% offline).")
        try:
            import time
            while True:
                time.sleep(3600)
        except KeyboardInterrupt:
            print("Exiting.")
    else:
        root = tk.Tk()
        app = MFlixControl(root)
        root.mainloop()
