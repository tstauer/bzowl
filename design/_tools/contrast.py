"""WCAG 2.x contrast ratio helpers (relative luminance, sRGB)."""


def _channel(c: float) -> float:
    c = c / 255
    return c / 12.92 if c <= 0.04045 else ((c + 0.055) / 1.055) ** 2.4


def luminance(hex_color: str) -> float:
    h = hex_color.lstrip('#')
    r, g, b = (int(h[i:i + 2], 16) for i in (0, 2, 4))
    return 0.2126 * _channel(r) + 0.7152 * _channel(g) + 0.0722 * _channel(b)


def ratio(fg: str, bg: str) -> float:
    a, b = luminance(fg), luminance(bg)
    hi, lo = max(a, b), min(a, b)
    return (hi + 0.05) / (lo + 0.05)


def grade(r: float, kind: str = 'text') -> str:
    """kind: 'text' (4.5 AA / 7 AAA), 'large' (3 AA), 'ui' (3 non-text)."""
    if kind == 'text':
        return 'AAA' if r >= 7 else 'AA' if r >= 4.5 else 'FAIL'
    return 'AA' if r >= 3 else 'FAIL'


if __name__ == '__main__':
    import sys
    fg, bg = sys.argv[1], sys.argv[2]
    print(f'{fg} on {bg}: {ratio(fg, bg):.2f}')
