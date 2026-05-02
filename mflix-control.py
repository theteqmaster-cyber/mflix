#!/usr/bin/env python3
import tkinter as tk
from tkinter import ttk, messagebox
import subprocess
import webbrowser
import socket
import os

class MFlixControl:
    def __init__(self, root):
        self.root = root
        self.root.title("MFlix Controller")
        self.root.geometry("400x300")
        self.root.resizable(False, False)
        
        # Style
        self.style = ttk.Style()
        self.root.configure(bg='#141414')
        self.style.configure("TLabel", background="#141414", foreground="white", font=("Arial", 10))
        self.style.configure("TButton", font=("Arial", 10))
        self.style.configure("Status.TLabel", font=("Arial", 12, "bold"))
        
        # Header
        self.header = tk.Label(root, text="🎬 MFlix Engine", bg='#141414', fg='#e50914', font=("Arial", 18, "bold"), pady=20)
        self.header.pack()
        
        # Status Section
        self.status_frame = tk.Frame(root, bg='#141414')
        self.status_frame.pack(pady=10)
        
        self.status_label = tk.Label(self.status_frame, text="Status:", bg='#141414', fg='white', font=("Arial", 12))
        self.status_label.pack(side=tk.LEFT)
        
        self.status_val = tk.Label(self.status_frame, text="Checking...", bg='#141414', fg='#f1c40f', font=("Arial", 12, "bold"))
        self.status_val.pack(side=tk.LEFT, padx=5)
        
        # Link Section
        self.link_label = tk.Label(root, text="Network Link:", bg='#141414', fg='gray', font=("Arial", 9))
        self.link_label.pack()
        
        self.link_val = tk.Label(root, text=self.get_network_link(), bg='#141414', fg='#3498db', cursor="hand2", font=("Arial", 10, "underline"))
        self.link_val.pack(pady=5)
        self.link_val.bind("<Button-1>", lambda e: webbrowser.open(self.get_network_link()))
        
        # Controls
        self.btn_frame = tk.Frame(root, bg='#141414')
        self.btn_frame.pack(pady=20)
        
        self.start_btn = tk.Button(self.btn_frame, text="Start Server", command=self.start_service, width=12, bg='#27ae60', fg='white', relief='flat')
        self.start_btn.pack(side=tk.LEFT, padx=5)
        
        self.stop_btn = tk.Button(self.btn_frame, text="Stop Server", command=self.stop_service, width=12, bg='#c0392b', fg='white', relief='flat')
        self.stop_btn.pack(side=tk.LEFT, padx=5)
        
        self.open_btn = tk.Button(root, text="Open in Browser", command=lambda: webbrowser.open("http://localhost:3001"), width=26, bg='#34495e', fg='white', relief='flat')
        self.open_btn.pack(pady=5)
        
        # Start monitoring
        self.update_status()

    def get_network_link(self):
        try:
            # Use 'hostname -I' to get all IPs, then filter for common LAN ranges
            result = subprocess.run(['hostname', '-I'], capture_output=True, text=True)
            ips = result.stdout.strip().split()
            
            # Prioritize 10.x or 192.168.x
            lan_ip = next((ip for ip in ips if ip.startswith('10.') or ip.startswith('192.168.')), None)
            
            if not lan_ip and ips:
                lan_ip = ips[0]
                
            return f"http://{lan_ip or 'localhost'}:3001"
        except:
            return "http://localhost:3001"

    def update_status(self):
        try:
            # Check systemd service first
            result = subprocess.run(['systemctl', '--user', 'is-active', 'mflix'], capture_output=True, text=True)
            status = result.stdout.strip()
            
            # Fallback: Check if port 3001 is listening (server might be running manually)
            port_active = False
            try:
                with socket.socket(socket.AF_INET, socket.SOCK_STREAM) as s:
                    s.settimeout(0.1)
                    port_active = s.connect_ex(('127.0.0.1', 3001)) == 0
            except:
                pass

            if status == 'active' or port_active:
                self.status_val.config(text="RUNNING", fg='#2ecc71')
                self.start_btn.config(state=tk.DISABLED)
                self.stop_btn.config(state=tk.NORMAL)
            else:
                self.status_val.config(text="STOPPED", fg='#e74c3c')
                self.start_btn.config(state=tk.NORMAL)
                self.stop_btn.config(state=tk.DISABLED)
        except:
            self.status_val.config(text="ERROR", fg='#e74c3c')
        
        self.root.after(2000, self.update_status)

    def start_service(self):
        self.run_command(['systemctl', '--user', 'start', 'mflix'])

    def stop_service(self):
        self.run_command(['systemctl', '--user', 'stop', 'mflix'])

    def run_command(self, cmd):
        try:
            subprocess.run(cmd, check=True)
            self.update_status()
        except subprocess.CalledProcessError:
            pass # User might have cancelled the password prompt

if __name__ == "__main__":
    root = tk.Tk()
    app = MFlixControl(root)
    root.mainloop()
