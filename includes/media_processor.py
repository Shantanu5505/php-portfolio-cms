#!/usr/bin/env python3
"""
Media Processor for Dynamic PHP Portfolio CMS
1. remove_bg: Neural ONNX portrait/subject segmentation (silueta.onnx) with soft alpha matte,
   hole-filling, and anti-halo decontamination; safe border-flood fallback if ONNX is absent.
2. computerize_signature: Removes paper/background via adaptive local thresholding,
   smooths pen strokes, and traces smooth Bezier SVG vector paths.
"""

import os
import sys
import json
from collections import deque
import numpy as np
from PIL import Image, ImageFilter

MODEL_PATH = os.path.join(os.path.dirname(os.path.abspath(__file__)), "models", "silueta.onnx")


def _morph_close_open(mask_bool: np.ndarray, size: int = 3) -> np.ndarray:
    """Fast C-level morphological closing (fills holes) then opening (removes specks)."""
    m_img = Image.fromarray((mask_bool.astype(np.uint8) * 255), "L")
    m_img = m_img.filter(ImageFilter.MaxFilter(size)).filter(ImageFilter.MinFilter(size))
    m_img = m_img.filter(ImageFilter.MinFilter(size)).filter(ImageFilter.MaxFilter(size))
    return np.array(m_img, dtype=np.uint8) > 127


def _run_onnx_segmentation(rgb_img: Image.Image) -> np.ndarray | None:
    """Run local silueta.onnx model and return float32 alpha matte [0..255] at original size."""
    if not os.path.isfile(MODEL_PATH):
        return None
    try:
        import onnxruntime as ort
    except Exception:
        return None

    w, h = rgb_img.size
    inp_size = (320, 320)
    resized = rgb_img.resize(inp_size, Image.Resampling.LANCZOS)
    arr = np.array(resized, dtype=np.float32)
    max_val = float(np.max(arr))
    if max_val <= 1e-6:
        return None
    arr = arr / max_val
    # ImageNet mean/std normalization matching U2Net / Silueta training
    mean = np.array([0.485, 0.456, 0.406], dtype=np.float32)
    std = np.array([0.229, 0.224, 0.225], dtype=np.float32)
    norm = (arr - mean) / std
    chw = np.transpose(norm, (2, 0, 1))[None, :, :, :].astype(np.float32)

    sess = ort.InferenceSession(MODEL_PATH, providers=["CPUExecutionProvider"])
    input_name = sess.get_inputs()[0].name
    outputs = sess.run(None, {input_name: chw})
    pred = np.squeeze(outputs[0]).astype(np.float32)
    pmin, pmax = float(np.min(pred)), float(np.max(pred))
    if pmax - pmin > 1e-6:
        pred = (pred - pmin) / (pmax - pmin)
    else:
        pred = np.zeros_like(pred)

    # Tighten confident foreground so interior clothes/ties/suits are 100% opaque (alpha=255)
    # and never washed out by background color decontamination.
    core_bin = _morph_close_open(pred > 0.40, size=5)
    core_img = Image.fromarray((core_bin.astype(np.uint8) * 255), "L")
    # Fill any tiny residual interior pinholes cleanly
    filled = np.array(core_img.filter(ImageFilter.MaxFilter(5)).filter(ImageFilter.MinFilter(5)), dtype=np.uint8) > 127

    matte = np.where(filled, 1.0, np.clip((pred - 0.25) / 0.28, 0.0, 1.0))
    matte[pred < 0.18] = 0.0

    matte_img = Image.fromarray((matte * 255.0).astype(np.uint8), "L")
    alpha_up = matte_img.resize((w, h), Image.Resampling.BICUBIC)
    alpha_up = alpha_up.filter(ImageFilter.GaussianBlur(radius=0.65))
    alpha_arr = np.array(alpha_up, dtype=np.float32)
    # Lock solid foreground interior strictly to 255 so colors/suits remain untouched
    alpha_arr = np.where(alpha_arr >= 215.0, 255.0, np.where(alpha_arr <= 18.0, 0.0, alpha_arr))
    return alpha_arr


