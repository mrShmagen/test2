#!/bin/bash
set -euo pipefail
cd "$(dirname "$0")"
sips -s format png -z 1024 1024 branding/icon.webp --out Pivland/Assets.xcassets/AppIcon.appiconset/AppIcon.png

mkdir -p Pivland/Assets.xcassets/BrandLogo.imageset
sips -s format png -z 128 128 branding/icon.webp --out Pivland/Assets.xcassets/BrandLogo.imageset/logo.png
