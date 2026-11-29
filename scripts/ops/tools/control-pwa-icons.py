#!/usr/bin/env python3
"""CV-MOBILE-001: genera los iconos PNG de la PWA de Control OS sin dependencias.

El despliegue de /control/ solo copia index.php, app.js y style.css, por eso los
iconos se incrustan en index.php entre los marcadores CV-PWA-ICONS.

Uso:
  python3 scripts/ops/tools/control-pwa-icons.py           # muestra tamaños
  python3 scripts/ops/tools/control-pwa-icons.py --write   # actualiza index.php
  python3 scripts/ops/tools/control-pwa-icons.py --out DIR # escribe los PNG en DIR
"""
import base64
import pathlib
import struct
import sys
import zlib

BG = (0x0D, 0x3B, 0x45)      # --green de .cv-shell
FG = (0xFA, 0xF8, 0xF3)      # --bg de .cv-shell
ACCENT = (0xA3, 0x5A, 0x1F)  # --accent de .cv-shell
INDEX = pathlib.Path(__file__).resolve().parents[1] / "control-web" / "index.php"
BEGIN = "// CV-PWA-ICONS:BEGIN"
END = "// CV-PWA-ICONS:END"


def _house(x, y, s):
    """Casa estilizada dentro de la zona segura central (coordenadas 0..1 escaladas por s)."""
    u, v = x / s, y / s
    # Tejado: triángulo con vértice (0.5, 0.26) y base y=0.50 entre x=0.24 y 0.76
    if 0.26 <= v <= 0.50:
        half = (v - 0.26) / 0.24 * 0.26
        if abs(u - 0.5) <= half:
            return "fg"
    # Cuerpo de la casa
    if 0.48 <= v <= 0.74 and 0.31 <= u <= 0.69:
        # Puerta con color de acento
        if 0.58 <= v <= 0.74 and 0.45 <= u <= 0.55:
            return "accent"
        return "fg"
    return None


def render(size, maskable):
    ss = 3  # supermuestreo para bordes suaves
    radius = 0.0 if maskable else 0.22 * size
    rows = []
    for py in range(size):
        row = bytearray([0])
        for px in range(size):
            acc = [0.0, 0.0, 0.0, 0.0]
            for sy in range(ss):
                for sx in range(ss):
                    x = px + (sx + 0.5) / ss
                    y = py + (sy + 0.5) / ss
                    inside = True
                    if radius:
                        cx = min(max(x, radius), size - radius)
                        cy = min(max(y, radius), size - radius)
                        inside = (x - cx) ** 2 + (y - cy) ** 2 <= radius ** 2
                    if not inside:
                        continue
                    if maskable:
                        # Contenido reducido al 80 % central (zona segura de máscara).
                        mx = (x - size * 0.5) / 0.8 + size * 0.5
                        my = (y - size * 0.5) / 0.8 + size * 0.5
                        part = _house(mx, my, size)
                    else:
                        part = _house(x, y, size)
                    color = FG if part == "fg" else ACCENT if part == "accent" else BG
                    acc[0] += color[0]
                    acc[1] += color[1]
                    acc[2] += color[2]
                    acc[3] += 255
            n = ss * ss
            alpha = acc[3] / n
            if alpha:
                row += bytes([round(acc[0] / (acc[3] / 255)), round(acc[1] / (acc[3] / 255)), round(acc[2] / (acc[3] / 255)), round(alpha)])
            else:
                row += b"\x00\x00\x00\x00"
        rows.append(bytes(row))
    raw = b"".join(rows)

    def chunk(kind, data):
        return struct.pack(">I", len(data)) + kind + data + struct.pack(">I", zlib.crc32(kind + data) & 0xFFFFFFFF)

    ihdr = struct.pack(">IIBBBBB", size, size, 8, 6, 0, 0, 0)
    return b"\x89PNG\r\n\x1a\n" + chunk(b"IHDR", ihdr) + chunk(b"IDAT", zlib.compress(raw, 9)) + chunk(b"IEND", b"")


def icons():
    return {"192": render(192, False), "512": render(512, False), "maskable-512": render(512, True)}


def php_block(data):
    lines = [BEGIN, "function cv_control_pwa_icons(): array {", "    return ["]
    for key, png in data.items():
        lines.append(f"        '{key}' => '{base64.b64encode(png).decode()}',")
    lines += ["    ];", "}", END]
    return "\n".join(lines)


def main(argv):
    data = icons()
    if "--out" in argv:
        out = pathlib.Path(argv[argv.index("--out") + 1])
        out.mkdir(parents=True, exist_ok=True)
        for key, png in data.items():
            (out / f"control-os-{key}.png").write_bytes(png)
    if "--write" in argv:
        text = INDEX.read_text(encoding="utf-8")
        start, end = text.index(BEGIN), text.index(END) + len(END)
        INDEX.write_text(text[:start] + php_block(data) + text[end:], encoding="utf-8")
    for key, png in data.items():
        print(f"{key}: {len(png)} bytes")


if __name__ == "__main__":
    main(sys.argv[1:])
