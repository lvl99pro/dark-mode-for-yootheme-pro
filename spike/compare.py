"""Pixel comparison of two screenshots: reports differing-pixel ratio and writes a heat map.

Usage: python3 -I compare.py <expected.png> <actual.png> <heatmap.png>
"""

import json
import sys

import numpy as np
from PIL import Image

THRESHOLD = 24  # per-channel tolerance (anti-aliasing noise)


def main() -> int:
    if len(sys.argv) != 4:
        print("usage: compare.py <expected.png> <actual.png> <heatmap.png>", file=sys.stderr)
        return 2
    expected_path, actual_path, heat_path = sys.argv[1:]
    a = np.asarray(Image.open(expected_path).convert("RGB"), dtype=np.int16)
    b = np.asarray(Image.open(actual_path).convert("RGB"), dtype=np.int16)
    # Guard against blank captures (page failed to load): a real page has contrast.
    for name, img in ((expected_path, a), (actual_path, b)):
        if float(img.std()) < 8.0:
            print(json.dumps({"error": "blank_capture", "file": name, "std": round(float(img.std()), 2)}))
            return 1
    h, w = min(a.shape[0], b.shape[0]), min(a.shape[1], b.shape[1])
    a, b = a[:h, :w], b[:h, :w]
    diff = np.abs(a - b).max(axis=2)
    mask = diff > THRESHOLD
    heat = np.zeros((h, w, 3), dtype=np.uint8)
    heat[..., 0] = np.where(mask, 255, (a.mean(axis=2) * 0.3).astype(np.uint8))
    heat[..., 1] = np.where(mask, 0, (a.mean(axis=2) * 0.3).astype(np.uint8))
    heat[..., 2] = np.where(mask, 0, (a.mean(axis=2) * 0.3).astype(np.uint8))
    Image.fromarray(heat).save(heat_path)
    rows = np.where(mask.any(axis=1))[0]
    print(json.dumps({
        "size": [w, h],
        "diff_ratio": round(float(mask.mean()), 5),
        "diff_rows": [int(rows.min()), int(rows.max())] if rows.size else None,
    }))
    return 0


if __name__ == "__main__":
    sys.exit(main())
