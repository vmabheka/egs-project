#!/bin/bash
# ================================================================
# Excel Group of Schools - Build Executable for macOS
# ================================================================
# This script builds a macOS .app bundle and standalone executable.
#
# Usage:
#   ./build_macos.sh              Build .app bundle
#   ./build_macos.sh --portable   Build single-file portable executable
#   ./build_macos.sh --all        Build both
# ================================================================

set -e

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$SCRIPT_DIR"

APP_NAME="ExcelSchools"
APP_BUNDLE="Excel Schools"
BUILD_TYPE="${1:---all}"

echo ""
echo "============================================================"
echo "  Excel Group of Schools - Build System (macOS)"
echo "============================================================"
echo ""

# Check PyInstaller
if ! command -v pyinstaller &> /dev/null; then
    echo "Installing PyInstaller..."
    pip3 install pyinstaller
fi

# Install dependencies
echo "Installing application dependencies..."
pip3 install -q -r requirements.txt

# Clean previous builds
rm -rf build/ dist/

build_app_bundle() {
    echo ""
    echo ">>> Building macOS .app bundle..."
    
    pyinstaller --clean --noconfirm \
        --name "$APP_NAME" \
        --add-data "templates:templates" \
        --add-data "static:static" \
        --hidden-import flask \
        --hidden-import flask_sqlalchemy \
        --hidden-import werkzeug.security \
        --hidden-import werkzeug.debug \
        --hidden-import sqlalchemy.dialects.sqlite \
        --windowed \
        --osx-bundle-identifier "com.excelschools.management" \
        run.py
    
    # Create a proper .app wrapper that opens terminal
    APP_DIR="dist/${APP_BUNDLE}.app"
    mkdir -p "$APP_DIR"
    
    # Create launcher script
    cat > "dist/$APP_NAME/run_server.sh" << 'LAUNCHER'
#!/bin/bash
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
open "http://localhost:5000"
"$DIR/$APP_NAME" --debug
LAUNCHER
    chmod +x "dist/$APP_NAME/run_server.sh"
    
    echo ""
    echo "✓ Build successful!"
    echo "  Executable: dist/$APP_NAME/$APP_NAME"
    echo "  Launcher: dist/$APP_NAME/run_server.sh"
}

build_portable() {
    echo ""
    echo ">>> Building portable single-file executable..."
    
    pyinstaller --clean --noconfirm \
        --onefile \
        --name "${APP_NAME}-portable" \
        --add-data "templates:templates" \
        --add-data "static:static" \
        --hidden-import flask \
        --hidden-import flask_sqlalchemy \
        --hidden-import werkzeug.security \
        --hidden-import werkzeug.debug \
        --hidden-import sqlalchemy.dialects.sqlite \
        --console \
        run.py
    
    chmod +x "dist/${APP_NAME}-portable"
    
    echo ""
    echo "✓ Build successful!"
    echo "  Executable: dist/${APP_NAME}-portable"
    echo "  Size: $(ls -lh "dist/${APP_NAME}-portable" | awk '{print $5}')"
}

# Build based on argument
case "$BUILD_TYPE" in
    --portable) build_portable ;;
    --directory) build_app_bundle ;;
    --all) build_app_bundle; build_portable ;;
    *)
        echo "Unknown option: $BUILD_TYPE"
        echo "Usage: $0 [--portable|--directory|--all]"
        exit 1
        ;;
esac

echo ""
echo "============================================================"
echo "  Build complete!"
echo "============================================================"
