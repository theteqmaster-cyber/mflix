#!/bin/bash

# Create local applications directory if it doesn't exist
mkdir -p ~/.local/share/applications

# Copy the desktop file to the applications menu
cp /home/mphatic/Desktop/mflix/mflix.desktop ~/.local/share/applications/

# Copy the desktop file to the actual desktop
cp /home/mphatic/Desktop/mflix/mflix.desktop ~/Desktop/

# Make both executable
chmod +x ~/.local/share/applications/mflix.desktop
chmod +x ~/Desktop/mflix.desktop

# Refresh the applications menu (standard for most desktops)
update-desktop-database ~/.local/share/applications/ 2>/dev/null

echo "✅ MFlix has been added to your Applications Menu and Desktop!"
