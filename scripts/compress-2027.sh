#!/bin/zsh
# Auto-kompres semua gambar di wp-content/uploads/2027/ tanpa mengubah resolusi

TARGET_DIR="wp-content/uploads/2027"

for f in "$TARGET_DIR"/*.{jpg,jpeg,JPG,JPEG}(N); do
  sips -s format jpeg -s formatOptions 82 "$f" --out "$f" >/dev/null
done

echo "Selesai kompres gambar di $TARGET_DIR:"
du -sh "$TARGET_DIR"
