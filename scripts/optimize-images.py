#!/usr/bin/env python3
"""Automatically convert new JPG/JPEG/PNG images in wp-content/uploads/ to WebP,
delete the original files, and update references in java-13/index.html
(both standard and JSON-escaped) and Elementor CSS files.
"""

import re
from pathlib import Path
from PIL import Image, ImageOps

UPLOADS_DIR = Path("wp-content/uploads")
INDEX_FILE = Path("java-13/index.html")
ELEMENTOR_CSS_DIR = UPLOADS_DIR / "elementor" / "css"
MAX_DIMENSION = 1920
WEBP_QUALITY = 84
EXTENSIONS = {".jpg", ".jpeg", ".png"}


def convert_images() -> list[Path]:
    converted = []
    if not UPLOADS_DIR.exists():
        print(f"Directory not found: {UPLOADS_DIR}")
        return converted

    for path in sorted(UPLOADS_DIR.rglob("*")):
        if not path.is_file() or path.suffix.lower() not in EXTENSIONS:
            continue

        webp_path = path.with_suffix(".webp")
        if webp_path.exists() and webp_path.stat().st_mtime >= path.stat().st_mtime:
            continue

        with Image.open(path) as img:
            img = ImageOps.exif_transpose(img)
            if img.mode in ("P",):
                img = img.convert("RGBA")
            if max(img.size) > MAX_DIMENSION:
                img.thumbnail((MAX_DIMENSION, MAX_DIMENSION), Image.Resampling.LANCZOS)
            img.save(webp_path, "WEBP", quality=WEBP_QUALITY, method=6)

        path.unlink()
        converted.append(path)
        print(f"Converted & removed original: {path.as_posix()} -> {webp_path.as_posix()}")

    return converted


def sync_references() -> tuple[int, int]:
    webp_stems = {
        p.relative_to(UPLOADS_DIR).with_suffix("").as_posix()
        for p in UPLOADS_DIR.rglob("*.webp")
    }
    if not webp_stems:
        return 0, 0

    html_updates = 0
    if INDEX_FILE.exists():
        html = INDEX_FILE.read_text(encoding="utf-8")
        pattern = re.compile(
            r"(wp-content(?:\\/|/)uploads(?:\\/|/))([^\"'() \n]+?)\.(jpg|jpeg|png)",
            re.IGNORECASE,
        )

        def repl_html(match: re.Match) -> str:
            nonlocal html_updates
            prefix, rel_raw = match.group(1), match.group(2)
            rel_norm = rel_raw.replace("\\/", "/")
            if rel_norm in webp_stems:
                html_updates += 1
                return f"{prefix}{rel_raw}.webp"
            return match.group(0)

        new_html = pattern.sub(repl_html, html)
        if html_updates > 0:
            INDEX_FILE.write_text(new_html, encoding="utf-8")

    css_updates = 0
    if ELEMENTOR_CSS_DIR.exists():
        css_pattern = re.compile(
            r"(\.\./\.\./|wp-content/uploads/)([^\"'()]+?)\.(jpg|jpeg|png)",
            re.IGNORECASE,
        )
        for css_file in ELEMENTOR_CSS_DIR.glob("*.css"):
            css_text = css_file.read_text(encoding="utf-8")
            file_reps = 0

            def repl_css(match: re.Match) -> str:
                nonlocal file_reps
                prefix, rel_stem = match.group(1), match.group(2)
                if rel_stem in webp_stems:
                    file_reps += 1
                    return f"{prefix}{rel_stem}.webp"
                return match.group(0)

            new_css = css_pattern.sub(repl_css, css_text)
            if file_reps > 0:
                css_file.write_text(new_css, encoding="utf-8")
                css_updates += file_reps

    return html_updates, css_updates


def main() -> None:
    converted = convert_images()
    html_updates, css_updates = sync_references()
    print(
        f"Done. {len(converted)} image(s) converted, "
        f"{html_updates} HTML ref(s) and {css_updates} CSS ref(s) updated."
    )


if __name__ == "__main__":
    main()
