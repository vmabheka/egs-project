#!/bin/bash
# ================================================================
# Excel Group of Schools - Build Executable Script
# ================================================================
# This script builds standalone executables for the current platform.
#
# Usage:
#   ./build.sh              # Build directory-based executable
#   ./build.sh --portable   # Build single-file portable executable
#   ./build.sh --all        # Build both
#
# Requirements:
#   - Python 3.8+
#   - pip install pyinstaller
# ================================================================

set -e

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$SCRIPT_DIR"

BUILD_TYPE="${1:---all}"
APP_NAME="ExcelSchools"
SPEC_FILE="ExcelSchools.spec"

echo ""
echo "============================================================"
echo "  Excel Group of Schools - Build System"
echo "  Platform: $(uname -s) $(uname -m)"
echo "============================================================"
echo ""

# Check PyInstaller
if ! command -v pyinstaller &> /dev/null; then
    echo "Installing PyInstaller..."
    pip install pyinstaller
fi

# Install dependencies
echo "Installing application dependencies..."
pip install -q -r requirements.txt

# Clean previous builds
echo "Cleaning previous builds..."
rm -rf build/ dist/

# Determine platform
PLATFORM="$(uname -s)"
case "$PLATFORM" in
    Linux*)  EXT="" ;;
    Darwin*) EXT="" ;;
    MINGW*|MSYS*|CYGWIN*) EXT=".exe" ;;
    *)       EXT="" ;;
esac

build_directory() {
    echo ""
    echo ">>> Building directory-based executable..."
    pyinstaller --clean --noconfirm "$SPEC_FILE"
    
    EXE_PATH="dist/$APP_NAME/$APP_NAME$EXT"
    if [ -f "$EXE_PATH" ]; then
        chmod +x "$EXE_PATH"
        echo ""
        echo "✓ Build successful!"
        echo "  Executable: $EXE_PATH"
        echo "  Size: $(du -sh "dist/$APP_NAME/" | cut -f1)"
        echo ""
        echo "  To run:"
        echo "    cd dist/$APP_NAME && ./$APP_NAME"
    else
        echo "✗ Build failed!"
        exit 1
    fi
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
        --hidden-import sqlalchemy.dialects.postgresql \
        --hidden-import sqlalchemy.dialects.mysql \
        --console \
        run.py
    
    EXE_PATH="dist/${APP_NAME}-portable${EXT}"
    if [ -f "$EXE_PATH" ]; then
        chmod +x "$EXE_PATH"
        echo ""
        echo "✓ Build successful!"
        echo "  Executable: $EXE_PATH"
        echo "  Size: $(ls -lh "$EXE_PATH" | awk '{print $5}')"
        echo ""
        echo "  To run:"
        echo "    ./$EXE_PATH"
    else
        echo "✗ Build failed!"
        exit 1
    fi
}

# Build based on argument
case "$BUILD_TYPE" in
    --portable)
        build_portable
        ;;
    --directory)
        build_directory
        ;;
    --all)
        build_directory
        build_portable
        ;;
    *)
        echo "Unknown option: $BUILD_TYPE"
        echo "Usage: $0 [--portable|--directory|--all]"
        exit 1
        ;;
esac

echo ""
echo "============================================================"
echo "  Build complete!"
echo "  Distribution files are in the 'dist/' directory."
echo "============================================================"
echo ""