def _fallback_portrait_matte(rgb_img: Image.Image, tolerance: float) -> tuple[np.ndarray, np.ndarray]:
    """Portrait-safe fallback when ONNX is unavailable: seeds top/sides only (never torso bottom)."""
    w, h = rgb_img.size
    work_dim = 360
    scale_w = min(1.0, work_dim / max(w, h))
    ww = max(32, int(w * scale_w))
    wh = max(32, int(h * scale_w))
    w_rgb = np.array(rgb_img.resize((ww, wh), Image.Resampling.BILINEAR), dtype=np.float32)

    gray = w_rgb @ np.array([0.299, 0.587, 0.114], dtype=np.float32)
    gx = np.abs(np.pad(gray[:, 2:] - gray[:, :-2], ((0, 0), (1, 1))))
    gy = np.abs(np.pad(gray[2:, :] - gray[:-2, :], ((1, 1), (0, 0))))
    grad = np.sqrt(gx * gx + gy * gy)

    # Sample top & upper-side margins ONLY (never bottom torso edge)
    b = max(3, min(10, min(ww, wh) // 18))
    patches = []
    for x0, x1 in ((0, ww // 3), (ww // 3, (2 * ww) // 3), ((2 * ww) // 3, ww)):
        patches.append(np.median(w_rgb[:b, x0:x1, :].reshape(-1, 3), axis=0))
    for y0, y1 in ((0, wh // 3), (wh // 3, int(wh * 0.68))):
        patches.append(np.median(w_rgb[y0:y1, :b, :].reshape(-1, 3), axis=0))
        patches.append(np.median(w_rgb[y0:y1, -b:, :].reshape(-1, 3), axis=0))

    palette = np.unique(np.round(np.array(patches, dtype=np.float32) / 4.0) * 4.0, axis=0)
    weights = np.array([0.30, 0.58, 0.12], dtype=np.float32)
    dists = np.stack([np.sqrt(((w_rgb - p) ** 2) @ weights) for p in palette], axis=0)
    dist = np.min(dists, axis=0)

    edge_penalty = np.clip(grad - 15.0, 0.0, 50.0) * 0.72
    candidate = (dist + edge_penalty) <= (tolerance + 8.0)

    bg_mask = np.zeros((wh, ww), dtype=bool)
    q = deque()
    for x in range(ww):
        if candidate[0, x]:
            bg_mask[0, x] = True
            q.append((0, x))
    for y in range(int(wh * 0.78)):
        if candidate[y, 0] and not bg_mask[y, 0]:
            bg_mask[y, 0] = True
            q.append((y, 0))
        if candidate[y, ww - 1] and not bg_mask[y, ww - 1]:
            bg_mask[y, ww - 1] = True
            q.append((y, ww - 1))

    while q:
        cy, cx = q.popleft()
        if cy > 0 and not bg_mask[cy - 1, cx] and candidate[cy - 1, cx]:
            bg_mask[cy - 1, cx] = True
            q.append((cy - 1, cx))
        if cy + 1 < wh and not bg_mask[cy + 1, cx] and candidate[cy + 1, cx]:
            bg_mask[cy + 1, cx] = True
            q.append((cy + 1, cx))
        if cx > 0 and not bg_mask[cy, cx - 1] and candidate[cy, cx - 1]:
            bg_mask[cy, cx - 1] = True
            q.append((cy, cx - 1))
        if cx + 1 < ww and not bg_mask[cy, cx + 1] and candidate[cy, cx + 1]:
            bg_mask[cy, cx + 1] = True
            q.append((cy, cx + 1))

    fg_mask = _morph_close_open(~bg_mask, size=3)
    fg_img = Image.fromarray((fg_mask.astype(np.uint8) * 255), "L")
    fg_eroded = np.array(fg_img.filter(ImageFilter.MinFilter(3)), dtype=np.float32) / 255.0
    fg_soft = (fg_mask.astype(np.float32) * 0.65 + fg_eroded * 0.35) * 255.0

    alpha_up = Image.fromarray(fg_soft.astype(np.uint8), "L").resize((w, h), Image.Resampling.BICUBIC)
    alpha_up = alpha_up.filter(ImageFilter.GaussianBlur(radius=0.8))
    return np.array(alpha_up, dtype=np.float32), np.median(palette, axis=0)


def remove_bg(input_path: str, output_path: str, tolerance: float = 40.0) -> dict:
    img = Image.open(input_path).convert("RGBA")
    w, h = img.size

    # Cap output at crisp 1100px for high quality and fast encoding
    max_out = 1100
    if max(w, h) > max_out:
        scale = max_out / max(w, h)
        img = img.resize((int(w * scale), int(h * scale)), Image.Resampling.LANCZOS)
        w, h = img.size

    arr = np.array(img, dtype=np.float32)
    rgb = arr[:, :, :3]
    orig_alpha = arr[:, :, 3]

    # Preserve already-transparent images
    if np.mean(orig_alpha < 250) > 0.12:
        img.save(output_path, "PNG", compress_level=3)
        return {"ok": True, "width": w, "height": h, "mode": "preserved-alpha"}

    rgb_img = img.convert("RGB")
    mode = "removed-bg-onnx"
    alpha_arr = _run_onnx_segmentation(rgb_img)

    # Estimate studio border background average for clean edge decontamination
    border_pixels = np.concatenate([
        rgb[0:6, :, :].reshape(-1, 3),
        rgb[:, 0:6, :].reshape(-1, 3),
        rgb[:, -6:, :].reshape(-1, 3),
    ], axis=0)
    bg_avg = np.median(border_pixels, axis=0)

    if alpha_arr is None or float(np.mean(alpha_arr > 127)) < 0.03:
        mode = "removed-bg-fallback"
        alpha_arr, bg_avg = _fallback_portrait_matte(rgb_img, tolerance)

    # Gentle anti-halo color decontamination on semi-transparent fringe only
    boundary = (alpha_arr > 10.0) & (alpha_arr < 238.0)
    decon_rgb = rgb.copy()
    if np.any(boundary):
        a_norm = np.clip(alpha_arr[boundary][:, None] / 255.0, 0.30, 0.98)
        est_fg = np.clip((rgb[boundary] - (1.0 - a_norm) * bg_avg) / a_norm, 0.0, 255.0)
        decon_rgb[boundary] = est_fg * 0.68 + rgb[boundary] * 0.32

    out_arr = np.zeros((h, w, 4), dtype=np.uint8)
    out_arr[:, :, :3] = decon_rgb.astype(np.uint8)
    out_arr[:, :, 3] = np.minimum(orig_alpha, alpha_arr).astype(np.uint8)
    out_img = Image.fromarray(out_arr, "RGBA")

    # Trim excess transparent margin while keeping clean padding
    bbox = out_img.getbbox()
    if bbox:
        pad = 10
        out_img = out_img.crop((
            max(0, bbox[0] - pad),
            max(0, bbox[1] - pad),
            min(w, bbox[2] + pad),
            min(h, bbox[3] + pad),
        ))

    out_img.save(output_path, "PNG", compress_level=3)
    return {"ok": True, "width": out_img.width, "height": out_img.height, "mode": mode}


def rdp(points: list, eps: float) -> list:
    """Ramer-Douglas-Peucker polyline simplification."""
    if len(points) < 3:
        return points
    p1 = np.array(points[0], dtype=np.float32)
    p2 = np.array(points[-1], dtype=np.float32)
    line_vec = p2 - p1
    line_len = np.linalg.norm(line_vec)

    max_dist = -1.0
    idx = 0
    for i in range(1, len(points) - 1):
        p = np.array(points[i], dtype=np.float32)
        if line_len < 1e-6:
            d = float(np.linalg.norm(p - p1))
        else:
            d = float(abs(line_vec[0] * (p1[1] - p[1]) - line_vec[1] * (p1[0] - p[0])) / line_len)
        if d > max_dist:
            max_dist = d
            idx = i

    if max_dist > eps:
        left = rdp(points[: idx + 1], eps)
        right = rdp(points[idx:], eps)
        return left[:-1] + right
    return [points[0], points[-1]]


def chaikin(points: list, iterations: int = 2) -> list:
    """Chaikin corner-cutting for smooth computerized Bezier curves."""
    pts = points
    for _ in range(iterations):
        if len(pts) < 3:
            break
        new_pts = []
        n = len(pts)
        for i in range(n):
            x0, y0 = pts[i]
            x1, y1 = pts[(i + 1) % n]
            new_pts.append((0.75 * x0 + 0.25 * x1, 0.75 * y0 + 0.25 * y1))
            new_pts.append((0.25 * x0 + 0.75 * x1, 0.25 * y0 + 0.75 * y1))
        pts = new_pts
    return pts


def trace_contours_marching_squares(mask: np.ndarray) -> list:
    """Trace closed boundary loops of a binary mask via Marching Squares."""
    h, w = mask.shape
    padded = np.pad(mask.astype(np.uint8), 1, mode="constant", constant_values=0)
    ph, pw = padded.shape

    # Edge table mapping 4-bit cell config -> list of directed edge pairs
    # Edges on unit cell (y, x): 0=top(x+0.5,y), 1=right(x+1,y+0.5), 2=bottom(x+0.5,y+1), 3=left(x,y+0.5)
    seg_table = {
        1: [(3, 2)],
        2: [(2, 1)],
        3: [(3, 1)],
        4: [(1, 0)],
        5: [(3, 0), (1, 2)],
        6: [(2, 0)],
        7: [(3, 0)],
        8: [(0, 3)],
        9: [(0, 2)],
        10: [(0, 1), (2, 3)],
        11: [(0, 1)],
        12: [(1, 3)],
        13: [(1, 2)],
        14: [(2, 3)],
    }

    def edge_point(y: int, x: int, e: int):
        if e == 0:
            return (x + 0.5, float(y))
        if e == 1:
            return (float(x + 1), y + 0.5)
        if e == 2:
            return (x + 0.5, float(y + 1))
        return (float(x), y + 0.5)

    adj = {}
    for y in range(ph - 1):
        for x in range(pw - 1):
            c = (
                (int(padded[y, x]) << 3)
                | (int(padded[y, x + 1]) << 2)
                | (int(padded[y + 1, x + 1]) << 1)
                | int(padded[y + 1, x])
            )
            if c in seg_table:
                for e_start, e_end in seg_table[c]:
                    p_start = edge_point(y, x, e_start)
                    p_end = edge_point(y, x, e_end)
                    adj.setdefault(p_start, []).append(p_end)

    loops = []
    visited_edges = set()
    for start in list(adj.keys()):
        for nxt in adj[start]:
            if (start, nxt) in visited_edges:
                continue
            loop = [start]
            curr = start
            target = nxt
            visited_edges.add((curr, target))
            while target != start:
                loop.append(target)
                curr = target
                candidates = adj.get(curr, [])
                next_p = None
                for cand in candidates:
                    if (curr, cand) not in visited_edges:
                        next_p = cand
                        break
                if next_p is None:
                    break
                visited_edges.add((curr, next_p))
                target = next_p
            if len(loop) >= 6:
                loops.append(loop)
    return loops


def computerize_signature(input_path: str, output_svg_path: str, output_png_path: str = "", ink_color: str = "#FFFFFF") -> dict:
    img = Image.open(input_path).convert("RGBA")
    w, h = img.size

    # Composite onto white if source has alpha and dark ink, or detect alpha directly
    arr = np.array(img, dtype=np.float32)
    alpha_ratio = np.mean(arr[:, :, 3] < 245)

    if alpha_ratio > 0.25:
        # Already transparent image/drawn pad: ink is opaque region
        ink_strength = arr[:, :, 3]
        ink_mask = ink_strength > 90
    else:
        # Photo or scan: adaptive local thresholding to remove paper & shadows
        gray_img = img.convert("L")
        max_dim = 900
        if max(w, h) > max_dim:
            scale = max_dim / max(w, h)
            gray_img = gray_img.resize((int(w * scale), int(h * scale)), Image.Resampling.LANCZOS)
        gray = np.array(gray_img, dtype=np.float32)

        # Estimate local background using wide box blur
        bg_local = np.array(gray_img.filter(ImageFilter.BoxBlur(radius=18)), dtype=np.float32)
        border_med = np.median(np.concatenate([gray[0, :], gray[-1, :], gray[:, 0], gray[:, -1]]))

        if border_med >= 120:
            # Light paper background -> dark ink strokes
            diff = bg_local - gray
        else:
            # Dark background -> light ink strokes
            diff = gray - bg_local

        # Adaptive threshold based on contrast
        thresh = max(16.0, float(np.percentile(diff, 92)) * 0.35)
        thresh = min(thresh, 36.0)
        ink_mask = diff > thresh

    # Morphological cleanup: fill tiny gaps & remove isolated dust pixels
    mask_img = Image.fromarray((ink_mask.astype(np.uint8) * 255), "L")
    # Remove isolated single-pixel noise, then gently bridge pen breaks
    mask_img = mask_img.filter(ImageFilter.MedianFilter(size=3))
    mask_img = mask_img.filter(ImageFilter.MaxFilter(size=3))

    # Crop to ink bounding box
    bbox = mask_img.getbbox()
    if not bbox:
        return {"ok": False, "error": "No signature strokes detected. Try a clearer photo with higher contrast."}

    pad = 12
    mw, mh = mask_img.size
    crop_box = (
        max(0, bbox[0] - pad),
        max(0, bbox[1] - pad),
        min(mw, bbox[2] + pad),
        min(mh, bbox[3] + pad),
    )
    mask_img = mask_img.crop(crop_box)

    # Normalize signature width for consistent, crisp computerized stroke smoothing
    target_w = 420
    cw, ch = mask_img.size
    scale = target_w / max(1, cw)
    target_h = max(40, int(ch * scale))
    mask_img = mask_img.resize((target_w, target_h), Image.Resampling.BICUBIC)
    mask_img = mask_img.filter(ImageFilter.GaussianBlur(radius=1.1))

    smooth_arr = np.array(mask_img, dtype=np.uint8)
    binary_mask = smooth_arr > 118

    # Trace contours and build smooth SVG vector path
    loops = trace_contours_marching_squares(binary_mask)
    if not loops:
        return {"ok": False, "error": "Could not vectorize signature strokes."}

    svg_paths = []
    for loop in loops:
        simp = rdp(loop, eps=1.1)
        if len(simp) < 4:
            continue
        sm = chaikin(simp, iterations=2)
        if len(sm) < 4:
            continue
        # Convert closed polyline to smooth quadratic Bezier path
        parts = []
        n = len(sm)
        start_mx = 0.5 * (sm[-1][0] + sm[0][0])
        start_my = 0.5 * (sm[-1][1] + sm[0][1])
        parts.append(f"M{start_mx:.2f} {start_my:.2f}")
        for i in range(n):
            x0, y0 = sm[i]
            x1, y1 = sm[(i + 1) % n]
            mx = 0.5 * (x0 + x1)
            my = 0.5 * (y0 + y1)
            parts.append(f"Q{x0:.2f} {y0:.2f} {mx:.2f} {my:.2f}")
        parts.append("Z")
        svg_paths.append("".join(parts))

    if not svg_paths:
        return {"ok": False, "error": "Signature contour simplification produced empty paths."}

    # Sanitize ink color
    safe_color = ink_color if ink_color.startswith("#") and len(ink_color) in (4, 7) else "#FFFFFF"
    combined_d = " ".join(svg_paths)
    svg_content = (
        f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {target_w} {target_h}" '
        f'width="{target_w}" height="{target_h}" fill="none">\n'
        f'  <path d="{combined_d}" fill="{safe_color}" fill-rule="evenodd"/>\n'
        f'</svg>\n'
    )
    with open(output_svg_path, "w", encoding="utf-8") as f:
        f.write(svg_content)

    # Also save crisp transparent PNG preview if requested
    if output_png_path:
        r_c = int(safe_color[1:3], 16) if len(safe_color) == 7 else 255
        g_c = int(safe_color[3:5], 16) if len(safe_color) == 7 else 255
        b_c = int(safe_color[5:7], 16) if len(safe_color) == 7 else 255
        png_arr = np.zeros((target_h, target_w, 4), dtype=np.uint8)
        png_arr[:, :, 0] = r_c
        png_arr[:, :, 1] = g_c
        png_arr[:, :, 2] = b_c
        png_arr[:, :, 3] = np.where(smooth_arr > 95, np.clip((smooth_arr - 95) * 3, 0, 255), 0)
        Image.fromarray(png_arr, "RGBA").save(output_png_path, "PNG")

    return {"ok": True, "width": target_w, "height": target_h, "paths": len(svg_paths)}


if __name__ == "__main__":
    if len(sys.argv) < 4:
        print(json.dumps({"ok": False, "error": "Usage: media_processor.py <mode> <input> <output> [extra]"}))
        sys.exit(1)

    mode = sys.argv[1]
    inp = sys.argv[2]
    outp = sys.argv[3]

    try:
        if mode == "remove_bg":
            tol = float(sys.argv[4]) if len(sys.argv) > 4 else 40.0
            res = remove_bg(inp, outp, tol)
        elif mode == "signature":
            color = sys.argv[4] if len(sys.argv) > 4 else "#FFFFFF"
            png_out = sys.argv[5] if len(sys.argv) > 5 else ""
            res = computerize_signature(inp, outp, png_out, color)
        else:
            res = {"ok": False, "error": f"Unknown mode: {mode}"}
        print(json.dumps(res))
    except Exception as ex:
        print(json.dumps({"ok": False, "error": str(ex)}))
        sys.exit(1)
