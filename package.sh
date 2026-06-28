#!/bin/bash
# ================================================================
# Excel Group of Schools - Package Distribution
# ================================================================
# Packages the built executables into distributable archives.
# Run build.sh first before running this script.
#
# Usage: ./package.sh
# ================================================================

set -e

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$SCRIPT_DIR"

APP_NAME="ExcelSchools"
VERSION="1.0.0"
PLATFORM="$(uname -s | tr '[:upper:]' '[:lower:]')"
ARCH="$(uname -m)"
DIST_NAME="${APP_NAME}-${VERSION}-${PLATFORM}-${ARCH}"

echo ""
echo "============================================================"
echo "  Excel Group of Schools - Packaging Distribution"
echo "  Version: $VERSION"
echo "  Platform: $PLATFORM $ARCH"
echo "============================================================"
echo ""

if [ ! -d "dist" ]; then
    echo "ERROR: No 'dist' directory found."
    echo "Run ./build.sh first to build the executables."
    exit 1
fi

# Create staging directory
STAGING="dist/$DIST_NAME"
rm -rf "$STAGING"
mkdir -p "$STAGING"

# Copy executable
if [ -d "dist/$APP_NAME" ]; then
    echo "Copying directory-based executable..."
    cp -r "dist/$APP_NAME" "$STAGING/$APP_NAME"
    chmod +x "$STAGING/$APP_NAME/$APP_NAME"
fi

if [ -f "dist/${APP_NAME}-portable" ]; then
    echo "Copying portable executable..."
    cp "dist/${APP_NAME}-portable" "$STAGING/"
    chmod +x "$STAGING/${APP_NAME}-portable"
fi

# Copy documentation
cp README.md "$STAGING/"
cp requirements.txt "$STAGING/"
cp Dockerfile "$STAGING/"
cp config.py "$STAGING/"

# Create launcher scripts in the package
cat > "$STAGING/run.sh" << 'LAUNCHER'
#!/bin/bash
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
echo "Starting Excel Group of Schools Management System..."
echo "Access at: http://localhost:5000"
echo "Default login: admin / admin123"
echo ""
if [ -f "$DIR/ExcelSchools-portable" ]; then
    "$DIR/ExcelSchools-portable" "$@"
elif [ -d "$DIR/ExcelSchools" ]; then
    "$DIR/ExcelSchools/ExcelSchools" "$@"
else
    echo "ERROR: Executable not found!"
    exit 1
fi
LAUNCHER
chmod +x "$STAGING/run.sh"

# Create Windows launcher
cat > "$STAGING/run.bat" << 'LAUNCHER'
@echo off
echo Starting Excel Group of Schools Management System...
echo Access at: http://localhost:5000
echo Default login: admin / admin123
echo.
if exist "%~dp0ExcelSchools-portable.exe" (
    "%~dp0ExcelSchools-portable.exe" %*
) else if exist "%~dp0ExcelSchools\ExcelSchools.exe" (
    "%~dp0ExcelSchools\ExcelSchools.exe" %*
) else (
    echo ERROR: Executable not found!
    pause
)
LAUNCHER

# Create install script
cat > "$STAGING/install.sh" << 'INSTALLER'
#!/bin/bash
# Excel Group of Schools - Installation Script
# This installs the system to /opt/excel-schools on Linux

set -e

INSTALL_DIR="${1:-/opt/excel-schools}"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

echo "Installing Excel Group of Schools Management System to $INSTALL_DIR..."
echo ""

# Create install directory
sudo mkdir -p "$INSTALL_DIR"
sudo cp -r "$SCRIPT_DIR/"* "$INSTALL_DIR/"

# Create desktop shortcut
DESKTOP_FILE="/usr/share/applications/excel-schools.desktop"
sudo tee "$DESKTOP_FILE" > /dev/null << DESKTOP
[Desktop Entry]
Name=Excel Group of Schools
Comment=School Management System
Exec=$INSTALL_DIR/run.sh
Icon=$INSTALL_DIR/static/images/logo.svg
Terminal=true
Type=Application
Categories=Education;
DESKTOP

sudo chmod +x "$INSTALL_DIR/run.sh"
sudo chmod +x "$INSTALL_DIR/ExcelSchools-portable" 2>/dev/null || true
sudo chmod +x "$INSTALL_DIR/ExcelSchools/ExcelSchools" 2>/dev/null || true

echo ""
echo "✓ Installation complete!"
echo ""
echo "To start the system:"
echo "  $INSTALL_DIR/run.sh"
echo ""
echo "Or use the desktop shortcut from your application menu."
echo ""
echo "Access: http://localhost:5000"
echo "Login: admin / admin123"
INSTALLER
chmod +x "$STAGING/install.sh"

# Create uninstall script
cat > "$STAGING/uninstall.sh" << 'UNINSTALLER'
#!/bin/bash
echo "Uninstalling Excel Group of Schools Management System..."
sudo rm -rf /opt/excel-schools
sudo rm -f /usr/share/applications/excel-schools.desktop
echo "✓ Uninstallation complete."
UNINSTALLER
chmod +x "$STAGING/uninstall.sh"

# Create archive
echo "Creating distribution archive..."
cd dist
if command -v tar &> /dev/null; then
    tar -czf "${DIST_NAME}.tar.gz" "$DIST_NAME"
    echo "  Archive: dist/${DIST_NAME}.tar.gz"
    echo "  Size: $(ls -lh "${DIST_NAME}.tar.gz" | awk '{print $5}')"
fi
if command -v zip &> /dev/null; then
    zip -rq "${DIST_NAME}.zip" "$DIST_NAME"
    echo "  Archive: dist/${DIST_NAME}.zip"
    echo "  Size: $(ls -lh "${DIST_NAME}.zip" | awk '{print $5}')"
fi
cd ..

echo ""
echo "============================================================"
echo "  Packaging complete!"
echo "  Distribution: dist/${DIST_NAME}.tar.gz"
echo "============================================================"
