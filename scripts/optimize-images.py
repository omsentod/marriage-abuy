#!/usr/bin/env python3
"""Automatically convert new JPG/JPEG/PNG images in wp-content/uploads/ to WebP
and update references in java-13/index.html.
"""

import os
from pathlib import Path
from PIL import Image, ImageOps

UPLOADS_DIR = Path("wp-content/uploads")
INDEX_FILE = Path("java-13/index.html")
MAX_DIMENSION = 1920
WEBP_QUALITY = 84
EXTENSIONS = {".jpg", ".jpeg", ".png"}


def convert_images() -> list[tuple[str, str]]:
    converted = []
    if not UPLOADS_DIR.exists():
        print(f"Directory not found: {UPLOADS_DIR}")
        return converted

    for path in sorted(UPLOADS_DIR.rglob("*")):
        if not path.is_file() or path.suffix.lower() not in EXTENSIONS:
            continue

        webp_path = path.with_suffix(".webp")
        # Skip if .webp already exists and is newer than source
        if webp_path.exists() and webp_path.stat().st_mtime >= path.stat().st_mtime:
            continue

        with Image.open(path) as img:
            img = ImageOps.exif_transpose(img)
            if img.mode in ("P",):
                img = img.convert("RGBA")
            if max(img.size) > MAX_DIMENSION:
                img.thumbnail((MAX_DIMENSION, MAX_DIMENSION), Image.Resampling.LANCZOS)
            img.save(webp_path, "WEBP", quality=WEBP_QUALITY, method=6)

        rel_old = path.as_posix()
        rel_new = webp_path.as_posix()
        path.unlink()
        converted.append((rel_old, rel_new))
        print(f"Converted & removed original: {rel_old} -> {rel_new}")

    return converted


def update_index_html(converted: list[tuple[str, str]]) -> int:
    if not INDEX_FILE.exists() or not converted:
        return 0

    html = INDEX_FILE.read_text(encoding="utf-8")
    total_updates = 0
    for old_ref, new_ref in converted:
        if old_ref in html:
            count = html.count(old_ref)
            html = html.replace(old_ref, new_ref)
            total_updates += count

    if total_updates > 0:
        INDEX_FILE.write_text(html, encoding="utf-8")

    return total_updates


def main() -> None:
    converted = convert_images()
    updates = update_index_html(converted)
    print(f"Done. {len(converted)} image(s) converted, {updates} reference(s) updated in {INDEX_FILE}.")


if __name__ == "__main__":
    main()
